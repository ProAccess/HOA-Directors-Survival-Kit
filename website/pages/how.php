<HTML>
<HEAD>
<TITLE>Directors' Survival Kit - How do we get it?</TITLE>
<META NAME="robots" content="index, follow">
<META NAME="description" CONTENT="Computer Software and materials for producing customized Homeowners Association handbooks and management tools -- a 'Must-Have' for associations.">
<META NAME="keywords" CONTENT="homeowners association software, ProAccess">
<META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=iso-8859-1">
<link rel="stylesheet" href="../style_sheet_norm">
<link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
<link rel="shortcut icon" href="/images/favicon_kit.ico" type="image/x-icon" />

<script language="JavaScript">

//alert("Here now.");
var typeSelection=""
var positionSelection=""

// initialize the value of "browser"
var browser = "";
var bName = navigator.appName;
var bVersion = parseInt(navigator.appVersion);

// check for Netscape
if (bName == "Netscape") {
	browser = "ns" + bVersion;
} else {
	// check for MSIE
	if (bName == "Microsoft Internet Explorer") {
		if (bVersion >= 4) {
			browser = "ie" + bVersion;
		} else {
			browser = "ie3";
		}
 	}
}

</script>
<script src="/pages/cookies.js" type="text/javascript"> </script>
<script language="JavaScript">

function initFields(aForm) {		// Init forms fields from retrieved values
	//alert("Initializing fields.");
	//alert('Cookie: '+docCookie)
	numFields=aForm.length;
	if (docCookie != null && docCookie != '') { // get cookie, if exists
		initField(aForm,"organization"); 
		initField(aForm,"typeOrg"); initField(aForm,"units");
		initField(aForm,"realname"); initField(aForm,"positionID"); initField(aForm,"email");
		if (""+parms["typeNum"] >= "") {
			aForm.type.options.selectedIndex=parseInt(parms["typeNum"]);
			aForm.typeNum.value=""+parms["typeNum"];
		}
		if (""+parms["positionNum"] >= "") {
			aForm.position.options.selectedIndex=parseInt(parms["positionNum"]);
			aForm.positionNum.value=""+parms["positionNum"];
		}
	}
}

function checkit(aForm) {
	if (aForm.chk_certified.checked==false) {
  		alert("\rYou must check the box certifying you already have tried the software and that you have purchasing authority.");
 		} else {
	if (aForm.organization.value.length < 3) {
  		alert("\rPlease enter the name of your organization.");
		} else {
	if (aForm.type.options.selectedIndex == 0) {
 		alert("\rPlease specify the type of your organization.");
		} else {
	if (aForm.units.value + 0 < 20) {
  		alert("\rSorry, but the number of home units in your association must be at least 20.");
		} else {
	if (aForm.realname.value.length < 4) {
  		alert("\rPlease enter your first and last name.");
		} else {
	if (aForm.position.options.selectedIndex == 0) {
  		alert("\rPlease specify your position, e.g., President, Manager, etc.");
		} else {
	if (aForm.ship_name.value.length < 2) {
  		alert("\rPlease enter a name to ship to.");
		} else {
	if (aForm.ship_addr1.value.length < 5) {
  		alert("\rPlease enter an address to ship to.");
		} else {
	if (aForm.ship_city.value.length < 2) {
  		alert("\rPlease enter a city to ship to.");
		} else {
	if (aForm.ship_state.value.length < 2) {
  		alert("\rPlease enter a state to ship to.");
		} else {
	if (aForm.ship_zip.value.length < 5) {
  		alert("\rPlease enter a valid zip code to ship to.");
 		} else {
	if (aForm.bill_name.value.length < 2) {
  		alert("\rPlease enter a name to bill to.");
		} else {
	if (aForm.bill_addr1.value.length < 5) {
  		alert("\rPlease enter an address to bill to.");
		} else {
	if (aForm.bill_city.value.length < 2) {
  		alert("\rPlease enter a city to bill to.");
		} else {
	if (aForm.bill_state.value.length < 2) {
  		alert("\rPlease enter a state to bill to.");
 		} else {
	if (aForm.bill_zip.value.length < 5) {
  		alert("\rPlease enter a valid zip code to bill to.");
		} else {
	rememberValues(aForm); // Record values into cookie
	aForm.submit();	// Submit form
     	}
}}}}}}}}}}}}}}}}

