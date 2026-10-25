<?php
session_start();
include_once("./docs_factory/config.php"); // Inlude globals;
// Database bootstrap is handled by the canonical root-level hoa_kit_db.php include chain.
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <script language="JavaScript">
        const debug = true;
        if (!debug && location.protocol !== 'https:') {
            location.replace(`https:${location.href.substring(location.protocol.length)}`);
        }
    </script>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
    <title>Directors' Survival Kit</title>
    <link href="css/bootstrap-4.4.1.css" rel="stylesheet" type="text/css">
    <link href="css/style_sheet.css" rel="stylesheet" type="text/css">
    <script src="/js/ed-org-capture.js"></script>
    <meta NAME="description" CONTENT="Word files and materials for producing customized Homeowners Association handbooks and management tools -- a 'Must-Have' for associations.">
    <meta NAME="keywords" CONTENT="homeowners association, home owner association, homeowners association software, hoa, cc&r, guide, rules, policy, manage, ProAccess">
    <style>
        #parachute {
            visibility: hidden;
            height: auto;
            position: relative;
            top: -2000px;
            left: 0px;
            z-index: 5;
            /* Ensure visible */
        }

        #parachute.active {
            opacity: 1;
            visibility: visible;
            transform: translate(0px, 2000px);
            transition: all 3s ease-out;
        }
    </style>
</head>

<body>
    <?php include_once("pages/nav_header.php"); // Inlude navigation header
    ?>
    <div class="container">
        <section>
            <div class="row">
                <div id="topOfPage" class="col-md-7 col-lg-8" style="margin-top: 15px"> <img src="images/Box-photo-1000.jpg" class="img-fluid" alt="Product box"></div>
                <div class="col-md-5 col-lg-4" style="align-self: center">
                    <h4>
                        <font color="#888">Homeowners Association Directors' Survival Kit—<br>
                            The one essential investment every homeowners association should make!</font>
                    </h4>
                </div>
                <div style="margin: auto; width: 70%; clear:both">
                    <div align="center"> <a class="btn btn-success btn-md" href="pages/demo-youtube.htm" target="_blank" role="button" style="margin: 15px">See Demo</a> <a class="btn btn-primary btn-md" href="https://www.amazon.com/Homeowners-Association-Directors-Survival-Kit/dp/057804854X/ref=sr_1_1?ie=UTF8&qid=1492842729&sr=8-1&keywords=homeowners+association+directors+survival+kit" role="button" style="margin: 15px" target="_blank">Buy Now</a> </div>
                </div>
            </div>
            <div align="center">
                <p style="width: 80%; text-align: left; font-size: smaller; color: red"><span style="font-size: larger"><b>To our customers and friends...</b></span><br>
                    Regretfully, we must announce we are discontinuing the Directors' Survival Kit we have produced for over two decades. Due to increased operating system security, many restrictions have been placed on inter-process communications involved in automated intelligent document generation as to make it impractical. Obviously, the Microsoft Word® compatible files you have already generated will remain invaluable assets for your organization. We are considering alternative cloud technologies for possible future <em>rebirth</em>, but in the meantime, we wish you all the best!&nbsp; &nbsp;</p>
                <br>
            </div>
        </section>
    </div>
    <div class="container">
        <div class="row">
            <div class="text-left col-md-5 col-lg-4">
                <h3>Practical how-to guidance for operating your homeowners association</h3>
                <h5>You are about to create a $30,000-to-$50,000 set of manuals, forms and essential tools <em>customized for your Homeowners Association</em> — completely editable Word documents you can update any time.</h5>
                <p>A for-profit corporation could easily spend tens of thousands of dollars for operations manuals and management tools of this caliber—and then only after committing hundreds of thousands accumulating the experience and knowledge embodied within them.</p>
                <p>See for yourself.&nbsp;&nbsp;Enter your association's profile on the convenient profiler form on this web site to see proofs customized for your association at no obligation.</p>
                <!--            <p align="center"><a class="btn btn-success btn-med" href="pages/profiler_form.php" role="button">Create Profile</a><br><br></p>
