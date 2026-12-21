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
    <?php require __DIR__ . '/pages/educational_org_bootstrap.php'; ?>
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

        .box-photo-container>img {
            display: block;
        }

        .product-photo-caption {
            margin: 0.5rem 0 2rem;
            padding: 0 1rem;
            color: #888;
            font-size: 0.75rem;
            line-height: 1.3;
            text-align: center;
        }

        .box-photo-notice {
            position: relative;
            z-index: 1;
            margin-top: 0%;
        }
    </style>
</head>

<body>
    <?php include_once("pages/nav_header.php"); // Inlude navigation header
    ?>
    <div class="container">
        <img src="images/website%20under%20construction.png"
            class="img-fluid d-block mx-auto my-3" alt="Website under construction">
        <hr>
        <div id="edu-org-welcome" hidden>
            <p style="color:#777; font-size: smaller;">For members of</p>
            <div class="d-flex align-items-center flex-wrap my-3">
                <!-- <span class="mr-3">Welcome, members of </span> -->
                <img id="edu-org-welcome-logo" width="200" style="max-width: 100%; height: auto;" alt="">
            </div>
        </div>
        <script id="edu-org-welcome-script">
            (() => {
                const organization = window.hoaEdOrgCapture.getStored();
                if (!organization.id) return;
                const logo = document.getElementById('edu-org-welcome-logo');
                logo.src = '/images/' + organization.edu_org_logo;
                logo.alt = organization.edu_org;
                document.getElementById('edu-org-welcome').hidden = false;
            })();
        </script>
        <section>
            <div class="row">
                <div id="topOfPage" class="col-md-7 col-lg-8" style="margin-top: 15px">
                    <div class="box-photo-container">
                        <img src="images/kit case and binders.png" class="img-fluid" alt="Photo of kit case and binders">
                        <p class="product-photo-caption box-photo-notice">Everything you need for creating your customized HOA document Word files is online here. You provide your own binders, tabs and materials. And... uh, no, the case is not included.</p>
                    </div>
                </div>
                <div class="col-md-5 col-lg-4" style="align-self: center; padding-left: 30px">
                    <h4>
                        <p style="color:#777; font-weight: bold">AI makes it possible —</p>
                        <p style="color:#777">Homeowners association handbooks customized for your association from information you provide, your state laws and your association's CC&Rs and Bylaws. Fully-editable in Microsoft Word®.</p>
                    </h4>
                    <p style=" font-size: 10px; color:#777"><strong>IMPORTANT DISCLAIMER:</strong> DO NOT PUBLISH OR DISTRIBUTE ANY DOCUMENTS DERIVED FROM THIS WITHOUT THE APPROVAL OF YOUR ASSOCIATION’S ATTORNEY SPECIALIZING IN COMMON INTEREST DEVELOPMENT LAW.</p>
                </div>
                <!--                 <div style="margin: auto; width: 70%; clear:both">
                    <div align="center"> <a class="btn btn-success btn-md" href="pages/demo-youtube.htm" target="_blank" role="button" style="margin: 15px">See Demo</a></div>
                </div>
 -->
            </div>
        </section>
    </div>
    <div class="container">
        <div class="row">
            <div class="text-left col-md-5 col-lg-4">
                <h3>Practical how-to guidance for operating your homeowners association</h3>
                <h5>You are about to create a $30,000-to-$50,000 set of essential tools <em>customized for your Homeowners Association</em> — completely editable Word documents you can update any time.</h5>
                <p>A for-profit corporation could easily spend tens of thousands of dollars for operations manuals and management tools of this caliber—and then only after committing hundreds of thousands accumulating the experience and knowledge embodied within them.</p>
                <p>See for yourself.&nbsp;&nbsp;Enter your association's profile on the convenient profiler form on this web site to create documents customized for your association.</p>
                <p style="color:#53A551; font-style: italic; font-weight: bold;">For a limited time for members, AI fees are waived, allowing you to create your customized documents at no cost.</p>
                <!--            <p align="center"><a class="btn btn-success btn-med" href="pages/profiler_form.php" role="button">Create Profile</a><br><br></p>
