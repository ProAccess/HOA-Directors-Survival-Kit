<?php
require_once("../formtools/global/api/api.php");
$fields = ft_api_init_form_page();
ft_api_clear_form_sessions();
?>
<HTML>
<HEAD>
<TITLE> Thank you for completing your profile </TITLE>
<META NAME="robots" content="index, follow">
<META NAME="description" CONTENT="Computer Software and materials for producing customized Homeowners Association handbooks and management tools -- a 'Must-Have' for associations.">
<META NAME="keywords" CONTENT="homeowners association software, ProAccess">
<META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=iso-8859-1">
<link rel="stylesheet" href="../style_sheet_norm.css">
<link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
<link rel="shortcut icon" href="/images/favicon_kit.ico" type="image/x-icon" />

<!-- ImageReady Preload Script (Web layout 2.psd) --> 
<SCRIPT LANGUAGE="JavaScript">

userAgent = window.navigator.userAgent;
browserVers = parseInt(userAgent.charAt(userAgent.indexOf("/")+1),10);
function findElement(n,ly) {
	if (browserVers < 4)		return document[n];
	var curDoc = ly ? ly.document : document;
	var elem = curDoc[n];
	if (!elem) {
		for (var i=0;i<curDoc.layers.length;i++) {
			elem = findElement(n,curDoc.layers[i]);
			if (elem) return elem;
		}
	}
	return elem;
}

function newImage(arg) {
	if (document.images) {
		rslt = new Image();
		rslt.src = arg;
		return rslt;
	}
}

function changeImages() {
	if (document.images) {
		var img;
		for (var i=0; i<changeImages.arguments.length; i+=2) {
			img = null;
			if (document.layers) {
				img = findElement(changeImages.arguments[i],0);
			}
			else {
				img = document.images[changeImages.arguments[i]];
			}
			if (img) {
				img.src = changeImages.arguments[i+1];
			}
		}
	}
}

var preloadFlag = false;
function preloadImages() {
	if (document.images) {
		Button_Home_over = newImage("images/Button_Home-over.gif");
		Button_What_over = newImage("images/Button_What-over.gif");
		Button_How_over = newImage("images/Button_How-over.gif");
		Button_Download_over = newImage("images/Button_Download-over.gif");
		Button_FAQ_over = newImage("images/Button_FAQ-over.gif");
		preloadFlag = true;
	}
}

// -->

function MM_findObj(n, d) { //v3.0
  var p,i,x;  if(!d) d=document; if((p=n.indexOf("?"))>0&&parent.frames.length) {
    d=parent.frames[n.substring(p+1)].document; n=n.substring(0,p);}
  if(!(x=d[n])&&d.all) x=d.all[n]; for (i=0;!x&&i<d.forms.length;i++) x=d.forms[i][n];
  for(i=0;!x&&d.layers&&i<d.layers.length;i++) x=MM_findObj(n,d.layers[i].document); return x;
}

function MM_showHideLayers() { //v3.0
  var i,p,v,obj,args=MM_showHideLayers.arguments;
  for (i=0; i<(args.length-2); i+=3) if ((obj=MM_findObj(args[i]))!=null) { v=args[i+2];
    if (obj.style) { obj=obj.style; v=(v=='show')?'visible':(v='hide')?'hidden':v; }
    obj.visibility=v; }
}
//-->
</SCRIPT>
<!-- End Preload Script --> <!-- ImageReady Styles (Web layout 2.psd) --> 
<STYLE TYPE="text/css">
<!--

#Top {
	position:absolute;
	left:0px;
	top:0px;
	width:788px;
	height:71px;
}

#Left1 {
	position:absolute;
	left:0px;
	top:71px;
	width:175px;
	height:181px;
}

#Main-animations {
	position:absolute;
	left:175px;
	top:71px;
	width:613px;
	height:181px;
}

#Left2 {
	position:absolute;
	left:0px;
	top:252px;
	width:49px;
	height:240px;
}

#Button-Home {
	position:absolute;
	left:49px;
	top:252px;
	width:126px;
	height:40px;
}

