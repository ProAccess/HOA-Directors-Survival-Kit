<?php
/* Contact page -  George Markle 05/14/2023 */
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../docs_factory/utilities/turnstile.php"); // Turnstile verification helpers
include_once("../docs_factory/utilities/email.php"); // send_app_email() helper
require_once("../docs_factory/utilities/contact_navigation.php");
require_once("../docs_factory/utilities/contact_attachments.php");
$contactReturnPath = contact_return_path($_GET['return_url'] ?? null);
if ($contactReturnPath === null && !isset($_GET['return_url'])) {
    $referrer = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    $currentHost = parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if (is_array($referrer) && is_string($currentHost)
        && isset($referrer['host']) && strcasecmp($referrer['host'], $currentHost) === 0
        && in_array($referrer['scheme'] ?? '', ['http', 'https'], true)) {
        $contactReturnPath = contact_return_path(
            ($referrer['path'] ?? '/') . (isset($referrer['query']) ? '?' . $referrer['query'] : '')
        );
    }
}
$contactReturnPath ??= '/index.php';
$file_num_max = $contact_attachment_max_files;
$file_size_limit = $contact_attachment_max_bytes;
$file_size_max_mb = $file_size_limit / 1000000;
$user_email = $user_name = $subject = $message = $upload_files = "";  // Reset vals
$user_email_emsg = $user_name_emsg = $subject_emsg = $message_emsg = $result_msg = "";  // Reset vals
$attach_emsg = $status_msg = "";  // Reset vals

if (isset($_SESSION['user_name'])) {
    $user_name = $_SESSION['user_name'];
}
if (isset($_SESSION['user_email'])) {
    $user_email = $_SESSION['user_email'];    // Remember email for this session
}
/* if (isset($_SESSION['user_name'])) {
    $user_name = $_SESSION['user_name'];    // Remember name for this session
}
 */