function dupShipAddr(aForm){
	if (aForm.checkboxSameAddr.checked==true) {
	aForm.bill_name.value=aForm.ship_name.value;
	aForm.bill_addr1.value=aForm.ship_addr1.value;
	aForm.bill_addr2.value=aForm.ship_addr2.value;
	aForm.bill_city.value=aForm.ship_city.value;
	aForm.bill_state.value=aForm.ship_state.value;
	aForm.bill_zip.value=aForm.ship_zip.value;
	}
}
</script>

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
<BODY BGCOLOR=#FFFFFF ONLOAD="preloadImages();initFields(document.formOrder);" vlink="#000099" alink="#0000CC">
<BASEFONT size="2" color="#000000"> 
<DIV ID="Top" style="z-index: 2"> <IMG SRC="../images/Top.jpg" WIDTH=788 HEIGHT=71> 
</DIV>
<DIV ID="Left1" style="z-index: 3"><IMG SRC="../images/Left_blank.jpg" WIDTH=175 HEIGHT=181 border="0"></DIV>
<DIV ID="Main-animations" style="z-index: 4; width: 613px; left: 175px; overflow: visible" class="Normal"> 
  <p class="Heading_Link"><font color="#0000FF"><a href="/index.htm">Home</a> &gt;</font> How do we get 
	it?</p>
  <br>
  <form name="formOrder" method="POST" action="http://www.proaccess.com/cgi-bin/formmail.pl" 
enctype="x-www-form-encoded">
	<div align="CENTER"> 
	  <input type="hidden" name="sort" value="order:organization,typeOrg,units,realname,positionID,user_telephone,radio_platform,radio_send,bill_name,bill_addr1,bill_addr2,bill_city,bill_state,bill_zip,ship_name,ship_addr1,ship_addr2,ship_city,ship_state,ship_zip,note">
	  <input type="hidden" name="recipient" value="service@proaccess.com">
	  <input type="hidden" name="subject" value="Form: ORDER">
	  <input type="hidden" name="redirect" value="http://www.proaccess.com/pages/ordack.htm">
	  <input type="hidden" name="env_report" value="HTTP_USER_AGENT">

	<input type="hidden" name="typeOrg" value="">
	<input type="hidden" name="typeNum" value="">
	<input type="hidden" name="positionID" value="">
	<input type="hidden" name="positionNum" value="">
	<input type="hidden" name="radio_platform" value="">
	</div>
	<div align=CENTER> 
	  <p> 
	  <table width="95%" border="0" cellspacing="5" cellpadding=
"5">
		<tr>
		  <td colspan="2" valign="TOP" class="Heading1"><div align="center">
		    <p>Two ways
		        to get it</p>
		    <p class="Normal">Choose the method you prefer...</p>
		  </div></td>
	    </tr>
		<tr>
		  <td width="50%" valign="TOP" ><hr>
		  <p class="Normal"><font color="#000000">The make-it-happen-now executive
	      decision method we call<br>
		  </font><strong><em>the Express Purchase&#8212;<font color="#FF0000">$299
		  or less</font><font size="+1"></font></em></strong><font size="+1"><strong>		    </strong></font></p>
		  <p class="Normal">You may purchase the <a href="parts.htm" target="_blank">complete
            Kit</a> for $299 or may  purchase any of the three <a href="pdfexamples.htm" target="_blank">handbooks</a> separately
            for $99. </p>
		  <p class="Normal">This method is for the <em>get-it-done-now</em> management-savy
		    individual who
		    recognizes that even one of the documents likely will return value
		    <em>far</em> more than the initial investment&#8212;who wants to get started producing
		    these management tools <em>now</em>.</p>
			<p class="Normal"><img src="../images/bltnm1.gif" width="9" height="14" align="BASELINE" alt="homeowners association number bullet"> &nbsp;Order
			  either your complete Kit or selected handbooks from our <a href="/pages/store.htm">online
			  store</a>.</p>			
			<p class="Normal"><img src="../images/bltnm2.gif" width="11" height="14" align="BASELINE" alt="homeowners association heading bullet"> &nbsp;<a href=