-->
                <p align="center"> <a class="btn btn-success btn-md" role="button" style="color:white" href="/pages/profiler_form.php">Create Profile</a><br>
                    <br>
                </p>
            </div>
            <div class="text-center col-md-7 col-lg-8">
                <img src="images/Binder set 1000.jpg" class="img-fluid" alt="Product image">
                <p class="product-photo-caption">We provide the customized Microsoft Word documents; you provide the binders, tabs and other materials. Shown with optional cover art.</p>
            </div>
        </div>
    </div>
    <div style="background-image: linear-gradient(#63BBFD, #D7EEFF);">
        <div class="container">
            <div class="row" style="padding: 20px 20px">
                <div class="col-md-7 col-lg-8">
                    <div id="parachute"><img src="images/Kit & parachute 1500 alpha.png" alt="Kit on parachute" width="95%" class="responsive img-fluid"></div>
                </div>
                <div class="col-md-5 col-lg-4">
                    <h3>Easily create your own Directors&#8216; handbooks</h3>
                    <p id="triggerParachute">Made possible by AI, you can have the same proven management technologies used by successful businesses for your homeowners association.</p>
                    <p>Stop having to <em>reinvent the wheel.</em> Acquire essential operations
                        guides embodying decades of experience and best practices. And as the volunteer using the Kit to generate documents, you
                        will be making an immeasurable contribution to your community&#8216;s future.</p>
                    <p>Your documents will be created in standard
                        Microsoft<sup>&reg;</sup> Word<sup>&reg;</sup> format, so you can update and
                        modify them all you like to further optimize them for your association&#8212; forever!
                        Include material you&#8216;ve already developed, like rules, architectural guidelines,
                        policies, or modify the included examples to get you started. You're also encouraged to purchase binders and tabs for organizing these and existing documents, such as
                        your (CC&amp;Rs), Bylaws, etc.</p>
                </div>
            </div>
        </div>
    </div>
    <section style="background-color: #f8f8f8"> <br>
        <div class="container">
            <div class="row">
                <div class="col-md-6"> <img src="images/legal_packages_architecture_cleaned.png" class="img-fluid" alt="Jurisdiction context engine diagram"> </div>
                <div class="col-md-6">
                    <h2 class="text-left">Powerful AI-driven Jurisdiction Context Engine</h2>
                    <p>Powered by advanced Anthropic AI, the Jurisdiction Context Engine helps ensure your association's documents will be aligned with current legal and regulatory requirements for any of 50 US states and DC. It is intended to intelligently analyze your inputs and generate contextually accurate content. While it does the heavy lifting, you remain in control, reviewing and approving the final output to ensure it meets your association's unique needs.</p>
                    <p><strong>IMPORTANT:</strong> AI IS IMPERFECT AND CAN MAKE MISTAKES. DO NOT PUBLISH OR DISTRIBUTE ANY DOCUMENTS DERIVED FROM THIS SOFTWARE OR SERVICE WITHOUT THE APPROVAL OF YOUR ASSOCIATION’S ATTORNEY SPECIALIZING IN COMMON INTEREST DEVELOPMENT LAW.</p>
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
                        If you're an experienced director, you know the value of institutional knowledge and having well-organized resources and guidance at your fingertips. Here is your opportunity to make that happen.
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
                        Make your company stand out at your next prospective-client presentation by offering something your competition doesn’t (yet). Imagine how your competition will look when you offer the Kit as part of your package*... Show the Board your attractive, professionally-designed Directors‘ Binders with materials they wished they‘d had years ago. The account is yours.
                    </p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Attorneys</h2>
                    <p class="card-body" style="margin: 10px">When you see this, you‘ll think to yourself, “It‘s about time!” Essential, how-to information about meeting notice requirements, state requirements for rules creation and enforcement, due process, architectural control administration, resolutions and policies, <em>the importance of working with you, their attorney,</em> and many other important topics.<br>
                        <br>
                        Deliver your next CC&R‘s, Bylaws and Articles of Incorporation bound in an attractive Directors' Binder, with tabs reserved for those documents as well as customized Directors' handbooks.
                    </p>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="card">
                    <h2 class="card-header" align="center">Developers</h2>
                    <p class="card-body" style="margin: 10px">After your attorney prepares the Declaration and Bylaws, you still need to setup and organize your new homeowners association. That’s what this Kit is for. It will provide essential infrastructure and orient new directors how to actually operate their association. <br>
                        <br>
                        When the time comes to turn management over to the homeowners, what happens to your new community may be determined by the decision you make now. Considering the copious resources, headaches and millions of dollars you have invested in creating your new community, how can you afford not to ensure they have best-practice governance guidance to help protect its value?
                    </p>
                </div>
            </div>
        </div>
    </div>
    <br>
    <p align="center"> <a class="btn btn-success btn-md" role="button" style="color:white" href="/pages/profiler_form.php">Create Profile</a><br><br>
    </p>
    <!--     <hr>
    <div align="center"> <a class="btn btn-success btn-lg" href="/pages/demo-youtube.htm" target="_blank" role="button" style="margin: 15px">See Demo</a><br>
        <br>
    </div>
 -->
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