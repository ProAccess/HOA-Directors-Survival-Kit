<?php

namespace HOAKit\AI;

final class AiClientFactory
{
    public static function makeFromConfig(
        string $provider,
        array $providerConfig,
        string $model,
        string $modelStrategy = 'configured'
    ): AiClientInterface {
        $clientClass = $providerConfig['client_class'] ?? null;
        if (!is_string($clientClass) || $clientClass === '') {
            throw new \InvalidArgumentException('Unsupported AI provider: ' . $provider);
        }
        if (!class_exists($clientClass)) {
            throw new \RuntimeException('AI client class not found: ' . $clientClass);
        }
        if (!is_subclass_of($clientClass, AiClientInterface::class)) {
            throw new \RuntimeException('AI client class must implement AiClientInterface: ' . $clientClass);
        }

        return new $clientClass(
            (string)($providerConfig['api_key'] ?? ''),
            $model,
            (string)($providerConfig['base_url'] ?? ''),
            (int)($providerConfig['timeout_secs'] ?? 30),
            $modelStrategy
        );
    }

    public static function make(
        string $provider,
        string $apiKey,
        string $model,
        string $baseUrl,
        int $timeoutSecs = 30,
        string $modelStrategy = 'configured',
        ?string $clientClass = null
    ): AiClientInterface {
        return self::makeFromConfig($provider, [
            'client_class' => $clientClass,
            'api_key' => $apiKey,
            'base_url' => $baseUrl,
            'timeout_secs' => $timeoutSecs,
        ], $model, $modelStrategy);
    }
}