#Button-What {
	position:absolute;
	left:49px;
	top:292px;
	width:126px;
	height:40px;
}

#Button-How {
	position:absolute;
	left:49px;
	top:332px;
	width:126px;
	height:40px;
}

#Button-Download {
	position:absolute;
	left:49px;
	top:372px;
	width:126px;
	height:40px;
}

#Button-See-docs {
	position:absolute;
	left:49px;
	top:412px;
	width:126px;
	height:40px;
}

#Button-Store {
	position:absolute;
	left:49px;
	top:452px;
	width:126px;
	height:40px;
}

#Left-bottommargin {
	position:absolute;
	left:0px;
	top:492px;
	width:175px;
	height:26px;
}

#Left-bottom {
	position:absolute;
	left:0px;
	top:518px;
	width:788px;
	height:182px;
}

-->
</STYLE>
<!-- End ImageReady Styles --> 
</HEAD>
<BODY BGCOLOR="#FFFFFF" ONLOAD="preloadImages()" vlink="#000099" alink="#0000CC">
<DIV ID="Top" style="z-index: 2"> <IMG SRC="../images/Top.jpg" WIDTH=788 HEIGHT=71> 
</DIV>
<DIV ID="Left1" style="z-index: 3"><IMG SRC="../images/Left_blank.jpg" WIDTH=175 HEIGHT=181 border="0"></DIV>
<DIV ID="Main-animations" style="z-index: 4; width: 613px; height: 434px; left: 175px; overflow: visible" class="Normal">
	<p class="Heading_Link"><font color="#0000CC"><a href="/index.php">Home</a> &gt; Pofiler &gt;</font> Thank you</p>
  <p class="Heading1">Thank you for completing your profile.</p>
  <ul>
	  <p>Completing your association's profile below will enable your kit documents to be customized for your association. If you've already purchased your kit, after completing this form your customized documents will be e-mailed to you within a few days in editable MS Word format. Otherwise, PDF proofs will be e-mailed to you within a few days for your review.</p>
  <div align=CENTER>
	<p><a href="pdfexamples.php"><img src="../images/Binder%20set%205.png" alt="homeowners association binders photo"
width="360" height="222" border="0" align="BOTTOM"></a></p>
  </div>
  <div align=CENTER> 
	<p class="Heading3"><b><font color="#005544">Purchasing the Directors' Survival 
	  Kit will be one of the most prudent business decisions you will ever make 
	  for the future of your homeowners association!</font></b></p><!-- #BeginLibraryItem "/Library/LinkList-Standard.lbi" --><p class="Link_list">| <a href="../index.php">Home</a> | <a href="what.htm">What is in it?</a> | <a href="how.htm">How do we get it?</a> | <a href="download.htm">Download</a> 
		| <a href="https://www.amazon.com/Homeowners-Association-Directors-Survival-Kit/dp/057804854X/ref=sr_1_1?ie=UTF8&qid=1492842729&sr=8-1&keywords=homeowners+association+directors+survival+kit">Buy</a> | <a href="/pages/profiler_form.php" target="_blank">Create
          	Profile</a> | <a href="faq.htm">FAQ</a> 
		| <a href="contact.php?return_url=<?php echo htmlspecialchars(rawurlencode($_SERVER['REQUEST_URI'] ?? '/index.php'), ENT_QUOTES, 'UTF-8'); ?>">Contact ProAccess</a> |</p>
