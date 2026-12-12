<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../docs_factory/utilities/documentation_guides.php';
$documentationPermissionsError = false;
try {
    $documentationPermissions = documentationGuidePermissions($_SESSION);
} catch (Throwable $error) {
    error_log('Documentation menu authorization failed: ' . $error->getMessage());
    $documentationPermissions = ['public' => true, 'author' => false, 'admin' => false];
    $documentationPermissionsError = true;
}
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">
<meta charset="UTF-8">
<!-- Note, the following 2 lines are ONLY for dedugging the menu header. ENSURE THEY ARE DISABLED OTHERWISE.-->
<!-- <link href="/css/bootstrap-4.4.1.css" rel="stylesheet" type="text/css">
<link href="/css/styles.css" rel="stylesheet" type="text/css"> -->
<style>
    /* .navbar-brand {
        max-width: 50%;
    } */
    .navbar {
        border-bottom: 5px solid #004095;
    }

    /* Theme-aware navbar border */
    .normal-mode .navbar {
        border-bottom-color: <?php echo isset($color_dark_norm) ? $color_dark_norm : '#1e3a5f'; ?> !important;
    }

    .author-mode .navbar {
        border-bottom-color: <?php echo isset($color_dark_dev) ? $color_dark_dev : '#884f00'; ?> !important;
    }

    .nav-item {
        font-size: 1.2em;
        font-family: 'Gill Sans', 'Gill Sans MT', Calibri, 'Trebuchet MS', sans-serif;
        color: #444;
    }

    .nav_bg {
        background: #f8f8f8;
        transition: background-color .3s;
    }

    .nav_bg:hover {
        background-color: #ffffff;

    }

    .nav-item {
        transition: background-color .5s;
        border-radius: 6px;
    }

    .nav-item:hover {
        background-color: #C1D5EC;
    }

    .dropdown-item {
        font-size: 1.2em;
        font-family: 'Gill Sans', 'Gill Sans MT', Calibri, 'Trebuchet MS', sans-serif;
        color: #444;
    }

    /* Fix dropdown toggle focus styles */
    .dropdown-toggle:focus {
        outline: none !important;
        box-shadow: none !important;
        border: none !important;
    }

    .nav-link.dropdown-toggle:focus {
        background-color: transparent !important;
        outline: none !important;
        box-shadow: none !important;
    }
