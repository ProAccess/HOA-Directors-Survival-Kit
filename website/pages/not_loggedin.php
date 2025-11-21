<?php
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
?>
<!DOCTYPE html>
<!-- This comment line needed for bootstrap to work on mobile devices -->
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>
		Not Logged In
	</title>
	<link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
	<link rel="shortcut icon" href="/images/favicon_kit.ico" type="image/x-icon" />
	<!-- Bootstrap -->
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">

	<!-- Prevent Enter key from submitting form -->
	<script type="text/javascript">
		function stopRKey(evt) {
			var evt = (evt) ? evt : ((event) ? event : null);
			var node = (evt.target) ? evt.target : ((evt.srcElement) ? evt.srcElement : null);
			if ((evt.keyCode == 13) && (node.type == "text")) {
				return false;
			}
		}
		document.onkeypress = stopRKey;
	</script>
</head>

<body>
	<?php include_once("../pages/nav_header.php"); // Inlude navigation header 
	?>
	<div class="container-fluid">
		<span class="text_column">
			<section class="section_well_translucent" style="max-width: 600px; margin-left: auto; margin-right: auto">
				<h2>Sorry, you are not logged-in</h2>
				<p>You must be logged in to see this page. You can <a href="/pages/login.php">click here</a> to log in.</p>
			</section>
		</span>
		<!-- text_column -->
	</div>

	<!-- Allow user to scroll past content to view background -->
	<div class="trailer_shows_background">&nbsp;</div>
	<script src="../js/jquery-1.11.3.min.js"></script>
	<script src="../js/bootstrap.js"></script>
</body>

</html>