if (isset($_SESSION['subject'])) {
    $subject = $_SESSION['subject'];    // Remember name for this session
}
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];    // Remember message for this session
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $sentMailResult = 0;
    if ($_POST === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'The request exceeds the server upload limit. Reduce the attachment size and try again.';
        exit;
    } else {
        if (isset($_GET['hoa_context'])
            && (($_GET['hoa_context'] ?? '') !== '1'
                || ($_GET['hoa_account'] ?? '') !== (string)($_SESSION['uid'] ?? 'guest'))) {
            http_response_code(409);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Your login has changed. Return to the application and open Contact again.';
            exit;
        }
        foreach (['subject', 'message', 'user_email', 'user_name', 'cf-turnstile-response'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                http_response_code(400);
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Invalid form input. Please check your entries and try again.';
                exit;
            }
        }
        $subject = trim($_POST["subject"] ?? '');
        $message = trim($_POST["message"] ?? '');
        $user_email = trim($_POST["user_email"] ?? '');
        if (!filter_var($user_email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $user_email)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Please provide a valid reply email address.';
            exit;
        }
        $user_name = trim($_POST["user_name"] ?? '');
        if (mb_strlen($subject) < 3 || mb_strlen($user_name) < 3 || mb_strlen($message) < 3
            || preg_match('/[\r\n\x00-\x1f\x7f]/', $subject)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Please provide your name, subject, and message.';
            exit;
        }

        if (is_turnstile_enabled()) {
            $captcha_error = '';

            if (!empty($_POST['website_url'] ?? '')) {
                $captcha_error = 'Please retry sending your message.';
            } else {
                $captchaResult = verify_turnstile_token(
                    trim((string)($_POST['cf-turnstile-response'] ?? '')),
                    trim((string)($_SERVER['REMOTE_ADDR'] ?? '')),
                    'contact'
                );
                if (empty($captchaResult['success'])) {
                    $captcha_error = 'Please complete the CAPTCHA challenge.';
                }
            }

            if ($captcha_error !== '') {
                http_response_code(400);
                header('Content-Type: text/plain; charset=UTF-8');
                echo $captcha_error;
                exit;
            }
        }

        try {
            if (isset($_FILES['attachments']) && !is_array($_FILES['attachments'])) {
                throw new InvalidArgumentException('Invalid attachment upload.');
            }
            $attachments = contact_attachments($_FILES['attachments'] ?? [], $file_num_max, $file_size_limit);
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo $error->getMessage();
            exit;
        } catch (RuntimeException $error) {
            error_log('Contact attachment processing failed: ' . $error->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'An attachment could not be read. Please try again.';
            exit;
        }
        $uid = !empty($_SESSION['login']) ? (string)($_SESSION['uid'] ?? '') : '';
        $association = hoaIsAuthorMode() && !isset($_GET['hoa_assn'])
            ? '' : (string)(hoaAssociationID() ?? '');
        $uid = preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $uid) ? $uid : 'unknown';
        $association = preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $association) ? $association : 'unknown';
        $subject = mb_encode_mimeheader($subject . ' — ' . $uid . ' — ' . $association, 'UTF-8', 'B', "\r\n");
        $boundary = 'hoa-contact-' . bin2hex(random_bytes(16));
        $headers = "MIME-Version: 1.0\r\nFrom: $noreply_email\r\nReply-To: $user_email\r\n"
            . "Content-Type: multipart/mixed; boundary=\"$boundary\"";
        $text = "-- Message from Directors' Survival Kit site form --\n\nFrom: $user_name\n\n$message\n";
        $body = contact_email_body($text, $attachments, $boundary);
        $sentMailResult = send_app_email($service_email, $subject, $body, $headers, $attachments === [], $text);
    }

    if ($sentMailResult == 1) {
        http_response_code(200);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Message sent.';
    } else {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Message could not be sent.';
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
    <title>Contact</title>
    <?php if (is_turnstile_enabled()): ?>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
    <!-- Bootstrap -->
    <link href="../css/bootstrap-4.4.1.css" rel="stylesheet">
    <link href="../css/style_sheet.css" rel="stylesheet" type="text/css">
    <style>
        textarea {
            width: 100%;
            height: 100px;
            margin-top: 3px;
            padding: 5px;
            border-radius: 3px;
        }

        input {
            margin-left: 0;
            margin-right: 8px;
            margin-top: 3px;
            margin-bottom: 3px;
            border-radius: 3px;
            max-width: 98%;
        }

        .col-left {
            max-width: 250px;
            text-align: right;
        }

        .col-right {
            align-items: left;
        }

        .success_msg {
            color: #55C400;
        }

        .error_msg {
            color: red;
        }

        /* Below related to drag-and-drop files for e-mail */
        #drop-area {
            border: 2px dashed #ccc;
            border-radius: 20px;
            width: 100%;
            font-family: sans-serif;
            margin: 3px auto 10px;
            padding: 20px;
        }

        #drop-area.highlight {
            border-color: #aaaaaa;
            background-color: #efe;
        }

        #drop-area.unhighlight {
            border-color: #888888;
            background-color: #fff;
        }

        .unhighlight {
            border-color: purple;
            background-color: #55C400;
        }

        .button:hover {
            background: #ddd;
        }

        #contact_file_list { padding-left: 1.5em; }
        #contact_file_list li { margin: 0.4em 0; overflow-wrap: anywhere; }
        #contact_file_total { display: inline; }
    </style>

    <script type="text/javascript">
        var status_msg = "";
        var user_name, user_email, subject, message;
        var user_nameErr, user_emailErr, subjectErr, messageErr, attachErr;
        var fileBytes = ""; // Accum of all attachment sizes
        var processing = false;
        document.onkeypress = stopRKey;


        function stopRKey(evt) { // Don't allow Return or Enter key to submit form
            var evt = (evt) ? evt : ((event) ? event : null);
            var node = (evt.target) ? evt.target : ((evt.srcElement) ? evt.srcElement : null);
            if ((evt.keyCode == 13) && (node.type == "text")) {
                return false;
            }
        }

        async function fetchSendResponse(url, data) { // Send e-mail with any attachments
            var resultMsg;
            let sent = false;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: data
                });
                const serverMessage = (await response.text()).trim();

                if (response.status == 200) {
                    sent = true;
                    resultMsg = '<span class="success_msg"><img src="../images/symbol_checkmark.svg" height="1.5em"> Successfully sent</span>';
                    document.forms["msg_form"].elements["user_name"].value = '';
                    document.forms["msg_form"].elements["user_email"].value = '';
                    document.forms["msg_form"].elements["subject"].value = '';
                    document.forms["msg_form"].elements["message"].value = '';
                    document.getElementById("contact_return").hidden = false;
                    document.getElementById("contact_success_alert").hidden = false;
                    setTimeout(() => {
                        window.location.assign(document.querySelector('#contact_return a').href);
                    }, 3000);
                } else if (response.status > 200 && response.status < 300) {
                    resultMsg = '<img src="../images/loading.gif" height="1.5em">Sending...';
                } else if (response.status == 401 || response.status == 403) {
                    resultMsg = '<span class="error_msg">An attachment file is not authorized to be sent.</span>';
                } else if (response.status == 413) {
                    resultMsg = '<span class="error_msg">Attachment file(s) too large to be sent.</span>';
                } else if (serverMessage.length > 0) {
                    const escape = document.createElement('span');
                    escape.textContent = serverMessage;
                    resultMsg = '<span class="error_msg">' + escape.innerHTML + '</span>';
                } else {
                    resultMsg = '<span class="error_msg">Unable to send for reasons I cannot fathom,</span>';
                }
            } catch (error) {
                console.error('Contact message request failed:', error);
                resultMsg = '<span class="error_msg">Unable to confirm sending. Please check your connection before trying again.</span>';
            }
            document.getElementById("result_msg_top").innerHTML = resultMsg; // Display status
            document.getElementById("result_msg_bottom").innerHTML = resultMsg;
            document.getElementById("send").disabled = sent;
        }

        function sendMessage() {
            if (document.getElementById("send").disabled) {
                return;
            }
            const formData = new FormData(document.getElementById("msg_form"));
            if (validate_all_fields()) { // Send remaining form vars
                document.getElementById("send").disabled = true;
                document.getElementById("result_msg_bottom").innerHTML = '<img src="../images/loading.gif" width="24px">';
                document.getElementById("result_msg_top").innerHTML = '';
                fetchSendResponse(document.getElementById("msg_form").action, formData);
            }
        }

        function validate_all_fields() {
            var formError;
            validate_user_name();
            validate_user_email();
            validate_subject();
            validate_message();
            console.log("Calculating formError");
            formError = user_nameErr + user_emailErr + subjectErr + messageErr;
            console.log("formError: " + formError);
            if (formError == "" && document.getElementById("contact_file_error").textContent == "") {
                return true;
            } else {
                return false;
            } // End of verify
        }

        function validate_user_name() {
            user_name = clean_input(document.forms["msg_form"]["user_name"].value);
            if (user_name.length < 3) {
                user_nameErr = "Please include your name";
            } else {
                user_nameErr = "";
            }
            document.getElementById("user_nameErrSp").innerHTML = user_nameErr;
        }

        function validate_user_email() {
            user_email = clean_input(document.forms["msg_form"]["user_email"].value);
            if (!(user_email.length > 5 && check_email(user_email))) {
                user_emailErr = "Please include a valid e-mail address";
            } else {
                user_emailErr = "";
            }
            document.getElementById("user_emailErrSp").innerHTML = user_emailErr;
        }

        function validate_subject() {
            subject = clean_input(document.forms["msg_form"]["subject"].value);
            if (subject.length < 3) {
                subjectErr = "Please include subject of your message";
            } else {
                subjectErr = "";
            }
            document.getElementById("subjectErrSp").innerHTML = subjectErr;
        }

        function validate_message() {
            message = clean_input(document.forms["msg_form"]["message"].value);
            console.log("Message: " + message);
            if (message.length < 3) {
                messageErr = "Please include a message";
            } else {
                messageErr = "";
            }
            document.getElementById("messageErrSp").innerHTML = messageErr;
        }

        function clean_input(data) { // Safeguard
            if (data === undefined) {
                data = "";
            }
            data = data.trim();
            return data;
        }

        function check_email(e) { // Validate in correct e-mail address format
            var atpos = e.indexOf("@", 0);
            var dotpos = e.lastIndexOf(".");
            if (atpos < 1 || dotpos < atpos + 2 || dotpos + 2 >= e.length) {
                return false;
            } else {
                return true;
            }
        }
    </script>