<!-- #EndLibraryItem --></div>
</DIV>
	<div id="Left2">
		<img src="/images/Left2.gif" width="49" height="240" alt="">
	</div><!-- #BeginLibraryItem "/Library/Buttons list.lbi" -->	<div id="Button-Home">
		<a href="/index.php"
			onmouseover="changeImages('Button_Home', '/images/Button_Home-over.gif'); return true;"
			onmouseout="changeImages('Button_Home', '/images/Button_Home.gif'); return true;"
			onmousedown="changeImages('Button_Home', '/images/Button_Home-over.gif'); return true;"
			onmouseup="changeImages('Button_Home', '/images/Button_Home-over.gif'); return true;">
			<img name="Button_Home" src="/images/Button_Home.gif" width="126" height="40" border="0" alt=""></a>
	</div>
	<div id="Button-What">
		<a href="/pages/what.htm"
			onmouseover="changeImages('Button_What', '/images/Button_What-over.gif'); return true;"
			onmouseout="changeImages('Button_What', '/images/Button_What.gif'); return true;"
			onmousedown="changeImages('Button_What', '/images/Button_What-over.gif'); return true;"
			onmouseup="changeImages('Button_What', '/images/Button_What-over.gif'); return true;">
			<img name="Button_What" src="/images/Button_What.gif" width="126" height="40" border="0" alt=""></a>
	</div>
	<div id="Button-How">
		<a href="/pages/how.htm"
			onmouseover="changeImages('Button_How', '/images/Button_How-over.gif'); return true;"
			onmouseout="changeImages('Button_How', '/images/Button_How.gif'); return true;"
			onmousedown="changeImages('Button_How', '/images/Button_How-over.gif'); return true;"
			onmouseup="changeImages('Button_How', '/images/Button_How-over.gif'); return true;">
			<img name="Button_How" src="/images/Button_How.gif" width="126" height="40" border="0" alt=""></a>
	</div>
	<div id="Button-Download">
		<a href="/pages/download.htm"
			onmouseover="changeImages('Button_Download', '/images/Button_Download-over.gif'); return true;"
			onmouseout="changeImages('Button_Download', '/images/Button_Download.gif'); return true;"
			onmousedown="changeImages('Button_Download', '/images/Button_Download-over.gif'); return true;"
			onmouseup="changeImages('Button_Download', '/images/Button_Download-over.gif'); return true;">
			<img name="Button_Download" src="/images/Button_Download.gif" width="126" height="40" border="0" alt=""></a>
	</div>
	<div id="Button-See-docs">
		<a href="/pages/profiler_form.php" target="_blank"
			onmouseover="changeImages('Button_See_docs', '/images/Button_See_docs-over.gif'); return true;"
			onmouseout="changeImages('Button_See_docs', '/images/Button_See_docs.gif'); return true;"
			onmousedown="changeImages('Button_See_docs', '/images/Button_See_docs-over.gif'); return true;"
			onmouseup="changeImages('Button_See_docs', '/images/Button_See_docs-over.gif'); return true;">
			<img name="Button_See_docs" src="/images/Button_See_docs.gif" width="126" height="40" border="0" alt=""></a>
	</div>
	<div id="Button-Store">
		<a href="https://www.amazon.com/Homeowners-Association-Directors-Survival-Kit/dp/057804854X/ref=sr_1_1?ie=UTF8&qid=1492842729&sr=8-1&keywords=homeowners+association+directors+survival+kit" target="_blank"
			onmouseover="changeImages('Button_Store', '/images/Button_Store-over.gif'); return true;"
			onmouseout="changeImages('Button_Store', '/images/Button_Store.gif'); return true;"
			onmousedown="changeImages('Button_Store', '/images/Button_Store-over.gif'); return true;"
			onmouseup="changeImages('Button_Store', '/images/Button_Store-over.gif'); return true;">
			<img name="Button_Store" src="/images/Button_Store.gif" width="126" height="40" border="0" alt=""></a>
	</div>
<!-- #EndLibraryItem --><DIV ID="Left-bottommargin" style="z-index: 12"> <IMG SRC="/images/Left_bottommargin.gif" WIDTH=175 HEIGHT=25>
</DIV>
<!-- End ImageReady Slices -->
<!-- #BeginLibraryItem "/Library/Google tracking code.lbi" --><script src="http://www.google-analytics.com/urchin.js" type="text/javascript"></script>
<script type="text/javascript">_uacct = "UA-1783090-1"; urchinTracker();</script>
<!-- #EndLibraryItem -->
</BODY>
</HTML>