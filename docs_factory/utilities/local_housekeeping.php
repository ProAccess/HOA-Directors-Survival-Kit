<?php
declare(strict_types=1);

final class LocalHousekeeping
{
    private Closure $run;

    public function __construct(private array $config, ?Closure $run = null)
    {
        $this->run = $run ?? self::runCommand(...);
    }

    public static function defaultPrivateRoot(): string
    {
        $account = posix_getpwuid(posix_geteuid());
        if (!$account || empty($account['dir']) || posix_geteuid() === 0) {
            throw new RuntimeException('Local housekeeping requires the logged-in Mac user.');
        }
        return $account['dir'] . '/Library/Application Support/HOAKit/retirements';
    }

    public static function forCurrentMac(): self
    {
        if (APP_ENV !== 'development' || PHP_OS_FAMILY !== 'Darwin' || !function_exists('posix_geteuid')) {
            throw new RuntimeException('Scheduler recovery is available only on the development Mac.');
        }
        $project = dirname(__DIR__, 2);
        $uid = posix_geteuid();
        $account = posix_getpwuid($uid);
        if ($uid === 0 || !$account || fileowner($project) !== $uid) {
            throw new RuntimeException('MAMP must run as the Mac user who owns this checkout. No privilege elevation is performed.');
        }
        $home = $account['dir'];
        $php = defined('PHP_CLI_BIN') ? realpath(PHP_CLI_BIN) : false;
        if (!$php || !is_executable($php)) {
            $runtimePhp = PHP_SAPI === 'cli' ? PHP_BINARY : '/Applications/MAMP/bin/php/php' . PHP_VERSION . '/bin/php';
            $candidates = glob('/Applications/MAMP/bin/php/php*/bin/php') ?: [];
            usort($candidates, static fn(string $a, string $b): int =>
                version_compare(substr(basename(dirname($b, 2)), 3), substr(basename(dirname($a, 2)), 3)));
            $php = is_file($runtimePhp) && is_executable($runtimePhp) ? $runtimePhp : ($candidates[0] ?? '');
        }
        if (!is_file($php) || !is_executable($php)) {
            throw new RuntimeException('A command-line PHP installation is required to install housekeeping.');
        }
        return new self([
            'project' => $project, 'php' => $php, 'domain' => "gui/$uid",
            'plist' => "$home/Library/LaunchAgents/org.hoakit.housekeeping.plist",
            'logs' => "$home/Library/Logs/HOAKit",
            'private' => (string)(getenv('CATALOG_RETIREMENT_PRIVATE_DIR') ?: self::defaultPrivateRoot()),
        ]);
    }

    private function definition(): array
    {
        return [
            'Label' => 'org.hoakit.housekeeping',
            'ProgramArguments' => [$this->config['php'], $this->config['project'] . '/docs_factory/utilities/housekeeping.php'],
            'WorkingDirectory' => $this->config['project'],
            'EnvironmentVariables' => ['APP_ENV' => 'development', 'CATALOG_RETIREMENT_PRIVATE_DIR' => $this->config['private']],
            'StartCalendarInterval' => ['Hour' => 12, 'Minute' => 0],
            'RunAtLoad' => true,
            'StandardOutPath' => $this->config['logs'] . '/housekeeping.log',
            'StandardErrorPath' => $this->config['logs'] . '/housekeeping-error.log',
        ];
    }

    public function status(): array
    {
        $plist = $this->config['plist'];
        if (is_link($plist)) throw new RuntimeException('The housekeeping LaunchAgent must not be a symbolic link.');
        $matches = false;
        if (is_file($plist)) {
            $parsed = ($this->run)(['/usr/bin/plutil', '-convert', 'json', '-o', '-', $plist]);
            if ($parsed['exit'] !== 0) throw new RuntimeException('Cannot read housekeeping LaunchAgent: ' . $parsed['output']);
            $actual = json_decode($parsed['output'], true, 512, JSON_THROW_ON_ERROR);
            $matches = true;
            foreach ($this->definition() as $key => $value) {
                if (($actual[$key] ?? null) != $value) $matches = false;
            }
        }
        $service = ($this->run)(['/bin/launchctl', 'print', $this->config['domain'] . '/org.hoakit.housekeeping']);
        $loaded = $service['exit'] === 0;
        if (!$loaded && !str_contains($service['output'], 'Could not find service')) {
            throw new RuntimeException('Cannot inspect local housekeeping: ' . $service['output']);
        }
        $running = $loaded && preg_match('/^\s*state = (?:running|xpcproxy)\s*$/m', $service['output']) === 1;
        $exit = preg_match('/^\s*last exit code = (-?\d+)\s*$/m', $service['output'], $match) ? (int)$match[1] : null;
        $privateReady = is_dir($this->config['private']) && !is_link($this->config['private'])
            && is_writable($this->config['private']) && (fileperms($this->config['private']) & 0777) === 0700;
        return ['success' => true, 'needsRepair' => !$loaded || !$matches || !$privateReady,
            'loaded' => $loaded, 'running' => $running, 'lastExit' => $exit];
    }

