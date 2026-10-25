<?php
/* Contact page -  George Markle 05/14/2023 */
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../docs_factory/utilities/turnstile.php"); // Turnstile verification helpers
include_once("../docs_factory/utilities/email.php"); // send_app_email() helper
require_once("../docs_factory/utilities/contact_navigation.php");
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
$file_num_max = 4; // Max num of files to be attached
$file_size_max_mb = 8; // Size limit
$file_size_limit = $file_size_max_mb * 1000000;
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
    $filename = '';

    if (
        isset($_SERVER['CONTENT_LENGTH'])
        && (int) $_SERVER['CONTENT_LENGTH'] > $file_size_limit  // If uploading huge file, will destroy form info
    ) {
        $attach_emsg .= "File is too large. Limit is " . $file_size_max_mb . "MB.";
    } else {
        $to = trim($_POST["email_to"]);
        $subject = trim($_POST["subject"]);
        $message = trim($_POST["message"]);
        $user_email = trim($_POST["user_email"]);
        if (!filter_var($user_email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $user_email)) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Please provide a valid reply email address.';
            exit;
        }
        $user_name = trim($_POST["user_name"]);
        $file_num_max = $_POST["file_num_max"];
        $file_size_max_mb = $_POST["file_size_max_mb"];
        $file_size_max = $file_size_max_mb * 1000000;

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

        /*         $_SESSION['user_email'] = $user_email;
        $_SESSION['user_name'] = $user_name;
        $_SESSION['subject'] = $subject;
        $_SESSION['message'] = $message;
 */
        $boundary = md5("random"); // define boundary with a md5 hashed value
        $headers = "MIME-Version: 1.0\n"; // Defining the MIME version
        $headers .= "From: " . $noreply_email . "\n"; // Application sender
        $headers .= "Reply-To: " . $user_email . "\n"; // Email address to reach back
        $headers .= "Content-Type: multipart/mixed;"; // Defining Content-Type
        $headers .= "boundary = $boundary\n"; //Defining the Boundary

        //plain text
        $body = "--$boundary\n";
        $body .= "Content-Type: text/plain; charset=ISO-8859-1\n";
        $body .= "Content-Transfer-Encoding: base64\n\n";
        $body .= chunk_split(base64_encode("-- Message from Directors' Survival Kit site form --\n\n" . $message . "\n"));

        array_shift($_FILES);    // Remove first item, leaving only file entries
        foreach ($_FILES as $f) {
            //if (is_file($f["name"])) {
            $tmp_name = $f['tmp_name']; // get the temporary file name of the file on the server
            $filename = $f['name']; // get the name of the file
            $type = $f['type']; // get type of the file
            $size = $f['size']; // get size of the file for size validation
            $handle = fopen($tmp_name, "r"); // set the file handle only for reading the file
            $content = fread($handle, $size); // reading the file
            fclose($handle);                 // close upon completion
            $encoded_content = chunk_split(base64_encode($content));
            $body .= "--$boundary\n";
            $body .= "Content-Type: " . $type . '; name="' . $filename . '"' . "\n";
            $body .= 'Content-Disposition: attachment; filename="' . $filename . '"' . "\n";
            $body .= "Content-Transfer-Encoding: base64\n";
            $body .= "X-Attachment-Id: " . rand(1000, 99999) . "\n\n";
            $body .= $encoded_content; // Attaching the encoded file with email
        }
        $body .= "--$boundary--\n";
        $formError = $user_email_emsg . $user_name_emsg . $subject_emsg . $message_emsg . $attach_emsg;
        if ($formError === '') {
            $sentMailResult = send_app_email($service_email, $subject, $body, $headers);
            // PHP removes upload temporary files at request end; client filenames
            // must never be used as paths to delete application files.
        } else {
            $status_msg = '<span class="error_msg">Message could not be sent.</span>';
        }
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
            margin-top: 10px;
            padding: 5px;
            border-radius: 3px;
        }

        input {
            margin-left: 4px;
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
            margin: 10px auto;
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

        #fileElem {
            display: none;
        }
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
                    resultMsg = '<span class="error_msg">' + serverMessage + '</span>';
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
            /*             for (let i = 0; i < uploadFileList.files.length; i++) { // Add files to send
                            if (uploadFileList.files[i].name.length > 0) {
                                formData.append('ul_file-' + i, uploadFileList.files[i]);
                            }
                        }
             */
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
            if (formError == "") { // If no errors and signed agreement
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
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" id="msg_form" enctype="multipart/form-data">
                    <div class="container" style="padding-bottom: 10px;">
                        <input type="hidden" name="email_to" value=<?php echo $service_email; ?> />
                        <input type="hidden" name="file_num_max" value=<?php echo $file_num_max; ?> />
                        <input type="hidden" name="file_size_max_mb" value=<?php echo $file_size_max_mb; ?> />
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