"profiler.htm" target="_blank">Enter your association's profile</a> information
			  on this web site; we'll be waiting for it. (It will be used only
			   to generate your association's documents.) Within five days we
			  will e-mail you
			  all documents in your ordered package, as standard Microsoft Word<sup>&reg;</sup> files,
			  unlocked and ready to edit without limitation.</p>
			<p class="Normal"><img src="../images/bltnm3.gif" width="11" height="14" align="BASELINE" alt="homeowners association number bullet"> &nbsp;If
		  you ordered the complete Kit, within that five days we also will ship
			  to you all  remaining Kit binder materials for creating your five
			  Directors binders and your license for use by your association
			  in perpetuity. Then your credit card will be billed.</p>
			<p class="Normal">Want it now? Let's <a href="store.htm">go to our store</a>.</p>
			<hr>
		  </td>
		  <td width="50%" valign="top"><hr>
		  <p class="Normal"><font color="#000000">The take-your-time
	      group decision method we call </font><br>
          <em>    <strong>the Review  Purchase&#8212;<font color="#FF0000">$395</font><font size="+1"></font></strong></em><font size="+1"><strong>            </strong></font></p>
		  <p class="Normal"><a href="parts.htm" target="_blank">Complete Kit</a> only.</p>
	        <p class="Normal">This plan allows you more time to  involve
others in         the review of PDF versions of your  documents and to garner
	          their approval before committing to the purchase.</p>