</style>
<header style="padding-bottom: 0px">
    <nav class="navbar navbar-expand-lg navbar-light bg-light"><a class="navbar-brand" href="/index.php"><img src="/images/Kit case 250 transparent.png" height="44px" alt="logo"></a>
        <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#navbarSupportedContent1" aria-controls="navbarSupportedContent1" aria-expanded="false" aria-label="Toggle navigation"> <span class="navbar-toggler-icon"></span> </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent1">
            <ul class="navbar-nav mr-auto">
                <li class="nav-item"> <a class="nav-link" href="/index.php">Home</a> </li>
                <!-- <li class="nav-item"> <a class="nav-link" href="/pages/pdfexamples.php">Example Documents</a> </li> -->
                <li class="nav-item"> <a class="nav-link" href="/pages/profiler_form.php">Create Documents</a> </li>
                <li class="nav-item"> <a id="contact-nav-link" class="nav-link" href="/pages/contact.php?return_url=<?php echo htmlspecialchars(rawurlencode($_SERVER['REQUEST_URI'] ?? '/index.php'), ENT_QUOTES, 'UTF-8'); ?>">Contact</a> </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="documentation-nav" data-toggle="dropdown" role="button" aria-haspopup="true" aria-expanded="false">Documentation</a>
                    <div class="dropdown-menu" aria-labelledby="documentation-nav">
                        <?php foreach (documentationGuides() as $guideKey => $guide): ?>
                            <?php if (!empty($documentationPermissions[$guide['access']])): ?>
                                <a class="dropdown-item" href="/pages/documentation_download.php?guide=<?php echo rawurlencode($guideKey); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($guide['label'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($documentationPermissionsError): ?>
                            <span class="dropdown-item text-muted">Other guides temporarily unavailable</span>
                        <?php endif; ?>
                    </div>
                </li>
                <script>
                    (function () {
                        const link = document.getElementById('contact-nav-link');
                        function updateContext() {
                            if (!window.hoaRequestUrl) return;
                            const url = new URL(link.href);
                            url.searchParams.delete('hoa_assn');
                            link.href = window.hoaRequestUrl(url.href);
                        }
                        for (const event of ['pointerdown', 'click', 'auxclick', 'contextmenu']) {
                            link.addEventListener(event, updateContext);
                        }
                    }());
                </script>
            </ul>

            <?php
            if (!isset($_SESSION['login']) || !!!$_SESSION['login']) {   // If session not true, list only login
                //if (!isset($_SESSION['login'])) {   // If session not true, list only login
                $_SESSION['login'] = false;
                echo ("<ul class='nav navbar-nav navbar-right'>");
                echo ("<img src=" . $url_path_kit_images . "logged-out-50.svg " . " width=26px style='padding-bottom: 4px;'> ");

                // Only set return_url if we're on an actual app page, not root domain
                $current_uri = $_SERVER['REQUEST_URI'];

                // Use absolute URL for login to avoid relative path issues in deep directory structures
                $host = $_SERVER['SERVER_NAME'];
                $protocol = resolveAppProtocol($host);
                $port = ($_SERVER['SERVER_PORT'] != '80' && $_SERVER['SERVER_PORT'] != '443') ? ':' . $_SERVER['SERVER_PORT'] : '';
                $login_url = $protocol . '://' . $host . $port . '/pages/login.php';

                if ($current_uri !== '/' && strpos($current_uri, '/pages/') !== false) {
                    $current_url = urlencode($current_uri);
                    $login_url .= "?return_url={$current_url}";
                }

                echo "<li><a class='nav-link nav-item' href='{$login_url}'>Login/New account</a></li></ul>";
            } else {
                // Refresh role from DB when possible so menu reflects current role changes
                // without requiring a logout/login cycle.
                if (isset($_SESSION['uid']) && (int)$_SESSION['uid'] > 0) {
                    if (!isset($conn) || !($conn instanceof mysqli)) {
                        @include_once(__DIR__ . '/../hoa_kit_db.php');
                    }
                    @require_once(__DIR__ . '/../vendor/autoload.php');
                    if (isset($conn) && ($conn instanceof mysqli) && class_exists(\HOAKit\Db::class)) {
                        $roleRow = \HOAKit\Db::fetchOne('SELECT user_type FROM users WHERE uid = ? LIMIT 1', [(int)$_SESSION['uid']]);
                        if ($roleRow !== null) {
                            $_SESSION['user_type'] = (int)($roleRow['user_type'] ?? USER_TYPE_USER);
                            $_SESSION['is_admin'] = ($_SESSION['user_type'] === USER_TYPE_ADMIN) ? 1 : 0;
                        }
                    }
                }

                echo ("<ul class='nav navbar-nav navbar-right'>");

                echo ("<li class='dropdown nav-item'>                
                <a class='nav-link dropdown-toggle' href='#' id='navbardrop' data-toggle='dropdown' role='button' aria-haspopup='true' aria-expanded='false'>");
                // Debug: Check what we have in session and provide fallback
                $display_name = $_SESSION['user_name_first'] ?? 'User';
                if (empty(trim($display_name))) {
                    $display_name = 'User';
                }
                echo ("<img src=" . $url_path_kit_images . "logged-in-50.svg " . " width=26px style='padding-bottom: 4px;'> " . $display_name . "</a>");
                echo ("<div class='dropdown-menu dropdown-menu-right'>");
                $roleCode = isset($_SESSION['user_type']) ? (int)$_SESSION['user_type'] : USER_TYPE_USER;
                switch ($roleCode) {
                    case USER_TYPE_USER:
                        echo ("<a class='dropdown-item' href='/pages/edit_account_form.php'>Edit Account Info</a>");
                        echo ("<a class='dropdown-item' href='/pages/pw_reset_request.php'>Change Password</a>");
                        if (!empty($_SESSION['enable_legal_maint']) || !empty($_SESSION['enable_system_legal_maint'])) {
                            echo "<div class='dropdown-divider'></div>";
                            echo "<a class='dropdown-item' href='/pages/admin_legal_packages.php'><i class='fas fa-balance-scale'></i> Legal Packages</a>";
                        }
                        echo "<div class='dropdown-divider'></div>";
                        echo "<a class='dropdown-item' href='/pages/logout.php'>Logout</a>";
                        break;
                    case USER_TYPE_ADMIN:
                        echo "<a class='dropdown-item' href='/pages/edit_account_form.php'>Edit Account Info</a>";
                        echo "<a class='dropdown-item' href='/pages/pw_reset_request.php'>Change Password</a>";
                        echo "<div class='dropdown-divider'></div>";
                        echo "<a class='dropdown-item' href='/pages/admin.php'><i class='fas fa-tachometer-alt'></i> Site Administration</a>";
                        echo "<a class='dropdown-item' href='/pages/admin_legal_packages.php'><i class='fas fa-balance-scale'></i> Legal Packages</a>";
                        echo "<a class='dropdown-item' href='/pages/admin_forms.php'><i class='fas fa-edit'></i> Forms Editor</a>";
                        echo "<div class='dropdown-divider'></div>";
                        echo "<a class='dropdown-item' href='/pages/logout.php'>Logout</a>";
                        break;
                    default:
                        // Fallback menu for any unexpected user_type values
                        echo "<a class='dropdown-item' href='/pages/edit_account_form.php'>Edit Account Info</a>";
                        echo "<a class='dropdown-item' href='/pages/pw_reset_request.php'>Change Password</a>";
                        echo "<div class='dropdown-divider'></div>";
                        echo "<a class='dropdown-item' href='/pages/logout.php'>Logout</a>";
                        break;
                }
                echo "</div></li></ul>";
            }
            ?>
        </div>
    </nav>
</header>
<?php if (!empty($_SESSION['dev_simulated_emails'])): ?>
    <div class="container-fluid" style="padding-top: 10px;">
        <?php foreach ($_SESSION['dev_simulated_emails'] as $simulatedEmail): ?>
            <div class="alert alert-info alert-dismissible" style="font-family: monospace; font-size: 0.85em; white-space: pre-wrap;">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                <strong>&#128231; Dev mode - email simulated, not actually sent:</strong><br>
                <strong>To:</strong> <?php echo htmlspecialchars($simulatedEmail['to']); ?><br>
                <strong>Subject:</strong> <?php echo htmlspecialchars(mb_decode_mimeheader($simulatedEmail['subject']), ENT_QUOTES, 'UTF-8'); ?><br>
                <strong>Body:</strong><br><?php echo htmlspecialchars($simulatedEmail['body']); ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php unset($_SESSION['dev_simulated_emails']); // Show once, then clear 
    ?>
<?php endif; ?>