-->
                <p align="center"> <a class="btn btn-success btn-md" role="button" style="color:white" href="/pages/profiler_form.php">Create Profile</a><br>
                    <br>
                </p>
            </div>
            <div class="text-center col-md-7 col-lg-8"><img src="images/Binder set 1000.jpg" class="img-fluid" alt="Product image"></div>
        </div>
    </div>
    <div style="background-image: linear-gradient(#63BBFD, #D7EEFF);">
        <div class="container">
            <div class="row" style="padding: 20px 20px">
                <div class="col-md-7 col-lg-8">
                    <div id="parachute"><img src="images/Kit & parachute 1500 alpha.png" alt="Kit on parachute" width="95%" class="responsive img-fluid"></div>
                </div>
                <div class="col-md-5 col-lg-4">
                    <h3>Easily create your own Directors&#8216;, Committees&#8216; and Residents&#8216; handbooks</h3>
                    <p id="triggerParachute">By effectively sharing the cost with many other homeowners associations, for a low, one-time cost, you can have the same proven management technologies used by successful business for your homeowners association.</p>
                    <p>Stop having to <em>reinvent the wheel</em> and acquire essential operations
                        manuals embodying decades of experience.</p>
                    <p>Your purchase of the Homeowners Association Directors&#8216; Survival Kit truly will
                        be one of the most important investments your Association will ever make.
                        And as the volunteer using the Kit and editing the files it generates, you
                        will be making an immeasurable contribution to your community&#8216;s future.</p>
                    <p>Your documents will be created in standard
                        Microsoft<sup>&reg;</sup> Word<sup>&reg;</sup> format, so you can update and
                        modify them all you like to optimize them for your association&#8212; forever!
                        Include material you&#8216;ve already developed, like rules, architectural guidelines,
                        policies, or use the included examples to get you started. Of course, tabbed
                        section dividers also are included for your existing documents, such as
                        your Declaration (CC&amp;R&#8216;s), Bylaws, etc.</p>
                </div>
            </div>
        </div>
    </div>
    <div class="container"> <br>
        <div class="row">
            <div class="col-md-5 col-lg-4">
                <h3 class="text-left">Your kit will contain materials to create five directors' binders</h3>
                <h5 class="text-left">(Add-packs are available for additional binders)</h5>
                <p>Your Kit includes materials to produce the very management tools experts recommend every homeowners association have — professional-caliber, expertly authored <strong>Directors‘ Handbook</strong>, <strong>Residents‘ Handbook</strong>, <strong>Committees‘ Handbook</strong> and other materials—attractively bound for each director, with handsomely-designed cover and spine inserts. And you'll receive <em>fully-editable Word® files</em> customized for your homeowners association with your profile information.</p>
            </div>
            <div class="col-md-7 col-lg-8"> <img src="images/Kit composite 1000.jpg" class="img-fluid" alt="Kit image"><br>
                <br>
            </div>
        </div>
        <br>
    </div>
    <section style="background-color: #d8d8d8"> <br>
        <div class="container">
            <div class="row">
                <div class="col-md-4"> <img src="images/Hammer & gavel gold 600.png" class="img-fluid" alt="Hammer & Gavel image"> </div>
                <div class="col-md-8">
                    <h2 class="text-left">Support and Project Assistance</h2>
                    <p>Kits are designed to allow anyone with reasonable facility with the Microsoft Word® word processor program to edit the documents. For those requiring assistance, we are ready to help at reasonable rates. We can assist you with word processing, editing, formatting, integration of photos and graphics, printing final proofs or other help. Whether providing advice over the telephone, entering your association's profile information or editing your files per your direction, ProAccess is at your service!</p>
                </div>
            </div>
        </div>
        <br>
    </section>
    <br>
    <div class="container">
        <div class="row">
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Directors</h2>
                    <p class="card-body" style="margin: 10px">Perfect for an association just starting out — or reorganizing — or for that individual with the leadership skills to recognize “It’s time for our Board to get its act together!” Finally, practical how-to guidance and tools for operating your homeowners association—your business! You’ll wish you’d had this years ago. <br>
                        <br>
                        Have a look at the <a href="pdf/Directors%20Handbook.pdf" title="Directors' Handbook" target="_blank">Directors‘ Handbook</a> — just one of a number of <a href="pages/pdfexamples.php" title="Example Documents" target="_blank">Microsoft Word-compatible files</a> you‘ll receive.<br>
                        <br>
                        <img src="images/medal.gif" class="img-fluid" alt="Placeholder image" style="float: right; margin-left: 5px">Be a hero for your association!
                    </p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Managers</h2>
                    <p class="card-body" style="margin: 10px">A substantial though hidden cost for you is the time you spend educating your Board members and dealing with consequences of decisions by directors who really don’t know what they’re doing. When are you going to do something about that?<br>
                        <br>
                        Make your company stand out at your next prospective-client presentation by offering something your competition doesn’t (yet). Imagine how your competition will look when you offer the Kit as part of your package*... Show the Board your attractive, professionally-designed Directors‘ Binders with <a href="pages/what.htm" title="Materials for Creating Directors' Binders" target="_blank">materials</a> they wished they‘d had years ago. The account is yours.
                    </p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Attorneys</h2>
                    <p class="card-body" style="margin: 10px">When you see this, you‘ll think to yourself, “It‘s about time!” Essential, how-to information about meeting notice requirements, state requirements for rules creation and enforcement, due process, architectural control administration, resolutions and policies, <em>the importance of working with you, their attorney,</em> and many other important topics. <a href="pages/pdfexamples.php" title="Example Documents" target="_blank">Have a look</a>.<br>
                        <br>
                        Deliver your next CC&R‘s, Bylaws, Articles of Incorporation and developer's package bound in the attractive Directors' Binder, which includes tabs reserved for your use entitled CC&R‘s and Articles & Bylaws.
                    </p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Developers</h2>
                    <p class="card-body" style="margin: 10px">After your attorney prepares the Declaration and Bylaws, you still need to setup and organize your new homeowners association. That’s what this Kit is for. It will provide essential infrastructure and orient new directors how to actually operate their association. <br>
                        <br>
                        When the time comes to turn management over to the homeowners, what happens to your new community may be determined by the decision you make now. Considering the copious resources, headaches and millions of dollars you have invested in creating your new community, how can you afford not to make such a modest investment to help protect its value?
                    </p>
                </div>
            </div>
        </div>
    </div>
    <hr>
    <section style="background-color: #d8d8d8"> <br>
        <br>
        <div class="container">
            <div class="row">
                <div class="col-md-3 col-12">
                    <h2 class="text-left">Each binder will contain...</h2>
                </div>
                <div id="bottomOfPage" class="col-md-9 col-12"> <img src="images/Binder illustration.png" class="img-fluid" alt="Binder components image"> </div>
            </div>
        </div>
        <br>
    </section>
    <hr>
    <div align="center"> <a class="btn btn-success btn-lg" href="/pages/demo-youtube.htm" target="_blank" role="button" style="margin: 15px">See Demo</a><br>
        <br>
    </div>

    <!-- jQuery (necessary for Bootstrap's JavaScript plugins) -->
    <script src="js/jquery-3.5.1.min.js"></script>
    <!-- Include all compiled plugins (below), or include individual files as needed -->
    <script src="js/popper.min.js"></script>
    <!-- <script src="js/bootstrap-4.3.1.js"></script> -->
    <script src="js/bootstrap-4.4.1.js"></script>
    <script>
        // Animation scripts



        function setTranslate(xPos, yPos, el) {
            /*el.style.transform = "translate(" + xPos + "px, " + yPos + "px)";*/
            el.style.transform = "translate(" + xPos + "px, " + yPos + "px)";
        }
        var isScrolling = false;

        function throttleScroll(e) {
            console.log("Throttle-scrolling");
            if (isScrolling == false) {
                window.requestAnimationFrame(function() {
                    scrolling(e);
                    isScrolling = false;
                });
            }
            isScrolling = true;
        }

        window.addEventListener("DOMContentLoaded", scrollLoop, false);

        var parachute = document.querySelector("#parachute");
        var xScrollPosition;
        var yScrollPosition;

        function scrollLoop() {
            //console.log("Scrolling in a loop");
            xScrollPosition = window.scrollX;
            yScrollPosition = window.scrollY;
            scrolling(triggerParachute); // Check if element visible

            //setTranslate(0, yScrollPosition * 1, parachute);
            requestAnimationFrame(scrollLoop);
        }

        function scrolling(e) {
            if (isPartiallyVisible(e)) {
                parachute.classList.add("active"); // Animation triggered
            }
            if (isPartiallyVisible(topOfPage)) {
                parachute.classList.remove("active"); // Animation reset
            }
        }

        function isPartiallyVisible(el) {
            var elementBoundary = el.getBoundingClientRect();
            var top = elementBoundary.top;
            var bottom = elementBoundary.bottom;
            var height = elementBoundary.height;
            return ((top + height >= 0) && (height + window.innerHeight >= bottom));
        }
    </script>
</body>

</html>