    public function install(): array
    {
        require_once __DIR__ . '/publication_retirement.php';
        $this->makeDirectory($this->config['private']);
        catalogRetirementPrivateRoot($this->config['private'], [$this->config['project'], $_SERVER['DOCUMENT_ROOT'] ?? '']);
        $this->makeDirectory($this->config['logs']);
        $this->makeDirectory(dirname($this->config['plist']));
        foreach (['housekeeping.log', 'housekeeping-error.log'] as $name) {
            $path = $this->config['logs'] . "/$name";
            if (is_link($path)) throw new RuntimeException("Housekeeping log must not be a symbolic link: $path");
        }
        $version = ($this->run)([$this->config['php'], '-r', 'echo PHP_VERSION_ID;']);
        if ($version['exit'] !== 0 || !ctype_digit(trim($version['output'])) || (int)$version['output'] < 80200) {
            throw new RuntimeException('Housekeeping requires command-line PHP 8.2 or newer.');
        }
        $status = $this->status();
        if ($status['running']) throw new RuntimeException('Housekeeping is already running. Try again after it finishes.');
        if ($status['loaded']) $this->checkedCommand(['/bin/launchctl', 'bootout', $this->config['domain'] . '/org.hoakit.housekeeping']);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\" \"http://www.apple.com/DTDs/PropertyList-1.0.dtd\">\n"
            . '<plist version="1.0">' . self::xmlValue($this->definition()) . "</plist>\n";
        $plist = $this->config['plist'];
        $temporary = tempnam(dirname($plist), '.housekeeping-');
        if ($temporary === false) throw new RuntimeException('Cannot prepare the local housekeeping LaunchAgent.');
        try {
            if (file_put_contents($temporary, $xml, LOCK_EX) !== strlen($xml) || !chmod($temporary, 0600)) {
                throw new RuntimeException('Cannot save the local housekeeping LaunchAgent.');
            }
            $this->checkedCommand(['/usr/bin/plutil', '-lint', $temporary]);
            if (!rename($temporary, $plist)) throw new RuntimeException('Cannot replace the local housekeeping LaunchAgent.');
        } finally {
            if (is_file($temporary) && !unlink($temporary)) {
                error_log('Cannot remove temporary housekeeping LaunchAgent: ' . $temporary);
            }
        }
        $this->checkedCommand(['/bin/launchctl', 'enable', $this->config['domain'] . '/org.hoakit.housekeeping']);
        $this->checkedCommand(['/bin/launchctl', 'bootstrap', $this->config['domain'], $plist]);
        return ['success' => true, 'message' => 'Installed. Verifying the first housekeeping run.'];
    }

    private function makeDirectory(string $path): void
    {
        for ($parent = $path; $parent !== dirname($parent); $parent = dirname($parent)) {
            if (is_link($parent)) throw new RuntimeException("Local housekeeping directory must not contain symbolic links: $path");
        }
        if ((!is_dir($path) && !mkdir($path, 0700, true)) || !chmod($path, 0700)) {
            throw new RuntimeException("Cannot provision local housekeeping directory: $path");
        }
    }

    private function checkedCommand(array $command): void
    {
        $result = ($this->run)($command);
        if ($result['exit'] !== 0) throw new RuntimeException('Local housekeeping command failed: ' . $result['output']);
    }

    private static function xmlValue(mixed $value): string
    {
        if (is_array($value)) {
            $list = array_is_list($value);
            $xml = $list ? '<array>' : '<dict>';
            foreach ($value as $key => $item) {
                if (!$list) $xml .= '<key>' . htmlspecialchars((string)$key, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</key>';
                $xml .= self::xmlValue($item);
            }
            return $xml . ($list ? '</array>' : '</dict>');
        }
        if (is_bool($value)) return $value ? '<true/>' : '<false/>';
        if (is_int($value)) return "<integer>$value</integer>";
        return '<string>' . htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</string>';
    }

    private static function runCommand(array $command): array
    {
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start local housekeeping command.');
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $output = '';
        $deadline = microtime(true) + 15;
        do {
            $output .= stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) break;
            if (microtime(true) >= $deadline) {
                proc_terminate($process);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new RuntimeException('Local housekeeping command timed out.');
            }
            usleep(50000);
        } while (true);
        $output .= stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        return ['exit' => $status['exitcode'], 'output' => $output];
    }
}
