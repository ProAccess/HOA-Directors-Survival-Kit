<script>
    var canCreateDocument = <?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? 'true' : 'false'; ?>;
    var pub_folder = "<?php echo $url_publications ?>"; // Path to publications folder
    var sel_pub_folder = ""; // Selected publication folder name
    var sel_pub_ID = ""; // Selected publication ID
    var sel_pub_path = ""; // Selected publication path
    var sel_pub_path_full = ""; // Selected publication path full
    var sel_pub_filename = ""; // Selected publication filename
    var sel_pub_name = ""; // Selected publication name
    var sel_pub_generated_folder = ""; // Generated document folder base from pub_filename
    var sel_pub_div = ""; // Selected publication div
    var gen_doc_folder = ""; // Folder for generated documents
    //var gen_doc_filename = ""; // Filename for generated document
    var docWindow; // Window where doc will be displayed
    var docDisplay = ""; // Document display content
    var textEdit = ""; // Document source text
    var textMarkup = ""; // Document source text with successful substitutions plus any error tags
    var textDisplay = ""; // Document source text with successful substitutions plus error messages for display
    var genErrors = []; // Document evaluation error messages to substitute for error tags
    var filesWithErrors = []; // Track files that had template expression errors
    //var numGenErrors = 0; // Number of document evaluation error messages
    var genErrNum = 0; // Error number for document evaluation error messages

    function syncCreateAiEnhanceState(checked) {
        const top = document.getElementById('aiEnhanceCreateTop');
        const bottom = document.getElementById('aiEnhanceCreateBottom');

        if (top) top.checked = !!checked;
        if (bottom) bottom.checked = !!checked;
    }

    function isCreateAiEnhanceEnabled() {
        const top = document.getElementById('aiEnhanceCreateTop');
        const bottom = document.getElementById('aiEnhanceCreateBottom');
        return !!((top && top.checked) || (bottom && bottom.checked));
    }

    // Expose for later create-document flow decisions.
    window.isCreateAiEnhanceEnabled = isCreateAiEnhanceEnabled;

    // Load publications when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        loadPublications();
        syncCreateAiEnhanceState(true);
    });

    // Set up authorModeChanged event listener - use a single setup approach
    function setupAuthorModeListener() {
        document.addEventListener('authorModeChanged', function(event) {
            try {
                loadPublications();
            } catch (error) {
                console.error('Generate.php: Error calling loadPublications():', error);
            }
        });
    }

    // Set up the event listener when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupAuthorModeListener);
    } else {
        setupAuthorModeListener();
    }

    // Helper function to update both error message elements
    function updateErrorMessage(message) {
        const bottomError = document.getElementById('pubGenErrMsg');
        const topError = document.getElementById('pubGenErrMsgTop');

        if (bottomError) {
            bottomError.innerHTML = message;
        }
        if (topError) {
            topError.innerHTML = message;
        }
    }

    var is_author = <?php echo (isset($_SESSION['is_author']) && $_SESSION['is_author'] == 1) ? 'true' : 'false'; ?>; // Check if user is an author
    var is_admin = <?php echo (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) ? 'true' : 'false'; ?>; // Check if user is admin


    // --- Define the action to take when "Agree" is clicked ---
    const agreeAction = () => {
        // Use closeDialog() so body scroll, key handlers, and backdrops are all cleaned up.
        // Manual dialog.remove() was previously used here but left the background dimmed.
        closeDialog();
        registerAgree(true); // Register agreement

        // Show processing message immediately (using theme color instead of red)
        const processingMsg = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> Processing...</span>';
        updateErrorMessage(processingMsg);
        document.getElementById('pubGenErrMsgTop').innerHTML = processingMsg;

        // Disable Create Document buttons to prevent double-clicking
        const createButtons = document.querySelectorAll('button[onclick*="genDoc"]');
        createButtons.forEach(btn => {
            btn.disabled = true;
            btn.style.opacity = '0.6';
        });

        // Debug-only generation status window. In normal mode we keep all
        // processing in-page and skip this popup entirely.
        const showGenerationWindow = (window?.HOA_CONFIG?.debug === true);
        let newDocWindow = null;

        if (showGenerationWindow) {
            // Open window immediately (synchronous with user click to avoid popup blocker)
            // Start it tiny and off-screen; we'll resize/reposition after dialog.
            newDocWindow = window.open("", "DocumentGeneration", `width=1,height=1,left=-3000,top=-3000,menubar=no,toolbar=no,resizable=yes,scrollbars=yes,location=no,status=no`);
            if (!newDocWindow) { // Check if window opening was blocked
                showAlert("Pop-up blocked! Please allow pop-ups for this site to generate documents.", "Pop-up Blocked", "error");
                updateErrorMessage("Pop-up blocked. Please allow pop-ups.");
                // Re-enable buttons on error
                createButtons.forEach(btn => {
                    btn.disabled = false;
                    btn.style.opacity = '1';
                });
                return; // Stop execution if debug window failed to open
            }
            // Write blank content and minimize to dock to hide it completely
            newDocWindow.document.write('<html><head><title>Preparing...</title></head><body></body></html>');
            newDocWindow.blur();
            try {
                // Try to minimize the window (browser support varies)
                newDocWindow.minimize?.();
            } catch (e) {
                // Ignore if minimize not supported
            }
            window.focus(); // Return focus to main window so dialog can receive it
        }

        genDoc1(sel_pub_folder, sel_pub_filename, newDocWindow); // 5. Proceed to the next step, passing window handle
    };

    function registerAgree(agreed) {
        if (!agreed) {
            // Display message if needed (e.g., in pubGenErrMsg)
            updateErrorMessage("You must agree to the terms to generate documents.");
        } else {
            // Optionally clear any previous error messages
            updateErrorMessage("");
        }
    }

    // Helper function to clear processing message and re-enable buttons
    function clearProcessingState() {
        // Clear processing messages
        updateErrorMessage("");
        document.getElementById('pubGenErrMsgTop').innerHTML = "";

        // Re-enable Create Document buttons
        const createButtons = document.querySelectorAll('button[onclick*="genDoc"]');
        createButtons.forEach(btn => {
            btn.disabled = !canCreateDocument;
            btn.style.opacity = canCreateDocument ? '1' : '0.6';
        });
    }

    function loadPublications() {
        // Check actual theme state from body class as well as localStorage
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const localStorageAuthorMode = localStorage.getItem('isAuthorMode') === 'true';

        // Use body class as the source of truth (it's controlled by the main toggle)
        // If neither class is present, default to normal mode
        const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;

        // Use the appropriate color based on actual mode
        const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';

        // Prepare profile data to send for expression evaluation
        const formData = new FormData();
        if (typeof fields !== 'undefined' && fields) {
            // Extract all field values from the Vue.js fields object
            // Note: Vue 3 Proxy objects may not enumerate properly, so we need to access known fields
            const profileData = {};

            // List of all known profile fields (from formfields.json)
            const fieldNames = [
                'assn_ID', 'name_first', 'name_last', 'positionID', 'email', 'phone',
                'formal_name', 'assn_name', 'address1', 'address2', 'city', 'state_abbr', 'state', 'zip', 'web',
                'assn_type', 'incorporated', 'num_homes', 'dwelling_type', 'maint_yard_assn', 'avg_home_value',
                'dues_monthly', 'restricted_commons', 'parking_residents_permitted', 'parking_visitors_permitted',
                'docs_name', 'docs_abbrev', 'num_directors', 'yrs_dir_term', 'yr_built', 'yr_assn',
                'month_annual_meeting', 'month_fiscal_start', 'arc_name', 'arc_abbrev', 'arc_article',
                'clubhouses', 'clubhouse_ref', 'heading', 'pools', 'tennis_courts', 'pickle_ball_courts',
                'hot_tubs', 'laundry_rooms', 'streets', 'driveways', 'parking_lots', 'elevators',
                'mg_type', 'mg_onsite', 'mg_co', 'mg_web', 'mg_reference', 'mg_ref', 'mg_name',
                'mg_email', 'mg_phone', 'mg_address1', 'mg_address2', 'mg_city', 'mg_state_abbr',
                'mg_state', 'mg_zip'
            ];

            fieldNames.forEach(key => {
                if (fields[key] && typeof fields[key] === 'object' && 'value' in fields[key]) {
                    profileData[key] = fields[key].value;
                }
            });

            formData.append('profileData', JSON.stringify(profileData));
        }

        fetch('<?php echo $url_base; ?>pages/publications.php?primaryColor=' + encodeURIComponent(primaryColor) + '&isAuthorMode=' + isAuthorMode + '&t=' + Date.now(), {
                method: 'POST',
                body: formData,
                cache: 'no-cache'
            })
            .then(response => {
                return response.text();
            })
            .then(data => {
                document.getElementById('publications').innerHTML = data;

                // Fix Legacy Structure warning text color after content is loaded
                setTimeout(() => {
                    const legacyWarnings = document.querySelectorAll('.legacy-warning-text-override');

                    legacyWarnings.forEach((element) => {
                        // Force the color using multiple methods
                        element.style.setProperty('color', primaryColor, 'important');
                        element.style.color = primaryColor;
                    });
                }, 100);

                const checkboxes = document.querySelectorAll('.pub-checkbox');
                checkboxes.forEach(checkbox => {
                    checkbox.addEventListener('change', function() {
                        if (this.checked) {
                            checkboxes.forEach(cb => { // Uncheck all other checkboxes
                                if (cb !== this) {
                                    cb.checked = false;
                                }
                            });

                            const pubContainer = this.closest('.pub-container');
                            if (pubContainer) {
                                sel_pub_div = pubContainer; // The main container div itself
                                sel_pub_ID = pubContainer.dataset.pubId;
                                sel_pub_name = pubContainer.dataset.pubTitle; // This is the display name/title

                                // Smart path resolution: Use author-based structure if available, otherwise legacy
                                const pathType = pubContainer.dataset.pathType || 'legacy';
                                const templatePath = pubContainer.dataset.templatePath || '';
                                const authorId = pubContainer.dataset.authorId || '';

                                // Use template folder path directly (no library subfolder)
                                sel_pub_folder = pubContainer.dataset.templateFolderPath;

                                sel_pub_filename = pubContainer.dataset.templateFilename; // e.g., Title.md

                                // Base name for the USER'S generated document folder (from pub_filename)
                                sel_pub_generated_folder = pubContainer.dataset.generatedDocFolderBase || sel_pub_name.replace(/[^a-zA-Z0-9]/g, '_');
                                // Construct the folder path where the user's generated document will be saved
                                // Assuming 'documents_area' is defined in PHP and available to JS, or construct as needed.
                                // For now, let's assume gen_doc_folder is set later in genDoc2 using sel_pub_ID and sel_pub_name
                                // This specific construction is better done in genDoc2 where assn_ID is confirmed.

                                document.getElementById('pubGenErrMsg').innerHTML = "";

                                // Show and populate the Publication Properties form (author-mode only)
                                if (typeof showPublicationPropertiesForm === 'function') {
                                    showPublicationPropertiesForm(pubContainer);
                                }
                            } else {
                                console.error("Could not find parent .pub-container for selected checkbox.");
                                // Reset global vars if container not found
                                sel_pub_div = "";
                                sel_pub_ID = "";
                                sel_pub_name = "";
                                sel_pub_folder = "";
                                sel_pub_filename = "";
                                sel_pub_generated_folder = "";
                            }
                        } else {
                            sel_pub_div = "";
                            sel_pub_ID = "";
                            sel_pub_name = "";
                            sel_pub_folder = "";
                            sel_pub_filename = "";
                            sel_pub_generated_folder = "";

                            // Hide the Publication Properties form (author-mode only)
                            if (typeof hidePublicationPropertiesForm === 'function') {
                                hidePublicationPropertiesForm();
                            }
                        }
                    });
                });

                // Check profile status after publications are loaded
                updateTemplateAvailability();
            })
            .catch(error => console.error('Error loading publications:', error));
    }

    // Use existing isProfileComplete variable to check if profile is complete
    function updateTemplateAvailability() {
        // Use the existing isProfileComplete variable from profiler_form.php
        const profileComplete = typeof isProfileComplete !== 'undefined' ? isProfileComplete : false;

        const warningIcon = document.getElementById('profileWarningIcon');
        const warningMessage = document.getElementById('profileWarningMessage');
        const checkboxes = document.querySelectorAll('.pub-checkbox');

        if (!profileComplete) {
            // Show warning
            if (warningIcon) warningIcon.style.display = 'inline';
            if (warningMessage) warningMessage.style.display = 'inline';

            // Disable all checkboxes
            checkboxes.forEach(checkbox => {
                checkbox.disabled = true;
                checkbox.checked = false;
                // Add visual styling to show disabled state
                const container = checkbox.closest('.pub-container');
                if (container) {
                    container.style.opacity = '0.6';
                    container.style.pointerEvents = 'none';
                }
            });
        } else {
            // Hide warning
            if (warningIcon) warningIcon.style.display = 'none';
            if (warningMessage) warningMessage.style.display = 'none';

            // Enable all checkboxes
            checkboxes.forEach(checkbox => {
                checkbox.disabled = false;
                // Remove visual styling
                const container = checkbox.closest('.pub-container');
                if (container) {
                    container.style.opacity = '1';
                    container.style.pointerEvents = 'auto';
                }
            });
        }
    }

    async function genDoc() { // Prepare to generate document
        genErrNum = 0; // Reset # error messages

        if (sel_pub_folder.length === 0 || sel_pub_filename.length === 0) {
            updateErrorMessage("No publication selected.");
            return;
        }
        if (sel_pub_div && sel_pub_div.classList.contains("error_div")) { // Check sel_pub_div exists
            updateErrorMessage("Selected publication template has errors. Please contact the author.");
            return;
        }
        if (document.getElementById('pubGenErrMsg').innerHTML.length > 0) { // If any template error message
            document.getElementById('pubGenErrMsg').innerHTML = ""; // Clear any template error message
        }
        // --- Show the dialog ---
        showDialog({
            modal: true,
            title: 'NO WARRANTY OF ANY KIND',
            dialogMsg: "<span>Documents created here are provided AS-IS, with no representation of fitness or suitability for any purpose. Laws governing operation of community associations are determined by locale, are subject to change and each association is unique. Therefore, while some elements of these documents may be customized, only an attorney specializing in community association law can advise you regarding modifications needed for your association and these documents must not be distributed or used without such review. In use of any such document, you agree to hold harmless any party from any claim of damage or liability.</span>",
            buttons: [{
                class: "dialog-button button-default", // Make Agree default
                text: "Agree",
                // --- Add parentheses to CALL the function ---
                onClick: "agreeAction()"
            }, {
                class: "dialog-button",
                text: "Disagree",
                onClick: "closeDialog(event); registerAgree(false); clearProcessingState();"
            }]
        });
    }

    // Generate document
    async function genDoc1(sel_pub_folder_param, sel_pub_filename_param, newDocWindow_param) { // Use distinct parameter names
        if (newDocWindow_param && newDocWindow_param.closed) {
            console.warn("genDoc1: Document window is closed or invalid.");
            return;
        }
        // Use the parameters passed to the function
        if (sel_pub_folder_param && sel_pub_folder_param.length > 0 && sel_pub_filename_param && sel_pub_filename_param.length > 0) {

            // STEP 1: Copy entire template directory BEFORE processing
            // This ensures include() statements can find all necessary files
            const assn_ID = fields.assn_ID.value;
            // Use the pre-calculated folder name from pub_filename
            const templateFolderName = sel_pub_generated_folder;

            // Get author ID from the publication container with checked checkbox
            const checkedCheckbox = document.querySelector('.pub-checkbox:checked');
            const pubContainer = checkedCheckbox?.closest('.pub-container');
            const authorId = pubContainer?.dataset.authorId || '1';

            console.log(`Step 1: Copying template directory: ${templateFolderName} from author: ${authorId}`);

            const copyTemplateDirectory = async (overwrite = false) => {
                const copyFormData = new FormData();
                copyFormData.append('action', 'copyTemplateDirectory');
                copyFormData.append('assn_ID', assn_ID);
                copyFormData.append('templateFolderName', templateFolderName);
                copyFormData.append('authorId', authorId);
                if (overwrite) {
                    copyFormData.append('overwrite', 'true');
                }

                const copyResponse = await fetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: copyFormData
                });

                return await copyResponse.json();
            };

            try {
                let copyResult = await copyTemplateDirectory(false);

                // If directory already exists, ask user what to do
                if (!copyResult.success && copyResult.message.includes('already exists')) {
                    // DON'T open the document window yet - just show dialog

                    // Show dialog to user
                    await new Promise((resolve, reject) => {
                        // Create a temporary function for the Replace button
                        window.tempReplaceExisting = async function(event) {
                            // Close dialog immediately to provide feedback
                            closeDialog(event);

                            // Show processing message
                            const processingMsg = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> Processing...</span>';
                            updateErrorMessage(processingMsg);
                            document.getElementById('pubGenErrMsgTop').innerHTML = processingMsg;

                            // Try again with overwrite flag
                            try {
                                copyResult = await copyTemplateDirectory(true);
                                if (!copyResult.success) {
                                    reject(new Error(copyResult.message));
                                } else {
                                    resolve();
                                }
                            } catch (err) {
                                reject(err);
                            }
                            // Clean up temporary function
                            delete window.tempReplaceExisting;
                            delete window.tempCancelCreate;
                        };

                        window.tempCancelCreate = function(event) {
                            closeDialog(event);
                            // Clean up temporary functions before rejecting
                            delete window.tempReplaceExisting;
                            delete window.tempCancelCreate;
                            reject(new Error('User cancelled document creation'));
                        };

                        showDialog({
                            modal: true,
                            title: 'Directory Already Exists',
                            dialogMsg: `<p>A document folder named "<strong>${templateFolderName}</strong>" already exists in your documents area.</p><p>Do you want to replace it with a fresh copy from the template?</p><p><em>Note: This will delete the existing folder and all its contents.</em></p>`,
                            buttons: [{
                                class: "dialog-button button-danger",
                                text: "Replace Existing",
                                onClick: "tempReplaceExisting(event)"
                            }, {
                                class: "dialog-button",
                                text: "Cancel",
                                onClick: "tempCancelCreate(event)"
                            }]
                        });

                        // Aggressively ensure dialog has focus - repeat multiple times to override window focus stealing
                        setTimeout(() => {
                            const dialog = document.getElementById('modal_dialog');
                            if (dialog) {
                                dialog.focus();
                                // Also try focusing the first button
                                const firstButton = dialog.querySelector('button.dialog-button');
                                if (firstButton) {
                                    firstButton.focus();
                                }
                            }
                        }, 150);

                        setTimeout(() => {
                            const dialog = document.getElementById('modal_dialog');
                            if (dialog) {
                                const firstButton = dialog.querySelector('button.dialog-button');
                                if (firstButton) {
                                    firstButton.focus();
                                }
                            }
                        }, 300);
                    });
                } else if (!copyResult.success) {
                    throw new Error("Failed to copy template directory: " + copyResult.message);
                }

                Logger.verbose("✅ Template directory copied successfully:", copyResult.folderName);

                // NOW resize, reposition, and populate the window (debug-only)
                if (newDocWindow_param && !newDocWindow_param.closed) {
                    const width = parseInt(window.innerWidth * 0.9);
                    const height = parseInt(window.innerHeight * 0.9);
                    const left = parseInt((window.innerWidth - width) / 2);
                    const top = parseInt((window.innerHeight - height) / 2);

                    // Resize and move window to proper position with retry for reliability
                    const resizeWindow = () => {
                        try {
                            newDocWindow_param.resizeTo(width, height);
                            newDocWindow_param.moveTo(left, top);
                            console.log(`Window resized to ${width}x${height} at position ${left},${top}`);
                        } catch (e) {
                            console.error("Error resizing window:", e);
                        }
                    };

                    // Initial resize
                    resizeWindow();

                    // Retry resize after a short delay to overcome timing issues
                    setTimeout(resizeWindow, 100);
                    setTimeout(resizeWindow, 300);

                    try {
                        newDocWindow_param.document.write(`<html><head><title>Document Generation</title><style>/* Basic styles */ body { font-family: sans-serif; } .genHeader { padding: 10px; background-color: #f0f0f0; } .genContent { padding: 10px; }</style></head><body><div class="genHeader"><h3 id="genStatusHdg">Loading Template...</h3><span id="genStatus">Processing template file: ${sel_pub_filename_param}...</span></div><div id="genDoc" class="genContent"></div></body></html>`);
                    } catch (e) {
                        console.error("Error writing initial content to newDocWindow_param:", e);
                        showAlert("Could not write to the document generation window. It might have been closed.", "Window Error", "error");
                        return;
                    }
                }

            } catch (copyError) {
                console.error("Error copying template directory:", copyError);
                try {
                    if (newDocWindow_param && !newDocWindow_param.closed) {
                        newDocWindow_param.close();
                    }
                } catch (e) {
                    console.error("Error closing document window:", e);
                }
                if (copyError.message === 'User cancelled document creation') {
                    // User chose not to overwrite — silently reset so they can try again.
                    clearProcessingState();
                } else {
                    // Genuine error — show message and reset UI.
                    clearProcessingState();
                    updateErrorMessage(`Failed to copy template: ${copyError.message}`);
                }
                return;
            }

            // STEP 2: Now fetch template from USER'S copied directory (not from publications)
            // This way include() statements will resolve from the user's directory
            const userTemplatePath = `/docs_factory/userfiles/${assn_ID}/documents/${templateFolderName}/`;

            // Try to fetch the template file with fallback mechanism
            const tryFetchTemplate = async (primaryUrl, fallbackUrl = null) => {
                try {
                    console.log(`Attempting to fetch template from: ${primaryUrl}`);
                    const response = await fetch(primaryUrl);
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                    if (response.ok) {
                        return response;
                    } else if (fallbackUrl && response.status === 404) {
                        console.warn(`⚠ Primary URL failed (404), trying fallback: ${fallbackUrl}`);
                        const fallbackResponse = await fetch(fallbackUrl);
                        if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                        if (fallbackResponse.ok) {
                            return fallbackResponse;
                        } else {
                            throw new Error(`HTTP error! Primary: ${response.status} for ${primaryUrl}, Fallback: ${fallbackResponse.status} for ${fallbackUrl}`);
                        }
                    } else {
                        throw new Error(`HTTP error! status: ${response.status} for ${primaryUrl}`);
                    }
                } catch (fetchError) {
                    if (fallbackUrl && !fetchError.message.includes('fallback')) {
                        console.warn(`⚠ Primary fetch failed, trying fallback: ${fallbackUrl}`);
                        try {
                            const fallbackResponse = await fetch(fallbackUrl);
                            if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                            if (fallbackResponse.ok) {
                                return fallbackResponse;
                            }
                        } catch (fallbackError) {
                            console.error(`Both primary and fallback failed:`, {
                                primary: fetchError.message,
                                fallback: fallbackError.message
                            });
                        }
                    }
                    throw fetchError;
                }
            };

            // Use direct file access - config.php path functions ensure proper URLs
            Logger.debug('userTemplatePath =', userTemplatePath);
            Logger.debug('sel_pub_filename_param =', sel_pub_filename_param);

            // Fetch template file from USER'S copied directory
            const templateUrl = encodeURI(userTemplatePath + sel_pub_filename_param);

            tryFetchTemplate(templateUrl, null)
                .then(response => {
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");
                    if (!response.ok) throw new Error(`HTTP error! status: ${response.status} for ${templateUrl}`);
                    return response.text();
                })
                .then(data => {
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                    if (data.length > 0) {
                        // Pass the USER'S template folder path (where files were copied)
                        // This ensures include() statements resolve from the user's directory
                        genDoc2(userTemplatePath, data, newDocWindow_param);
                    } else {
                        throw new Error("Template file is empty: " + sel_pub_filename_param);
                    }
                })
                .catch(error => {
                    console.error(`Error loading file "${sel_pub_filename_param}" or processing:`, error);
                    const errorMsg = `Error loading template "${sel_pub_filename_param}": ${error.message}.`;
                    document.getElementById('pubGenErrMsg').innerHTML = errorMsg;

                    // Clear processing state
                    clearProcessingState();

                    try {
                        if (newDocWindow_param && !newDocWindow_param.closed) {
                            newDocWindow_param.document.getElementById('genStatusHdg').innerHTML = "Error";
                            newDocWindow_param.document.getElementById('genStatus').innerHTML = errorMsg;
                        }
                    } catch (e) {
                        console.error("Error updating newDocWindow_param status:", e);
                    }
                });
        } else {
            const msg = "No publication selected, or path/filename is missing for genDoc1.";
            document.getElementById('pubGenErrMsg').innerHTML = msg;
            try {
                if (newDocWindow_param && !newDocWindow_param.closed) {
                    newDocWindow_param.document.getElementById('genStatusHdg').innerHTML = "Error";
                    newDocWindow_param.document.getElementById('genStatus').innerHTML = msg;
                }
            } catch (e) {
                console.error("Error updating newDocWindow_param status:", e);
            }
        }
    }
    async function genDoc2(current_template_folder_path, template_file_content, docWindow_param, authorModeOptions = null) {

        // Enhanced mode detection - check for Test Publish (author mode) or normal template test (dev mode)
        const templateTestMode = (typeof isTemplateTest !== 'undefined' && isTemplateTest === true) || sel_pub_ID === "test_template";
        const isAuthorModeTestPublish = authorModeOptions?.isAuthorMode || false;
        const selectedProfile = authorModeOptions?.selectedProfile || null;
        const validationMode = authorModeOptions?.validationMode || false;
        const requireDocWindow = (window?.HOA_CONFIG?.debug === true);

        // Provide generation context to expression evaluation/Symfony processing.
        // This is consumed by insert() overlay logic when enabled.
        const assnIdForGeneration = (typeof fields !== 'undefined' && fields?.assn_ID?.value) ? fields.assn_ID.value : '';
        const aiEnhanceEnabled = (typeof window.isCreateAiEnhanceEnabled === 'function') ? !!window.isCreateAiEnhanceEnabled() : false;
        const generationRunId = `${new Date().toISOString().replace(/[:.]/g, '-')}-${Math.random().toString(36).slice(2, 8)}`;
        const derivedFolderFromPath = (() => {
            const m = String(current_template_folder_path || '').match(/\/documents\/([^/]+)\/?$/);
            return m && m[1] ? m[1] : '';
        })();
        const generatedFolderForRun = sel_pub_generated_folder || derivedFolderFromPath || '';
        window._createDocGenerationContext = {
            assn_id: assnIdForGeneration,
            generated_doc_folder: generatedFolderForRun,
            create_ai_enhance_enabled: aiEnhanceEnabled,
            is_author_mode_test_publish: !!isAuthorModeTestPublish,
            generation_run_id: generationRunId,
            mode: isAuthorModeTestPublish ? 'author_test_publish' : 'normal_create_document',
            // Default to cache-friendly behavior for responsiveness.
            // Can be toggled on manually during focused overlay diagnostics.
            force_overlay_refresh: false,
            // Evaluate/report all records, but default to cache-first for speed.
            // Server-configured default can be overridden via HOA_CONFIG.overlayRefreshBudget.
            // 0=cache-first, >0=refresh first N inserts, -1=refresh all inserts.
            overlay_refresh_budget: Number(window?.HOA_CONFIG?.overlayRefreshBudget ?? <?php echo (int)$overlay_refresh_budget_default; ?>),
            // Centralized switch for detailed report traces.
            report_trace: <?php echo $generation_report_detailed_trace_enabled ? 'true' : 'false'; ?>
        };
        const governingOverlayActive = aiEnhanceEnabled && !isAuthorModeTestPublish;

        // Reset run-scoped expression evaluation stats (populated by
        // evaluateExpression in profiler_form.php).
        window._expressionEvalStats = {
            total: 0,
            methodCounts: {},
            failed: 0,
            insertTotal: 0,
            insertMethodCounts: {},
            legalExistsTotal: 0,
            legalExistsMethodCounts: {},
            legalVersionTotal: 0,
            legalVersionMethodCounts: {}
        };

        // Accumulator for attorney-readable end-of-report summary.
        window._insertAttorneySummary = [];

        // Guarantee report artifact visibility for this run, even when no
        // insert() overlays execute.
        if (governingOverlayActive && assnIdForGeneration && generatedFolderForRun) {
            try {
                const stubData = new FormData();
                stubData.append('action', 'createGenerationReportStub');
                stubData.append('assn_ID', assnIdForGeneration);
                stubData.append('generated_doc_folder', generatedFolderForRun);
                stubData.append('generation_run_id', generationRunId);
                stubData.append('mode', 'normal_create_document');

                const stubResponse = await fetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: stubData
                });

                let stubResult = null;
                try {
                    stubResult = await stubResponse.json();
                } catch (parseErr) {
                    stubResult = null;
                }

                if (!stubResponse.ok || !stubResult || stubResult.success !== true) {
                    const reason = (stubResult && stubResult.error) ? stubResult.error : `HTTP ${stubResponse.status}`;
                    console.warn('Generation report stub not created:', reason);
                    window._createDocGenerationContext.report_stub_error = reason;
                } else {
                    window._createDocGenerationContext.report_stub_path = stubResult.report_path || '';
                    window._createDocGenerationContext.report_stub_created = !!stubResult.created;
                    console.log('Generation report stub ready:', stubResult.report_path || '(no path returned)');

                    // Force a first trace event directly from generation flow so
                    // report usefulness does not depend on later evaluator paths.
                    const traceData = new FormData();
                    traceData.append('action', 'appendGenerationReportTrace');
                    traceData.append('assn_ID', assnIdForGeneration);
                    traceData.append('generated_doc_folder', generatedFolderForRun);
                    traceData.append('generation_run_id', generationRunId);
                    traceData.append('mode', 'normal_create_document');
                    traceData.append('trace_stage', 'genDoc2_startup');
                    traceData.append('trace_payload', JSON.stringify({
                        selected_publication_folder: sel_pub_folder || '',
                        selected_publication_filename: sel_pub_filename || '',
                        template_folder_name: sel_pub_generated_folder || '',
                        derived_folder_from_path: derivedFolderFromPath,
                        current_template_folder_path: current_template_folder_path || '',
                        ai_enhance_enabled: aiEnhanceEnabled,
                        governing_overlay_active: governingOverlayActive,
                        is_author_mode_test_publish: !!isAuthorModeTestPublish
                    }));

                    const traceResp = await fetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: traceData
                    });

                    if (!traceResp.ok) {
                        console.warn('Generation report trace append failed with HTTP status:', traceResp.status);
                    }
                }
            } catch (stubError) {
                console.warn('Could not create generation report stub:', stubError);
                window._createDocGenerationContext.report_stub_error = stubError?.message || String(stubError);
            }
        }

        // Check document window requirements - Author Mode Test Publish doesn't need a window
        if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
            console.warn("genDoc2: Document window closed or invalid at entry.");
            document.getElementById('pubGenErrMsg').innerHTML = "Document generation cancelled: Window closed.";
            return {
                success: false,
                errorType: 'WINDOW_CLOSED',
                message: 'Document generation cancelled: Window closed.'
            };
        }

        let docDisplayElement;
        try {
            // Initial setup of the document window - skip for Author Mode Test Publish
            const windowTitle = templateTestMode ? "Template Test - Development Mode" : `Creating new document, "${sel_pub_name}"`;

            if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                docWindow_param.document.getElementById('genStatusHdg').innerHTML = windowTitle;
                docWindow_param.document.getElementById('genStatus').innerHTML = templateTestMode ? "Testing template..." : "Template loaded...";
                if (!templateTestMode) {
                    const overlayMsg = governingOverlayActive ?
                        'Governing-doc overlay checks enabled (AIEnhance on).' :
                        'Governing-doc overlay checks disabled for this run.';
                    docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#555; font-size:0.95em;">${overlayMsg}</span>`;

                    if (governingOverlayActive) {
                        const reportPath = window._createDocGenerationContext?.report_stub_path || '';
                        const reportErr = window._createDocGenerationContext?.report_stub_error || '';
                        if (reportPath) {
                            docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#555; font-size:0.9em;">Report file: ${reportPath}</span>`;
                        } else if (reportErr) {
                            docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#b94a48; font-size:0.9em;">Report file setup warning: ${reportErr}</span>`;
                        }
                    }
                }

                // Add dev notice for template testing
                if (templateTestMode) {
                    const existingContent = docWindow_param.document.body.innerHTML;
                    const devNotice = `
                    <div style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 10px; margin: 15px; border-radius: 4px;">
                        <strong>Development Mode:</strong> Testing template with current profile data. 
                        This simulates the document generation process.
                    </div>
                `;
                    docWindow_param.document.body.innerHTML = existingContent.replace('<div id="genDoc" class="genContent">', devNotice + '<div id="genDoc" class="genContent">');
                }

                docDisplayElement = docWindow_param.document.getElementById('genDoc');
                if (!docDisplayElement) {
                    throw new Error("Could not find #genDoc element in the new window.");
                }
            } else if (isAuthorModeTestPublish) {
                // Author Mode Test Publish doesn't need a popup window - validation only
                console.log("🎭 Author Mode Test Publish: Skipping window setup, validation mode only");
            }
        } catch (error) {
            console.error("Error initializing document window in genDoc2:", error);
            if (!templateTestMode && !isAuthorModeTestPublish) {
                showAlert("Error accessing the document generation window. It might have been closed or failed to load correctly.", "Window Access Error", "error");
                if (docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.close();
                    } catch (e) {
                        /* ignore */
                    }
                }
            }
            return {
                success: false,
                errorType: 'WINDOW_INITIALIZATION_ERROR',
                message: 'Error initializing document window: ' + error.message
            };
        }

        let currentTextContent = template_file_content;
        let includesProcessed = false;
        let includeExpansionsCount = 0;
        const passExpressionSummaries = [];
        genErrors = []; // Reset errors for this generation
        filesWithErrors = []; // Reset files with errors
        genErrNum = 0; // Reset error count

        // Enhanced error tracking for author mode Test Publish validation
        const errorTracker = {
            includeErrors: [],
            expressionErrors: [],
            totalErrors: 0,
            isAuthorMode: isAuthorModeTestPublish,
            validationMode: validationMode,
            selectedProfile: selectedProfile
        };

        // Author Mode: Load selected test profile if provided
        if (isAuthorModeTestPublish && selectedProfile) {
            console.log(`🎭 Author Mode: Processing template with test profile: ${selectedProfile.filename || 'Selected Profile'}`);

            // Note: Profile loading integration would happen here
            // The actual profile data should already be loaded in the global fields object
            // by the Test Publish system before calling genDoc2()
        }

        var regex = /\$\{include\(([^)]+)\)\s*\}/g;
        var matches;

        // 🚨 PRE-VALIDATION: Validate base template before include processing
        // This catches errors in the main template file (like {assn_namex}) before includes
        if (isAuthorModeTestPublish && validationMode) {
            console.log('🔍 PRE-VALIDATION: Checking base template for errors before include processing...');

            try {
                // 🔧 IMPORTANT: Remove include patterns before validation to prevent them from being evaluated
                // Include patterns should be processed by genDoc2's pattern matching, not expression evaluation
                let contentForPreValidation = currentTextContent;

                // Temporarily replace include patterns with safe placeholders
                const includePatterns = [];
                const includeRegex = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/g;
                let match;
                let placeholderIndex = 0;

                while ((match = includeRegex.exec(currentTextContent)) !== null) {
                    const placeholder = `__INCLUDE_PLACEHOLDER_${placeholderIndex}__`;
                    includePatterns.push({
                        placeholder,
                        original: match[0]
                    });
                    contentForPreValidation = contentForPreValidation.replace(match[0], placeholder);
                    placeholderIndex++;
                }

                console.log(`🔧 PRE-VALIDATION: Temporarily replaced ${includePatterns.length} include patterns with placeholders`);

                // Use the same expression evaluation system to check base template
                const preValidationResult = await resolveExpressions(contentForPreValidation);

                // Check if any validation errors were generated during pre-validation
                if (genErrNum > 0) {
                    console.log(`🚨 PRE-VALIDATION: Found ${genErrNum} errors in base template`);

                    // Track pre-validation errors in the error tracker
                    for (let i = 1; i <= genErrNum; i++) {
                        if (genErrors[i]) {
                            errorTracker.expressionErrors.push({
                                pass: 'base-template',
                                error: genErrors[i].error || genErrors[i],
                                expression: genErrors[i].expression || 'unknown',
                                location: 'base template file'
                            });
                            errorTracker.totalErrors++;
                        }
                    }

                    const baseErrorSummary = errorTracker.expressionErrors
                        .slice(0, 3)
                        .map((e, idx) => {
                            const err = e.error || 'Unknown expression error';
                            const expr = e.expression && e.expression !== 'unknown' ? ` [expr: ${e.expression}]` : '';
                            return `${idx + 1}) ${err}${expr}`;
                        })
                        .join(' | ');

                    // Return validation failure immediately - don't process includes
                    return {
                        success: false,
                        errorType: 'TEMPLATE_VALIDATION_FAILED',
                        errors: errorTracker,
                        redirectToTestDebug: true,
                        message: `Base template has ${genErrNum} errors. Please fix errors in the main template file before processing includes.${baseErrorSummary ? ' Details: ' + baseErrorSummary : ''}`,
                        includeErrors: errorTracker.includeErrors,
                        expressionErrors: errorTracker.expressionErrors
                    };
                }

                console.log('✅ PRE-VALIDATION: Base template passed validation');

                // Reset error counters for include processing
                genErrNum = 0;
                genErrors = [];

            } catch (preValidationError) {
                console.error('❌ PRE-VALIDATION: Failed to validate base template:', preValidationError);
                errorTracker.expressionErrors.push({
                    pass: 'base-template',
                    error: preValidationError.message,
                    location: 'base template validation'
                });
                errorTracker.totalErrors++;

                return {
                    success: false,
                    errorType: 'TEMPLATE_VALIDATION_FAILED',
                    errors: errorTracker,
                    message: `Base template validation failed: ${preValidationError.message}`,
                    includeErrors: errorTracker.includeErrors,
                    expressionErrors: errorTracker.expressionErrors
                };
            }
        }

        // --- Multi-pass processing for includes and expressions ---
        // Continue processing until no more includes or expressions are found
        let processedContent = currentTextContent;
        let passNumber = 1;
        const maxPasses = 10; // Prevent infinite loops

        while (passNumber <= maxPasses) {
            console.log(`🔄 Processing pass ${passNumber}: checking for includes and expressions`);
            let contentChanged = false;

            // 🔄 CRITICAL FIX: Reset included files registry at start of each pass
            // This prevents requireOnce() function calls during expression evaluation from
            // returning empty strings when files have already been marked as included
            if (typeof resetIncludedFiles === 'function') {
                resetIncludedFiles();
                console.log(`🔄 Pass ${passNumber}: Reset included files registry`);
            } else {
                window._includedFiles = new Set();
                console.log(`🔄 Pass ${passNumber}: Manually reset included files registry (fallback)`);
            }

            // --- Pass A: Process File Includes ---
            try {
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatus').innerHTML = `Pass ${passNumber}: Processing includes...`;
                }

                let includesFoundThisPass = false;
                // Support both legacy ${include(...)} and new {requireOnce(...)}, {include(...)}, {require(...)} syntax
                regex = /(?:\$\{include\(([^)]+)\)\s*\}|\{(include|includeOnce|require|requireOnce)\(([^)]+)\)\s*\})/g;

                // Debug: Log content being searched
                console.log(`🔍 DEBUG: Pass ${passNumber} - Searching for includes in content (${processedContent.length} chars)`);
                console.log(`🔍 DEBUG: Content preview: ${processedContent.substring(0, 200)}`);
                console.log(`🔍 DEBUG: Content includes "requireOnce": ${processedContent.includes('requireOnce')}`);

                while ((matches = regex.exec(processedContent)) !== null) {
                    if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
                        throw new Error("Document window closed during include processing.");
                    }
                    includesFoundThisPass = true;
                    const fullMatch = matches[0];
                    // matches[1] is for legacy ${include(...)} syntax
                    // matches[3] is for new {requireOnce(...)} etc syntax
                    let filePath = (matches[1] || matches[3]).trim().replace(/^['"]|['"]$/g, '');
                    const includeFunction = matches[2] || 'include'; // The function name (include, requireOnce, etc.)

                    console.log(`📥 Processing ${includeFunction}("${filePath}")`);

                    try {
                        if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                            docWindow_param.document.getElementById('genStatus').innerHTML = `Pass ${passNumber}: Processing ${includeFunction}: ${filePath}...`;
                        }

                        // Properly await the getFile call
                        const result = await getFile(current_template_folder_path + filePath);
                        processedContent = processedContent.replace(fullMatch, result);
                        includesProcessed = true;
                        includeExpansionsCount++;
                        contentChanged = true;
                        regex.lastIndex = 0; // Reset regex index after modification
                        console.log(`✅ ${includeFunction} processed: ${filePath} (${result.length} chars)`);
                        break; // Process one include at a time, then restart the loop
                    } catch (includeError) {
                        let errorMsg = `Unable to find or load included file: ${filePath}. Error: ${includeError.message}`;
                        console.error(`Error processing ${includeFunction}:`, includeError);
                        processedContent = processedContent.replace(fullMatch, `\n**[Error ${++genErrNum}: Failed to ${includeFunction} file: ${filePath}]**\n`);
                        genErrors.push(`Failed to ${includeFunction} file: ${filePath} - ${includeError.message}`);

                        // Enhanced error tracking for author mode
                        if (errorTracker.isAuthorMode) {
                            errorTracker.includeErrors.push({
                                filePath: filePath,
                                error: includeError.message,
                                fullMatch: fullMatch
                            });
                            errorTracker.totalErrors++;
                        }
                        regex.lastIndex = 0;
                    }
                }

                if (includesFoundThisPass) {
                    console.log(`🔄 Pass ${passNumber}: Found and processed includes`);
                } else {
                    console.log(`🔄 Pass ${passNumber}: No includes found`);
                }

            } catch (error) {
                console.error(`Error during include processing pass ${passNumber}:`, error);
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:red;">Critical error during include processing: ${error.message}</span>`;
                    } catch (e) {
                        /* ignore */
                    }
                }
            }

            // --- Pass B: Process Expressions ---
            try {
                // Check if document window is available for status updates (but allow template test mode and author mode to proceed)
                if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
                    throw new Error("Document window closed before resolving expressions.");
                }

                // Snapshot expression-state before resolution so insert() activity
                // is visible even when expressions are fully consumed.
                const preResolveContent = String(processedContent || '');
                const preInsertMatches = preResolveContent.match(/\{\s*insert\s*\(/gi) || [];
                const preLegalExistsMatches = preResolveContent.match(/\{\s*legalExists\s*\(/gi) || [];
                const preLegalVersionMatches = preResolveContent.match(/\{\s*legalVersion\s*\(/gi) || [];
                const preInsertTopics = [];
                const insertTopicRegex = /\{\s*insert\s*\(\s*"([^"]+)"/gi;
                let insertTopicMatch;
                while ((insertTopicMatch = insertTopicRegex.exec(preResolveContent)) !== null) {
                    if (insertTopicMatch[1]) {
                        preInsertTopics.push(insertTopicMatch[1]);
                    }
                    if (preInsertTopics.length >= 40) {
                        break;
                    }
                }

                passExpressionSummaries.push({
                    pass_number: passNumber,
                    content_length_pre_resolution: preResolveContent.length,
                    insert_occurrences_pre_resolution: preInsertMatches.length,
                    legal_exists_occurrences_pre_resolution: preLegalExistsMatches.length,
                    legal_version_occurrences_pre_resolution: preLegalVersionMatches.length,
                    insert_topics_detected_pre_resolution: preInsertTopics,
                });

                // Update status for both normal mode and template author mode
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    const phaseMsg = governingOverlayActive ?
                        `Resolving expressions and governing-document overlays...` :
                        `Resolving expressions...`;
                    docWindow_param.document.getElementById('genStatus').innerHTML = phaseMsg;
                }

                // Provide eval loop with live status context so it can report
                // per-insert progress (e.g., jurisdiction insert [n/total]).
                window._genStatusContext = {
                    docWindow: docWindow_param,
                    passNumber,
                    governingOverlayActive: governingOverlayActive,
                    isAuthorModeTestPublish: !!isAuthorModeTestPublish
                };

                const preExpressionContent = processedContent;
                textMarkup = await resolveExpressions(processedContent); // textMarkup is global

                // Collapse excessive blank runs globally after expression evaluation.
                // Markdown treats multiple blank lines as one paragraph break, and this prevents
                // visible gaps introduced by expression-only includes (e.g., let() blocks).
                const beforeWhitespaceNormalization = textMarkup;
                textMarkup = textMarkup.replace(/(?:\r?\n[ \t]*){3,}/g, '\n\n');
                if (textMarkup !== beforeWhitespaceNormalization) {
                    console.log(`🧹 Pass ${passNumber}: Collapsed excessive blank lines`);
                }

                if (textMarkup !== preExpressionContent) {
                    processedContent = textMarkup;
                    contentChanged = true;
                    console.log(`🔄 Pass ${passNumber}: Expressions processed and content changed`);
                } else {
                    console.log(`🔄 Pass ${passNumber}: No expression changes found`);
                }

                textDisplay = textMarkup; // textDisplay is global

                // Update completion status for both modes
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    const completionMsg = governingOverlayActive ?
                        `Pass ${passNumber}: Expression and governing-document overlay checks complete.` :
                        `Pass ${passNumber}: Expression resolution complete.`;
                    docWindow_param.document.getElementById('genStatus').innerHTML = completionMsg;
                }
            } catch (error) {
                console.error(`Error resolving expressions pass ${passNumber}:`, error);
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:red;">Error resolving expressions: ${error.message}</span>`;
                    } catch (e) {
                        /* ignore */
                    }
                }
                genErrors.push(`Error during expression resolution: ${error.message}`);
                genErrNum++;

                // Enhanced error tracking for author mode
                if (errorTracker.isAuthorMode) {
                    errorTracker.expressionErrors.push({
                        pass: passNumber,
                        error: error.message
                    });
                    errorTracker.totalErrors++;
                }
            }

            // Check if we should continue to next pass
            if (!contentChanged) {
                console.log(`✅ Processing complete after ${passNumber} passes - no more changes found`);
                break;
            } else if (passNumber === maxPasses) {
                console.warn(`⚠️ Maximum passes (${maxPasses}) reached - stopping to prevent infinite loop`);
                break;
            }

            passNumber++;
        }

        // Report-first diagnostics: summarize what happened in the include +
        // expression phase, including insert/legal token detection.
        if (governingOverlayActive && assnIdForGeneration && generatedFolderForRun) {
            try {
                const initialInsertCount = (String(template_file_content || '').match(/\{\s*insert\s*\(/gi) || []).length;
                const initialLegalExistsCount = (String(template_file_content || '').match(/\{\s*legalExists\s*\(/gi) || []).length;
                const initialLegalVersionCount = (String(template_file_content || '').match(/\{\s*legalVersion\s*\(/gi) || []).length;
                const maxInsertPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.insert_occurrences_pre_resolution || 0))) : 0;
                const maxLegalExistsPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.legal_exists_occurrences_pre_resolution || 0))) : 0;
                const maxLegalVersionPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.legal_version_occurrences_pre_resolution || 0))) : 0;
                const unresolvedInsertCount = (String(textMarkup || '').match(/\{\s*insert\s*\(/gi) || []).length;
                const unresolvedLegalExistsCount = (String(textMarkup || '').match(/\{\s*legalExists\s*\(/gi) || []).length;
                const unresolvedLegalVersionCount = (String(textMarkup || '').match(/\{\s*legalVersion\s*\(/gi) || []).length;

                const methodCounts = {};
                const insertMethodCounts = {};
                const evalArray = Array.isArray(window.evalExpressionsArray) ? window.evalExpressionsArray : [];
                let insertExpressionsEvaluated = 0;

                evalArray.forEach(expr => {
                    const method = String(expr?.evaluationMethod || 'unknown');
                    methodCounts[method] = (methodCounts[method] || 0) + 1;

                    const inner = String(expr?.innerExpression || '');
                    if (/^\s*insert\s*\(/i.test(inner)) {
                        insertExpressionsEvaluated++;
                        insertMethodCounts[method] = (insertMethodCounts[method] || 0) + 1;
                    }
                });

                const persistentStats = (window && window._expressionEvalStats && typeof window._expressionEvalStats === 'object') ? window._expressionEvalStats : {};

                const traceData = new FormData();
                traceData.append('action', 'appendGenerationReportTrace');
                traceData.append('assn_ID', assnIdForGeneration);
                traceData.append('generated_doc_folder', generatedFolderForRun);
                traceData.append('generation_run_id', generationRunId);
                traceData.append('mode', 'normal_create_document');
                traceData.append('trace_stage', 'genDoc2_post_expression_pass');
                traceData.append('trace_payload', JSON.stringify({
                    pass_count_executed: Math.max(1, passNumber - 1),
                    include_expansions_count: includeExpansionsCount,
                    includes_processed: includesProcessed,
                    initial_insert_occurrences: initialInsertCount,
                    initial_legal_exists_occurrences: initialLegalExistsCount,
                    initial_legal_version_occurrences: initialLegalVersionCount,
                    max_insert_occurrences_pre_resolution_by_pass: maxInsertPreResolution,
                    max_legal_exists_occurrences_pre_resolution_by_pass: maxLegalExistsPreResolution,
                    max_legal_version_occurrences_pre_resolution_by_pass: maxLegalVersionPreResolution,
                    unresolved_insert_occurrences_after_resolution: unresolvedInsertCount,
                    unresolved_legal_exists_occurrences_after_resolution: unresolvedLegalExistsCount,
                    unresolved_legal_version_occurrences_after_resolution: unresolvedLegalVersionCount,
                    eval_method_counts: methodCounts,
                    insert_expressions_evaluated: insertExpressionsEvaluated,
                    insert_eval_method_counts: insertMethodCounts,
                    persistent_eval_stats: {
                        total: Number(persistentStats.total || 0),
                        failed: Number(persistentStats.failed || 0),
                        method_counts: persistentStats.methodCounts || {},
                        insert_total: Number(persistentStats.insertTotal || 0),
                        insert_method_counts: persistentStats.insertMethodCounts || {},
                        legal_exists_total: Number(persistentStats.legalExistsTotal || 0),
                        legal_exists_method_counts: persistentStats.legalExistsMethodCounts || {},
                        legal_version_total: Number(persistentStats.legalVersionTotal || 0),
                        legal_version_method_counts: persistentStats.legalVersionMethodCounts || {}
                    },
                    pass_expression_summaries: passExpressionSummaries,
                    gen_error_count: genErrNum,
                    gen_errors_preview: Array.isArray(genErrors) ? genErrors.slice(0, 5) : [],
                    files_with_errors_count: Array.isArray(filesWithErrors) ? filesWithErrors.length : 0,
                    files_with_errors: Array.isArray(filesWithErrors) ? filesWithErrors : [],
                    final_markup_length: String(textMarkup || '').length
                }));

                const traceResp = await fetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: traceData
                });

                if (!traceResp.ok) {
                    console.warn('Post-expression trace append failed with HTTP status:', traceResp.status);
                }

                // Attorney-readable summary of governing-doc overlay outcomes
                const summary = Array.isArray(window._insertAttorneySummary) ? window._insertAttorneySummary : [];
                if (summary.length > 0) {
                    const summaryData = new FormData();
                    summaryData.append('action', 'appendGenerationReportTrace');
                    summaryData.append('assn_ID', assnIdForGeneration);
                    summaryData.append('generated_doc_folder', generatedFolderForRun);
                    summaryData.append('generation_run_id', generationRunId);
                    summaryData.append('mode', 'normal_create_document');
                    summaryData.append('trace_stage', 'attorney_summary');
                    summaryData.append('trace_payload', JSON.stringify({
                        insert_outcomes: summary
                    }));
                    fetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: summaryData
                    });
                }
            } catch (traceError) {
                console.warn('Could not append post-expression trace event:', traceError);
            }
        }

        // Author Mode Validation: Check for errors and decide whether to continue
        if (isAuthorModeTestPublish && validationMode) {
            if (errorTracker.totalErrors > 0) {
                console.log(`🚨 Author Mode Validation: Template has ${errorTracker.totalErrors} errors`);

                return {
                    success: false,
                    errorType: 'TEMPLATE_VALIDATION_FAILED',
                    errors: errorTracker,
                    redirectToTestDebug: true,
                    message: `Template has ${errorTracker.totalErrors} errors. Please use Edit → Test & Debug to resolve them.`,
                    includeErrors: errorTracker.includeErrors,
                    expressionErrors: errorTracker.expressionErrors
                };
            } else {
                console.log(`✅ Author Mode Validation: Template passed validation with no errors`);

                return {
                    success: true,
                    errorType: null,
                    errors: errorTracker,
                    processedContent: textMarkup,
                    message: 'Template validation passed - proceeding with conversion.'
                };
            }
        }

        // --- Prepare Final Display Content with Error Messages ---

        // Check for unprocessed include expressions (indicates files with errors)
        const unprocessedIncludes = textMarkup.match(/\{(?:include|includeOnce|require|requireOnce)\s*\(\s*["']([^"']+)["']\s*\)\}/g);
        if (unprocessedIncludes && unprocessedIncludes.length > 0) {
            unprocessedIncludes.forEach(match => {
                const fileMatch = match.match(/["']([^"']+)["']/);
                if (fileMatch && fileMatch[1]) {
                    if (!filesWithErrors.includes(fileMatch[1])) {
                        filesWithErrors.push(fileMatch[1]);
                    }
                }
            });
            console.log(`⚠️ Found ${filesWithErrors.length} file(s) with unprocessed include expressions:`, filesWithErrors);
        }

        if (genErrNum > 0) {
            if (!textDisplay.startsWith('<span class="errorExplan">')) {
                textDisplay = `<span class="errorExplan">Found ${genErrors.length} error(s) in the template. See explanation(s) below (in red) for details. A document cannot be generated from a template with errors. Author should fix and test again.</span><br><br>` + textDisplay;
            }
            document.getElementById('pubGenErrMsg').innerHTML = `Found ${genErrors.length} error(s) in the template. Cannot generate document.`;

            let tempTextDisplay = textDisplay;
            for (let i = 0; i < genErrors.length; i++) {
                const placeholder = `**[Error ${i + 1}]**`;
                if (tempTextDisplay.includes(placeholder)) {
                    tempTextDisplay = tempTextDisplay.replace(placeholder, `<span class="errorExplan">[Error ${i + 1} &mdash; ${genErrors[i]}]</span>`);
                }
            }
            textDisplay = tempTextDisplay;
        }
        textDisplay = textDisplay.replace(/\n/g, "<br>");

        // --- Handle Template Testing vs Normal Document Generation ---
        if (templateTestMode) {
            // For template testing: Show processed markdown, save file, STOP HERE
            try {
                Logger.debug("TEMPLATE AUTHOR MODE - Processing without editor updates");

                if (docWindow_param && !docWindow_param.closed) {
                    docDisplayElement.innerHTML = textDisplay;

                    if (genErrors.length === 0) {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = `Template test completed successfully`;
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Test completed. No errors found in template. Ready for publication.`;
                    } else {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = `Template test completed with errors`;
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Errors found. See details above. Please correct the template.`;
                    }

                    docWindow_param.focus();
                }

                // Save the test file if needed
                if (typeof saveTemplateTestFile === 'function') {
                    const assn_ID = fields.assn_ID.value;
                    await saveTemplateTestFile(assn_ID, textMarkup);
                }

                return {
                    success: true,
                    errorType: null,
                    processedContent: textMarkup,
                    message: 'Template test completed successfully.'
                }; // CRITICAL: Return here to completely bypass normal document generation workflow

            } catch (error) {
                console.error("Error during template test processing:", error);
                if (docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = "Template Test Error";
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Error testing template: ${error.message}`;
                    } catch (e) {
                        console.error("Error updating test window status:", e);
                    }
                }
                return {
                    success: false,
                    errorType: 'TEMPLATE_TEST_ERROR',
                    message: 'Error during template test: ' + error.message
                }; // Return even on error to prevent normal flow
            }
        }

        // --- NORMAL DOCUMENT GENERATION CONTINUES HERE ---
        // This section should NEVER be reached during template testing

        try {
            if (requireDocWindow && (!docWindow_param || docWindow_param.closed)) {
                throw new Error("Document window closed before final display and save operations.");
            }

            if (docDisplayElement) {
                docDisplayElement.innerHTML = textDisplay;
            }
            if (docWindow_param && !docWindow_param.closed) {
                docWindow_param.document.getElementById('genStatus').innerHTML = "Saving processed document...";
            }

            const assn_ID = fields.assn_ID.value;
            // Canonical output file name rule: folder name with underscores replaced by spaces, plus .md
            const output_filename = `${(sel_pub_generated_folder || '').replace(/_/g, ' ')}.md`;
            // Use the pre-calculated folder name from pub_filename (no pub_id prefix)
            gen_doc_folder = `${sel_pub_generated_folder}/`;
            console.log("Generated doc folder set to: " + gen_doc_folder);

            if (!assn_ID || !output_filename || !gen_doc_folder) {
                throw new Error("Missing critical information (Association ID, filename, or folder) for saving.");
            }

            // Template directory was already copied in genDoc1()
            // Now just save the processed main file (overwrite the copied template file with processed content)
            await saveToFile(assn_ID, gen_doc_folder + output_filename, textMarkup);

            // Remove temporary/auxiliary markdown files copied only for include/require processing.
            // Keep only the canonical primary markdown file in the generated folder.
            await cleanupGeneratedMarkdownFiles(assn_ID, gen_doc_folder, output_filename);

            // Update file state variables and persist path for edit preview/image resolution.
            // IMPORTANT: updateFileState writes localStorage used by getProjectFolderPath() in edit.php.
            const fullGeneratedPath = gen_doc_folder + output_filename;
            if (typeof updateFileState === 'function') {
                updateFileState(gen_doc_folder, output_filename, fullGeneratedPath);
            } else {
                currentPath = gen_doc_folder;
                currentFile = output_filename;
                currentPathFile = fullGeneratedPath;
                localStorage.setItem("currentPath", currentPath);
                localStorage.setItem("currentFile", currentFile);
                localStorage.setItem("currentPathFile", currentPathFile);
            }
            document.getElementById("showCurrentFile").innerHTML = output_filename;

            // Keep sessionStorage in sync for legacy consumers that still read it
            sessionStorage.setItem("currentPath", gen_doc_folder);
            sessionStorage.setItem("currentFile", output_filename);
            sessionStorage.setItem("currentPathFile", fullGeneratedPath);

            // Final status update
            if (genErrors.length === 0 && filesWithErrors.length === 0) {
                const successTitle = `A draft of your <em>${sel_pub_name}</em> has been successfully created`;
                const successMsg = "You can close this window or switch to the 'Edit Documents' tab to make further changes.";

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = successTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = successMsg;
                    docWindow_param.focus();
                }

                // Clear processing state
                clearProcessingState();

                // Activate edit page first, then write to editor after initialization
                activateCollapsible("edit");

                // Use setTimeout to ensure editor is initialized before writing content
                setTimeout(() => {
                    try {
                        if (theEditor && theEditor.settings) {
                            theEditor.settings.imagePath = gen_doc_folder;
                        }
                    } catch (_e) {}
                    writeToEditor(textMarkup);
                    // IMPORTANT: Reset document changed flag AFTER editor content is loaded
                    // This prevents unnecessary duplicate saves during tab switching
                    isDocumentChanged = false;
                    console.log("Document change flag reset after editor content loaded");
                }, 250); // Small delay to allow editor initialization
            } else if (filesWithErrors.length > 0 && genErrors.length === 0) {
                // Files with errors but main document processed
                const filesWithErrorsList = filesWithErrors.map(f => `<code>${f}</code>`).join(', ');
                const warningTitle = `Draft of <em>${sel_pub_name}</em> created with unprocessed files`;
                const warningMsg = `<span style="color: #d00;">The following included file(s) contain template expression errors and were not processed:</span><br><br>${filesWithErrorsList}<br><br>Please fix the errors in these files and regenerate the document.`;

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = warningTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = warningMsg;
                    docWindow_param.focus();
                }

                // Clear processing state
                clearProcessingState();

                // Still load the document for editing
                activateCollapsible("edit");
                setTimeout(() => {
                    writeToEditor(textMarkup);
                    isDocumentChanged = false;
                }, 250);
            } else {
                const errorTitle = `Draft of <em>${sel_pub_name}</em> created with errors`;
                const errorMsg = "Errors found. See details above. Please correct the template or profile.";

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = errorTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = errorMsg;
                    docWindow_param.focus();
                }

                // Clear processing state
                clearProcessingState();
            }

        } catch (error) {
            console.error("Error during final processing, display, or saving:", error);
            const finalErrorMsg = `Error generating document: ${error.message}`;
            document.getElementById('pubGenErrMsg').innerHTML = finalErrorMsg;

            // Clear processing state
            clearProcessingState();

            if (docWindow_param && !docWindow_param.closed) {
                try {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = "Critical Error";
                    docWindow_param.document.getElementById('genStatus').innerHTML = finalErrorMsg;
                } catch (e) {
                    console.error("Error updating docWindow status with final error:", e);
                }
            }
            return {
                success: false,
                errorType: 'PROCESSING_ERROR',
                message: finalErrorMsg
            };
        }

        // Normal successful completion
        return {
            success: true,
            errorType: null,
            processedContent: textMarkup,
            message: 'Document generated successfully'
        };
    } // End genDoc2

    // Note: writeToEditor function is defined in edit.php (which loads after generate.php)
    // The edit.php version includes template testing protection and will override this function
    // No duplicate function needed here since edit.php provides the complete implementation

    // Function to save the generated doc content to a file on the server
    async function saveToFile(assn_ID, pathFile, content) {
        const formData = new FormData();
        formData.append('action', 'saveAs');
        formData.append('assn_ID', assn_ID);
        formData.append('pathFile', pathFile);
        formData.append('content', content);

        try {
            const response = await fetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: formData
            });

            const rawText = await response.text();
            let parsed;
            try {
                parsed = JSON.parse(rawText);
            } catch (_e) {
                parsed = null;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            if (parsed && parsed.error) {
                throw new Error(parsed.error);
            }

            console.log('Save successful:', parsed || rawText);
        } catch (error) {
            console.error('Error saving file:', error);
            throw error;
        }
    }

    // Keep only the primary markdown file in a generated document folder.
    async function cleanupGeneratedMarkdownFiles(assn_ID, folderPath, keepFilename) {
        try {
            const listFormData = new FormData();
            listFormData.append('action', 'getFileList');
            listFormData.append('assn_ID', assn_ID);
            listFormData.append('pathFile', folderPath);

            const listResponse = await fetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: listFormData
            });

            if (!listResponse.ok) {
                throw new Error(`Failed to list generated folder files (HTTP ${listResponse.status})`);
            }

            const listResult = await listResponse.json();
            const files = Array.isArray(listResult.files) ? listResult.files : [];
            const filesToDelete = files.filter(file => {
                if (!file || file.isDir) return false;
                const name = file.name || '';
                return /\.md$/i.test(name) && name !== keepFilename;
            });

            if (!filesToDelete.length) {
                return;
            }

            for (const file of filesToDelete) {
                const deleteFormData = new FormData();
                deleteFormData.append('action', 'deleteFile');
                deleteFormData.append('assn_ID', assn_ID);
                deleteFormData.append('pathFile', `${folderPath}${file.name}`);

                const deleteResponse = await fetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: deleteFormData
                });

                if (!deleteResponse.ok) {
                    console.warn(`Failed to delete auxiliary markdown file: ${file.name} (HTTP ${deleteResponse.status})`);
                    continue;
                }

                const deleteResult = await deleteResponse.json();
                if (deleteResult && deleteResult.error) {
                    console.warn(`Failed to delete auxiliary markdown file: ${file.name} (${deleteResult.error})`);
                }
            }

            console.log('Cleaned auxiliary markdown files, kept primary file:', keepFilename);
        } catch (cleanupError) {
            // Cleanup failure should not block successful document creation
            console.warn('Post-generation markdown cleanup failed:', cleanupError);
        }
    }
</script>

<div id="app" class="b-container">
    <h6 style="padding-top:15px; position: relative;">
        <span id="generateModeDescription">
            <span class="normal-mode-text">Select a template</span>
            <!-- <span class="author-mode-text" style="display: none;">Select a publication template to customize and export</span> -->
        </span>
        <span id="profileWarningIcon" style="display: none;">⚠️</span>
        <span id="profileWarningMessage" style="display: none; font-size: inherit; font-weight: normal;">You must have created a valid profile in order to select a template</span>

        <!-- Top-right Create Document button with error messaging -->
        <div style="position: absolute; right: 0; top: 0; text-align: right; display: flex; align-items: center; gap: 10px;">
            <div id="pubGenErrMsgTop" class="errorExplan" style="white-space: nowrap;"></div>
            <?php if (!(isset($_SESSION['login']) && $_SESSION['login'] == true)) { ?>
                <div style="font-size: 0.85em; color: var(--icon-color); white-space: nowrap;">You must be logged-in to create a document.</div>
            <?php } ?>
            <div id="aiEnhanceCreateTopWrap" style="display:none; align-items:center; gap:4px; white-space:nowrap;">
                <input type="checkbox" id="aiEnhanceCreateTop" onchange="syncCreateAiEnhanceState(this.checked)">
                <label for="aiEnhanceCreateTop" style="margin:0; font-size:0.9em;">AIEnhance...</label>
            </div>
            <button class="dialog-button button-default" onclick="genDoc()"
                data-toggle="tooltip"
                data-placement="bottom"
                title="<?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? 'Click to generate document.' : 'You must be logged in to create a document.'; ?>"
                <?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? '' : 'disabled style="opacity: 0.6; cursor: not-allowed;"'; ?>>Create Document...</button>
        </div>
    </h6>
    <div id="publications" style="padding: 0px 0px;"></div>

    <!-- Publication Properties Form (shown when a publication is selected) -->
    <div id="publicationPropertiesForm" style="display: none; margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; background-color: #f9f9f9;">
        <h5>Publication Properties</h5>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
            <div>
                <label for="authorPrefix" style="display: block; margin-bottom: 5px;">Title/Prefix:</label>
                <input type="text" id="authorPrefix" name="authorPrefix" style="width: 100%; padding: 5px;" placeholder="Dr., Mr., Ms., etc.">
            </div>
            <div>
                <label for="authorSuffix" style="display: block; margin-bottom: 5px;">Credentials/Suffix:</label>
                <input type="text" id="authorSuffix" name="authorSuffix" style="width: 100%; padding: 5px;" placeholder="PhD, JD, CCAL, etc.">
            </div>
            <div>
                <label for="authorPosition" style="display: block; margin-bottom: 5px;">Position:</label>
                <input type="text" id="authorPosition" name="authorPosition" style="width: 100%; padding: 5px;" placeholder="Senior Partner, Director, etc.">
            </div>
            <div>
                <label for="authorOrganization" style="display: block; margin-bottom: 5px;">Organization:</label>
                <input type="text" id="authorOrganization" name="authorOrganization" style="width: 100%; padding: 5px;" placeholder="Law Firm, Consulting Group, etc.">
            </div>
        </div>
        <div style="margin-bottom: 10px;">
            <label for="authorPreview" style="display: block; margin-bottom: 5px; font-weight: bold;">Author Identification Preview:</label>
            <div id="authorPreview" style="padding: 10px; background-color: #fff; border: 1px solid #ccc; border-radius: 3px; min-height: 40px; font-style: italic; color: #666;">
                Author information will appear here as you type...
            </div>
        </div>
    </div>

    <div style="float:right; position:relative; width:520px; display:flex; align-items:center; justify-content:flex-end; gap:10px;">
        <?php if (!(isset($_SESSION['login']) && $_SESSION['login'] == true)) { ?>
            <div style="font-size: 0.85em; color: var(--icon-color); white-space: nowrap;">You must be logged-in to create a document.</div>
        <?php } ?>
        <div id="aiEnhanceCreateBottomWrap" style="display:none; align-items:center; gap:4px; white-space:nowrap;">
            <input type="checkbox" id="aiEnhanceCreateBottom" onchange="syncCreateAiEnhanceState(this.checked)">
            <label for="aiEnhanceCreateBottom" style="margin:0; font-size:0.9em;">AIEnhance...</label>
        </div>
        <button class="dialog-button button-default" onclick="genDoc()"
            data-toggle="tooltip"
            data-placement="bottom"
            title="<?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? 'Click to generate document.' : 'You must be logged in to create a document.'; ?>"
            <?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? '' : 'disabled style="opacity: 0.6; cursor: not-allowed;"'; ?>>Create Document...</button>
    </div>
    <div style="clear:both;"></div>
    <p id="pubGenErrMsg" class="error" style="text-align:right; margin-top: 10px;"></p>
</div>