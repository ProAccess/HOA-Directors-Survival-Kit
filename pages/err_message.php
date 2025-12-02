<?php
session_start();
include_once("../docs_factory/config.php"); // Inlude globals;
?>
<!-- Display error message and allow to contiue to home page-->
<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>
		Note
	</title>
	<!-- Bootstrap -->
	<link href="/css/bootstrap.min.css" rel="stylesheet" type="text/css">
	<link href="/css/style_sheet.css" rel="stylesheet" type="text/css">
</head>

<body class="img-responsive">
	<?php include_once("../pages/nav_header.php"); // Inlude navigation header 
	?>
	<div class="container-fluid">
		<p>;&nbsp;</p>
		<span class="text_column">
			<section class="section_well_translucent table-responsive" style="width: 50%; margin: auto; text-align: center"><br>
				<p>
					<? echo ($_SESSION['emsg']) ?>
				</p>
				<p style="text-align: center;"><a href="../<? echo $_SESSION['homepage'] ?>" class="btn-success btn-sm">&nbsp;OK&nbsp;</a>
				</p>
	</div>
	<script src="../js/jquery-3.5.1.min.js"></script>
	<script src="../js/bootstrap-4.4.1.js"></script>
</body>

</html>