<p class="Normal"><img src="../images/bltnm1.gif" width="9" height="14" align="BASELINE" alt="homeowners association number bullet"> &nbsp;<a href=
"profiler.htm" target="_blank">Enter your association's profile</a> information
  on this web site. (It will be used only  to generate
  your association's documents.) Within
			  ten days, at no obligation, you should receive your customized
  PDF files containing
			  your Directors', Residents' and Committees' handbooks and other
			  files.</p>
			<p class="Normal"><img src="../images/bltnm2.gif" width="11" height="14" align="BASELINE" alt="homeowners association heading bullet"> &nbsp;We
			  will keep your profile and Microsoft Word<sup>&reg;</sup> version files for
			  60-days, allowing you and your Board plenty of time to review your
			  PDF documents.</p>
			<p class="Normal"><img src="../images/bltnm3.gif" width="11" height="14" align="BASELINE" alt="homeowners association number bullet"> &nbsp;If
			  you and your board like what you see, complete the form below within that
			  60-days and we'll send you the remaining Kit binder materials and a 60-day
			  invoice.</p>
			<p class="Normal"><img src="../images/bltnm4.gif" width="12" height="14" align="BASELINE" alt="homeowners association number bullet"> &nbsp;Then,
			  you can either </p>
			<p class="Normal_Bullet">send us a check for<font color="#000000"> <strong>$395
			    + $15 shipping</strong>,
			    or</font></p>
			<p class="Normal_Bullet">pay by credit card through our store.</p>
			<p class="Normal">When we receive either your check or credit card store payment, we
			    will e-mail you your files
			  in standard Microsoft Word<sup>&reg;</sup> format</font> and
			  license for use by your association in perpetuity.</span></p>
			<p class="Normal">So...            
			<p class="Normal">If you're ready to get started with your profile,
            click <a href="/pages/profiler_form.php" target="_blank">here</a>. Once you've
            evaluated your completed documents, you can either
            pay by credit card  through <a href="store.htm">our store</a>,
  or pay by association (or other) check by using the form below.
            <p align="center" class="Normal"><img src="../images/arrow_to_form1.png" width="121" height="57"></p></td>
	    </tr>
	  </table>
    </div>
	<div align=CENTER><a name="order_review_plan"></a> 
    </div>
	<div align="CENTER"> 
	  <table width="520" border="4" cellspacing="0" cellpadding="10">
		<tr> 
		  <input type="hidden" name="Mailed from" value="service@proaccess.com">
		  <td valign="TOP" bgcolor="#fde8f2"> 
			<p align="CENTER"><font face="Arial, Helvetica, sans-serif" class="Form_Small">Information
			     below will <i>never</i> be sold or disclosed outside of ProAccess.</font></p>
			<table width="95%" border="2" cellspacing="0" cellpadding="5" align="CENTER">
			  <tr> 
				<td width="480" valign="TOP" bgcolor="#ffffff" >
				<p class="Normal"> <font color="#740B3B"> 
					<input type="checkbox" name="chk_certified" value="yes">
					We have evaluated and 
					are satisfied with the documents and are ready to order.
					Please	send us the remaining Kit binder materials for the
					Directors'	Survival	Kit. We understand
					we will receive	an invoice	for $395 + $15 shipping, payable
					within 60 days	of invoice.	Within 60 days, we either will
					return the Kit	to&nbsp;ProAccess
						in good condition or remit a check for the balance due
					and	receive the Microsoft Word version of the documents.
					(Please	call	for an RA	number before returning any package,
					650-391-8693.)</font></p>
				  <p class="Normal"><font color="#740B3B">I further certify that 
					I am an officer or manager or other agent with purchasing 
					authority acting on behalf of a homeowners association with 
					20 or more homes, townhomes, condominiums and/or coop units.</font></p>
				  <div align=CENTER> 
					<p class="Normal_Small"><font color="#740B3B">(Please allow 
					  10 days for shipment &amp; invoice.)</font> 
				  </div>
				</td>
			  </tr>
			</table>
			<font face="Arial, Helvetica, sans-serif" size="-1"><br>
			</font> 
			<p align="LEFT" class="Form_Small"><font face="Arial, Helvetica, sans-serif">Name 
			  of homeowners association: 
			  <input name="organization" type="TEXT" size="28">
			  </font><font face="Arial, Helvetica, sans-serif" size="-1"> <br>
			  </font></p>
			<p class="Form_Small"><font face="Arial, Helvetica, sans-serif">Organization 
			  type: 
			  <select name="type" onChange="recordTypeSelection(document.formOrder,this.form.typeOrg)">
				<option value="" selected>-Select-</option>
				<option value="Condominium">Condominium </option>
				<option value="Townhome">Townhome </option>
				<option value="Planned Development">Planned Development </option>
				<option value="Coop">Coop </option>
				<option value="Mixed">Mixed </option>
			  </select>
			  &nbsp;Number of units: 
			  <input name="units" type="text" size="5">
			  </font></p>
			<p class="Form_Small"><font face="Arial, Helvetica, sans-serif">Your 
			  name: 
			  <input name="realname" type="TEXT" size="18">
			  &nbsp;Position: 
			  <select name="position" onChange="recordPositionSelection(document.formOrder,this.form.positionID)">
				<option value="" selected>-Select-</option>
				<option value="President">President </option>
				<option value="Vice President">Vice President </option>
				<option value="Treasurer">Treasurer </option>
				<option value="Secretary">Secretary </option>
				<option value="Manager">Manager </option>
				<option value="Committee member">Committee member </option>
				<option value="Attorney">Attorney </option>
				<option value="Accountant">Accountant </option>
				<option value="Other professional">Other professional </option>
				<option value="Other">Other </option>
			  </select>
			  </font></p>
			<p class="Form_Small"><font face="Arial, Helvetica, sans-serif">Area 
			  &amp; Telephone (necessary in case we have questions): 
			  <input
name="user_telephone" type="text" size="17">
			  </font></p>
			<p class="Form_Small"><font face="Arial, Helvetica, sans-serif">E-mail 
			  address: 
			  <input name="email" type="text" size="28">
			  </font></p>
			<div align="CENTER">
			  <table width="430" border="1" cellspacing="2" cellpadding="0" align="CENTER">
				<tr> 
				  <td width="100%" bgcolor="#f3f3f3"> 
					<table border="0" cellspacing="2" cellpadding="3" align="CENTER" width="420" class="Normal">
					  <caption align="TOP"><b><br>
					  SHIP TO</b></caption>
					  <tr> 
						<td align="right" valign="MIDDLE" width="80" nowrap> 
						  <div align=RIGHT class="Form_Small">Name:<font face="Arial, Helvetica, sans-serif" size="-1"> 
							</font></div>
						</td>
						<td align="LEFT" valign="MIDDLE" width="321" nowrap> <font face="Arial, Helvetica, sans-serif" size="-1"> 
						  <input name="ship_name" type="TEXT" size="34">
						  </font></td>
					  </tr>
					  <tr> 
						<td align="right" valign="MIDDLE" width="80" nowrap> 
						  <div align=RIGHT class="Form_Small">Address 1: </div>
						</td>
						<td align="LEFT" valign="MIDDLE" width="321" nowrap> <font face="Arial, Helvetica, sans-serif" size="-1"> 
						  <input name="ship_addr1" type="TEXT" size="34">
						  </font></td>
					  </tr>
					  <tr> 
						<td align="right" valign="MIDDLE" width="80" nowrap> 
						  <div align=RIGHT class="Form_Small">Address 2: </div>
						</td>
						<td align="LEFT" valign="MIDDLE" width="321" nowrap> <font face="Arial, Helvetica, sans-serif" size="-1"> 
						  <input name="ship_addr2" type="TEXT" size="34">
						  </font></td>
					  </tr>
					  <tr> 
						<td align="right" valign="MIDDLE" width="80"> 
						  <div align=RIGHT> 
							<p class="Form_Small">City: 
						  </div>
						</td>
						<td nowrap valign="MIDDLE" align="LEFT" width="321" height="12" class="Form_Small"> 
						  <font face="Arial, Helvetica, sans-serif" size="-1"> 
						  <input name="ship_city" type="text" size="18">
						  </font>State: 
						  <input name="ship_state"
type="text" size="3">
						  Zip: 
						  <input name="ship_zip" type="TEXT" size="10">
						</td>
					  </tr>
					</table>
				  </td>
				</tr>
			  </table>
			</div>
			<p align="CENTER"></p>
			<p align="CENTER"> 
			<div align="CENTER"> 
			  <table width="430" border="1" cellspacing="2" cellpadding=
"0" align="CENTER">
				<tr> 
				  <td width="100%" bgcolor="#f3f3f3"> 
					<table border="0" cellspacing="2" cellpadding="3" align="CENTER" width="420" class="Normal">
					  <caption align="TOP"><b><br>
					  BILL TO&nbsp;&nbsp;</b> <font size="-1"> 
					  <input
type="checkbox" name="checkboxSameAddr" value="checkbox" onClick="dupShipAddr(document.formOrder)">
					  Same as above </font></caption>
					  <tr> 
						<td width="80" valign="middle" nowrap align="right"> 
						  <div align=RIGHT class="Form_Small"> Name: </div>
						</td>
						<td width="321" align="LEFT" valign="MIDDLE" nowrap> 
						  <input name="bill_name" type="TEXT" size="34">
						</td>
					  </tr>
					  <tr> 
						<td valign="middle" width="80" nowrap align="right"> 
						  <div align=RIGHT class="Form_Small"> Address 1: </div>
						</td>
						<td width="321" align="LEFT" valign="MIDDLE" nowrap> 
						  <input name="bill_addr1" type="TEXT" size="34">
						</td>
					  </tr>
					  <tr> 
						<td valign="middle" width="80" nowrap align="right"> 
						  <div align=RIGHT class="Form_Small"> Address 2: </div>
						</td>
						<td width="321" align="LEFT" valign="MIDDLE" nowrap> 
						  <input name="bill_addr2" type="TEXT" size="34">
						</td>
					  </tr>
					  <tr> 
						<td valign="middle" width="80" align="right"> 
						  <div align=RIGHT class="Form_Small"> City: </div>
						</td>
						<td nowrap valign="MIDDLE" width="321" align="LEFT" height="22" class="Form_Small"> 
						  <input name="bill_city" type="text" size="18">
						  State: 
						  <input name="bill_state"
type="text" size="3">
						  Zip: 
						  <input name="bill_zip" type="TEXT" size="10">
						</td>
					  </tr>
					</table>
				  </td>
				</tr>
			  </table>
			</div>
			<div align="CENTER"> 
			  <p align="CENTER" class="Normal"><b>Note,  comments, suggestions</b><br>
				<textarea name="note" rows="7" cols="55" wrap="ON"
></textarea>
			  </p>
			</div>
		  </td>
		</tr>
	  </table>
	  <br>
	  <p align="center"> 
		<script language="JavaScript">
					<!--
						document.write('<INPUT NAME="btn_send" TYPE="reset" VALUE="Start Over"> ');
						document.write('<INPUT NAME="btn_send" TYPE="BUTTON" VALUE="Send Request" onClick="checkit(document.formOrder)"> ');
					// -->
					</script>
	  <noscript> 
		<input name="btn_reset" type="reset" value="Start Over">
		&nbsp; 
		<input name="btn_send" type="submit" value="Send Request" onClick="checkit(document.formOrder)">
	  </noscript> 
	</div>
	<p align="center"><br>Click <a href="mailto:service@proaccess.com">here</a> to
  send us any e-mail message, feedback or comments.</p>
    <div align="center"><!-- #BeginLibraryItem "/Library/LinkList-Standard.lbi" --><p class="Link_list">| <a href="../index.htm">Home</a> | <a href="what.htm">What is in it?</a> | <a href="how.htm">How do we get it?</a> | <a href="download.htm">Download</a> 
		| <a href="https://www.amazon.com/Homeowners-Association-Directors-Survival-Kit/dp/057804854X/ref=sr_1_1?ie=UTF8&qid=1492842729&sr=8-1&keywords=homeowners+association+directors+survival+kit">Buy</a> | <a href="/pages/profiler_form.php" target="_blank">Create
          	Profile</a> | <a href="faq.htm">FAQ</a> 
		| <a href="contact.htm">Contact ProAccess</a> |</p>
<!-- #EndLibraryItem --></div>
</form> </DIV>
	<div id="Left2">
		<img src="../images/Left2.gif" width="49" height="240" alt="">
	</div><!-- #BeginLibraryItem "/Library/Buttons list.lbi" -->	<div id="Button-Home">
		<a href="/index.htm"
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
<!-- #EndLibraryItem --><DIV ID="Left-bottommargin" style="z-index: 12"> <IMG SRC="../images/Left_bottommargin.gif" WIDTH=175 HEIGHT=25>
</DIV>
<DIV ID="Left-bottom" style="z-index: 13" class="Form_Small"></DIV>
<!-- End ImageReady Slices --> 
<!-- #BeginLibraryItem "/Library/Google tracking code.lbi" --><script src="http://www.google-analytics.com/urchin.js" type="text/javascript"></script>
<script type="text/javascript">_uacct = "UA-1783090-1"; urchinTracker();</script>
<!-- #EndLibraryItem -->
</BODY>
</HTML>