</head>

<body>
    <div id="contact_success_alert" class="alert alert-success" role="alert" hidden
        style="position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:2000; width:max-content; max-width:90%; text-align:center;">
        Success! Your message has been sent.
    </div>
    <?php include_once("../pages/nav_header.php"); // Inlude navigation header 
    ?>
    <section>
        <div class=" container" style="padding-top: 50px">
            <div class="row">
                <div class="col-12">
                    <h2>Contact</h2>
                    <div style="float:right; padding: 20px 20px 20px 15px;"><img src="../images/noun_contact_2758376.svg" width="100"></div>
                    <p class=" dropcap-2">We value your feedback! Please share your ideas, comments and suggestions.</p>
                </div>

            </div>
            <div id="feedback" style="padding: 20px; border: .5px solid black; border-radius: 15px; background-color:#f8f8f8">
                <!-- Heading Of The Form -->
                <div class="head">
                    <div style="float:right">
                        <h3>&nbsp;&nbsp;<span id="result_msg_top"></span></h3>
                    </div>
                </div>

                <!-- Feedback Form -->
                <form action="<?php echo htmlspecialchars($_SERVER["REQUEST_URI"] ?? $_SERVER["PHP_SELF"], ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="msg_form" enctype="multipart/form-data" data-max-files="<?php echo (int)$file_num_max; ?>" data-max-bytes="<?php echo (int)$file_size_limit; ?>">
                    <div class="container" style="padding-bottom: 10px;">
                        <input type="text" name="website_url" value="" autocomplete="off" tabindex="-1" style="display:none;" />

                        <div class="row" style="padding-bottom:1em">
                            <div class="col col-left">
                                <label for="user_name">*Your name</label>
                            </div>
                            <div class="col col-right">
                                <input name="user_name" placeholder="Your Name" type="text" style="width: 300px; max-width:100%" value="<?php echo $user_name; ?>"><span class="error_msg" id=user_nameErrSp><?php echo $user_name_emsg; ?></span>
                            </div>
                        </div>
                        <div class="row" style="padding-bottom:1em">
                            <div class="col col-left">
                                <label for="user_email">*Your E-mail address</label>
                            </div>
                            <div class="col col-right">
                                <input name="user_email" placeholder="Your Email" type="text" style="width: 300px;max-width:100%" value="<?php echo $user_email; ?>"><span class="error_msg" id=user_emailErrSp><?php echo $user_email_emsg; ?></span>
                            </div>
                        </div>
                        <div class="row" style="padding-bottom:1em">
                            <div class="col col-left">
                                <label for="subject">*Subject</label>
                            </div>
                            <div class="col col-right">
                                <input name="subject" placeholder="Subject" type="text" style="width: 300px; max-width:100%" value="<?php echo $subject; ?>"><span class="error_msg" id=subjectErrSp><?php echo $subject_emsg; ?></span>
                            </div>
                        </div>
                        <div class="row" style="padding-bottom:1em">
                            <div class="col col-left">
                                <label for="message">*Your comments/ suggestions</label>
                            </div>
                            <div class="col">
                                <textarea name="message" placeholder="Enter your message here..."><?php echo $message; ?></textarea><br><span class="error_msg" id=messageErrSp><?php echo $message_emsg; ?></span>
                            </div>
                        </div>
                        <div class="row" style="padding-bottom:1em">
                            <div class="col col-left"><label for="contact_files">Attachments (optional)</label></div>
                            <div class="col">
                                <div id="drop-area">
                                    <p>Drop files here or choose files. Up to <?php echo (int)$file_num_max; ?> files, <?php echo htmlspecialchars((string)$file_size_max_mb, ENT_QUOTES, 'UTF-8'); ?> MB total.</p>
                                    <input type="file" id="contact_files" name="attachments[]" multiple aria-describedby="contact_file_total contact_file_error">
                                    <ul id="contact_file_list"></ul>
                                    <div>Selected: <output id="contact_file_total" aria-live="polite"></output></div>
                                    <div id="contact_file_error" class="error_msg" role="alert"></div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col col-left">
                            </div>
                            <!--                             <div class="col col-right dialog-buttons d-flex justify-content-end" style="text-align: right;">
                                <div style="text-align:right"><input id="send" name="btn_send" type="button" value="Send" class="btn_norm btn_profile button-default" onClick="sendMessage()">
                                    <span id="result_msg_bottom"></span>&nbsp;<?php echo $status_msg; ?>
                                </div>
                            </div>
 -->
                            <div class="col col-right dialog-buttons d-flex justify-content-end" style="text-align: right;">
                                <button id="send" name="btn_send" type="button" title="Send" class="dialog-button button-default" style="width:100px;" onClick="sendMessage()">Send</button><span id="result_msg_bottom"></span>&nbsp;<?php echo $status_msg; ?>
                            </div>
                        </div>
                        <?php if (is_turnstile_enabled()): ?>
                            <div class="row" style="margin-top:10px;">
                                <div class="col col-left"></div>
                                <div class="col col-right">
                                    <div class="cf-turnstile" data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY, ENT_QUOTES); ?>" data-action="contact"></div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
                <script src="/js/contact-attachments.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/contact-attachments.js'); ?>"></script>
                <p id="contact_return" hidden style="text-align: right; margin-top: 1rem;">
                    <a class="btn btn-secondary" href="<?php echo htmlspecialchars($contactReturnPath, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $contactReturnPath === '/index.php' ? 'Return to Home' : 'Return to previous page'; ?></a>
                </p>
            </div>
        </div>
    </section>
    <!-- jQuery (necessary for Bootstrap's JavaScript plugins) -->
    <script src="../js/popper.min.js"></script> <!-- Must be loaded before bootstrap.min.js -->
    <script src="../js/jquery-3.5.1.min.js"></script> <!-- Still required -->
    <script src="../js/bootstrap-4.4.1.js"></script> <!-- Bootstrap-Vue requires bootstrap -->

</body>

</html>