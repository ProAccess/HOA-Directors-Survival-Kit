<?php
// Force browser to reload JavaScript - prevent aggressive caching
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

/* ========================================================================
   PROFILER_FORM.PHP - MAIN APPLICATION ENTRY POINT
   ========================================================================


   ARCHITECTURE OVERVIEW:
   - Main entry point that loads all activity files (generate.php, edit.php, publish.php)
   - All JavaScript functions exist in shared global scope across included files
   - Contains base infrastructure, profile forms, and activity management
   
   FILE STRUCTURE:
   1. Base Infrastructure & Shared Utilities (Lines 1-785)
   2. HTML Structure & Navigation (Lines 786-1620) 
   3. Activity Containers & Includes (Lines 1621-1720)
   4. Vue.js Profile Components (Lines 1721-2571)
   5. Vue.js Instance Creation (Lines 2572-2590)
   6. Additional JavaScript & Initialization (Lines 2591-5642)
   
   SHARED FUNCTIONS USED BY INCLUDED FILES:
   - showDialog() / closeDialog() - Dialog management
   - getFileList() - File browser functionality
   - isAuthorMode() / isCurrentlyInAuthorMode() - Mode detection
   - formatFileSize() - File size formatting
   - cleanupAllTemporaryFunctions() - Dialog cleanup
   
   INCLUDED ACTIVITY FILES:
   - generate.php - Document creation interface
   - edit.php - Document editor with file browser
   - publish.php - Document publishing interface
   
   Original Author: George Markle, 04/20/2025
   Purpose: Vue.js forms generator with BootstrapVue cards for HOA profile management
   ======================================================================== */

session_start(); // Start session
include_once("../docs_factory/config.php"); // Inlude globals;
include_once("../Connections/hoa_kit_db.php");  // Inlude database connection

// SYMFONY EXPRESSIONLANGUAGE INTEGRATION
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../docs_factory/src/TemplateExpressionHandler.php';

use HOAKit\TemplateExpressionHandler;

// Initialize Symfony Expression Handler for enhanced template processing
$templateExpressionHandler = new TemplateExpressionHandler();
?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Directors' Survival Kit - Create Your HOA's Profile</title>
    <link rel="icon" href="/images/favicon_kit.ico" type="image/x-icon" />
    <title>HOA Directors' Survival Kit</title>

    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" rel="stylesheet">
    <!--<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">-->
    <script src="https://kit.fontawesome.com/49f8125f74.js" crossorigin="anonymous"></script>

    <link type="text/css" rel="stylesheet" href="/css/bootstrap.min.css" />
    <link type="text/css" rel="stylesheet" href="/css/bootstrap-vue.css" />
    <!-- Load Vue followed by BootstrapVue -->
    <script src="/js/vue.js"></script>
    <script src="/js/bootstrap-vue.min.js"></script>
    <script>
        Vue.use(BootstrapVue);
    </script>

    <script src="../js/jquery-3.5.1.min.js"></script> <!-- Still required -->
    <script src="/js/session-monitor.js"></script> <!-- Session timeout monitoring -->
    <script src="../js/popper.min.js"></script> <!-- Must be loaded before bootstrap.min.js -->
    <script src="../js/bootstrap-4.4.1.js"></script> <!-- Bootstrap-Vue requires bootstrap -->

    <!-- Shared utility functions -->
    <script src="https://cdn.jsdelivr.net/npm/@tsparticles/confetti@3.0.3/tsparticles.confetti.bundle.min.js"></script>
    <link href="/css/style_sheet.css" rel="stylesheet" type="text/css"> <!-- Local stylesheet -->

    <!-- ================================================================
         SECTION 1: BASE INFRASTRUCTURE & SHARED UTILITIES
         ================================================================
         
         This section contains all shared JavaScript functions and utilities
         that are used across the included activity files (generate.php, 
         edit.php, publish.php). These functions exist in global scope.
         
         KEY SHARED FUNCTIONS:
         - Dialog management (showDialog, closeDialog, cleanupAllTemporaryFunctions)
         - File operations (getFileList, formatFileSize)
         - Mode detection (isAuthorMode, isCurrentlyInAuthorMode)
         - Theme management (applyThemeColors)
         - File format validation (isImageFile, isEditableFile)
         
         DEPENDENCIES: Used by all included activity files
         
         FUNCTION INDEX:
         
         Dialog Management:
         - showDialog(params) - Display modal/non-modal dialogs
         - closeDialog() - Close active dialogs
         - cleanupAllTemporaryFunctions() - Remove dialog event handlers
         
         File Operations:
         - getFileList(assn_ID, path) - Retrieve directory file listings
         - formatFileSize(bytes) - Format file sizes for display
         - isImageFile(filename) - Check if file is an image format
         - isEditableFile(filename) - Check if file can be edited
         
         Mode Detection:
         - isAuthorMode() - Check current Author Mode state
         - isCurrentlyInAuthorMode() - Live Author Mode detection
         - getAuthorModeState() - Get detailed mode state info
         
         Theme Management:
         - applyThemeColors(isAuthorMode) - Apply mode-specific themes
         
         Path Resolution:
         - getCurrentAreaSegment() - Get current mode directory segment
         
         Utility Functions:
         - formatMessage(template, replacements) - Template string replacement
         ================================================================ -->
    <script>
        // Global configuration for shared utilities
        var isTemplateTest = false; // Flag to track template testing state

        window.HOA_CONFIG = {
            url_base: "<?php echo $url_base; ?>",
            url_path_file_utils: "<?php echo $url_path_file_utils; ?>",
            imageFormats: <?php echo json_encode($imageFormats); ?>,
            editableFormats: <?php echo json_encode($editableFormats); ?>, // Formats that can be edited in the editor
            sideBySideSizeLimitKB: <?php echo (int)$side_by_side_size_limit; ?>, // Max file size (KB) before auto-disabling side-by-side preview
            search_highlight_limit: <?php echo (int)$search_highlight_limit; ?>, // Max file size (KB) before disabling mass search highlights
            color_dark_dev: "<?php echo $color_dark_dev; ?>", // Dark accent color for alerts/messages
            // Logging configuration
            debug: <?php echo json_encode($debug); ?>,
            verbose: <?php echo json_encode($verbose ?? false); ?>,
            validationTiming: <?php echo json_encode($validation_timing_enabled ?? false); ?>,
            validationForceFresh: <?php echo json_encode($validation_force_fresh_enabled ?? false); ?>,
            validationDetailedIncludeChecks: <?php echo json_encode($validation_detailed_include_checks ?? false); ?>,
            validationExpressionCap: <?php echo (int)($validation_expression_cap ?? 400); ?>,
            batchExpressionEvaluation: <?php echo json_encode($batch_expression_evaluation ?? true); ?>,
            expressionBatchSize: <?php echo (int)($expression_batch_size ?? 50); ?>,
            // Template evaluation configuration
            maxDocEvalTimeSecs: <?php echo $max_doc_eval_time_secs; ?>, // Maximum time for document expression evaluation
            governingSuggestions: <?php echo json_encode($governing_suggestions_config ?? []); ?>,
            // Session variables exposed to JavaScript
            session: {
                isLoggedIn: <?php echo json_encode(isset($_SESSION['login']) && $_SESSION['login'] == true); ?>,
                authorId: "<?php echo isset($_SESSION['author_id']) ? $_SESSION['author_id'] : ''; ?>",
                isAuthorMode: <?php echo json_encode(isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode']); ?>,
                isAdmin: <?php echo json_encode(isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN); ?>,
                userEmail: "<?php echo isset($_SESSION['user_email']) ? $_SESSION['user_email'] : ''; ?>"
            }
        };

        // Set the ready flag that edit.php waits for
        window.HOA_CONFIG_READY = true;

        /**
         * Logger Utility - Centralized logging with debug/verbose control
         * Available globally across all included files (edit.php, generate.php, publish.php)
         */
        window.Logger = {
            /**
             * Debug-level logging - only shows when debug=true
             * Use for detailed technical information during development
             */
            debug: function(...args) {
                if (window.HOA_CONFIG?.debug) {
                    console.log('[DEBUG]', ...args);
                }
            },

            /**
             * Verbose-level logging - only shows when verbose=true
             * Use for user-friendly status messages with emoji
             */
            verbose: function(...args) {
                if (window.HOA_CONFIG?.verbose) {
                    console.log(...args);
                }
            },

            /**
             * Info-level logging - always shows
             * Use sparingly for critical information
             */
            info: function(...args) {
                console.log(...args);
            },

            /**
             * Warning-level logging - always shows
             * Use for non-critical issues that should be addressed
             */
            warn: function(...args) {
                console.warn(...args);
            },

            /**
             * Error-level logging - always shows
             * Use for errors and exceptions
             */
            error: function(...args) {
                console.error(...args);
            },

            /**
             * Truncate long strings for logging to prevent console spam
             * @param {string} str - String to truncate
             * @param {number} maxLength - Maximum length (default 200)
             * @returns {string} Truncated string with ellipsis if needed
             */
            truncate: function(str, maxLength = 200) {
                if (typeof str !== 'string') return str;
                if (str.length <= maxLength) return str;
                return str.substring(0, maxLength) + '... [truncated ' + (str.length - maxLength) + ' chars]';
            }
        };

        /**
         * Shared utility functions for HOA Directors' Survival Kit
         * Used across profiler_form.php, edit.php, generate.php, publish.php
         */

        // Safe field access wrapper for initialization timing issues
        window.safeFieldAccess = function(fieldPath, defaultValue = null) {
            try {
                if (typeof fields === 'undefined' || !fields) {
                    console.warn(`safeFieldAccess: fields not ready for ${fieldPath}`);
                    return defaultValue;
                }

                // Support nested property access like 'assn_ID.value'
                const parts = fieldPath.split('.');
                let current = fields;

                for (const part of parts) {
                    if (current && typeof current === 'object' && part in current) {
                        current = current[part];
                    } else {
                        console.warn(`safeFieldAccess: Property ${fieldPath} not available`);
                        return defaultValue;
                    }
                }

                return current;
            } catch (error) {
                console.warn(`safeFieldAccess error for ${fieldPath}:`, error);
                return defaultValue;
            }
        };

        // Global error handler for field access during initialization
        window.addEventListener('error', function(event) {
            if (event.error && event.error.message &&
                event.error.message.includes('fields.assn_ID.value') &&
                event.error.message.includes('undefined is not an object')) {
                console.warn('Caught initialization field access error:', event.error.message);
                event.preventDefault(); // Prevent the error from bubbling up
                return true;
            }
        });

        /**
         * Retrieve the file list from the server
         * @param {string} assn_ID - Association ID
         * @param {string} path - Path to directory
         * @returns {Promise<{files: Array, error: string|null}>} Standardized file list response
         */
        async function getFileList(assn_ID, path) {
            Logger.debug("getFileList called with assn_ID:", assn_ID, "path:", path);
            const formData = new FormData();
            formData.append("action", "getFileList");
            formData.append("assn_ID", assn_ID);
            formData.append("pathFile", path);

            try {
                // Get the file utils URL from the global config
                const fileUtilsUrl = window.HOA_CONFIG?.url_path_file_utils || '../docs_factory/utilities/file_functions.php';
                Logger.debug("Using fileUtilsUrl:", fileUtilsUrl);

                const response = await fetch(fileUtilsUrl, {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();
                Logger.debug("Backend response:", result);

                if (result.error) {
                    console.error("getFileList error:", result.error);
                    return {
                        files: [],
                        error: result.error
                    };
                }

                // Return standardized format: {files: [...], error: null}
                return {
                    files: result.files || [],
                    error: null
                };
            } catch (error) {
                console.error("getFileList fetch error:", error);
                console.error("getFileList error details:", {
                    message: error.message,
                    name: error.name,
                    stack: error.stack
                });

                return {
                    files: [],
                    error: error.message || "Network error occurred"
                };
            }
        }

        /**
         * Helper function to get file extension
         * @param {string} filename 
         * @returns {string} File extension in lowercase
         */
        function getFileExtension(filename) {
            return filename.toLowerCase().split('.').pop() || '';
        }

        /**
         * Check if a file is an image based on extension
         * @param {string} filename 
         * @returns {boolean} True if file is an image
         */
        function isImageFile(filename) {
            const imageFormats = window.HOA_CONFIG?.imageFormats || ["jpg", "jpeg", "gif", "png", "webp", "pdf", "svg", "bmp", "tiff", "ico"];
            const extension = getFileExtension(filename);
            return imageFormats.includes(extension);
        }

        /**
         * Check if a file is editable (markdown/text)
         * @param {string} filename 
         * @returns {boolean} True if file is editable
         */
        function isEditableFile(filename) {
            const editableFormats = window.HOA_CONFIG?.editableFormats || ["md", "txt", "rmd"];
            const extension = getFileExtension(filename);
            return editableFormats.includes(extension);
        }

        /**
         * Check if a file should be shown based on dialog mode
         * @param {string} filename 
         * @param {string} dialogTitle 
         * @returns {boolean} True if file should be shown
         */
        function isFileAllowedInMode(filename, dialogTitle) {
            if (dialogTitle === "Insert Image") {
                return isImageFile(filename);
            } else {
                return isEditableFile(filename);
            }
        }

        /**
         * Close modal or non-modal dialogs
         * @param {Event} event - Optional event object to find dialog context
         */
        function closeDialog(event = null) {
            // Try to find the dialog associated with the event target (button)
            let dialog = event?.target?.closest('.modal, .non-modal-dialog');

            // If not found via event, try finding the topmost dialog
            if (!dialog) {
                const allDialogs = document.querySelectorAll('.modal, .non-modal-dialog');
                if (allDialogs.length > 0) {
                    dialog = allDialogs[allDialogs.length - 1];
                }
            }

            if (dialog) {
                // Remove keyboard event listener if it exists
                if (dialog._keyHandler) {
                    document.removeEventListener('keydown', dialog._keyHandler);
                    dialog._keyHandler = null;
                }

                // Call cleanup function for temporary dialog functions if available
                if (typeof cleanupAllTemporaryFunctions === 'function') {
                    cleanupAllTemporaryFunctions();
                }

                // Restore body scrolling if this was a modal dialog
                const wasModal = dialog.classList.contains('modal');

                dialog.remove(); // Remove the dialog element

                // Use '.modal.show' (not '.modal') to avoid matching Bootstrap's dormant
                // modal elements that are always present in the DOM but never visible.
                // The dialog system marks its own active modals with class 'show'.
                if (document.querySelectorAll('.modal.show, .non-modal-dialog').length === 0) {
                    const modalOverlay = document.getElementById('modalOverlay');
                    if (modalOverlay) modalOverlay.style.display = 'none';

                    // Restore body scrolling when no modals are open
                    document.body.style.overflow = '';

                    // Remove Bootstrap modal-open class if present
                    document.body.classList.remove('modal-open');

                    // Clean up any lingering modal backdrops
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    backdrops.forEach(backdrop => backdrop.remove());
                } else if (wasModal) {
                    // If this was a modal but other dialogs remain, check if any remaining are active
                    const remainingModals = document.querySelectorAll('.modal.show');
                    if (remainingModals.length === 0) {
                        // No remaining active modals, restore body scrolling
                        document.body.style.overflow = '';

                        // Remove Bootstrap modal-open class if no modals remain
                        document.body.classList.remove('modal-open');

                        // Clean up any lingering modal backdrops
                        const backdrops = document.querySelectorAll('.modal-backdrop');
                        backdrops.forEach(backdrop => backdrop.remove());
                    }
                }

                // Reset internal file operation flag when dialog closes
                if (typeof isInternalFileOperation !== 'undefined') {
                    isInternalFileOperation = false;
                }
            }
        }

        /**
         * Global function to clean up all temporary dialog functions
         * This is called automatically when dialogs are closed to prevent memory leaks
         * and avoid stale function references
         */
        function cleanupAllTemporaryFunctions() {
            console.log("Cleaning up all temporary dialog functions...");
            let cleanedCount = 0;

            Object.keys(window).forEach(key => {
                if (key.startsWith('_doSaveAs_') ||
                    key.startsWith('_cancelSaveAs_') ||
                    key.startsWith('_createPublication_') ||
                    key.startsWith('_browseExisting_') ||
                    key.startsWith('_saveAnyway_') ||
                    key.startsWith('_cancel_') ||
                    key.startsWith('_resolveSave_') ||
                    key.startsWith('_dontSave_') ||
                    key === 'cancelModeSwitch' ||
                    key === 'confirmModeSwitch' ||
                    key === 'closeModeDialog') {
                    console.log("Cleaning up temporary function:", key);
                    delete window[key];
                    cleanedCount++;
                }
            });

            console.log(`Cleaned up ${cleanedCount} temporary functions`);
        }

        /**
         * Ensure body scrolling is enabled
         * This prevents the scroll-lock bug that can occur when modals/dialogs
         * don't clean up properly, leaving the page unscrollable.
         * Safe to call anytime - only acts if there are no active modals/dialogs.
         */
        function ensureBodyScrollEnabled() {
            // Use '.modal.show' to exclude Bootstrap's dormant modal elements that are
            // always present in the DOM — they would otherwise prevent this function
            // from ever acting.
            const activeDialogs = document.querySelectorAll('.modal.show, .non-modal-dialog');

            if (activeDialogs.length === 0) {
                // No active dialogs - ensure body scrolling is enabled
                if (document.body.style.overflow === 'hidden') {
                    console.log('🔓 Restoring body scroll (was stuck with overflow:hidden despite no active dialogs)');
                    document.body.style.overflow = '';
                }

                // Also clean up any Bootstrap modal artifacts
                document.body.classList.remove('modal-open');

                // Remove any modal backdrops that might be lingering
                const backdrops = document.querySelectorAll('.modal-backdrop');
                backdrops.forEach(backdrop => {
                    console.log('🧹 Removing lingering modal backdrop');
                    backdrop.remove();
                });
            }
        }

        /**
         * Template Test File Auto-Cleanup System (Global Functions)
         * - Provides automatic cleanup of template_test.md files to prevent workspace clutter
         * - Available globally across all included files (edit.php, publish.php, etc.)
         */

        // Global cleanup timer and constants
        let templateTestCleanupTimer = null;
        const TEMPLATE_TEST_CLEANUP_DELAY = 5 * 60 * 1000; // 5 minutes

        // Schedule automatic cleanup of template test file
        function scheduleTemplateTestCleanup(assn_ID, testFilePath) {
            // Clear any existing cleanup timer
            if (templateTestCleanupTimer) {
                clearTimeout(templateTestCleanupTimer);
            }

            // Schedule cleanup after delay
            templateTestCleanupTimer = setTimeout(async () => {
                await cleanupTemplateTestFile(assn_ID, testFilePath);
            }, TEMPLATE_TEST_CLEANUP_DELAY);

            console.log(`🕒 Template test file cleanup scheduled for ${TEMPLATE_TEST_CLEANUP_DELAY / 1000 / 60} minutes`);
        }

        // Clean up the template test file
        async function cleanupTemplateTestFile(assn_ID, testFilePath) {
            try {
                console.log(`🧹 Cleaning up template test file: ${testFilePath}`);

                const formData = new FormData();
                formData.append('action', 'deleteFile');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', testFilePath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const result = await response.json();
                    if (result.success) {
                        console.log(`✅ Template test file cleaned up successfully: ${testFilePath}`);
                    } else {
                        console.log(`ℹ️ Template test file cleanup: ${result.message || 'File may have already been removed'}`);
                    }
                } else {
                    console.log(`ℹ️ Template test file cleanup: HTTP ${response.status} (file may have already been removed)`);
                }

            } catch (error) {
                console.log(`ℹ️ Template test file cleanup: ${error.message} (file may have already been removed)`);
            }

            // Clear the cleanup timer
            templateTestCleanupTimer = null;
        }

        // Trigger immediate cleanup of any existing template_test.md file
        async function triggerImmediateTemplateTestCleanup() {
            try {
                // Get the current association ID from session or global variable
                const assn_ID = await getAssociationID(); // Use restoration-aware function
                if (!assn_ID) {
                    console.log('ℹ️ No association ID available for template test cleanup');
                    return;
                }

                // Clear any scheduled cleanup
                if (templateTestCleanupTimer) {
                    clearTimeout(templateTestCleanupTimer);
                    templateTestCleanupTimer = null;
                }

                // Use config-based cleanup for template test files
                const testFileName = <?php echo json_encode($publish_config['temp_patterns']['template_test'] ?? 'template_test.md'); ?>;
                await cleanupTemplateTestFile(assn_ID, testFileName);

            } catch (error) {
                console.log(`ℹ️ Immediate template test cleanup: ${error.message}`);
            }
        }

        /**
         * Get Association ID with automatic session restoration
         * Checks session first, then restores from localStorage if needed
         * @returns {Promise<string|null>} Association ID or null
         */
        async function getAssociationID() {
            // Check if session has assn_ID
            let assn_ID = '<?php echo isset($_SESSION["assn_ID"]) ? $_SESSION["assn_ID"] : ""; ?>';

            if (assn_ID) {
                return assn_ID; // Session has it, return immediately
            }

            // Session doesn't have it - try to restore from localStorage
            const storedAssn_ID = localStorage.getItem('assn_ID');
            if (!storedAssn_ID) {
                console.log('ℹ️ No assn_ID found in session or localStorage');
                return null; // Neither session nor localStorage has it
            }

            // Attempt to restore to PHP session
            try {
                const response = await fetch('/restore_assn_id_session.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `assn_ID=${encodeURIComponent(storedAssn_ID)}`
                });

                const result = await response.json();

                if (result.success) {
                    console.log('✅ Association ID restored to session from localStorage:', result.assn_ID);
                    return result.assn_ID;
                } else if (result.clearLocalStorage) {
                    // Security issue - clear localStorage
                    console.warn('⚠️ Association ID mismatch - clearing localStorage');
                    localStorage.removeItem('assn_ID');
                    return null;
                } else if (result.requiresLogin) {
                    console.log('ℹ️ User not logged in - cannot restore session');
                    return null;
                } else {
                    console.error('Failed to restore assn_ID to session:', result.error);
                    return null;
                }
            } catch (error) {
                console.error('Error restoring assn_ID to session:', error);
                return null;
            }
        }

        // Enhanced cleanup function that uses config-based patterns (for future expansion)
        async function cleanupConfiguredTempFiles(assn_ID, patterns = []) {
            const tempPatterns = {
                template_test: <?php echo json_encode($publish_config['temp_patterns']['template_test'] ?? 'template_test.md'); ?>,
                temp_prefix: <?php echo json_encode($publish_config['temp_patterns']['temp_prefix'] ?? 'temp_'); ?>,
                test_files: <?php echo json_encode($publish_config['temp_patterns']['test_files'] ?? 'test_'); ?>
            };

            // If no specific patterns provided, use template test cleanup
            const patternsToClean = patterns.length > 0 ? patterns : ['template_test'];

            for (const patternKey of patternsToClean) {
                if (tempPatterns[patternKey]) {
                    try {
                        await cleanupTemplateTestFile(assn_ID, tempPatterns[patternKey]);
                    } catch (error) {
                        console.log(`ℹ️ Config-based cleanup failed for ${patternKey}: ${error.message}`);
                    }
                }
            }
        }

        /**
         * Enhanced function to safely retrieve Association ID
         * Provides fallback mechanisms and enhanced error handling
         * Used across all file operations in edit.php, generate.php, publish.php
         * @returns {string} Association ID or fallback value
         */
        function isUsableAssnID(value) {
            const normalized = String(value ?? '').trim();
            if (normalized === '' || normalized.length < 14) return false;

            const lowered = normalized.toLowerCase();
            if (lowered === 'null' || lowered === 'undefined' || lowered === '(not yet determined)') {
                return false;
            }

            return /^[a-z0-9]+$/i.test(normalized);
        }

        function getAssnID() {
            try {
                // Primary: Check Vue instance fields (most reliable)
                const fieldAssn = (typeof fields !== 'undefined' && fields && fields.assn_ID) ? fields.assn_ID.value : '';
                if (isUsableAssnID(fieldAssn)) {
                    console.log('getAssnID: Using Vue fields.assn_ID.value:', fieldAssn);
                    return fieldAssn;
                }

                // Fallback 1: Check global formsdata object
                const formAssn = (typeof formsdata !== 'undefined' && formsdata && formsdata.setup && formsdata.setup.assn_ID) ? formsdata.setup.assn_ID.value : '';
                if (isUsableAssnID(formAssn)) {
                    console.log('getAssnID: Using formsdata.setup.assn_ID.value:', formAssn);
                    return formAssn;
                }

                // Fallback 2: Check cookie
                const cookieAssn = getCookie('assn_ID');
                if (isUsableAssnID(cookieAssn)) {
                    console.log('getAssnID: Using cookie assn_ID:', cookieAssn);
                    return cookieAssn;
                }

                // Final fallback in normal mode: derive an ID from the current
                // profile fields if enough information is present.
                if (typeof isAuthorMode === 'function' && !isAuthorMode() && typeof create_assn_ID === 'function') {
                    const derivedAssn = create_assn_ID() || '';
                    if (isUsableAssnID(derivedAssn)) {
                        console.log('getAssnID: Derived association ID from current fields:', derivedAssn);
                        return derivedAssn;
                    }
                }

                console.warn('getAssnID: No usable association ID available yet.');
                return '';
            } catch (e) {
                console.error('Error in getAssnID():', e);
                return '';
            }
        }

        /**
         * Enhanced function to safely retrieve Author ID
         * Provides fallback mechanisms and enhanced error handling
         * Used across all author-specific operations in edit.php, generate.php, publish.php
         * @returns {string} Author ID or fallback value
         */
        function getAuthorID() {
            try {
                // Primary: Check session data from HOA_CONFIG
                if (window.HOA_CONFIG?.session?.authorId && window.HOA_CONFIG.session.authorId !== '') {
                    Logger.debug('getAuthorID: Using HOA_CONFIG.session.authorId:', window.HOA_CONFIG.session.authorId);
                    return window.HOA_CONFIG.session.authorId;
                }

                // No fallback - author ID must come from session
                console.error('getAuthorID: You must be a registered author to access author mode features.');
                return null;
            } catch (e) {
                console.error('Error in getAuthorID():', e);
                return null;
            }
        }
        /**
         * Helper function to check if user is currently in Author Mode
         * @returns {boolean} True if in Author Mode
         */
        function isCurrentlyInAuthorMode() {
            try {
                // Check localStorage first (client-side author mode toggle)
                const localAuthorMode = localStorage.getItem('isAuthorMode') === 'true';

                // Check session state (server-side verification)
                const sessionAuthorMode = window.HOA_CONFIG?.session?.isAuthorMode === true;

                // Check if user has author_id (required for Author Mode)
                const hasAuthorId = window.HOA_CONFIG?.session?.authorId && window.HOA_CONFIG.session.authorId !== '';

                // Author mode requires both client-side toggle AND valid author_id
                return localAuthorMode && hasAuthorId;
            } catch (e) {
                console.error('Error in isCurrentlyInAuthorMode():', e);
                return false;
            }
        }

        /**
         * Global alert function - centralized modal alerts for the entire application
         * Replaces browser alert() with professional modal dialogs
         * Available to all files loaded by profiler_form.php (config.php, generate.php, edit.php, publish.php)
         * 
         * @param {string|object} messageOrOptions - Either message string or options object
         * @param {string} title - Alert title (optional if using options object)
         * @param {string} type - Alert type: 'error', 'warning', 'success', 'info' (optional if using options object)
         */
        function showAlert(messageOrOptions, title = 'Alert', type = 'info') {
            let message, alertTitle, alertType, callback, alertWidth;

            // Handle both string and object parameters for flexibility
            if (typeof messageOrOptions === 'object') {
                message = messageOrOptions.message;
                alertTitle = messageOrOptions.title || title;
                alertType = messageOrOptions.type || type;
                callback = messageOrOptions.callback; // Extract callback if provided
                alertWidth = messageOrOptions.width; // Optional width override
            } else {
                message = messageOrOptions;
                alertTitle = title;
                alertType = type;
                callback = null;
                alertWidth = undefined;
            }

            console.log('showAlert called with:', {
                message,
                title: alertTitle,
                type: alertType,
                hasCallback: !!callback
            });

            // Debounce mechanism - prevent duplicate alerts within 500ms
            const alertKey = message + alertTitle;
            const now = Date.now();
            if (window._lastAlertTime && window._lastAlertKey === alertKey && (now - window._lastAlertTime) < 500) {
                console.log('Preventing duplicate alert:', message);
                return;
            }
            window._lastAlertTime = now;
            window._lastAlertKey = alertKey;

            // Check for existing dialogs
            const existingDialogs = document.querySelectorAll('.modal, .non-modal-dialog');
            console.log('Existing dialogs before creating alert:', existingDialogs.length);

            // Simple content without duplicate header/icons
            const alertContent = `
                <div class="alert-message" style="padding: 15px 0;">
                    ${message}
                </div>
            `;

            // Create a temporary close function that handles callback
            const closeHandlerName = `_alertClose_${Date.now()}`;
            window[closeHandlerName] = async function() {
                console.log('Alert OK clicked');
                closeAlertDialog();

                // Call callback if provided (support async callbacks)
                if (typeof callback === 'function') {
                    console.log('Calling alert callback');
                    try {
                        await callback();
                        console.log('✅ Alert callback completed');
                    } catch (error) {
                        console.error('❌ Alert callback error:', error);
                    }
                }

                // Clean up temporary function
                delete window[closeHandlerName];
            };

            const alertOptions = {
                title: alertTitle,
                dialogMsg: alertContent,
                modal: true,
                // Use global showDialog defaults when no explicit width is provided.
                width: alertWidth,
                buttons: [{
                    text: 'OK',
                    class: 'btn btn-primary',
                    onclick: `${closeHandlerName}()`
                }]
            };

            showDialog(alertOptions);

            // Tag the newest modal as an alert so closeAlertDialog only removes the alert layer.
            // Use '.modal.show' to exclude Bootstrap's dormant modal elements from the count.
            setTimeout(() => {
                const modals = document.querySelectorAll('.modal.show');
                const newest = modals[modals.length - 1];
                if (newest) {
                    newest.setAttribute('data-alert-dialog', 'true');
                }
            }, 0);

            // NO auto-dismiss for any alert type - user must click OK
        }

        /**
         * Dedicated close function for alert dialogs - global scope for app-wide access
         */
        window.closeAlertDialog = function() {
            console.log('closeAlertDialog called');

            // First, let's see what dialogs exist
            const allDialogs = document.querySelectorAll('.modal, .non-modal-dialog');
            console.log('Total dialogs found:', allDialogs.length);
            allDialogs.forEach((dialog, index) => {
                console.log(`Dialog ${index}:`, dialog.id, dialog.className);
            });

            // Prefer to close only alert-tagged dialogs to avoid dismissing parent dialogs
            const alertDialogs = document.querySelectorAll('.modal[data-alert-dialog="true"]');
            if (alertDialogs.length > 0) {
                const target = alertDialogs[alertDialogs.length - 1];
                console.log('Removing alert dialog only');
                target.remove();

                // Clean overlay/scrolling only if no other active modals remain.
                // Use '.modal.show' to exclude Bootstrap's dormant modal elements.
                const remainingModals = document.querySelectorAll('.modal.show');
                if (remainingModals.length === 0) {
                    const overlay = document.getElementById('modalOverlay');
                    if (overlay) {
                        overlay.style.display = 'none';
                        console.log('Hidden modalOverlay');
                    }

                    document.body.style.overflow = '';
                    document.body.classList.remove('modal-open');
                    document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
                    console.log('Restored body scrolling and cleaned up Bootstrap artifacts');
                }
                return;
            }

            // Fallback to legacy behavior when no alert dialog is found
            console.error('No alert dialogs found, falling back to closeDialog');
            if (typeof closeDialog === 'function') {
                closeDialog();
            }
        };

        // =====================================
        // AUTHOR MODE FUNCTIONALITY
        // =====================================

        /**
         * Initialize author mode state on page load
         */
        async function initializeAuthorMode() {
            console.log('initializeAuthorMode: Starting');
            const authorModeToggle = document.getElementById('authorModeToggle');
            const authorModeLabel = document.getElementById('authorModeLabel');

            console.log('authorModeToggle element:', authorModeToggle);
            console.log('authorModeLabel element:', authorModeLabel);

            if (authorModeToggle) {
                console.log('Author Mode toggle found, initializing...');

                // If checkbox is disabled (user not an author), ensure it stays off
                if (authorModeToggle.disabled) {
                    console.log('Author Mode disabled - user is not an author');
                    authorModeToggle.checked = false;
                    localStorage.removeItem('isAuthorMode');
                    localStorage.removeItem('authorModeTimestamp');

                    // Update visual state to normal mode
                    updateAuthorModeVisuals(false);
                    notifyAuthorModeChange(false);
                    await syncAuthorModeWithServer(false);
                } else {
                    // User is an author, proceed with normal initialization
                    const isAuthorMode = localStorage.getItem('isAuthorMode') === 'true';
                    const isLoggedIn = <?php echo isset($_SESSION['login']) ? 'true' : 'false'; ?>;

                    // Check if user was in author mode but is no longer logged in
                    if (isAuthorMode && !isLoggedIn) {
                        console.log('Author mode restoration blocked - user not logged in');

                        // Clear the author mode preference
                        localStorage.removeItem('isAuthorMode');
                        localStorage.removeItem('authorModeTimestamp');

                        // Force checkbox off
                        authorModeToggle.checked = false;

                        // Show authentication required dialog
                        showDialog({
                            modal: true,
                            title: 'Authentication Required',
                            dialogMsg: 'Attempted to restore you to Author Mode but you must be logged in for that.',
                            rightButtons: [{
                                class: 'dialog-button',
                                text: 'OK',
                                onClick: 'closeDialog()'
                            }]
                        });

                        // Force normal mode
                        updateAuthorModeVisuals(false);
                        notifyAuthorModeChange(false);
                        await syncAuthorModeWithServer(false);
                    } else {
                        // User is logged in or wasn't in author mode - proceed normally
                        authorModeToggle.checked = isAuthorMode;
                        console.log('Author Mode state set to:', isAuthorMode);

                        // Update visual state
                        updateAuthorModeVisuals(isAuthorMode);

                        // Notify other systems about initial author mode state
                        notifyAuthorModeChange(isAuthorMode);

                        // Synchronize initial state with server and wait for completion
                        await syncAuthorModeWithServer(isAuthorMode);
                    }
                }

                console.log('Author Mode initialization complete');
            } else {
                console.error('Author Mode toggle not found! Element ID: authorModeToggle');
                // Let's check if the container exists
                const container = document.querySelector('.dev-mode-toggle');
                console.log('Author Mode container found:', container);
            }
        }

        /**
         * Ensure checkbox and mode state are synchronized
         * Called after dialog interactions to prevent desync
         */
        function validateModeSync() {
            const authorModeToggle = document.getElementById('authorModeToggle');
            if (authorModeToggle) {
                const checkboxState = authorModeToggle.checked;
                const storageState = localStorage.getItem('isAuthorMode') === 'true';

                if (checkboxState !== storageState) {
                    console.log('Mode sync issue detected, correcting...');
                    console.log('Checkbox:', checkboxState, 'Storage:', storageState);

                    // Trust localStorage as the source of truth
                    authorModeToggle.checked = storageState;
                    updateAuthorModeVisuals(storageState);
                    applyAuthorModeTheme(storageState);
                }
            }
        }

        /**
         * Toggle author mode with user confirmation
         */
        async function toggleAuthorMode(checkbox) {
            // Prevent action if checkbox is disabled (user not an author)
            if (checkbox.disabled) {
                checkbox.checked = false; // Ensure it stays unchecked
                return;
            }

            const isAuthorMode = checkbox.checked;
            const wasAuthorMode = localStorage.getItem('isAuthorMode') === 'true';

            // If switching modes, check for unsaved document first
            if (isAuthorMode !== wasAuthorMode) {
                // Check if there's an open document with unsaved changes
                // These variables come from edit.php which is loaded by profiler_form.php
                const hasOpenDocument = typeof currentFile !== 'undefined' &&
                    currentFile &&
                    currentFile !== "<?php echo $untitledName ?>";
                const hasChanges = typeof isDocumentChanged !== 'undefined' && isDocumentChanged;

                // If there's an open document (regardless of changes), handle it first
                if (hasOpenDocument || hasChanges) {
                    await showDocumentHandlingDialog(checkbox, isAuthorMode, wasAuthorMode, hasChanges);
                    return;
                }

                // No open document, proceed with normal mode switch confirmation
                await showModeConfirmationDialog(checkbox, isAuthorMode, wasAuthorMode);
            }
        }

        // Separate function for document handling dialog
        async function showDocumentHandlingDialog(checkbox, isAuthorMode, wasAuthorMode, hasUnsavedChanges) {
            const modeText = isAuthorMode ? 'Author' : 'Normal';
            const currentFileName = typeof currentFile !== 'undefined' ? currentFile : 'Untitled';

            const dialogMessage = hasUnsavedChanges ?
                `<div style="margin-bottom: 15px;">
                    <p><strong>Current file:</strong> "${currentFileName}"</p>
                    <p style="color: #d73527; font-weight: 500; margin-top: 12px;">
                        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>
                        The current file has unsaved changes.
                    </p>
                    <p style="margin-top: 12px;">To switch to ${modeText} mode, you must first close the current document.</p>
                </div>` :
                `<div style="margin-bottom: 15px;">
                    <p><strong>Current file:</strong> "${currentFileName}"</p>
                    <p style="margin-top: 12px;">To switch to ${modeText} mode, you must first close the current document.</p>
                </div>`;

            const buttons = hasUnsavedChanges ? [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'cancelDocHandlingForModeSwitch()'
                },
                {
                    text: 'Discard Changes & Switch Mode',
                    class: 'btn btn-warning',
                    onclick: 'discardAndSwitchMode()'
                },
                {
                    text: 'Save & Switch Mode',
                    class: 'btn btn-primary',
                    onclick: 'saveAndSwitchMode()'
                }
            ] : [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'cancelDocHandlingForModeSwitch()'
                },
                {
                    text: 'Close & Switch Mode',
                    class: 'btn btn-primary',
                    onclick: 'closeAndSwitchMode()'
                }
            ];

            // Create temporary functions for document handling
            window.cancelDocHandlingForModeSwitch = function() {
                checkbox.checked = wasAuthorMode;
                closeDialog();
                cleanupDocHandlingFunctions();
            };

            window.saveAndSwitchMode = async function() {
                const assn_ID = getAssnID();
                // saveFile is from edit.php (shared global scope)
                const saved = await saveFile(assn_ID);
                if (saved) {
                    // clearEditor is from edit.php (shared global scope)
                    clearEditor();
                    closeDialog();
                    cleanupDocHandlingFunctions();
                    // Now proceed with mode switch
                    await showModeConfirmationDialog(checkbox, isAuthorMode, wasAuthorMode);
                } else {
                    // Save failed, revert checkbox
                    checkbox.checked = wasAuthorMode;
                    cleanupDocHandlingFunctions();
                }
            };

            window.discardAndSwitchMode = function() {
                // clearEditor is from edit.php (shared global scope)
                clearEditor();
                closeDialog();
                cleanupDocHandlingFunctions();
                // Now proceed with mode switch
                showModeConfirmationDialog(checkbox, isAuthorMode, wasAuthorMode);
            };

            window.closeAndSwitchMode = function() {
                // clearEditor is from edit.php (shared global scope)
                clearEditor();
                closeDialog();
                cleanupDocHandlingFunctions();
                // Now proceed with mode switch
                showModeConfirmationDialog(checkbox, isAuthorMode, wasAuthorMode);
            };

            window.cleanupDocHandlingFunctions = function() {
                delete window.cancelDocHandlingForModeSwitch;
                delete window.saveAndSwitchMode;
                delete window.discardAndSwitchMode;
                delete window.closeAndSwitchMode;
                delete window.cleanupDocHandlingFunctions;
            };

            showDialog({
                title: `Close Document to Switch Mode`,
                dialogMsg: dialogMessage,
                modal: true,
                width: '<?php echo $dlg_width_normal; ?>',
                buttons: buttons
            });
        }

        // Separate function for mode confirmation dialog
        async function showModeConfirmationDialog(checkbox, isAuthorMode, wasAuthorMode) {
            const modeText = isAuthorMode ? 'Author' : 'Normal';
            const warningText = isAuthorMode ? "Author Mode enables experts on CID oversight to create specialized templates a user can select from the <em><b>Create Documents</b></em> menu, enabling HOA directors and owners to have HOA handbooks and documents customized for their specific homeowners association from its profile." : "You are returning from Author Mode to Normal Mode.";

            // Use showDialog instead of system confirm
            // Create temporary functions for dialog buttons
            window.cancelModeSwitch = function() {
                // User cancelled, revert checkbox
                checkbox.checked = wasAuthorMode;
                closeDialog();
                // Validate synchronization
                validateModeSync();
                // Clean up temporary functions
                delete window.cancelModeSwitch;
                delete window.confirmModeSwitch;
                delete window.closeModeDialog;
            };

            window.confirmModeSwitch = async function() {
                // User confirmed, proceed with mode switch
                closeDialog();

                // If switching to Author Mode, ensure templates folder exists
                if (isAuthorMode) {
                    createTemplatesFolder();
                }

                // Save state to localStorage
                localStorage.setItem('isAuthorMode', isAuthorMode.toString());
                localStorage.setItem('authorModeTimestamp', new Date().toISOString());

                // Synchronize with server session (await to ensure completion)
                await syncAuthorModeWithServer(isAuthorMode);

                // Update visuals
                updateAuthorModeVisuals(isAuthorMode);

                // Apply theme styling based on new mode
                applyThemeColors(isAuthorMode);

                // Navigate to appropriate page based on new mode
                if (isAuthorMode) {
                    // Switching to Author mode - go to "Create Test Profiles"
                    activateCollapsible("profile");
                } else {
                    // Switching to Normal mode - go to "Create Profile"
                    activateCollapsible("profile");
                }

                // The other mode keeps its profiles elsewhere; its own load sets the time again
                updateProfileLastSaved(null);

                // Notify other components about the mode change
                notifyAuthorModeChange(isAuthorMode);

                // Validate synchronization
                validateModeSync();

                // Clean up temporary functions
                delete window.cancelModeSwitch;
                delete window.confirmModeSwitch;
                delete window.closeModeDialog;
            };

            // Custom close handler that acts like cancel
            window.closeModeDialog = function(event) {
                // Same as cancel - revert checkbox and close
                checkbox.checked = wasAuthorMode;
                closeDialog(event);
                // Validate synchronization
                validateModeSync();
                // Clean up temporary functions
                delete window.cancelModeSwitch;
                delete window.confirmModeSwitch;
                delete window.closeModeDialog;
            };

            showDialog({
                title: `Switch to ${modeText} mode?`,
                dialogMsg: `${warningText}<br><br>Continue?`,
                modal: true,
                width: '<?php echo $dlg_width_normal; ?>',
                buttons: [{
                        text: 'Cancel',
                        class: 'btn-secondary',
                        onclick: 'cancelModeSwitch()'
                    },
                    {
                        text: 'Continue',
                        class: 'btn-primary button-default',
                        onclick: 'confirmModeSwitch()'
                    }
                ]
            });

            // After creating the dialog, override the close button onclick
            setTimeout(() => {
                const dialog = document.getElementById('modal_dialog');
                if (dialog) {
                    const closeButton = dialog.querySelector('.close');
                    if (closeButton) {
                        closeButton.setAttribute('onclick', 'closeModeDialog(event)');
                    }
                }
            }, 10);
        }

        /**
         * Update visual indicators for author mode
         */
        function updateAuthorModeVisuals(isAuthorMode) {
            const authorModeLabel = document.getElementById('authorModeLabel');
            const authorModeToggle = document.getElementById('authorModeToggle');

            if (authorModeLabel) {
                if (isAuthorMode) {
                    authorModeLabel.style.color = '<?php echo $color_dark_dev; ?>'; // Dev color when active
                    authorModeLabel.style.fontWeight = 'bold';
                    authorModeLabel.textContent = 'Author Mode';
                } else {
                    authorModeLabel.style.color = '<?php echo $color_dark_dev; ?>'; // Dev color when inactive
                    authorModeLabel.style.fontWeight = 'normal';
                    authorModeLabel.textContent = 'Author Mode';
                }
            }

            // Ensure checkbox is synchronized with actual mode state
            if (authorModeToggle) {
                authorModeToggle.checked = isAuthorMode;
            }

            // Apply theme colors to the page
            applyThemeColors(isAuthorMode);
        }

        /**
         * Apply theme colors based on mode (normal vs dev)
         */
        function applyThemeColors(isAuthorMode) {
            // Define color palettes
            const normalColors = {
                primary: '<?php echo $color_dark_norm; ?>',
                secondary: '<?php echo $color_light_norm; ?>',
                medium: '<?php echo $color_medium_norm; ?>',
                lightest: '<?php echo $color_lightest_norm; ?>',
                darkest: '<?php echo $color_dark_norm; ?>'
            };

            const devColors = {
                primary: '<?php echo $color_dark_dev; ?>',
                secondary: '<?php echo $color_light_dev; ?>',
                medium: '<?php echo $color_medium_dev; ?>',
                lightest: '<?php echo $color_lightest_dev; ?>',
                darkest: '<?php echo $color_dark_dev; ?>'
            };

            const colors = isAuthorMode ? devColors : normalColors;

            // Make theme colors available globally for other included files
            window.HOA_THEME_COLORS = colors;

            // Apply comprehensive theme system using body classes
            document.body.classList.toggle('author-mode', isAuthorMode);
            document.body.classList.toggle('normal-mode', !isAuthorMode);

            // Show/hide global profile selector bar based on mode
            if (isAuthorMode) {
                createProfileSelectorBar();
            } else {
                removeProfileSelectorBar();
            }

            // Refresh button states to apply new theme styling via CSS filters
            // Don't reset activity if it has already been changed from default (e.g., by document restoration)
            if (typeof updateButtonStates === 'function') {
                if (currentActiveActivity === "profile") {
                    updateButtonStates("profile");
                } else {
                    // Just refresh the button highlights without changing the activity
                    updateButtonStates(currentActiveActivity);
                }
            }

            console.log(`Applied ${isAuthorMode ? 'author-mode' : 'normal-mode'} theme`);
        }

        /**
         * Notify other systems of author mode changes
         */
        function notifyAuthorModeChange(isAuthorMode) {
            // Dispatch new custom event for author mode
            const authorEvent = new CustomEvent('authorModeChanged', {
                detail: {
                    isAuthorMode: isAuthorMode
                }
            });
            document.dispatchEvent(authorEvent);

            // Call page-specific handlers if they exist
            if (typeof onAuthorModeChanged === 'function') {
                onAuthorModeChanged(isAuthorMode);
            }
        }

        /**
         * Global helper function to check author mode state
         */
        function isAuthorMode() {
            return localStorage.getItem('isAuthorMode') === 'true';
        }

        /**
         * Global helper function to get current author mode state
         */
        function getAuthorModeState() {
            return {
                isEnabled: isAuthorMode(),
                timestamp: localStorage.getItem('authorModeTimestamp') || new Date().toISOString()
            };
        }

        // Fallback helpers used by publish cover workflows (shared global scope)
        if (typeof isAuthorModeActive !== 'function') {
            function isAuthorModeActive() {
                return !!(window?.HOA_CONFIG?.session?.authorMode || window?.HOA_CONFIG?.session?.isAuthor || window?.HOA_CONFIG?.isAuthorMode || isAuthorMode());
            }
        }

        if (typeof updateBylinePermissionVisibility !== 'function') {
            function updateBylinePermissionVisibility() {
                const show = isAuthorModeActive();
                const modalWrap = document.getElementById('modal_authorOmitBylineWrap');
                if (modalWrap) modalWrap.style.display = show ? 'flex' : 'none';
                const inlineWrap = document.getElementById('yamlAuthorOmitBylineWrap');
                if (inlineWrap) inlineWrap.style.display = show ? 'flex' : 'none';
            }
        }

        /**
         * Programmatically activate Author Mode (used by restoration flows)
         */
        async function activateAuthorMode() {
            const toggle = document.getElementById('authorModeToggle');

            // Respect disabled toggle (non-author users)
            if (toggle && toggle.disabled) {
                console.warn('activateAuthorMode: toggle disabled; cannot enable Author Mode');
                return false;
            }

            // Persist state
            localStorage.setItem('isAuthorMode', 'true');
            localStorage.setItem('authorModeTimestamp', new Date().toISOString());

            // Reflect UI
            if (toggle) {
                toggle.checked = true;
            }
            updateAuthorModeVisuals(true);
            notifyAuthorModeChange(true);

            // Sync with server session; non-blocking
            if (typeof syncAuthorModeWithServer === 'function') {
                try {
                    await syncAuthorModeWithServer(true);
                } catch (e) {
                    console.warn('activateAuthorMode: syncAuthorModeWithServer failed:', e);
                }
            }

            // Ensure author templates folder exists (optional safety)
            if (typeof createTemplatesFolder === 'function') {
                createTemplatesFolder();
            }

            return true;
        }

        /**
         * Synchronize Author Mode state with server session
         */
        async function syncAuthorModeWithServer(isAuthorMode) {
            try {
                const response = await fetch('/docs_factory/utilities/sync_author_mode.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        isAuthorMode: isAuthorMode
                    })
                });

                const data = await response.json();

                if (data.success) {
                    console.log('✅ Author Mode synchronized with server:', data.isAuthorMode);
                    return true;
                } else {
                    console.error('❌ Failed to sync Author Mode with server:', data.error);
                    return false;
                }
            } catch (error) {
                console.error('❌ Error syncing Author Mode with server:', error);
                return false;
            }
        }

        /**
         * Create templates folder for Author Mode if it doesn't exist
         * This folder exists within the author's reserved directory in docs_factory/authorfiles/{author_ID}/templates/
         */
        async function createTemplatesFolder() {
            try {
                // Get or create author ID
                const author_ID = await create_author_ID();

                if (!author_ID) {
                    console.warn('Templates folder creation skipped: No author ID available');
                    return;
                }

                const response = await fetch('../docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'createAuthorTemplatesFolder',
                        author_ID: author_ID
                    })
                });

                const data = await response.json();
                if (data.success) {
                    console.log('Author templates folder ready for Author Mode:', data.message);
                } else {
                    console.warn('Author templates folder creation note:', data.error);
                    // Don't show error to user as this is non-critical
                }
            } catch (error) {
                console.warn('Author templates folder creation failed:', error);
                // Don't show error to user as this is non-critical
            }
        }

        /**
         * Format file size in human readable format
         * @param {number} bytes - File size in bytes
         * @returns {string} Formatted file size string
         */
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
        }

        /**
         * Format message template with replacements
         * @param {string} template - Template string with {key} placeholders
         * @param {Object} replacements - Object with key-value pairs for replacement
         * @returns {string} Formatted message
         */
        function formatMessage(template, replacements = {}) {
            return template.replace(/\{(\w+)\}/g, (match, key) => replacements[key] || match);
        }

        /**
         * UNIFIED ERROR DISPLAY SYSTEM
         * Single source of truth for all error message display and suggestions
         * Reads from template-error-messages.json configuration
         * @param {Object} errorAnalysis - Analysis result from analyzeExpressionSyntax()
         * @param {Object} uiCurrentError - Current error state with sub-expressions
         * @returns {string} Complete HTML for error display with suggestions
         */
        function generateUnifiedErrorDisplay(errorAnalysis, uiCurrentError) {
            Logger.debug("🎨 UNIFIED DISPLAY: Generating error display for type:", errorAnalysis.errorType);

            // Load template error messages (this should be loaded once and cached)
            const templateErrorMessages = <?php
                                            $json_file = __DIR__ . '/../docs_factory/src/template-error-messages.json';
                                            if (file_exists($json_file)) {
                                                echo file_get_contents($json_file);
                                            } else {
                                                echo '{}';
                                            }
                                            ?>;

            // Get error type configuration
            const errorConfig = templateErrorMessages.error_types?.[errorAnalysis.errorType];
            if (!errorConfig) {
                Logger.debug("�� UNIFIED DISPLAY: No config found for error type:", errorAnalysis.errorType);
                return generateFallbackErrorDisplay(errorAnalysis, uiCurrentError);
            }

            Logger.debug("🎨 UNIFIED DISPLAY: Using config:", errorConfig);

            // Determine display mode
            let displayMode = 'generic';
            let displayConfig = templateErrorMessages.display_modes?.step_by_step?.generic;

            if (errorAnalysis.errorType === 'nested_braces') {
                displayMode = 'nested_braces';
                displayConfig = templateErrorMessages.display_modes?.step_by_step?.nested_braces;
            } else if (uiCurrentError.hasSubExpressions && uiCurrentError.subExpressions &&
                (uiCurrentError.originalSubExpressionCount || uiCurrentError.subExpressions.length) > 1) {
                displayMode = 'multiple_subexpressions';
                displayConfig = templateErrorMessages.display_modes?.step_by_step?.multiple_subexpressions;
            } else if (uiCurrentError.hasSubExpressions && uiCurrentError.subExpressions &&
                uiCurrentError.subExpressions.length === 1 && errorConfig.suggestion) {
                displayMode = 'single_subexpression';
                displayConfig = templateErrorMessages.display_modes?.step_by_step?.single_subexpression;
            }

            Logger.debug("🎨 UNIFIED DISPLAY: Display mode:", displayMode);

            // Generate content based on display mode
            let stepByStepContent = '';

            if (displayMode === 'nested_braces') {
                stepByStepContent = `
                    <div style="color: <?php echo $color_text_primary; ?>; font-weight: 500; margin-bottom: 8px;">${displayConfig.title}</div>
                    <div style="color: <?php echo $color_text_secondary; ?>; margin-bottom: 8px;">${displayConfig.description}</div>
                    <div style="color: <?php echo $color_text_primary; ?>; margin-bottom: 4px;"><strong>How to fix:</strong></div>
                    <ol style="margin: 4px 0 0 20px; padding: 0; color: <?php echo $color_text_primary; ?>;">
                        ${displayConfig.steps.map(step => `<li style="margin-bottom: 4px;">${step}</li>`).join('')}
                    </ol>`;
            } else if (displayMode === 'multiple_subexpressions') {
                const originalCount = uiCurrentError.originalSubExpressionCount || uiCurrentError.subExpressions.length;
                const filteredCount = uiCurrentError.subExpressions.length;
                const wasFiltered = originalCount !== filteredCount;

                const description = wasFiltered ?
                    formatMessage(displayConfig.description_template, {
                        ORIGINAL_COUNT: originalCount,
                        FILTERED_COUNT: filteredCount
                    }) :
                    displayConfig.description_single;

                stepByStepContent = `
                    <div style="color: <?php echo $color_text_primary; ?>; font-weight: 500; margin-bottom: 8px;">${displayConfig.title}</div>
                    <div style="color: <?php echo $color_text_secondary; ?>; margin-bottom: 8px;">${description}</div>
                    <div style="color: <?php echo $color_text_primary; ?>; margin-bottom: 4px;"><strong>Step-by-step process:</strong></div>
                    <ol style="margin: 4px 0 0 20px; padding: 0; color: <?php echo $color_text_primary; ?>;">
                        ${displayConfig.steps.map(step => `<li style="margin-bottom: 4px;">${step}</li>`).join('')}
                    </ol>`;
            } else if (displayMode === 'single_subexpression') {
                const title = formatMessage(displayConfig.title_template, {
                    SUGGESTION: errorConfig.suggestion
                });
                stepByStepContent = `
                    <div style="color: <?php echo $color_text_primary; ?>; font-weight: 500; margin-bottom: 8px;">${title}</div>
                    <div style="color: <?php echo $color_text_secondary; ?>; font-size: 0.9em;">${displayConfig.description}</div>`;

                // Add auto-fix suggestion if available
                if (displayConfig.show_autofix && (errorAnalysis.suggestedFix || errorConfig.fix_character)) {
                    const fixText = errorAnalysis.suggestedFix || errorConfig.fix_character || errorConfig.fix_hint;
                    stepByStepContent += `
                        <div style="margin-top: 8px; padding: 6px; background: <?php echo $color_bg_medium; ?>; border: 1px solid <?php echo $color_border_light; ?>; border-radius: 3px;">
                            <div style="font-size: 0.85em; color: <?php echo $color_text_primary; ?>; margin-bottom: 4px;"><strong>🔧 Suggested Fix:</strong></div>
                            <code style="background: #e9ecef; padding: 2px 6px; border-radius: 3px; font-family: 'SFMono-Regular', Consolas, monospace; color: <?php echo $color_text_primary; ?>; font-size: 0.85em;">${fixText}</code>
                        </div>`;
                }
            } else {
                // Generic fallback
                stepByStepContent = `
                    <div style="color: #495057; font-weight: 500; margin-bottom: 8px;">${errorConfig.suggestion || displayConfig.title}</div>
                    <div style="color: #6c757d; font-size: 0.9em;">${displayConfig.description}</div>`;
            }

            // Get theme color
            const mediumColor = document.body.classList.contains('author-mode') ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';

            // Return complete HTML
            return `
                <div style="margin-bottom: 16px; padding: 12px; background: <?php echo getThemeColor('lightest'); ?>; border-left: 4px solid ${mediumColor}; border-radius: 0 6px 6px 0;">
                    <div style="font-weight: bold; color: ${mediumColor}; margin-bottom: 8px; font-size: 1em;">💡 ${errorConfig.suggestion || 'Quick Fix Suggestion'}:</div>
                    <div style="font-family: -apple-system, BlinkMacSystemFont, sans-serif; font-size: 0.95em; background: #fff; padding: 12px; border-radius: 4px; border: 1px solid #dee2e6; line-height: 1.5;">
                        ${stepByStepContent}
                    </div>
                </div>`;
        }

        /**
         * Fallback error display for unknown error types
         * @param {Object} errorAnalysis - Analysis result
         * @param {Object} uiCurrentError - Current error state
         * @returns {string} Basic HTML for error display
         */
        function generateFallbackErrorDisplay(errorAnalysis, uiCurrentError) {
            Logger.debug("🎨 UNIFIED DISPLAY: Using fallback display");
            const mediumColor = document.body.classList.contains('author-mode') ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';
            const suggestion = errorAnalysis.suggestion || 'Check expression syntax';

            return `
                <div style="margin-bottom: 16px; padding: 12px; background: <?php echo getThemeColor('lightest'); ?>; border-left: 4px solid ${mediumColor}; border-radius: 0 6px 6px 0;">
                    <div style="font-weight: bold; color: ${mediumColor}; margin-bottom: 8px; font-size: 1em;">💡 Quick Fix Suggestion:</div>
                    <div style="font-family: -apple-system, BlinkMacSystemFont, sans-serif; font-size: 0.95em; background: #fff; padding: 12px; border-radius: 4px; border: 1px solid #dee2e6; line-height: 1.5;">
                        <div style="color: #495057; font-weight: 500; margin-bottom: 8px;">${suggestion}</div>
                        <div style="color: #6c757d; font-size: 0.9em;">Check your expression for syntax issues</div>
                    </div>
                </div>`;
        }

        editPaneHeight = window.innerHeight; // Set height of iframe for document editing
        document.addEventListener("DOMContentLoaded", function() {
            const editContainerEl = document.getElementById("editContainer");
            if (editContainerEl) {
                editContainerEl.style.height = editPaneHeight + "px"; // Set height of iframe for document editing
            } else {
                console.warn('editContainer not found; skipping height set');
            }

            // Listen for custom event to activate edit page from document restoration
            document.addEventListener('activateEditPage', function(event) {
                console.log('Received activateEditPage event from:', event.detail.source);

                // Use setTimeout with retry logic to ensure edit collapsible is ready
                const attemptActivation = (attempt = 1, maxAttempts = 10) => {
                    const editElement = document.getElementById('page_edit');
                    if (editElement) {
                        activateCollapsible("edit");
                    } else if (attempt < maxAttempts) {
                        setTimeout(() => attemptActivation(attempt + 1, maxAttempts), 100);
                    } else {
                        console.error('Failed to activate edit page - element not found after', maxAttempts, 'attempts');
                    }
                };

                attemptActivation();
            });
        });

        var activities = ["profile", "create", "edit", "publish", "package-publish"]; // Set activity to open and close
        var currentActiveActivity = "profile"; // Default active activity
        var isProfileComplete = false;
        var isDocGenerated = false;
        var formVerifiedAtLeastOnce = false; // Flag to indicate form has been verified at least once
    </script>
    <?php require __DIR__ . '/../docs_factory/educational_org_config.php'; ?>

    <!-- ================================================================
         SECTION 2: HTML STRUCTURE & NAVIGATION
         ================================================================
         
         This section contains the HTML structure, CSS styles, and
         basic page layout. Includes Author Mode styling and navigation
         setup that applies to all activity pages.
         
         COMPONENTS:
         - Author Mode visual indicators and toggle styles
         - Base page layout and responsive design
         - Navigation header include
         - Activity page containers
         
         DEPENDENCIES: Provides structure for all included activities
         ================================================================ -->

    <!-- Author Mode Styles -->
    <style>
        /* Author Mode Visual Indicators - top bar removed per user request */

        .dev-mode-toggle input[type="checkbox"]:checked+span {
            color: <?php echo $color_dark_dev; ?> !important;
            font-weight: bold !important;
        }

        .session-activity-indicator {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-right: 12px;
            font-size: 0.85em;
            color: <?php echo $color_dark_norm; ?>;
            white-space: nowrap;
        }

        .session-activity-indicator .session-activity-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: <?php echo $color_success; ?>;
            flex-shrink: 0;
        }

        .session-activity-indicator .session-activity-text {
            line-height: 1;
        }

        /* Profile context indicators */
        .profile-context-indicator {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75em;
            font-weight: bold;
            margin-left: 8px;
        }

        .profile-context-user {
            background: <?php echo $color_success; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .profile-context-test {
            background: <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        /* Progress SVG Dynamic Styling */
        .progress-svg {
            cursor: pointer;
            transition: all 0.3s ease;
        }

        /* ==============================
           COMPREHENSIVE THEME SYSTEM - OPTION A (Body Class Approach)
           ============================== */

        /* Progress Button Styles - Simple CSS Filter Theming */
        .progress-img {
            transition: opacity 0.3s ease, transform 0.2s ease, filter 0.3s ease;
        }

        /* Normal Mode - Blue Theme (original SVG colors) */
        .normal-mode .progress-img.active {
            opacity: 1;
            transform: scale(1.08);
            filter: drop-shadow(0 2px 8px rgba(0, 51, 102, 0.6)) brightness(1.38) saturate(0.88);
            /* Active tab: larger scale, strong shadow, two-steps lighter blue fill */
        }

        .normal-mode .progress-img.outline {
            opacity: 0.92;
            transform: scale(1);
            filter: brightness(1);
            /* Non-active but enabled: keep legible to avoid looking disabled */
        }

        /* Author Mode - Orange/Brown Theme */
        .author-mode .progress-img.active {
            opacity: 1;
            transform: scale(1.08);
            filter: hue-rotate(-170deg) saturate(1.02) brightness(1.42) drop-shadow(0 2px 8px rgba(139, 69, 19, 0.6));
            /* Active tab: larger scale, strong shadow, two-steps lighter author-mode fill */
        }

        .author-mode .progress-img.outline {
            opacity: 0.92;
            transform: scale(1);
            filter: hue-rotate(-170deg) saturate(1.0) brightness(1);
            /* Non-active but enabled: keep legible to avoid looking disabled */
        }

        /* Common States */
        .progress-img.disabled {
            opacity: 0.4;
            filter: grayscale(1);
        }

        .progress-img:hover:not(.disabled) {
            opacity: 0.9;
            transform: scale(1.02);
        }

        /* Theme-Aware Headers and Navigation */
        .normal-mode .page-header,
        .normal-mode .nav-primary {
            color: <?php echo $color_primary; ?>;
            border-color: <?php echo $color_primary; ?>;
        }

        .author-mode .page-header,
        .author-mode .nav-primary {
            color: <?php echo $color_primary_dev; ?>;
            border-color: <?php echo $color_primary_dev; ?>;
        }

        /* Theme-Aware Headings - Using Darkest Colors */
        .normal-mode h1,
        .normal-mode h2,
        .normal-mode h3,
        .normal-mode h4,
        .normal-mode h5,
        .normal-mode h6 {
            color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode h1,
        .author-mode h2,
        .author-mode h3,
        .author-mode h4,
        .author-mode h5,
        .author-mode h6 {
            color: <?php echo $color_dark_dev; ?>;
        }

        /* Theme-Aware Buttons */
        .normal-mode .btn-primary,
        .normal-mode .btn-theme {
            background-color: <?php echo $color_primary; ?>;
            border-color: <?php echo $color_primary; ?>;
        }

        .author-mode .btn-primary,
        .author-mode .btn-theme {
            background-color: <?php echo $color_primary_dev; ?>;
            border-color: <?php echo $color_primary_dev; ?>;
        }

        /* Hide Create Document button in Author Mode */
        .author-mode #genDocsButton {
            display: none !important;
        }

        /* Hide 4th top tab in Author Mode (Package & Publish now accessed from Publish workflow) */
        .author-mode #progress_publish_img {
            display: none !important;
        }

        /* Theme-Aware Default Buttons (overrides style_sheet.css) */
        .normal-mode button.button-default,
        .normal-mode .button-default {
            background-color: <?php echo $color_lightest_norm; ?>;
            border-color: <?php echo $color_medium_norm; ?>;
        }

        .author-mode button.button-default,
        .author-mode .button-default {
            background-color: <?php echo $color_lightest_dev; ?>;
            border-color: <?php echo $color_medium_dev; ?>;
        }

        /* Theme-Aware Links */
        .normal-mode a:not(.btn),
        .normal-mode .link-theme {
            color: <?php echo $color_primary; ?>;
        }

        .author-mode a:not(.btn),
        .author-mode .link-theme {
            color: <?php echo $color_primary_dev; ?>;
        }

        /* Theme-Aware Accents */
        .normal-mode .accent-border {
            border-color: <?php echo $color_light_norm; ?>;
        }

        .author-mode .accent-border {
            border-color: <?php echo $color_light_dev; ?>;
        }

        .normal-mode .accent-bg {
            background-color: <?php echo $color_light_norm; ?>;
        }

        .author-mode .accent-bg {
            background-color: <?php echo $color_light_dev; ?>;
        }

        /* Theme-Aware Dialog Styling */
        /* Modal Dialog Headers */
        .normal-mode .modal-header {
            background-color: <?php echo $color_dark_norm; ?>;
            border-bottom: 2px solid <?php echo $color_dark_norm; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .author-mode .modal-header {
            background-color: <?php echo $color_dark_dev; ?>;
            border-bottom: 2px solid <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        /* Modal Dialog Titles */
        .normal-mode .modal-title {
            color: <?php echo $color_text_light; ?>;
            font-weight: 600;
        }

        .author-mode .modal-title {
            color: <?php echo $color_text_light; ?>;
            font-weight: 600;
        }

        /* Modal Dialog Close Buttons */
        .normal-mode .modal-header .close {
            color: <?php echo $color_text_light; ?>;
            opacity: 0.8;
        }

        .author-mode .modal-header .close {
            color: <?php echo $color_text_light; ?>;
            opacity: 0.8;
        }

        .normal-mode .modal-header .close:hover {
            color: <?php echo $color_text_light; ?>;
            opacity: 1;
        }

        .author-mode .modal-header .close:hover {
            color: <?php echo $color_text_light; ?>;
            opacity: 1;
        }

        /* Non-Modal Dialog Headers - High Specificity */
        body.normal-mode .non-modal-dialog .dialog-header,
        body.normal-mode .dialog-header {
            background-color: <?php echo $color_dark_norm; ?> !important;
            border-bottom: 2px solid <?php echo $color_dark_norm; ?> !important;
            color: <?php echo $color_text_light; ?> !important;
        }

        body.author-mode .non-modal-dialog .dialog-header,
        body.author-mode .dialog-header {
            background-color: <?php echo $color_dark_dev; ?> !important;
            border-bottom: 2px solid <?php echo $color_dark_dev; ?> !important;
            color: <?php echo $color_text_light; ?> !important;
        }

        /* Non-Modal Dialog Titles - High Specificity */
        body.normal-mode .non-modal-dialog .dialog-title,
        body.normal-mode .dialog-title {
            color: <?php echo $color_text_light; ?> !important;
            font-weight: 600;
        }

        body.author-mode .non-modal-dialog .dialog-title,
        body.author-mode .dialog-title {
            color: <?php echo $color_text_light; ?> !important;
            font-weight: 600;
        }

        /* Non-Modal Dialog Close Buttons - High Specificity */
        body.normal-mode .non-modal-dialog .dialog-close,
        body.normal-mode .dialog-close {
            color: <?php echo $color_text_light; ?> !important;
            opacity: 0.8;
            background: none;
            border: none;
        }

        body.author-mode .non-modal-dialog .dialog-close,
        body.author-mode .dialog-close {
            color: <?php echo $color_text_light; ?> !important;
            opacity: 0.8;
            background: none;
            border: none;
        }

        body.normal-mode .non-modal-dialog .dialog-close:hover,
        body.normal-mode .dialog-close:hover {
            color: <?php echo $color_text_light; ?> !important;
            opacity: 1;
        }

        body.author-mode .non-modal-dialog .dialog-close:hover,
        body.author-mode .dialog-close:hover {
            color: <?php echo $color_text_light; ?> !important;
            opacity: 1;
        }

        /* Alert Dialog Icon Colors */
        .normal-mode .alert-header i {
            color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode .alert-header i {
            color: <?php echo $color_dark_dev; ?>;
        }

        /* Alert Dialog Header Text */
        .normal-mode .alert-header span {
            color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode .alert-header span {
            color: <?php echo $color_dark_dev; ?>;
        }

        /* Theme-Aware Checkbox Styling */
        /* Custom Bootstrap checkboxes */
        body.normal-mode .custom-control-input:checked~.custom-control-label::before {
            background-color: <?php echo $color_medium_norm; ?> !important;
            border-color: <?php echo $color_medium_norm; ?> !important;
        }

        body.author-mode .custom-control-input:checked~.custom-control-label::before {
            background-color: <?php echo $color_medium_dev; ?> !important;
            border-color: <?php echo $color_medium_dev; ?> !important;
        }

        /* Standard HTML checkboxes with accent-color for modern browsers */
        body.normal-mode input[type="checkbox"] {
            accent-color: <?php echo $color_medium_norm; ?>;
        }

        body.author-mode input[type="checkbox"] {
            accent-color: <?php echo $color_medium_dev; ?>;
        }

        /* Focus states for custom checkboxes */
        body.normal-mode .custom-control-input:focus~.custom-control-label::before {
            box-shadow: 0 0 0 0.2rem rgba(58, 122, 219, 0.25) !important;
            /* rgba of medium_norm with 25% opacity */
        }

        body.author-mode .custom-control-input:focus~.custom-control-label::before {
            box-shadow: 0 0 0 0.2rem rgba(182, 100, 23, 0.25) !important;
            /* rgba of medium_dev with 25% opacity */
        }

        /* Disabled checkbox styling - make them visible but clearly disabled */
        /* Custom Bootstrap disabled checkboxes - higher specificity and darker colors */
        body.normal-mode .custom-control-input:disabled~.custom-control-label::before,
        body.normal-mode .custom-control-input[disabled]~.custom-control-label::before {
            background-color: #ced4da !important;
            /* Darker gray background for better visibility */
            border-color: #6c757d !important;
            /* Much darker border */
            opacity: 1 !important;
            /* Ensure full visibility */
        }

        body.author-mode .custom-control-input:disabled~.custom-control-label::before,
        body.author-mode .custom-control-input[disabled]~.custom-control-label::before {
            background-color: #ced4da !important;
            /* Darker gray background for better visibility */
            border-color: #6c757d !important;
            /* Much darker border */
            opacity: 1 !important;
            /* Ensure full visibility */
        }

        /* Disabled checkbox when checked - show a much darker indicator */
        body.normal-mode .custom-control-input:disabled:checked~.custom-control-label::before,
        body.normal-mode .custom-control-input[disabled]:checked~.custom-control-label::before {
            background-color: #495057 !important;
            /* Much darker gray to show checked state */
            border-color: #495057 !important;
        }

        body.author-mode .custom-control-input:disabled:checked~.custom-control-label::before,
        body.author-mode .custom-control-input[disabled]:checked~.custom-control-label::before {
            background-color: #495057 !important;
            /* Much darker gray to show checked state */
            border-color: #495057 !important;
        }

        /* Standard HTML disabled checkboxes - make them much more visible */
        body.normal-mode input[type="checkbox"]:disabled,
        body.normal-mode input[type="checkbox"][disabled] {
            opacity: 1 !important;
            /* Full visibility instead of faded */
            filter: contrast(2) brightness(0.7) !important;
            /* Darken and increase contrast */
        }

        body.author-mode input[type="checkbox"]:disabled,
        body.author-mode input[type="checkbox"][disabled] {
            opacity: 1 !important;
            /* Full visibility instead of faded */
            filter: contrast(2) brightness(0.7) !important;
            /* Darken and increase contrast */
        }

        /* ==============================
           SLIDE-IN INFO PANEL SYSTEM
           ============================== */

        .info-panel {
            position: fixed;
            top: 0;
            right: -320px;
            /* Start hidden off-screen */
            width: 300px;
            height: 100vh;
            background: white;
            border-left: 2px solid #ddd;
            box-shadow: -3px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 9999;
            transition: right 0.3s ease-in-out;
            overflow-y: auto;
            font-family: Arial, sans-serif;
        }

        .info-panel.show {
            right: 0;
            /* Slide in */
        }

        .info-panel-header {
            background: #f8f9fa;
            border-bottom: 1px solid #ddd;
            padding: 10px 20px;
            position: sticky;
            top: 0;
            z-index: 10;
            cursor: pointer;
            /* Make header clickable */
        }

        .info-panel-header:hover {
            background: #e9ecef;
            /* Visual feedback on hover */
        }

        .info-panel-title {
            font-size: 24px;
            /* Larger heading */
            font-weight: bold;
            margin: 0;
            color: #333;
            text-align: center;
        }

        /* Theme-aware title colors */
        .normal-mode .info-panel-title {
            color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode .info-panel-title {
            color: <?php echo $color_dark_dev; ?>;
        }

        .info-panel-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            /* Center the click to close message */
            margin: 0;
        }

        .info-panel-close {
            background: none;
            border: none;
            font-size: 24px;
            /* Larger close button */
            cursor: pointer;
            color: #666;
            padding: 0;
            width: 28px;
            /* Slightly larger hit area */
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 3px;
        }

        .info-panel-close:hover {
            background: #e9ecef;
            color: #333;
        }

        .info-panel-footer {
            padding: 15px 20px 20px 20px;
            border-top: 1px solid #e9ecef;
            background: #f8f9fa;
        }

        .info-panel-dont-show {
            display: flex;
            align-items: center;
            font-size: 13px;
            /* Slightly larger for better visibility */
            color: #333;
            /* Darker color for better visibility */
            font-weight: 500;
            /* Medium weight for emphasis */
            justify-content: center;
            /* Center the checkbox at bottom */
        }

        .info-panel-dont-show input[type="checkbox"] {
            margin-right: 6px;
            transform: scale(1.1);
            /* Slightly larger checkbox */
            margin-top: -8px;
            /* Lift checkbox higher - was -6px, now -8px (2px more) */
        }

        .info-panel-dont-show label {
            cursor: pointer;
            /* Make label clickable */
            user-select: none;
            /* Prevent text selection */
        }

        .info-panel-content {
            padding: 20px;
            line-height: 1.5;
        }

        .info-panel-content h4 {
            margin: 0 0 15px 0;
            font-size: 18px;
            color: #333;
        }

        .info-panel-content h5 {
            /* New h5 styling */
            margin: 0 0 15px 0;
            font-size: 16px;
            font-weight: 600;
            color: #333;
        }

        .info-panel-content p {
            margin: 0 0 15px 0;
            font-size: 14px;
            color: #555;
        }

        .info-panel-content ul {
            margin: 0 0 15px 0;
            padding-left: 20px;
        }

        .info-panel-content li {
            margin-bottom: 8px;
            font-size: 14px;
            color: #555;
        }

        /* ==============================
           GLOBAL PROFILE SELECTOR BAR (Author Mode Only)
           ============================== */

        .profile-selector-bar {
            background: linear-gradient(to bottom, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            padding: 0;
            display: none;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        body.author-mode .profile-selector-bar {
            display: block;
        }

        .profile-selector-content {
            display: flex;
            align-items: center;
            gap: 15px;
            max-width: 1400px;
            margin: 0;
            padding: 8px 20px;
        }

        .profile-selector-content label {
            margin: 0;
            font-weight: 400;
            color: #495057;
            white-space: nowrap;
            font-size: 13px;
        }

        .profile-selector-dropdown {
            width: 270px;
            padding: 6px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            background: white;
            font-size: 14px;
        }

        .profile-selector-dropdown:focus {
            border-color: <?php echo $color_medium_dev; ?>;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(<?php echo hexdec(substr($color_medium_dev, 1, 2)); ?>, <?php echo hexdec(substr($color_medium_dev, 3, 2)); ?>, <?php echo hexdec(substr($color_medium_dev, 5, 2)); ?>, 0.25);
        }

        .profile-status {
            flex: 1;
            padding: 4px 15px;
            background: #e9ecef;
            border-radius: 4px;
            display: none;
            font-size: 14px;
        }

        .profile-status.active {
            display: block;
            background: #d4edda;
            border: 1px solid #c3e6cb;
        }

        .profile-name {
            font-weight: 500;
            color: #155724;
        }

        .profile-selector-bar .btn-manage-profiles {
            padding: 4px 12px;
            font-size: 14px;
            border: 1px solid #6c757d;
            background: white;
            color: #6c757d;
            border-radius: 4px;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.2s;
        }

        .profile-selector-bar .btn-manage-profiles:hover {
            background: #6c757d;
            color: white;
        }

        /* ==============================
           TEMPLATE VARIABLES PANEL
           ============================== */

        .template-panel {
            position: fixed;
            top: 0;
            right: -420px;
            /* Wider than info panel for template content */
            width: 400px;
            height: 100vh;
            background: white;
            border-left: 2px solid #ddd;
            box-shadow: -3px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 9998;
            /* Slightly lower than info panel */
            transition: right 0.3s ease-in-out;
            overflow-y: auto;
            font-family: Arial, sans-serif;
        }

        .template-panel.show {
            right: 0;
        }

        .template-panel-header {
            background: #f8f9fa;
            border-bottom: 1px solid #ddd;
            padding: 10px 20px;
            position: sticky;
            top: 0;
            z-index: 10;
            cursor: pointer;
        }

        .template-panel-header:hover {
            background: #e9ecef;
        }

        .template-panel-title {
            font-size: 24px;
            font-weight: bold;
            margin: 0;
            color: #333;
            text-align: center;
        }

        /* Theme-aware template panel title colors */
        .author-mode .template-panel-title {
            color: <?php echo $color_dark_dev; ?>;
        }

        .template-panel-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
        }

        .template-panel-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #666;
            padding: 0;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 3px;
        }

        .template-panel-close:hover {
            background: #e9ecef;
            color: #333;
        }

        .template-panel-content {
            padding: 20px;
            line-height: 1.5;
        }

        .template-panel-content h4 {
            margin: 0 0 15px 0;
            font-size: 18px;
            color: #333;
        }

        .template-panel-content h5 {
            margin: 0 0 15px 0;
            font-size: 16px;
            font-weight: 600;
            color: #333;
        }

        .template-panel-content p {
            margin: 0 0 15px 0;
            font-size: 14px;
            color: #555;
        }

        .template-panel-content ul {
            margin: 0 0 15px 0;
            padding-left: 20px;
        }

        .template-panel-content li {
            margin-bottom: 8px;
            font-size: 14px;
            color: #555;
        }

        /* Info Panel Peek Tab - positioned in top navigation area at same level as activity buttons */
        .info-panel-peek-tab {
            position: fixed;
            right: -20px;
            top: 90px;
            /* Positioned at chevron button level, aligned with activity navigation */
            /* More protrusion - was -14px, now -20px (moved 6px further right) */
            width: 35px;
            height: 46px;
            /* Matched to activity chevron height */
            border: 1px solid #ddd;
            border-right: none;
            border-radius: 8px 0 0 8px;
            box-shadow: -3px 0 12px rgba(0, 0, 0, 0.2);
            z-index: 9998;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: right 0.3s ease-in-out;
            font-size: 18px;
            color: #666;
            writing-mode: vertical-rl;
            text-orientation: mixed;
            font-weight: bold;
        }

        .info-panel-peek-tab.show {
            right: -6px;
            /* Slide out when panel is closed, moved 6px further right */
        }

        .info-panel-peek-tab:hover {
            background: #f8f9fa;
            color: #333;
        }

        /* Theme-aware peek tab styling */
        .normal-mode .info-panel-peek-tab {
            background: <?php echo $color_lightest_norm; ?>;
            border-color: <?php echo $color_dark_norm; ?>;
            color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode .info-panel-peek-tab {
            background: <?php echo $color_lightest_dev; ?>;
            border-color: <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_dark_dev; ?>;
        }

        /* Hide peek tab when info panel is open */
        .info-panel.show~.info-panel-peek-tab {
            right: -20px;
            /* Match the hidden position for fixed positioning */
        }

        /* Template Variables Peek Tab - REMOVED - functionality available via {} toolbar button */

        /* Theme-aware panel styling */
        .normal-mode .info-panel-header {
            border-left: 4px solid <?php echo $color_dark_norm; ?>;
        }

        .author-mode .info-panel-header {
            border-left: 4px solid <?php echo $color_dark_dev; ?>;
        }

        /* Theme-Aware Page Backgrounds */
        /* Publication List Background (generate.php) */
        .normal-mode .pub-header {
            background-color: <?php echo $color_dark_norm; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .author-mode .pub-header {
            background-color: <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .normal-mode .pub-container[data-pub-kind="companion"] .pub-header {
            background-color: <?php echo $color_medium_norm; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .author-mode .pub-container[data-pub-kind="companion"] .pub-header {
            background-color: <?php echo $color_medium_dev; ?>;
            color: <?php echo $color_text_light; ?>;
        }

        .normal-mode #publish_publications_table tr.publication-properties-active > td {
            background: <?php echo $color_lightest_norm; ?> !important;
        }

        .author-mode #publish_publications_table tr.publication-properties-active > td {
            background: <?php echo $color_lightest_dev; ?> !important;
        }

        /* Publish Table Background (publish.php) - Dark frame around white table */
        .normal-mode .publish-table-background {
            background-color: <?php echo $color_dark_norm; ?>;
            color: <?php echo $color_text_light; ?>;
            padding: 15px;
            border-radius: 11px;
        }

        .normal-mode .publish-table-background table {
            background-color: <?php echo $color_bg_light; ?>;
            color: <?php echo $color_text_primary; ?>;
        }

        .normal-mode .publish-table-background tbody,
        .normal-mode .publish-table-background td {
            color: <?php echo $color_text_primary; ?> !important;
        }

        .author-mode .publish-table-background {
            background-color: <?php echo $color_dark_dev; ?>;
            color: <?php echo $color_text_light; ?>;
            padding: 15px;
            border-radius: 11px;
        }

        .author-mode .publish-table-background table {
            background-color: <?php echo $color_bg_light; ?>;
            color: <?php echo $color_text_primary; ?>;
        }

        .author-mode .publish-table-background tbody,
        .author-mode .publish-table-background td {
            color: <?php echo $color_text_primary; ?> !important;
        }

        /* Publish Table Header (publish.php) */
        .normal-mode .publish-table-header {
            background-color: <?php echo $color_dark_norm; ?> !important;
            color: <?php echo $color_text_light; ?> !important;
        }

        .author-mode .publish-table-header {
            background-color: <?php echo $color_dark_dev; ?> !important;
            color: <?php echo $color_text_light; ?> !important;
        }

        /* Editor Container Background (edit.php) */
        .normal-mode #editContainer {
            background-color: <?php echo $color_lightest_norm; ?>;
        }

        .author-mode #editContainer {
            background-color: <?php echo $color_lightest_dev; ?>;
        }

        /* Mode-aware text display */
        .normal-mode .author-mode-text {
            display: none !important;
        }

        .author-mode .normal-mode-text {
            display: none !important;
        }

        .normal-mode .normal-mode-text {
            display: inline !important;
        }

        .author-mode .author-mode-text {
            display: inline !important;
        }

        /* CSS Variables for Theme Colors - Integration with Consolidated Button System */
        .normal-mode {
            --btn-bg: <?php echo $color_lightest_norm; ?>;
            --btn-hover-bg: <?php echo $color_light_norm; ?>;
            --btn-text: <?php echo $color_dark_norm; ?>;
            --btn-default-bg: <?php echo $color_dark_norm; ?>;
            --btn-default-hover: <?php echo $color_medium_norm; ?>;
            --icon-color: <?php echo $color_dark_norm; ?>;
        }

        .author-mode {
            --btn-bg: <?php echo $color_lightest_dev; ?>;
            --btn-hover-bg: <?php echo $color_light_dev; ?>;
            --btn-text: <?php echo $color_dark_dev; ?>;
            --btn-default-bg: <?php echo $color_dark_dev; ?>;
            --btn-default-hover: <?php echo $color_medium_dev; ?>;
            --icon-color: <?php echo $color_dark_dev; ?>;
        }

        /* Button System Override for Enhanced Styling (works with consolidated CSS) */
        .dialog-button:not(.button-default) {
            background-color: var(--btn-bg) !important;
            color: var(--btn-text) !important;
            border-color: var(--btn-text) !important;
        }

        .dialog-button:not(.button-default):hover {
            background-color: var(--btn-hover-bg) !important;
            border-color: var(--btn-hover-bg) !important;
        }

        .dialog-button.button-default {
            background-color: var(--btn-default-bg) !important;
            color: <?php echo $color_text_light; ?> !important;
            border-color: var(--btn-default-bg) !important;
        }

        .dialog-button.button-default:hover {
            background-color: var(--btn-default-hover) !important;
            border-color: var(--btn-default-hover) !important;
        }

        /* Disabled dialog buttons must look unavailable; the rules above would otherwise style them as active. */
        .dialog-button:disabled,
        .dialog-button:disabled:hover {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .dialog-button:not(.button-default):disabled:hover {
            background-color: var(--btn-bg) !important;
            border-color: var(--btn-text) !important;
        }

        .dialog-button.button-default:disabled:hover {
            background-color: var(--btn-default-bg) !important;
            border-color: var(--btn-default-bg) !important;
        }

        /* Ensure proper display and layout */
        .progress-button {
            display: inline-block;
            margin-right: -2px;
            /* Overlap slightly for seamless arrow flow */
            position: relative;
        }

        /* Ensure arrows connect properly */
        .progress-button:first-child {
            margin-left: 0;
        }

        /* Author Mode Toggle Styling */
        .dev-mode-toggle {
            display: flex;
            align-items: center;
        }

        .dev-mode-toggle label {
            cursor: pointer;
            user-select: none;
        }

        .dev-mode-toggle input[type="checkbox"] {
            cursor: pointer;
        }

        /* Governing document processing spinner (independent of Bootstrap spinner classes) */
        .governing-status-spinner {
            width: 1.5rem;
            height: 1.5rem;
            border: 0.2em solid rgba(176, 102, 20, 0.22);
            border-top-color: #b06614;
            border-right-color: #8a4f0e;
            border-radius: 50%;
            display: inline-block;
            box-sizing: border-box;
            animation: governing-status-spin 0.65s linear infinite;
            margin-left: auto;
            flex: 0 0 auto;
            filter: drop-shadow(0 0 2px rgba(176, 102, 20, 0.55));
        }

        @keyframes governing-status-spin {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }
    </style>
</head>

<body class="normal-mode" style="z-index: 0">
    <!-- Masks the stacked/unstyled tab content that would otherwise be visible while the
         browser is still parsing scripts and Vue/JS decides which activity tab to show. -->
    <div id="initialLoadOverlay" style="position:fixed; top:0; left:0; width:100%; height:100%; background:#ffffff; z-index:100000; display:flex; align-items:center; justify-content:center;">
        <div style="width:40px; height:40px; border:4px solid #dbe6f3; border-top-color:#3a7adb; border-radius:50%; animation:initialLoadSpin .8s linear infinite;"></div>
    </div>
    <style>
        @keyframes initialLoadSpin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>
    <script>
        // Safety net: if init JS errors out before removing the overlay, don't leave the page permanently masked
        setTimeout(function() {
            var overlay = document.getElementById('initialLoadOverlay');
            if (overlay) overlay.remove();
        }, 8000);
    </script>
    <?php include_once("./nav_header.php"); // Inlude navigation header
    ?>
    <div style="padding: 15px 0px 0px 20px; clear: right">
        <!-- Activity Progress Buttons - floated left -->
        <div style="float: left;">
            <div id="progress_profile_img" class="progress-button">
                <img class="img-fluid progress-img active" src="/docs_factory/images/progress_create_profile.svg" alt="Create Profile" data-normal-src="/docs_factory/images/progress_create_profile.svg" data-author-src="/docs_factory/images/progress_template_profiles.svg" data-normal-alt="Create Profile" data-author-alt="Template Profiles" />
            </div>
            <div id="progress_create_img" class="progress-button">
                <img class="img-fluid progress-img disabled" src="/docs_factory/images/progress_create_documents.svg" alt="Create Documents" data-normal-src="/docs_factory/images/progress_create_documents.svg" data-author-src="/docs_factory/images/progress_templates_create.svg" data-normal-alt="Create Documents" data-author-alt="Create Templates" />
            </div>
            <div id="progress_edit_img" class="progress-button">
                <img class="img-fluid progress-img disabled" src="/docs_factory/images/progress_edit_documents.svg" alt="Edit Documents" data-normal-src="/docs_factory/images/progress_edit_documents.svg" data-author-src="/docs_factory/images/progress_publish_documents.svg" data-normal-alt="Edit Documents" data-author-alt="Publish" />
            </div>
            <div id="progress_publish_img" class="progress-button">
                <img class="img-fluid progress-img outline" src="/docs_factory/images/progress_publish_documents.svg" alt="Publish" data-normal-src="/docs_factory/images/progress_publish_documents.svg" data-author-src="/docs_factory/images/progress_template_publish.svg" data-normal-alt="Publish Documents" data-author-alt="Publish Template" />
            </div>
        </div>

        <!-- Author Mode Toggle and Session Activity Indicator - floated right -->
        <?php
        // Check if user is logged in and has author access (requires author_id AND enable_author_mode via is_author)
        $isLoggedIn = isset($_SESSION['login']) && $_SESSION['login'] == true; // Use == to handle both boolean true and integer 1
        $hasAuthorId = $isLoggedIn && isset($_SESSION['author_id']) && !empty($_SESSION['author_id']);
        $hasAuthorAccess = $hasAuthorId && isset($_SESSION['is_author']) && $_SESSION['is_author'];

        if ($hasAuthorAccess) {
            $tooltipText = "Author Mode is for use by authors developing markdown document templates for use with this app. You are registered as an author.";
            $disabledAttr = "";
            $labelStyle = "margin-right: 8px; color: " . $color_dark_dev . "; padding-top: 8px; font-size: 0.9em; cursor: pointer;";
            $checkboxStyle = "transform: scale(1.2); cursor: pointer;";
        } elseif ($isLoggedIn && $hasAuthorId) {
            $tooltipText = "Author Mode is available only to logged-in registered authors. You can register as an author by editing your account information and checking the 'Enable Author Mode' checkbox.";
            $disabledAttr = "disabled";
            $labelStyle = "margin-right: 8px; color: #ccc; padding-top: 8px; font-size: 0.9em; cursor: not-allowed;";
            $checkboxStyle = "transform: scale(1.2); cursor: not-allowed; opacity: 0.5;";
        } elseif ($isLoggedIn) {
            $tooltipText = "Author Mode is available only to logged-in registered authors. You can register as an author by editing your account information and checking the 'Enable Author Mode' checkbox.";
            $disabledAttr = "disabled";
            $labelStyle = "margin-right: 8px; color: #ccc; padding-top: 8px; font-size: 0.9em; cursor: not-allowed;";
            $checkboxStyle = "transform: scale(1.2); cursor: not-allowed; opacity: 0.5;";
        } else {
            $tooltipText = "Author Mode is only available to registered authors. Please log in or create an account to access this feature.";
            $disabledAttr = "disabled";
            $labelStyle = "margin-right: 8px; color: #ccc; padding-top: 8px; font-size: 0.9em; cursor: not-allowed;";
            $checkboxStyle = "transform: scale(1.2); cursor: not-allowed; opacity: 0.5;";
        }
        ?>
        <div class="dev-mode-toggle" style="float: right; margin-top: 5px; margin-right: 30px; padding: 0px 12px; display: flex; align-items: center; gap: 8px;"
            data-toggle="tooltip"
            data-placement="bottom"
            title="<?php echo $tooltipText; ?>">
            <?php if (!empty($debug)) { ?>
                <span id="sessionActivityTimestamp" class="session-activity-indicator" aria-live="polite" title="Last time the session monitor refreshed activity">
                    <span class="session-activity-dot" aria-hidden="true"></span>
                    <span class="session-activity-text">Session refreshed: --</span>
                </span>
            <?php } ?>
            <label for="authorModeToggle" id="authorModeLabel" style="<?php echo $labelStyle; ?>">Author Mode</label>
            <input type="checkbox" id="authorModeToggle" onchange="toggleAuthorMode(this)" style="<?php echo $checkboxStyle; ?>" <?php echo $disabledAttr; ?>>
        </div>

        <!-- Info Panel Peek Tab - positioned in top navigation area -->
        <div id="infoPanelPeekTab" class="info-panel-peek-tab" onclick="reopenInfoPanel()" data-toggle="tooltip" data-placement="left" title="Click for information">
            ℹ
        </div>

        <div style="clear: both;"></div>
        <hr id="mainNavHr" style="clear:both">
    </div>

    <script>
        const SESSION_ACTIVITY_ENABLED = <?php echo !empty($debug) ? 'true' : 'false'; ?>;

        // Template expressions for HOA info display
        const TEMPLATE_HOAINFO_SHORT = <?php echo json_encode($template_hoainfo_simple); ?>;
        const TEMPLATE_HOAINFO_LONG = <?php echo json_encode($template_hoainfo); ?>;

        var formsdata = {}; // Global for profile data
        document.addEventListener("DOMContentLoaded", function() {
            let attempts = 0;
            const maxAttempts = 10;
            const trySetHeight = () => {
                const editContainerEl = document.getElementById("editContainer");
                if (editContainerEl) {
                    editContainerEl.style.height = editPaneHeight + "px"; // Set height of iframe for document editing
                } else if (attempts < maxAttempts) {
                    attempts += 1;
                    setTimeout(trySetHeight, 150);
                }
            };
            trySetHeight();
            if (typeof activateActivityLink === 'function') { // If already defined
                activateActivityLink("profile", true);
            }
            if (typeof activateCollapsible === 'function') { // If already defined
                activateCollapsible("profile"); // Activate screen for Create Profile
            }

            // Safety: ensure Author Mode toggle and activity indicator exist even if markup failed to render
            ensureAuthorModeToggleExists();
        });

        function ensureAuthorModeToggleExists() {
            const container = document.querySelector('.dev-mode-toggle');
            if (!container) {
                console.error('dev-mode-toggle container missing; cannot render Author Mode toggle or session indicator');
                return;
            }

            // Skip creating session activity indicator when debug flag is off
            if (!SESSION_ACTIVITY_ENABLED) {
                const existingIndicator = container.querySelector('#sessionActivityTimestamp');
                if (existingIndicator) existingIndicator.remove();
                return;
            }

            // Ensure session activity indicator exists
            let activity = container.querySelector('#sessionActivityTimestamp');
            if (!activity) {
                activity = document.createElement('span');
                activity.id = 'sessionActivityTimestamp';
                activity.className = 'session-activity-indicator';
                activity.setAttribute('aria-live', 'polite');
                activity.title = 'Last time the session monitor refreshed activity';
                activity.innerHTML = '<span class="session-activity-dot" aria-hidden="true"></span><span class="session-activity-text">Session refreshed: --</span>';
                container.insertBefore(activity, container.firstChild);
            }

            // Ensure Author Mode label exists
            let label = container.querySelector('#authorModeLabel');
            if (!label) {
                label = document.createElement('label');
                label.id = 'authorModeLabel';
                label.setAttribute('for', 'authorModeToggle');
                label.textContent = 'Author Mode';
                label.style.marginRight = '8px';
                container.appendChild(label);
            }

            // Ensure checkbox exists
            let checkbox = container.querySelector('#authorModeToggle');
            if (!checkbox) {
                checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.id = 'authorModeToggle';
                checkbox.style.transform = 'scale(1.2)';
                checkbox.style.cursor = 'pointer';
                checkbox.onchange = function() {
                    toggleAuthorMode(this);
                };
                container.appendChild(checkbox);
            }
        }
    </script>

    <!-- ==========================  Profile Creation Form ============================== -->
    <div id="page_profile" class="collapsible_content hidden">
        <div id="app" class="b-container">
            <form name="profiler_form" method="POST" style="width:auto">

                <div style="padding-top: 8px"><span style="font-size: .7em; color: #888">ASSOCIATION ID:&nbsp;&nbsp;</span><span style="font-size: .85em; color: #888">{{formsdata.setup.assn_ID.value}}</span></div>

                <div style="float: left">

                    <div class="btn_profile">
                        <div id="lastLoadedSpan" class="btn_profile_sup">&nbsp;</div><button id="loadProfileButton" class="dialog-button btn_profile" onclick="event.preventDefault(); showIDdialog();" data-toggle="tooltip" data-placement="bottom" title="Click to load profile for association.">
                            <span class="normal-mode-text">Load Profile</span>
                            <span class="author-mode-text" style="display: none;">Load Test Profile</span>
                        </button>
                    </div>

                    <div class="btn_profile">
                        <div id="lastSavedSpan" class="btn_profile_sup">&nbsp;</div><button id="saveProfileButton" class="dialog-button btn_profile" onclick="event.preventDefault(); saveJsonProfile(fields);" data-toggle="tooltip" data-placement="bottom" title="Click to save information you have entered.">
                            <span class="normal-mode-text">Save Profile</span>
                            <span class="author-mode-text" style="display: none;">Save Test Profile</span>
                        </button>
                    </div>

                    <div class="btn_profile">
                        <div id="genReportSpan" class="btn_profile_sup">&nbsp;</div><button class="dialog-button btn_profile" onclick="event.preventDefault(); createReport();" data-toggle="tooltip" data-placement="bottom" title="Click to create a printable report of Profile information.">
                            <span class="normal-mode-text">Print Profile...</span>
                            <span class="author-mode-text" style="display: none;">Print Test Profile...</span>
                        </button>
                    </div>

                    <div class="btn_profile">
                        <div id="genDocSpan" class="btn_profile_sup">&nbsp;</div><button id="genDocsButton" class="dialog-button btn_profile" onclick="event.preventDefault(); saveJsonProfile(fields); document.getElementById('progress_create_img').click()" disabled data-toggle="tooltip" data-placement="bottom" title="Click to go to the Document Generation page.">Create Document...</button>
                    </div>

                </div>

                <!-- Error messages positioned below buttons to avoid layout interference -->
                <div style="clear: both; position: relative;">
                    <div id="errMsgID_btn_save_profile" class="errMsg" style="position: absolute; top: -5px; left: 0; z-index: 10; color: green; font-size: 0.9em;"></div>
                    <div id="errMsgID_btn_load_profile" class="errMsg" style="position: absolute; top: -5px; left: 200px; z-index: 10; color: red; font-size: 0.9em;"></div>
                </div>

                <!-- AI-assisted completion notice: shown once one or more empty
                     fields have been completed from an AI analysis of uploaded
                     governing documents. Honest, non-blocking guidance to verify. -->
                <div v-if="aiCompletedFields.length > 0" role="status" style="clear:both; margin-top: 12px; border: 1px solid #e0b651; border-left: 5px solid #e0a020; background: #fff8e8; border-radius: 8px; padding: 12px 14px; color: #5a4a1f; font-size: 0.95em; line-height: 1.45;">
                    <span style="font-weight: 700; margin-right: 4px;">Please review:</span>{{ governingBannerMessage }}
                </div>

                <div v-if="governingRetentionWarning" role="status" style="clear:both; margin-top: 12px; border: 1px solid #d58e84; border-left: 5px solid #c65849; background: #fff3f1; border-radius: 8px; padding: 12px 14px; color: #7a2f24; font-size: 0.95em; line-height: 1.45;">
                    <span style="font-weight: 700; margin-right: 4px;">Re-upload needed:</span>{{ governingRetentionWarning }}
                </div>

                <div style="clear: both" id="form-fields">
                    <div class="accordion" id="accordion1" role="tablist">
                        <span v-for="(section, n) in formsdata"> <!-- Display  each section, omitting setup section -->
                            <input-section v-if="true" :id="n" :name="n" :section="section" :section_key="section.section_key" ref="theSection">
                            </input-section>
                        </span>
                    </div>
                    <br>
                </div>
            </form>
        </div> <!-- End of collapsable content -->
    </div> <!-- End of App container -->

    <!-- ================================================================
         SECTION 3: ACTIVITY CONTAINERS & INCLUDES
         ================================================================
         
         This section contains the page containers for each activity and
         the PHP includes that load the activity-specific functionality.
         Each activity shares the global JavaScript scope from Section 1.
         
         INCLUDED ACTIVITIES:
         - generate.php: Document creation from templates
         - edit.php: Document editor with file browser
         - publish.php: Document publishing and format conversion
         
         SHARED SCOPE: All activities have access to functions from Section 1
         ================================================================ -->

    <!-- ==========================  Documents Creation Page ============================== -->
    <div id="page_create" class="collapsible_content hidden">
        <?php include_once("./generate.php");
        ?>
    </div>

    <!-- ==========================  Documents Edit Page ============================== -->
    <div id="page_edit" class="collapsible_content hidden">

        <?php include_once("./edit.php");
        ?>
    </div>

    <!-- ==========================  Documents Publish Page ============================== -->
    <div id="page_publish" class="collapsible_content hidden">
        <?php include_once("./publish.php");
        ?>
    </div> <!-- End of collapsable content -->

    <!-- ==========================  Package & Publish Templates Page ============================== -->
    <div id="page_package-publish" class="collapsible_content hidden">
        <?php include_once("./package_publish.php");
        ?>
    </div> <!-- End of collapsable content -->

    <!-- ========================== End of collapsible sections ============================== -->

    <!-- Overlay to darken background for modal messages -->
    <dialog id="modalOverlay" class="modal-overlay"></dialog>

    <!-- Slide-in Information Panel -->
    <div id="infoPanel" class="info-panel">
        <div class="info-panel-header" onclick="delayedCloseInfoPanel()">
            <div class="info-panel-controls" style="display: flex; justify-content: space-between; align-items: center; margin: 0; font-size: 11px;">
                <div style="color: #666; text-align: left; margin-top: -3px;">Click to Close</div>
                <div class="info-panel-dont-show" style="font-size: 11px; margin: 0; justify-content: flex-end; margin-top: 2px;">
                    <input type="checkbox" id="dontShowAgain" onchange="handleDontShowAgainChange()">
                    <label for="dontShowAgain">Don't show again</label>
                </div>
            </div>
            <div class="info-panel-title" id="infoPanelTitle">Page Information</div>
        </div>
        <div class="info-panel-content" id="infoPanelContent">
            <!-- Content will be populated by JavaScript -->
        </div>
        <div class="info-panel-footer">
        </div>
    </div>

    <!-- Template Variables Panel - Author Mode Only -->
    <div id="templatePanel" class="template-panel" aria-hidden="true" role="dialog" aria-label="Variables and Functions">
        <div class="template-panel-header" onclick="templateHandleHeaderClick(event)" title="Click heading to close">
            <div class="template-panel-controls" style="display: flex; justify-content: space-between; align-items: center; margin: 0; font-size: 11px;">
                <div style="color: #666; text-align: left; margin-top: -3px;">Click Heading to Close</div>
                <button type="button" class="template-panel-close" onclick="closeTemplatePanel()" title="Close (Esc)">&times;</button>
            </div>
            <div class="template-panel-title" id="templatePanelTitle">Variables / Functions</div>
        </div>
        <div class="template-panel-content" id="templatePanelContent">
            <!-- Content will be populated by JavaScript -->
        </div>
        <div class="template-panel-footer">
        </div>
    </div>

    <!-- ================================================================
         SECTION 4: VUE.JS PROFILE COMPONENTS
         ================================================================
         
         This section contains all Vue.js component definitions specifically
         for the profile forms functionality. These components are used only
         by the profile page and are separate from the shared utilities.
         
         COMPONENTS DEFINED:
         - input-section: Container for form field rows
         - input-items-row: Row of input fields  
         - input-item: Individual form input field
         - tooltip-item: Tooltip display component
         
         DEPENDENCIES: Profile forms only, not used by included activities
         ================================================================ -->

    <script language="JavaScript">
        // ========================== Setup and initialization ==============================
        if (location.protocol !== 'https:') { // If not https, redirect to https
            location.replace(`https:${location.href.substring(location.protocol.length)}`);
        }

        // 🔄 Helper function to check if there's a document that can be restored
        function checkForDocumentRestore() {
            try {
                const savedPath = sessionStorage.getItem("currentPath");
                const savedFile = sessionStorage.getItem("currentFile");
                const savedPathFile = localStorage.getItem("currentPathFile"); // edit.php stores in localStorage

                console.log('🔍 Checking for document restoration:', {
                    savedPath: savedPath,
                    savedFile: savedFile,
                    savedPathFile: savedPathFile,
                    untitledName: "<?php echo $untitledName ?>"
                });

                // Return true if we have all the required info and it's not an untitled file
                const canRestore = savedPath && savedFile && savedPathFile &&
                    savedFile !== "<?php echo $untitledName ?>";

                if (canRestore) {
                    console.log('✅ Document restoration possible for:', savedFile);
                } else {
                    console.log('❌ No document to restore');
                }

                return canRestore;
            } catch (error) {
                console.error('Error checking document restore:', error);
                return false;
            }
        }

        // 🔧 Cmd+S handler is now in DOMContentLoaded below - removed early handler
        // The early handler wasn't working because Safari blocks the "S" keydown event

        function canAccessSetupSection() {
            try {
                const isAdmin = window.HOA_CONFIG?.session?.isAdmin === true;
                return isAdmin;
            } catch (error) {
                console.warn('canAccessSetupSection check failed:', error);
                return false;
            }
        }

        // Safari performs Undo Close Tab (and Redo) when ⌘Z reaches it with nothing on the page to undo, unexpectedly
        // switching tabs. Undo shortcuts stay with whatever can use them: typing in a field, CodeMirror, and the Cover
        // Builder (each handles them first); otherwise the app absorbs them.
        (function guardBrowserUndoShortcuts() {
            const TEXT_ENTRY = 'textarea, [contenteditable="true"], [contenteditable=""], input:not([type="range"]):not([type="color"])' +
                ':not([type="checkbox"]):not([type="radio"]):not([type="button"]):not([type="submit"]):not([type="file"])';
            const valueAtFocus = new WeakMap();
            const fieldValue = field => ('value' in field ? field.value : field.textContent);
            document.addEventListener('focusin', event => {
                const field = event.target?.closest?.(TEXT_ENTRY);
                if (field) valueAtFocus.set(field, fieldValue(field));
            }, true);
            document.addEventListener('keydown', event => {
                if (event.defaultPrevented || event.altKey || !(event.metaKey || event.ctrlKey)) return;
                const key = (event.key || '').toLowerCase();
                if (key !== 'z' && key !== 'y') return;
                // A field the user has typed in since focusing it has its own undo history.
                const field = event.target?.closest?.(TEXT_ENTRY);
                if (field && (!valueAtFocus.has(field) || valueAtFocus.get(field) !== fieldValue(field))) return;
                event.preventDefault();
            });
        })();

        document.addEventListener('DOMContentLoaded', function() { // When document is loaded
            document.addEventListener('keydown', function(event) { // When key is pressed
                if (event.ctrlKey && event.shiftKey && event.key === 'P') { // Detect Ctrl-Shift-P key combination for Setup mode
                    event.preventDefault();
                    if (canAccessSetupSection()) {
                        showAccordionTab("setup"); // Toggle visibility of setup section
                    }
                    return false;

                } else if ((event.metaKey || event.ctrlKey) && event.key === 's') { // Detect Cmd-S (Mac) or Ctrl-S (PC/Linux)
                    event.preventDefault(); // Always prevent browser's save dialog
                    console.log('💾 Cmd-S detected in DOMContentLoaded handler');

                    // Check if we're on the editor page by looking for theEditor variable and that it's initialized
                    if (typeof theEditor !== 'undefined' && theEditor && typeof saveFile === 'function' && typeof getAssnID === 'function') {
                        // Call the save function asynchronously
                        (async function() {
                            try {
                                const assn_ID = getAssnID();
                                if (assn_ID) {
                                    // Check if we have a valid file to save to
                                    if (typeof currentPathFile !== 'undefined' && currentPathFile && currentPathFile !== 'documents/<?php echo $untitledName ?>') {
                                        console.log('💾 Saving document to:', currentPathFile);
                                        await saveFile(assn_ID);
                                    } else {
                                        console.log('💾 No file path available - triggering Save As dialog');
                                        // If no current file path, trigger Save As dialog instead
                                        if (typeof handleSaveAsAction === 'function') {
                                            handleSaveAsAction();
                                        } else {
                                            console.log('Cannot save: No file path and Save As function not available');
                                        }
                                    }
                                } else {
                                    console.log('Cannot save: No association ID available');
                                }
                            } catch (error) {
                                console.error('Error saving document with Cmd-S:', error);
                            }
                        })();
                    } else {
                        console.log('Cmd-S pressed but editor not ready:', {
                            hasTheEditor: typeof theEditor !== 'undefined' && !!theEditor,
                            hasSaveFile: typeof saveFile === 'function',
                            hasGetAssnID: typeof getAssnID === 'function'
                        });
                    }

                    return false;

                } else if (event.key === 'Enter' && event.target.type === "text") { // Detect Return key and prevent form submission
                    event.preventDefault(); // Prevent form submission
                    return false;
                }
            });

            // Initialize profile context indicators
            updateProfileContextIndicators();

            // Initialize global profile selector bar if in author mode
            const authorModeAtInit = isAuthorMode();
            console.log('🔍 DOMContentLoaded: isAuthorMode() =', authorModeAtInit);
            if (authorModeAtInit) {
                console.log('🔍 DOMContentLoaded: Creating profile selector bar...');
                createProfileSelectorBar();
            } else {
                console.log('🔍 DOMContentLoaded: Not in author mode, skipping profile selector');
            }

            // Initialize progress button SVGs for current mode
            updateProgressButtonSvgs(isAuthorMode());

            // Initialize author mode UI state
            updateAuthorModeUI(isAuthorMode());

            // Reliability pass: in normal mode, attempt profile auto-load after
            // the UI and mode state are initialized to avoid startup timing races.
            (async function autoLoadNormalModeProfileAfterInit() {
                try {
                    if (isAuthorMode()) return;

                    const assn_ID = loadCookie();
                    if (!assn_ID || assn_ID.length < 14) {
                        updateButtonStates("profile");
                        return;
                    }

                    const success = await loadJsonProfile(assn_ID);
                    if (success) {
                        checkSectionsVerified(false);
                        await genVerify(assn_ID);
                    } else {
                        isProfileComplete = false;
                        isDocGenerated = false;
                        updateButtonStates(currentActiveActivity || "profile");
                    }
                } catch (autoLoadErr) {
                    console.error("Normal-mode post-init profile auto-load failed:", autoLoadErr);
                    isProfileComplete = false;
                    isDocGenerated = false;
                    updateButtonStates(currentActiveActivity || "profile");
                }
            })();

            // Ensure publication metadata fields always exist for expression evaluation
            if (typeof initializeDefaultPublicationMetadata === 'function') {
                initializeDefaultPublicationMetadata();
            }
        });

        // Author mode change handler for profiler_form.php
        function onAuthorModeChanged(isAuthorMode) {
            console.log('Profiler Form: Author mode changed to', isAuthorMode);

            if (window.app) {
                window.app.authorModeActive = !!isAuthorMode;
                if (!isAuthorMode) {
                    window.app.fetchGoverningDocsRetentionStatus && window.app.fetchGoverningDocsRetentionStatus();
                } else {
                    window.app.governingRetentionWarning = '';
                }
                window.app.$forceUpdate && window.app.$forceUpdate();
            }

            // Update progress button SVGs for new mode
            updateProgressButtonSvgs(isAuthorMode);

            // Update button click handlers for new mode routing
            updateButtonClickHandlers();

            // Clear test profile context when exiting author mode
            if (!isAuthorMode) {
                clearCurrentTestProfile();

                // Optionally reload the user's actual profile
                const assn_ID = loadCookie();
                if (assn_ID && assn_ID.length >= 14) {
                    console.log('Reloading user profile after exiting author mode');
                    loadJsonProfile(assn_ID);
                }
            } else {
                // Entering author mode - fields should remain empty for new users
                // setupTestDataIfNeeded(); // REMOVED: Don't auto-populate test data
            }

            // Update profile context indicators
            updateProfileContextIndicators();

            // Update any author-mode specific UI elements
            updateAuthorModeUI(isAuthorMode);
        }

        // DISABLED: setupTestDataIfNeeded() - Don't auto-populate test data
        // New users and authors should see empty fields
        function setupTestDataIfNeeded() {
            // This function is no longer called - keeping for reference only
            // If test data is needed, authors should manually select a test profile
            console.log('setupTestDataIfNeeded: Function disabled - use test profiles instead');
        }

        // Listen for author mode changes from nav_header.php
        document.addEventListener('authorModeChanged', function(event) {
            onAuthorModeChanged(event.detail.isAuthorMode);
        });

        // activateCollapsible("profile") will be called after all functions are defined

        var result = null; // General result of misc evaluations
        var pathFile = ""; // Current path to file (from $baseDir)
        var fields = new(Object); // Create associative array of pointers to fields
        var numFieldEntries = 0; // Number of field entries
        sectionNames = []; // Establish array where section names will be stored
        row = ["", 0]; // Establish array for row of fields that includes field and field width
        var key = ""; // Init field key as string
        var formsdata = new(Object); // For importing forms data

        // ============================================================
        // Smart-select option builder (extracted so it can be re-run when a
        // parent dropdown — typically `country` — changes value, refreshing
        // a dependent field's option list, e.g. `state_abbr`.)
        //
        // Supports the optional `depends_on` field property. When present,
        // the field's options block is expected to be GROUPED BY PARENT VALUE,
        // e.g.
        //   { "_select_column": 2, "_record_column": 0,
        //     "us": { "AL": {...}, "CA": {...}, ... },
        //     "au": { "NSW": {...}, ... } }
        // and we narrow iteration to the inner block matching the parent's
        // current value (case-insensitive). The outer `_select_column` and
        // `_record_column` apply to every group.
        //
        // Mutates fld_obj.opts and fld_obj.options._columns in place.
        // ============================================================
        function buildSmartSelectFieldOpts(fld_obj, parent_value) {
            const outerOptions = (fld_obj && fld_obj.options) ? fld_obj.options : {};
            let optionsToIterate;
            if (fld_obj && fld_obj.depends_on) {
                const key = (parent_value == null ? '' : parent_value.toString()).toLowerCase();
                const narrowed = outerOptions[key];
                optionsToIterate = (narrowed && typeof narrowed === 'object') ? narrowed : {};
            } else {
                optionsToIterate = outerOptions || {};
            }

            const _select_column = (outerOptions._select_column ?? 0);
            const convertBraceToTemplateFormat = (str) => str.replace(/\{([^}]+)\}/g, '${$1}');

            let _common_columns = [];
            let _column = [];

            const option_labels = outerOptions.option_labels ?? [];
            if (option_labels.length) {
                for (const o in option_labels) {
                    const r = eval('`' + convertBraceToTemplateFormat(option_labels[o]) + '`');
                    _column.push(r);
                }
                _common_columns.push(_column);
            }

            let _columns = [];
            _column = [];
            const opts = [];
            for (const opt in optionsToIterate) {
                // Skip internal metadata keys so they never appear in the
                // visible option list (e.g., '_columns').
                if (opt === '_columns' || opt === '_select_column' || opt === '_record_column') {
                    continue;
                }
                const entry = optionsToIterate[opt];
                if (typeof entry === 'string' || typeof entry === 'boolean') {
                    opts.push(entry);
                } else if (typeof entry === 'object' && entry !== null && opt !== 'option_labels' && opt !== 'auto_fills') {
                    _column = [opt];
                    if (entry.option_labels !== undefined) {
                        for (const o in entry.option_labels) {
                            const r = eval('`' + convertBraceToTemplateFormat(entry.option_labels[o]) + '`');
                            _column.push(r);
                        }
                        _columns.push(_column);
                    } else {
                        _column = _column.concat(_common_columns.flat());
                        _columns.push(_column);
                    }
                    if (_column[_select_column] === undefined || _column[_select_column] === 0) {
                        opts[opt] = _column[0];
                    } else {
                        opts.push(_column[_select_column > _column.length - 1 ? 0 : _select_column]);
                    }
                }
            }

            try {
                fld_obj.options['_columns'] = _columns;
            } catch (e) {
                console.log("Note: 'select_smart' field is not configured for autofill/column-select. " + e);
            }
            // Replace the array reference so Vue reactivity picks up the change.
            fld_obj.opts = opts;
            return {
                opts: opts,
                _columns: _columns
            };
        }

        // ============================================================
        // Walk all fields. For each select_smart field with a `depends_on`,
        // rebuild its opts using the current value of the parent field. Then,
        // if the dependent's stored value is no longer a valid option, clear it.
        // Used after profile loads and after parent-field changes to keep
        // the dependent dropdown in sync.
        // ============================================================
        function refreshAllDependentSelectFields() {
            try {
                for (const fldName in fields) {
                    const fld = fields[fldName];
                    if (!fld || !fld.depends_on || fld.type !== 'select_smart') continue;
                    const parent = fields[fld.depends_on];
                    const parentValue = parent ? parent.value : '';
                    buildSmartSelectFieldOpts(fld, parentValue);
                    // Clear stale value if the recorded value isn't representable in the new opts.
                    if (fld.value) {
                        const recCol = (fld.options && fld.options._record_column) ?? 0;
                        const cols = (fld.options && fld.options._columns) ?? [];
                        const stillValid = cols.some(c => c[recCol] === fld.value);
                        if (!stillValid) fld.value = '';
                    }
                }
            } catch (e) {
                console.warn('refreshAllDependentSelectFields error: ' + e);
            }
        }

        // ============================================================
        // Walk all mounted field components and re-apply any `disable` rule
        // against its current value. Needed because disable/enable state is
        // otherwise only recalculated when a user edits the controlling field
        // (see input-item's applyDisableRules/validate) - it must also be
        // synced after bulk value assignment (profile load) since that never
        // fires a change event.
        // ============================================================
        function refreshAllFieldDisableStates() {
            try {
                if (!window.app || !window.app.$refs || !window.app.$refs["theSection"]) return;
                for (const sec of window.app.$refs["theSection"]) { // for each section
                    for (const row of sec.$refs["theRow"] ?? []) { // for each row in section
                        for (const fld of row.$refs["theInput"] ?? []) { // for each field in row
                            if (fld.fld && fld.fld.disable && typeof fld.applyDisableRules === 'function') {
                                fld.applyDisableRules();
                            }
                        }
                    }
                }
            } catch (e) {
                console.warn('refreshAllFieldDisableStates error: ' + e);
            }
        }

        let request = new XMLHttpRequest(); // Get json file with form fields setup info
        request.open('GET', '../docs_factory/formfields.json', true);
        request.onload = function() { // Load forms info
            if (request.status >= 200 && request.status < 400) {
                formsdata = JSON.parse(request.responseText); // Success			
                // Initialize field values here
                //var select;
                if (formsdata.appearance === undefined) {
                    Object.defineProperty(formsdata, "appearance", { // Add appearance object if not found
                        value: {},
                    });
                }
                for (section in formsdata) { // Examine each section in form
                    Object.defineProperty(formsdata[section], "section_key", { // Add section key to section object
                        value: section
                    });
                    sectionNames.push(section); // Store section name
                    _section_hue = ((formsdata[section].section_appearance.section_hue ?? formsdata[section].section_hue) ?? formsdata.setup.setup.default_appearance.default_section_hue) ?? 1; // Get section hue
                    Object.defineProperty(formsdata[section], "_section_hue", { // Add section hue to section object
                        value: _section_hue
                    });
                    _section_background_img = (formsdata[section].section_appearance.section_background_img ?? formsdata[section].section_background_img) ?? formsdata.setup.setup.default_appearance?.default_section_background_img; // Get section background
                    Object.defineProperty(formsdata[section], "_section_background_img", { // Add section background to section object
                        value: _section_background_img
                    });
                    _section_color = (formsdata[section].section_appearance.section_color ?? formsdata[section].section_color) ?? formsdata.setup.setup.default_appearance.default_section_color; // Get section color
                    Object.defineProperty(formsdata[section], "_section_color", { // Add section color to section object
                        value: _section_color
                    });

                    let section_rows = []; // Init rows of fields in section
                    let row_size = 0; // Init row size
                    row = [];
                    for (fld in formsdata[section]) { // Examine each field in section
                        let key = fld; // Get field key as string
                        let opts = []; // Init options array
                        let op_label_exists; // Init flag for local option labels existence
                        let _select_column = (formsdata[section][fld]?.options?._select_column ?? 0); // Get column to display in smart select menu
                        let var_marker = /[$]\{\d*]/; // Search string for '$n' variable markers', e.g. $1, $2, etc.
                        if (!(fld.startsWith("section") || fld.startsWith("setup") || fld.startsWith("_"))) { // Process only valid fields
                            fields[key] = formsdata[section][fld]; // Store key and field object pointer
                            // For select dropdown input
                            options = formsdata[section][fld]["options"] ?? []; // Get dropdown options array
                            options_size = Object.keys(options).length ?? 0; // Get size of options array
                            formsdata[section][fld]["value"] = formsdata[section][fld]["default_value"] ?? ""; // If found default value, plug into variable
                            // Get label width and alignment for field object
                            labelWidth = ((formsdata[section][fld]?.label_width ?? formsdata[section]?.section_appearance?.section_default_label_width) ?? formsdata?.setup?.setup?.default_appearance?.default_label_width) ?? "150px"; // Get label width}
                            labelAlign = ((formsdata[section][fld]?.label_align ?? formsdata[section]?.section_default_label_align) ?? formsdata?.setup?.setup?.default_appearance?.default_label_align) ?? "left"; // Get label width

                            if (options_size > 0) { // If options object exists
                                if (formsdata[section][fld]["type"] === "select_smart") { // If field uses our smart select dropdown, assemble selections list
                                    // Country-aware narrowing: if this field has `depends_on`, find
                                    // the current parent value (already set as default_value earlier
                                    // in this same loop, so the parent must be declared BEFORE the
                                    // dependent in formfields.json) and let the helper narrow the
                                    // options to that parent's group.
                                    //
                                    // Fallback chain: live .value (set on previous iterations) →
                                    // declared default_value (always present in formfields.json) →
                                    // ''. The default_value fallback lets dependents (e.g. state_abbr)
                                    // initialize correctly even when the parent (e.g. country) is
                                    // declared LATER in the section — preserving conventional address
                                    // field ordering (street → city → state → zip → country).
                                    let parentValue = '';
                                    const parentName = formsdata[section][fld].depends_on;
                                    if (parentName) {
                                        const parentFld = formsdata[section][parentName] ?? fields[parentName];
                                        parentValue = (parentFld && parentFld.value) ?
                                            parentFld.value :
                                            (parentFld && parentFld.default_value) ? parentFld.default_value : '';
                                    }
                                    const built = buildSmartSelectFieldOpts(formsdata[section][fld], parentValue);
                                    opts = built.opts;
                                }
                                formsdata[section][fld]["opts"] = opts; // Save readied options for select menu
                            }
                            row_share_width = formsdata[section][fld]["row_share_width"]; // Get share width
                            formsdata[section]._rows = []; // Initialize rows of fields in section

                            // =============== Assemble field object for storage in rows array
                            let fld_ar = {
                                fldname: key,
                                fld: formsdata[section][fld],
                                labelWidth: labelWidth,
                                labelAlign: labelAlign,
                                row_share_width: row_share_width
                            }; // Assemble field object
                            if (formsdata[section][fld]["starts_new_group"] === true && row.length > 0) { // If new row not being started
                                section_rows[section_rows.length] = row; // Add current row to section rows
                                row = []; // Reset row
                                row.push(fld_ar); // Add field and share to row
                            } else {
                                row.push(fld_ar); // Add field and share to row
                            }
                        }
                    }
                    if (row.length > 0) { // Add row to section rows
                        section_rows[section_rows.length] = row; // Add row to section rows
                    }
                    formsdata[section]["_rows"] = section_rows; // Add section rows to layout
                }
                window.hoaEdOrgCapture.applyToFields(fields);
                numFieldEntries = Object.keys(fields).length; // Get number of field entries
                formsdata["setup"]["_section_errors"] = 0; // Mark as validated (no errors) so ignored on form validation

                let assn_ID = loadCookie(); // Load association ID from cookie, if it exists
                if (assn_ID) {
                    loadJsonProfile(assn_ID).then(success => { // Assuming loadJsonProfile is async or returns a Promise
                        if (success) {
                            checkSectionsVerified(false); // This will update isProfileComplete if forms are valid
                            genVerify(assn_ID); // This will update isDocGenerated
                        } else {
                            // If profile load failed, ensure states reflect this
                            isProfileComplete = false; // Or re-evaluate based on empty form
                            isDocGenerated = false;
                            updateButtonStates(currentActiveActivity); // Refresh based on failed load
                        }
                    }).catch(error => {
                        console.error("Error during initial profile load processing:", error);
                        isProfileComplete = false;
                        isDocGenerated = false;
                        updateButtonStates(currentActiveActivity);
                    });
                } else {
                    // No cookie, so profile is not complete, no docs generated
                    isProfileComplete = false;
                    isDocGenerated = false;
                    // activateCollapsible("profile") called earlier will handle the initial UI update.
                    // Or, to be certain:
                    updateButtonStates("profile");
                }


                // ======================= Vue components ================================================

                Vue.component('input-section', { // =========== Component to contain a row of fields. Will be one or more in each section.
                    data() {
                        return {
                            secErrMsgToDisplay: "",
                            newState: "",
                            lastSecState: "",
                            fi: 0,
                        }
                    },
                    props: {
                        section: Object,
                        section_key: String,
                        row: Array,
                        sectionRefs: Array,
                    },
                    computed: {
                        section_hue: function() {
                            return this.section._section_hue ?? 0; // Return section hue
                        },
                        section_background_img: function() { // Darker for text
                            return this.section._section_background_img ?? ""; // Get section background
                        },
                        section_color: function() { // Darker for text
                            return 'hsl(' + this.section_hue + ', 90%, 35%)';
                        },
                    },
                    methods: {
                        validateSec(silent) { // Validate each field section
                            this.$root.$emit('bv::hide::tooltip'); // Doesn't seem to work
                            let counter = 0 // Initialize counter;
                            for (row of this.$children[1].$children) { // for each row in section
                                rf = row.$refs; // Get field refs
                                this.fi = 0; // Reset field index
                                while (this.fi < rf.theInput.length) { // For each row reference
                                    let result = rf.theInput[this.fi].validate(silent); // Trigger validation of field
                                    if (result[1].length > 0) { // If error message exists
                                        counter += 1; // Increment error counter
                                    }
                                    ++this.fi; // Increment field index
                                }
                            }
                            this.section._section_errors = counter; // Store number of errors in section object
                            if (silent) return counter; // If silent validation, return error count without updating display

                            errs = this.section._section_errors; // Get number of errors in section
                            if (errs > 0) {
                                this.secErrMsgToDisplay = errs + (errs > 1 ? " issues " : " issue ");
                            } else {
                                this.secErrMsgToDisplay = "";
                            }
                            this.section.section_errMsg = this.secErrMsgToDisplay; // Store error message in section object

                            this.newState = (errs === 0 ? "ok" : "error");
                            //if (this.newState == "ok" && this.lastSecState == "error") {
                            let iconError = "";
                            if (this.newState == "ok" && this.lastSecState !== "ok") {
                                iconError = "errorToOk";
                                //} else if (this.newState === "error" && this.lastSecState === "ok") {
                            } else if (this.newState === "error" && this.lastSecState !== "error") {
                                iconError = "okToError";
                            } else {
                                iconError = "";
                            }
                            this.lastSecState = this.newState; // Store recent state of section
                            okToError = (iconError === "okToError" ? true : false);
                            errorToOk = (iconError === "errorToOk" ? true : false);
                            let useAnim = (iconError === "errorToOk" || iconError === "okToError" ? true : false);
                            let err_element = document.getElementById("sec_err_icon_" + this.section_key);
                            let ok_element = document.getElementById("sec_ok_icon_" + this.section_key);
                            if (useAnim && okToError) {
                                err_element.classList.add("sec_err_icon_status"); // Show error icon
                                ok_element.classList.remove("sec_ok_icon_status");
                            } else if (useAnim && errorToOk || this.newState === "ok") {
                                err_element.classList.remove("sec_err_icon_status"); // Remove error icon
                                ok_element.classList.add("sec_ok_icon_status");
                            }
                            err_element = document.getElementById("sec_err_msg_" + this.section_key);
                            if (useAnim && okToError) {
                                err_element.classList.add("sec_errMsg_status"); // Show error message
                            } else if (useAnim && errorToOk || this.newState === "ok") {
                                err_element.classList.remove("sec_errMsg_status"); // Remove error message
                            }
                            let ref = this.$children[1].$children[0].$refs.theInput[0]; // Get section refs

                            if (this.newState === "ok") { // If all entries in section are valid
                                let proofText = evalExpressionsSync("", "Section '" + this.section.section_descrip + "' Proof text in the form configuration file 'formfields.json'", this.section.section_proof ?? "Warning: No proof text has been provided for this section."); // Get proof text

                                showDialog({
                                    modal: false,
                                    title: '✅ Section Verified',
                                    dialogMsg: "<span style='font-size: 92%'>All required entries in this <em>" + this.section.section_descrip + "</em> section have been completed. Please review the following <em>proof text</em> to ensure it makes sense and, if necessary, revise your entries:<br><hr></span>" +
                                        "<h4>Proof text:</h4>" + proofText,
                                    buttons: [{
                                        class: "dialog-button button-default",
                                        text: "Okay",
                                        onClick: "closeDialog(event)"
                                    }]
                                })
                                // Show confetti
                                confetti({ // Celebrate section validation
                                    particleCount: 15,
                                    spread: 5,
                                    origin: {
                                        y: 0.8
                                    },
                                    zIndex: 1060 // Display above Bootstrap modals (z-index: 1050)
                                });
                                console.log("Section " + this.section_descrip + " has been validated.");
                            }
                            return counter; // Return number of errors
                        },

                        removeSecStatus() {
                            let ok_element = document.getElementById("sec_ok_icon_" + this.section_key);
                            let err_element = document.getElementById("sec_err_icon_" + this.section_key);
                            ok_element.classList.remove("sec_ok_icon_status"); // Remove any error or ok icon
                            err_element.classList.remove("sec_err_icon_status");
                            err_element = document.getElementById("sec_err_msg_" + this.section_key);
                            err_element.classList.remove("sec_errMsg_status"); // Remove any error message
                        },

                        getObjName(obj) { // Return object name from object
                            return Object.values(obj).join("");
                        },
                    },
                    template: `<b-card :id="\'accordion-\' + section_key" no-body class="mb-1">  
                         <b-card-header header-tag="header" :style="{color: section_color}"  
                         class="p-1" role="button" v-b-toggle="\'accordion-\' + section_key">  
                         <h3 :style="{color: section_color, \'margin-left\': \'8px\'}">  
                         {{section.section_descrip}}  

                         <div style = "float: right">  
                         <div v-if="section_key !== \'setup\'" :style="{float:\'right\', position: \'relative\', \'z-index\': \'2\', top: \'-4px\'}"><button class="btn_small" :style="{color: section_color}" @click.prevent.stop="validateSec(false)" v-b-tooltip="{delay: {show: 1000, hide: 100}}" title="Click to verify this section information has been correctly entered. Once ALL sections have been checked and verified, you may begin creating documents.">CHECK ENTRIES</button></div>  

                         <span v-if="section_key.substr(0, 3) === \'ar_\'">  
                         <div :id="\'sec_err_icon_\' + this.section_key" class="sec_err_icon" style="float:right"><img src="/images/symbol_caution.svg" :style="{width: \'100%\'}"></div>  

                         <div :id="\'sec_ok_icon_\' + this.section_key" class="sec_ok_icon" style="float:right"><img src="/images/symbol_checkmark.svg" :style="{width: \'100%\'}"></div>  

                         <div :id="\'sec_err_msg_\' + this.section_key" class="sec_errMsg">{{this.secErrMsgToDisplay}}</div>  
                         </span>  
                         </div>  

                         </h3></b-card-header>  
                         <b-collapse class="collapsed" :id="\'accordion-\' + section_key" :accordion="this.section_key" role="tabpanel" >  
                         <b-card-body :style="{\'padding-top\': \'0px\'}"><b-card-text>  

                         <input-items-row ref="theRow" @triggerValidateSec="validateSec(false)" @triggerremoveSecStatus="removeSecStatus"  
                         v-for="(row, row_index) in this.section._rows" :key="row.name"   
                         :section="section" :section_key="section_key" :section_color="section_color" :section_background_img="section_background_img"  
                         :row="row" >  
                         </input-items-row>  
                         </b-card-text></b-card-body></b-collapse></span></b-card>`
                })

                Vue.component('input-items-row', { // =========== Define component for row of inputs
                    data() {
                        return {
                            //name: "inputFieldBox",
                            refX: this.$children[0],
                            fld: {},
                            fldname: "",
                            labelWidth: "",
                            labelAlign: "",
                        }
                    },
                    props: {
                        section: Object,
                        section_key: String,
                        //section_hue: Number,
                        section_color: String,
                        //section_background: String,
                        row: Array,
                    },
                    computed: { // Get values for row appearance
                        section_hue: function() {
                            return this.section._section_hue ?? 1; // Return section hue
                        },
                        section_background_img: function() {
                            return this.substituteVars(this.section._section_background_img) ?? ""; // Return section background
                        },
                        section_border: function() {
                            let str = this.section?.section_appearance?.section_border || formsdata.setup?.setup?.default_appearance?.default_section_border || ""; // Get border}
                            return this.substituteVars(str);
                        },
                        section_border_top: function() {
                            let str = this.section?.section_appearance?.section_border_top || formsdata.setup?.setup?.default_appearance?.default_section_border_top || ""; // Get top border}
                            return this.substituteVars(str);
                        },
                        section_border_right: function() {
                            let str = this.section?.section_appearance?.section_border_right || formsdata.setup?.setup?.default_appearance?.default_section_border_right || ""; // Get right border}
                            return this.substituteVars(str);
                        },
                        section_border_bottom: function() {
                            let str = this.section?.section_appearance?.section_border_bottom || formsdata.setup?.setup?.default_appearance?.default_section_border_bottom || ""; // Get bottom border}
                            return this.substituteVars(str);
                        },
                        section_border_left: function() {
                            let str = this.section?.section_appearance?.section_border_left || formsdata.setup?.setup?.default_appearance?.default_section_border_left || ""; // Get left border}
                            return this.substituteVars(str);
                        },
                    },

                    methods: {
                        substituteVars(str) { // Substitute variables in string
                            let vars = str.match(/\{(.*?)\}/g); // Get all variable indicators in expression
                            if (vars !== null) {
                                for (i = 0; i < vars.length; i++) { // Replace variables in params with values
                                    str = str.replace(vars[i], eval("this." + vars[i].match(/\w/g).join("")));
                                }
                            }
                            return str;
                        },

                        shouldRenderField(item) {
                            const fld = item?.fld || {};
                            if (this.$root && this.$root.authorModeActive) {
                                const uploadTarget = String(fld.upload_target || '').replace(/^\//, '');
                                if (fld.type === 'file' && uploadTarget === 'governing_docs/') {
                                    return false;
                                }
                            }
                            return true;
                        },
                        hasVisibleFields(row) {
                            if (!Array.isArray(row)) {
                                return false;
                            }
                            return row.some(item => this.shouldRenderField(item));
                        },

                        /*                         removeErrMsg(elem) {
                                                    elem.innerHTML = "";
                                                    return "";
                                                },
                         */
                        getIconError(iconErrorArray) {
                            let fldname = iconErrorArray[0]; // Get field name
                            let iconError = iconErrorArray[1]; // Get icon error status
                            this.section[fldname].errMsg = iconErrorArray[2]; // Get error message
                            let okToError = (iconError === "okToError" ? true : false);
                            let errorToOk = (iconError === "errorToOk" ? true : false);
                            let useAnim = (iconError === "errorToOk" || iconError === "okToError" ? true : false);
                            //err_status = ((useAnim && okToError) ? "fld_err_icon_status" : "");
                            let element = document.getElementById("icon_" + fldname);
                            if (useAnim && okToError) {
                                element.classList.add("fld_err_icon_status");
                            } else if (useAnim && errorToOk) {
                                element.classList.remove("fld_err_icon_status");
                            }
                            element = document.getElementById("errMsgID_" + fldname);
                            if (useAnim && okToError) {
                                element.innerHTML = iconErrorArray[2];
                                element.classList.add("errMsg_status");
                            } else if (useAnim && errorToOk) {
                                element.classList.remove("errMsg_status");
                                element.innerHTML = "";
                            }
                            return iconError;
                        },

                    },
                    template: // Layout of row with fields                       
                        `<div v-if="hasVisibleFields(row)" class="container-fluid" :style="{\'background-image\': section_background_img, \'border-top\': section_border_top, \'border-right\': section_border_right, \'border-bottom\': section_border_bottom, \'border-left\': section_border_left, padding: \'5px 25px 8px 25px\'}">  

                        <div class="row" :style="{padding: \'0px 8px\'}">  
                        <div v-for="(item, i) in row" v-if="shouldRenderField(item)" :key=\'item.name\' :style="{padding: \'5px 10px\'}">

                        <div :style="{clear: \'both\', float: \'left\'}">  

                        <div class="prompt-col" v-if="item.fld.label !== undefined" :style="{width: item.fld.label_width, \'text-align\': item.fld.label_align}"><label for=item.fldname>{{item.fld.label}} </label></div>  

                        <div class="input-col" :id="\'fld_\' + \'item.fldname\'" :style="{\'display\': \'inline-block\'}">  

                        <div class="input_field relative" :style="{\'z-index\': \'1\'}"><input-item ref="theInput" @iconAnim="getIconError" @triggerValidateSec="$emit(\'triggerValidateSec\')" @triggerremoveSecStatus="$emit(\'triggerremoveSecStatus\')" :section=\'section\' :fldname=\'item.fldname\' :fld=\'item.fld\' :type=\'item.fld.type\' :section_color=\'section_color\' :fldLabel=\'item.fld.placeholder\'></input-item></div><div v-if="item.fld.errCheck && !item.fld.optional && item.fld.type != \'checkbox\' && item.fld.type != \'radio\'" class="required_astrsk">*</div>  

                        <div :id="\'icon_\' + item.fldname" v-if="item.fld.errCheck" class="fld_err_icon"><img src="/images/symbol_caution.svg" :style="{width: \'100%\', \'z-index\': \'0\', \'padding-bottom\': \'5px\'}"></div>  
                        </div>  

                        <div :id="\'errMsgID_\'+ item.fldname" v-if="item.fld.errCheck" class="errMsg"></div>  

                        </div></div></div></div>`
                })

                Vue.component('input-item', { // =========== Define a new component for input field
                    data() {
                        return {
                            inputValue: "",
                            comboOpen: false, // combobox panel visibility
                            comboFilter: '', // text the user is typing in the combobox
                            comboDirty: false, // true once user types while panel is open
                            // comboTop/Left/Width removed — panel is a body-level DOM portal
                        };
                    },
                    props: {
                        section: Object,
                        row: Array,
                        fld: Object,
                        fldname: String,
                        section_color: String,
                        fldLabel: String,
                        lastFldState: String,
                        newState: String,
                        emsg: String,
                        errMsg: String,
                        function_params: String,
                        /*                        inputType: {
                                                   type: String,
                                                   default: 'text'
                                               },
                        */
                    },
                    emits: {
                        iconError: String,
                    },

                    methods: {
                        // 'width' in formfields.json is a size class ("cf_size_small") or, for a field the scale does not
                        // fit, a CSS length ("100px"); a length becomes the field's width, anything else its class.
                        fieldWidthIsLength: function() {
                            return /^\d+(\.\d+)?(px|em|rem|ch|%)$/.test(String(this.fld.width ?? '').trim());
                        },
                        fieldWidthClass: function() {
                            return this.fieldWidthIsLength() ? '' : this.fld.width;
                        },
                        fieldWidthStyle: function() {
                            return this.fieldWidthIsLength() ? {
                                width: String(this.fld.width).trim()
                            } : {};
                        },
                        getHelp: function() {
                            if (this.fld.hlpMsg == undefined) { // Ensure help message exists
                                this.fld.hlpMsg = "";
                            }
                            return evalExpressionsSync(this.fld, "'hlpMsg' help message field text in the form configuration file 'formfields.json'", this.fld.hlpMsg);
                        },

                        screenAndReformatInput(event) {
                            let value = event.target.value;
                            switch (this.fld.type) {
                                case 'number':
                                    //value = value.replace(/[^0-9]/g, ''); // Allow only digits
                                    value = value.replace(/[^0-9.,]/g, ''); // Allow only digits
                                    break;
                                case 'tel':
                                    value = value.replace(/[^0-9\-+() ]/g, ''); // Allow digits, dashes, plus, parentheses, and spaces
                                    break;
                                case 'email':
                                    value = value.replace(/[^a-zA-Z0-9@._-]/g, ''); // Allow alphanumeric characters and email-specific symbols
                                    break;
                                case 'url':
                                    value = value.replace(/[^a-zA-Z0-9:/.?&=_-]/g, ''); // Allow URL-specific characters
                                    break;
                                default:
                                    // For text and other input types, no specific screening
                                    break;
                            }
                            //this.inputValue = value;
                            this.fld.value = value;
                        },

                        reformatInput() {
                            switch (this.fld.type) {
                                case 'tel':
                                    // Example: Reformat phone number to (123) 456-7890
                                    this.fld.value = this.fld.value.replace(
                                        /^(\d{3})(\d{3})(\d{4})$/,
                                        '($1) $2-$3'
                                    );
                                    break;
                                case 'email':
                                    // Example: Convert email to lowercase
                                    this.fld.value = this.fld.value.toLowerCase();
                                    break;
                                case 'url':
                                    // Example: Ensure URL starts with http:// or https://
                                    if (
                                        this.fld.value &&
                                        !/^https?:\/\//i.test(this.fld.value)
                                    ) {
                                        this.fld.value = 'http://' + this.fld.value;
                                    }
                                    break;
                                default:
                                    // For text and other input types, no specific reformatting
                                    break;
                            }
                            window.hoaEdOrgCapture?.handleFieldEdit(fields, this.fldname);
                            this.validate(false); // Validate field and display any error status and message
                        },

                        validate: function(silent) {
                            // Note:  'errMsg' is previous error message.  'emsg' is new error message.
                            let emsg = ""; // Initialize new error message
                            let newState = "ok"; // Initialize new state
                            let lastFldState = ""; // Initialize last field state
                            let errorCheck = ""; // Initialize error check

                            this.iconError = ""; // Initialize icon error
                            if (this.fld.errMsg == undefined) { // Ensure error message exists
                                this.fld.errMsg = "";
                            }
                            if (this.fld.errMsg.length > 0) { // Determine previous state
                                lastFldState = "error";
                            } else {
                                lastFldState = "ok";
                            }

                            this.fld.errCheck = this.fld.errCheck ?? ""; // See if error check exists
                            if (this.fld.errCheck !== "") { // If error check exists
                                errorCheck = this.fld.errCheck;
                                emsg = evalExpressionsSync(this.fld, "'errCheck' field error check string in the form configuration file 'formfields.json'", errorCheck); // No. Validate w/complex expression
                                newState = (emsg === "" ? "ok" : "error");
                                if (newState == "ok" && lastFldState == "error") {
                                    this.iconError = "errorToOk";
                                    this.section._section_errors -= 1; // Decrement section error count  
                                } else if (newState == "error" && lastFldState == "ok") {
                                    this.iconError = "okToError";
                                    this.section._section_errors += 1; // Increment section error count  
                                } else {
                                    this.iconError = "";
                                }
                                this.$emit('iconAnim', [this.fldname, this.iconError, emsg]); // Emit icon animation back to parent
                                if (lastFldState !== newState) { // If state has changed, trigger revision of section error status
                                    this.$emit('triggerremoveSecStatus'); // Trigger display of section status
                                }
                            }
                            if (newState !== "ok") { // If field has error
                                disableGenDocsButton(); // Disable button to generate documents until all errors are corrected
                            } else { // If field valid, is form now completely valid?
                                if (formVerifiedAtLeastOnce) { // If form has been verified at least once
                                    let allVerified = true; // Init flag
                                    for (i = 1; i < sectionNames.length; i++) {
                                        if (formsdata[sectionNames[i]]._section_errors !== 0) {
                                            allVerified = false; // Whoops - form still not valid
                                            break;
                                        }
                                    }
                                    if (allVerified) {
                                        enableGenDocsButton(); // Renable GenDocs button
                                    }
                                }
                            }
                            if (newState == "ok" && this.fld.type === "checkbox") { // If only one checkbox
                                //if (newState == "ok" && (this.fld.type === "checkbox" || this.fld.type === "radio")) { // If only one checkbox
                                this.fld.value = Object.values(this.fld.options)[0]; // then make value available here
                            }
                            // Value validated; as value has changed, see if it enables/disables other fields
                            this.applyDisableRules();
                            return [this.iconError, emsg]; // Return error message
                        },

                        // Apply this field's `disable` rule(s) (single {condition, targets} object
                        // or an array of them) against its CURRENT value. Callable independently of
                        // validate() so initial page render / profile load can sync disabled state
                        // without re-running error checks on untouched fields.
                        applyDisableRules: function() {
                            if (!this.fld.disable) return;
                            const disableRules = Array.isArray(this.fld.disable) ? this.fld.disable : [this.fld.disable];
                            for (const rule of disableRules) {
                                if (eval(rule.condition)) { // If condition exists to disable specified inputs
                                    for (let f of rule.targets) {
                                        let iname = "input_" + f; // Input name
                                        let elements = document.getElementsByName(iname);
                                        if (elements.length > 0) {
                                            elements[0].setAttribute("disabled", "disabled");
                                        }
                                    }
                                    Logger.debug("Disabled: " + rule.targets.join(", "));
                                } else {
                                    for (let f of rule.targets) {
                                        let iname = "input_" + f; // Input name
                                        let elements = document.getElementsByName(iname);
                                        if (elements.length > 0) {
                                            elements[0].removeAttribute("disabled");
                                        }
                                    }
                                    Logger.debug("Enabled: " + rule.targets.join(", "));
                                }
                            }
                        },

                        process_smart_select: function() { // Process smart select field entry
                            const val_selected = this.fld.value; // Get selected value
                            let validation_result;
                            let selectionValid = true;
                            try { // Get columns of alternative values if select_smart dropdown
                                let opts = this.fld.opts; // Get selected value
                                _columns = this.fld.options._columns ?? [0]; // Get columns of alternative values
                                let first_column = this.fld.options._columns[0] ?? 0; // Get first, key column
                                let _select_column = this.fld.options._select_column ?? 0; // Get column to display in smart select menu
                                let _record_column = this.fld.options._record_column ?? 0; // Get column to record
                                var i = 0; // Init counter
                                if (val_selected !== "") { // If value selected
                                    //while (val_selected !== _columns[i][_select_column] && i < _columns.length) { // Locate option that includes selected value
                                    while (val_selected !== _columns[i][_select_column] && i < _columns.length) { // Locate option that includes selected value
                                        i++; // Increment counter
                                    }
                                    if (val_selected === _columns[i][_select_column]) { // Set value to user-selected option
                                        this.fld.value = _columns[i][_record_column]; // Set value to column for recording
                                        selectionValid = true;
                                    } else {
                                        selectionValid = false;
                                        console.warn("The selected value " + val_selected + " was not found in the list of options (options_list) for the field " + this.fldname + ". (Did you forget to include it?)");
                                    }
                                }
                            } catch (e) {
                                selectionValid = false;
                                //console.warn("The 'select_smart' dropdown input for the '" + this.fldname + "' field is not correctly configured for use with 'autofill' or 'column-select' feature). Check to ensure 'option_labels' and 'auto_fills' are correct. — " + e);
                            }
                            validation_result = this.validate(false); // Validate this field
                            if (validation_result[1].length > 0) { // If error message exists
                                return validation_result; // Return and reject validation result
                            }
                            if (selectionValid) { // If option label selected is valid
                                let key = _columns[i][0]; // Get key for selected value
                                // When this field has `depends_on`, options are grouped by parent
                                // value: options[parentValue][key].auto_fills. Otherwise flat:
                                // options[key].auto_fills.
                                let optionEntry;
                                if (this.fld.depends_on) {
                                    const parentFld = fields[this.fld.depends_on];
                                    const parentValue = (parentFld && parentFld.value) ?
                                        parentFld.value :
                                        (parentFld && parentFld.default_value) ? parentFld.default_value : '';
                                    const parentKey = parentValue.toString().toLowerCase();
                                    const group = this.fld.options[parentKey];
                                    optionEntry = (group && typeof group === 'object') ? group[key] : undefined;
                                } else {
                                    optionEntry = this.fld.options[key];
                                }
                                let autofills = (optionEntry && optionEntry.auto_fills) ? optionEntry.auto_fills : []; // Get autofills array
                                if (autofills.length > 0) { // If autofills
                                    try {
                                        for (autofill of autofills) { // For each autofill in field
                                            let sel_num = autofill.source_column ?? -1; // Get source column
                                            try {
                                                //source = (this.fld.options._columns[i][sel_num] ?? opts[0]) ?? ""; // Get autofill source  
                                                source = (this.fld.options._columns[i][sel_num]); // Get autofill source  
                                            } catch (e) {
                                                source = this.fld.options._columns[i][0]; // Autofill from first option
                                            }
                                            let dest = autofill.dest_field ?? ""; // Get destination field
                                            let overwrite = autofill.overwrite; // Get overwrte flag

                                            if (fields[dest] !== undefined && sel_num !== -1) { // If destination field exists and source found
                                                if (fields[dest].value === "" || overwrite) { // If destination field empty or overwrite flag set
                                                    try {
                                                        fields[dest].value = source; // Overwrite destination with source
                                                    } catch (e) {
                                                        console.warn("Cannot autofill field " + dest + " with value " + source + "."); // Warn if cannot autofill
                                                    }
                                                }
                                            }
                                            let element = document.getElementById("icon_" + dest); // Remove any error icon on destination
                                            element.classList.remove("fld_err_icon_status");
                                            element = document.getElementById("errMsgID_" + dest); // Remove any error message on destination
                                            element.classList.remove("errMsg_status");
                                            element.innerHTML = "";
                                        }
                                    } catch (e) {}
                                }
                            }
                            // If any other field declares `depends_on === this.fldname`, refresh
                            // its option list now (parent value just changed) and clear it if its
                            // current value isn't valid in the new option set.
                            try {
                                for (const otherKey in fields) {
                                    const other = fields[otherKey];
                                    if (!other || other.depends_on !== this.fldname || other.type !== 'select_smart') continue;
                                    buildSmartSelectFieldOpts(other, this.fld.value);
                                    if (other.value) {
                                        const recCol = (other.options && other.options._record_column) ?? 0;
                                        const cols = (other.options && other.options._columns) ?? [];
                                        const stillValid = cols.some(c => c[recCol] === other.value);
                                        if (!stillValid) other.value = '';
                                    }
                                }
                            } catch (e) {
                                console.warn("Error refreshing dependents of '" + this.fldname + "': " + e);
                            }
                            console.log("Smart select field " + this.fldname + " processed.");
                            return validation_result; // Return validation result
                        },

                        // ── Custom combobox helpers for select_smart ─────────────────────────
                        // The dropdown is rendered as a raw DOM div appended directly to
                        // document.body, so it is completely outside the form's stacking
                        // context — the same effective scheme as the native <datalist> it
                        // replaces. No z-index changes are needed inside the form at all.

                        comboFilteredOpts: function() {
                            if (!this.comboDirty) {
                                return this.fld.opts || [];
                            }
                            const q = (this.comboFilter || '').toLowerCase();
                            const opts = this.fld.opts || [];
                            if (!q) return opts;
                            return opts.filter(o => String(o).toLowerCase().includes(q));
                        },

                        onComboFocus: function() {
                            this.comboFilter = this.fld.value || '';
                            this.comboDirty = false;
                            this.comboOpen = true;
                            this._comboCreatePortal();
                        },

                        onComboInput: function(event) {
                            this.comboFilter = event.target.value;
                            this.comboDirty = true;
                            this.fld.value = event.target.value; // Allow free-text values
                            this.comboOpen = true;
                            this._comboRefreshPortal();
                        },

                        onComboKeydown: function(event) {
                            if (event.key === 'Escape') {
                                this.comboOpen = false;
                                this.comboFilter = '';
                                this.comboDirty = false;
                                this._comboDestroyPortal();
                                return;
                            }
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                this.comboOpen = false;
                                this._comboDestroyPortal();
                                this.process_smart_select();
                                this.comboFilter = '';
                                this.comboDirty = false;
                            }
                        },

                        onComboBlur: function() {
                            setTimeout(() => {
                                // Commit typed text (including custom values not in options).
                                if (this.comboDirty) {
                                    this.fld.value = this.comboFilter;
                                }
                                this.comboOpen = false;
                                this.comboDirty = false;
                                this.process_smart_select();
                                this.comboFilter = '';
                                this._comboDestroyPortal();
                            }, 180);
                        },

                        selectComboOption: function(opt) {
                            this.fld.value = opt;
                            this.comboOpen = false;
                            this.comboFilter = '';
                            this._comboDestroyPortal();
                            this.process_smart_select();
                        },

                        _comboCreatePortal: function() {
                            this._comboDestroyPortal();
                            const input = document.getElementById('input_' + this.fldname);
                            if (!input) return;
                            const rect = input.getBoundingClientRect();
                            const panel = document.createElement('div');
                            panel.setAttribute('data-combo-portal', this.fldname);
                            Object.assign(panel.style, {
                                position: 'fixed',
                                top: rect.bottom + 'px',
                                left: rect.left + 'px',
                                width: rect.width + 'px',
                                background: '#fff',
                                border: '1px solid #bbb',
                                borderRadius: '4px',
                                maxHeight: '220px',
                                overflowY: 'auto',
                                zIndex: '99999',
                                boxShadow: '0 3px 8px rgba(0,0,0,.15)',
                                fontFamily: 'inherit',
                                fontSize: '1rem'
                            });
                            document.body.appendChild(panel);
                            this._comboPortal = panel;
                            this._comboRefreshPortal();
                        },

                        _comboRefreshPortal: function() {
                            const panel = this._comboPortal;
                            if (!panel) return;
                            const opts = this.comboFilteredOpts();
                            const current = this.fld.value;
                            const self = this;
                            panel.innerHTML = '';
                            if (opts.length === 0) {
                                const empty = document.createElement('div');
                                empty.textContent = 'No matching options';
                                empty.style.cssText = 'padding:8px 10px;color:#999;font-size:0.9em;';
                                panel.appendChild(empty);
                                return;
                            }
                            opts.forEach(function(opt) {
                                const div = document.createElement('div');
                                div.textContent = opt;
                                div.style.cssText = 'padding:8px 10px;cursor:pointer;font-size:0.97em;';
                                div.style.background = (opt === current) ? '#e8f2ff' : 'transparent';
                                div.addEventListener('mouseover', function() {
                                    div.style.background = '#f0f0f0';
                                });
                                div.addEventListener('mouseout', function() {
                                    div.style.background = (opt === current) ? '#e8f2ff' : 'transparent';
                                });
                                div.addEventListener('mousedown', function(e) {
                                    e.preventDefault();
                                    self.selectComboOption(opt);
                                });
                                panel.appendChild(div);
                            });
                        },

                        _comboDestroyPortal: function() {
                            if (this._comboPortal) {
                                this._comboPortal.remove();
                                this._comboPortal = null;
                            }
                        },

                        /*                         clean_input: function(data) { // Safeguard input
                                                    if (data === undefined) {
                                                        data = "";
                                                    }
                                                    if (typeof data === "string") {
                                                        data = data.trim();
                                                    }
                                                    return data;
                                                },
                         */
                        checkThisEmail: function() { // Check for valid e-mail address
                            let field = this.fld;
                            let atpos = field.value.indexOf("@", 0);
                            let dotpos = field.value.lastIndexOf(".");
                            if (atpos < 1 || dotpos < atpos + 2 || dotpos + 2 >= field.value.length) {
                                emsg = "Please enter a correct e-mail address.";
                            } else {
                                emsg = "";
                            }
                            return emsg; // Return error message
                        },

                        btn_function: function() { // Process button function
                            let result = eval(this.fld.function); // Execute function
                            console.log("Button function called");
                            return true; // Return result
                        },

                        openFilePicker() {
                            if (this.$refs.fileInput) {
                                this.$refs.fileInput.click();
                            }
                        },

                        onFileDragOver() {
                            this.$set(this.fld, 'isDragOver', true);
                        },

                        onFileDragLeave() {
                            this.$set(this.fld, 'isDragOver', false);
                        },

                        async onFileDrop(event) {
                            this.$set(this.fld, 'isDragOver', false);
                            const dropped = event.dataTransfer?.files?.[0];
                            if (dropped) {
                                await this.uploadSelectedFile(dropped);
                            }
                        },

                        async onFileSelected(event) {
                            const selected = event.target?.files?.[0];
                            if (selected) {
                                await this.uploadSelectedFile(selected);
                            }
                        },

                        async uploadSelectedFile(file) {
                            const accept = (this.fld.accept || '').toLowerCase();
                            if (accept.length > 0) {
                                const allowed = accept.split(',').map(x => x.trim()).filter(Boolean);
                                const lowerName = file.name.toLowerCase();
                                const matchesAllowed = allowed.some(ext => lowerName.endsWith(ext));
                                if (!matchesAllowed) {
                                    this.$set(this.fld, 'uploadStatus', 'Unsupported format. Use PDF, DOCX, RTF, or TXT.');
                                    return;
                                }
                            }

                            const assn_ID = (typeof getAssnID === 'function') ? getAssnID() : '';
                            if (!assn_ID) {
                                this.$set(this.fld, 'uploadStatus', 'Cannot upload: association ID unavailable. Save profile first.');
                                return;
                            }

                            const formData = new FormData();
                            formData.append('action', 'uploadFile');
                            formData.append('assn_ID', assn_ID);
                            formData.append('pathFile', this.fld.upload_target || 'governing_docs/');
                            formData.append('fileToUpload', file);

                            const fileUtilsUrl = window.HOA_CONFIG?.url_path_file_utils || '../docs_factory/utilities/file_functions.php';
                            this.$set(this.fld, 'uploading', true);
                            this.$set(this.fld, 'uploadStatus', 'Uploading...');

                            try {
                                const response = await fetch(fileUtilsUrl, {
                                    method: 'POST',
                                    body: formData
                                });

                                const result = await response.json();
                                const target = (this.fld.upload_target || 'governing_docs/').replace(/^\//, '');
                                this.fld.value = target + file.name;
                                if (!response.ok) {
                                    const duplicateExists = response.status === 409 || String(result.error || '').toLowerCase().includes('already exists');
                                    if (!duplicateExists) {
                                        throw new Error(result.error || ('Upload failed (' + response.status + ')'));
                                    }
                                }

                                this.$set(this.fld, 'uploadStatus', response.ok ? 'Processing...' : 'File exists already. Processing existing file...');

                                const processResult = await this.processGoverningDocumentByPath(this.fld.value, fileUtilsUrl, assn_ID);
                                if (Array.isArray(processResult.suggestions) && processResult.suggestions.length > 0 && this.$root && typeof this.$root.addGoverningSuggestions === 'function') {
                                    this.$root.addGoverningSuggestions(processResult.suggestions);
                                }
                                if (this.$root && typeof this.$root.persistProfileIfReady === 'function') {
                                    this.$root.persistProfileIfReady();
                                }
                                if (this.$root && typeof this.$root.fetchGoverningDocsRetentionStatus === 'function') {
                                    this.$root.fetchGoverningDocsRetentionStatus();
                                }

                                this.$set(this.fld, 'uploading', false);
                                this.$set(this.fld, 'uploadStatus', 'Analyzed (' + (processResult.characters || 0) + ' chars). Review the form below.');
                            } catch (error) {
                                this.$set(this.fld, 'uploading', false);
                                this.$set(this.fld, 'uploadStatus', error.message || 'Upload failed.');
                            }
                        },

                        async processGoverningDocumentByPath(relativePath, fileUtilsUrl, assn_ID) {
                            const processForm = new FormData();
                            processForm.append('action', 'processGoverningDocument');
                            processForm.append('assn_ID', assn_ID);
                            processForm.append('pathFile', relativePath);
                            // Pass AIEnhance checkbox state so backend can gate the health check.
                            const aiEnhance = (typeof window.isCreateAiEnhanceEnabled === 'function') ?
                                window.isCreateAiEnhanceEnabled() :
                                false;
                            processForm.append('ai_enhance_enabled', aiEnhance ? '1' : '0');

                            const processResponse = await fetch(fileUtilsUrl, {
                                method: 'POST',
                                body: processForm
                            });

                            const processResult = await processResponse.json();
                            if (!processResponse.ok || processResult.error) {
                                throw new Error(processResult.error || ('Processing failed (' + processResponse.status + ')'));
                            }
                            return processResult;
                        },

                        shouldShowProcessingSpinner(statusText, isUploading) {
                            if (isUploading === true) return true;
                            const text = String(statusText || '').toLowerCase();
                            return text.includes('processing') || text.includes('uploading');
                        },
                    },

                    mounted: function() {
                        // Component mounted - no additional setup needed for select_smart fields.
                        // (Governing documents are no longer re-analyzed automatically on
                        // load; AI runs only when a document is uploaded, and results are
                        // persisted via the profile save.)

                        // Sync any fields this one controls to its CURRENT (default or loaded)
                        // value, since disable state otherwise only updates on user interaction.
                        this.$nextTick(() => this.applyDisableRules());
                    },

                    beforeDestroy: function() {
                        this._comboDestroyPortal(); // clean up any open body-level panel
                    },

                    template: `<div v-if="fld.type === \'heading\'" :class="fld.style" style="padding-top:16px">{{fld.text}}</div> 

                        <!-- Single-line text input -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'text\' || fld.type === \'number\' || fld.type === \'tel\' || fld.type === \'email\' || fld.type === \'url\'" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <input :id="\'input_\' + fldname" :name="\'input_\' + fldname" :type="fld.type" v-model="fld.value" @input="screenAndReformatInput" placeholder=" " class="input-base" :class="{ \'has-value\': fld.value && fld.value.trim() !== \'\' }" @change="reformatInput" style="z-index: 1"><label :for="\'input_\' + fldname" class="floating-label">{{fld.placeholder}}</label>
                            </tooltip-item>
                        </div> 

                        <!-- Multi-line text input -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'textarea\'" style="padding-top:12px;">
                            <tooltip-item :text="getHelp()">
                                <textarea id="input_textarea" :name="\'input_\' + fldname" v-model="fld.value" placeholder="" class="input-base" @change=this.validate(false) style="z-index: 1; resize: both"></textarea>
                            </tooltip-item>
                        </div> 

                        <!-- Custom combobox replacing html-5 datalist.
                             Dropdown is a raw DOM div appended to document.body (_comboCreatePortal),
                             so it shares the same effective z-index scheme as the native datalist:
                             nothing special is needed inside the form itself. -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'select_smart\'" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <input
                                    :id="\'input_\' + fldname"
                                    :name="\'input_\' + fldname"
                                    :value="comboOpen ? comboFilter : fld.value"
                                    placeholder=" "
                                    class="input-base"
                                    :class="{ \'has-value\': fld.value && fld.value.trim() !== \'\' }"
                                    @focus="onComboFocus"
                                    @input="onComboInput"
                                    @keydown="onComboKeydown"
                                    @blur="onComboBlur"
                                    autocomplete="off"
                                    style="z-index:1"
                                /><label :for="\'input_\' + fldname" class="floating-label">{{fldLabel}}</label>
                            </tooltip-item>
                        </div> 

                        <!-- Checkbox -->
                        <div v-else-if="fld.type === 'file'" :class="fieldWidthClass()" :style="fieldWidthStyle()" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <div
                                    class="governing-upload-dropzone"
                                    :style="{
                                        border: fld.isDragOver ? '2px solid #2f6db3' : '1.5px dashed #9aa8b6',
                                        borderRadius: '8px',
                                        padding: '10px 12px',
                                        background: fld.isDragOver ? '#eef5ff' : '#fbfcfe',
                                        cursor: 'pointer'
                                    }"
                                    @click="openFilePicker"
                                    @dragover.prevent="onFileDragOver"
                                    @dragleave.prevent="onFileDragLeave"
                                    @drop.prevent="onFileDrop"
                                >
                                    <input
                                        ref="fileInput"
                                        type="file"
                                        :accept="fld.accept || '.pdf,.docx,.rtf,.txt'"
                                        style="display:none"
                                        @change="onFileSelected"
                                    />
                                    <div style="font-weight:600; color:#2f3b4a;">{{ fld.placeholder || 'Upload file' }}</div>
                                    <div style="font-size:0.86em; color:#66798a; margin-top:2px;">Drag/drop or click to browse (PDF, DOCX, RTF, TXT)</div>
                                    <div v-if="fld.value" style="font-size:0.85em; color:#2f6db3; margin-top:6px;">Current file: {{ fld.value }}</div>
                                    <div v-if="fld.uploadStatus" style="font-size:0.84em; margin-top:6px; color:#4d5f70; display:flex; align-items:center; gap:6px; min-height:1.6rem;">
                                        <span>{{ fld.uploadStatus }}</span>
                                        <span
                                            v-if="shouldShowProcessingSpinner(fld.uploadStatus, fld.uploading)"
                                            class="governing-status-spinner"
                                            role="status"
                                            aria-label="Processing"
                                        ></span>
                                    </div>
                                </div>
                            </tooltip-item>
                        </div>

                        <!-- Checkbox -->
                        <div v-else-if="fld.type === \'checkbox\'" style="position: relative; top: 14px"><span v-for="(opt,i) in fld.options" :key="opt.name">
                            <tooltip-item :text="getHelp()">
                                <input type="checkbox" :name="\'input_\' + fldname" v-model="fld.options[i]" @change=validate(false) style="margin-right:4px" :value="opt"> 
                                <span v-if="Object.keys(fld.options).length === 1"><label for="option">{{fld.placeholder}}</label></span> 
                                <span v-else="fld.options.length > 1"><label for="option">{{i}}</label></span> 
                                &ensp;&ensp;
                            </tooltip-item>
                        </span></div> 

                        <!-- Checkbox Horizontal -->
                        <div v-else-if="fld.type === \'checkbox_h\'" style="position: relative; top: 8px; display: flex; flex-wrap: wrap; gap: 16px; align-items: center;">
                            <span v-for="(opt,i) in fld.options" :key="opt.name" style="display: inline-flex; align-items: center; white-space: nowrap; padding-bottom:8px;">
                                <tooltip-item :text="getHelp()">
                                    <input type="checkbox" :name="\'input_\' + fldname" v-model="fld.options[i]" @change=validate(false) style="margin-right:4px" :value="opt"> 
                                    <span v-if="Object.keys(fld.options).length === 1"><label for="option" style="margin: 0;">{{fld.placeholder}}</label></span> 
                                    <span v-else="fld.options.length > 1"><label for="option" style="margin: 0;">{{i}}</label></span>
                                </tooltip-item>
                            </span>
                        </div> 

                        <!-- Radio button -->
                        <div v-else-if="fld.type === \'radio\'" style="position: relative; top: 14px"><span v-for="(opt,i) in fld.options" :key="opt.name">
                            <tooltip-item :text="getHelp()">
                                <input type="radio" v-model="fld.value"  :name="\'input_\' + fldname" style="margin-right:4px" :value="i"  @change=validate(false)><label for="option">{{i}}</label>&ensp;&ensp;
                            </tooltip-item>
                        </span></div>

                        <!-- Button -->
                        <div v-else-if="fld.type === \'button\'"><button class="dialog-button" :style="{color: section_color}" v-on:click.prevent="btn_function">{{fldLabel}}</button></div>`

                })

                Vue.component('tooltip-item', {
                    props: {
                        text: String,
                    },
                    template: `
                            <div class="tooltip-container">
                            <slot></slot>
                            <span class="tooltip-text">{{ text }}</span>
                            </div>
                        `
                });

                // ============================================================
                // SECTION 5: VUE.JS INSTANCE CREATION
                // ============================================================
                // 
                // Creates the main Vue.js application instance for profile
                // forms. This binds all the components defined above to the
                // DOM and manages the profile data state.
                // ============================================================

                window.app = new Vue({ // App vue object, for input entry form
                    el: "#app",
                    components: {
                        //InputSection: InputSection,
                    },
                    methods: {
                        // Complete EMPTY profile fields from an AI analysis of the
                        // user's uploaded governing documents. Never overwrites a
                        // value already present (user-entered or completed from a
                        // prior document). Records each completed field so the
                        // review banner can prompt the user to verify.
                        addGoverningSuggestions(suggestions) {
                            if (!Array.isArray(suggestions) || suggestions.length === 0) return;
                            const minConfidence = Number(this.governingMinConfidence ?? 0.5);
                            const completedThisCall = [];

                            for (const s of suggestions) {
                                if (!s || !s.field || typeof fields[s.field] === 'undefined') continue;

                                const targetField = fields[s.field];
                                const confidence = Number(s.confidence || 0);
                                const incomingValue = (s.value == null) ? '' : s.value;
                                const isCheckboxField = (targetField.type === 'checkbox' || targetField.type === 'checkbox_h');
                                const currentValue = (targetField.value == null) ? '' : String(targetField.value);
                                const hasExistingCheckboxSelection = isCheckboxField && targetField.options && typeof targetField.options === 'object' ?
                                    Object.values(targetField.options).some(v => !!v) :
                                    false;

                                // Only complete empty fields; never overwrite existing input.
                                if (currentValue !== '' || hasExistingCheckboxSelection) continue;
                                // Respect the confidence floor (empty is safer than wrong).
                                if (confidence < minConfidence) continue;
                                if (String(incomingValue) === '') continue;

                                let changed = false;
                                if (isCheckboxField) {
                                    const boolValue = (typeof incomingValue === 'boolean') ?
                                        incomingValue : ['true', 'yes', '1', 'y', 'on', 'checked'].includes(String(incomingValue).trim().toLowerCase());

                                    if (targetField.options && typeof targetField.options === 'object') {
                                        const optionKeys = Object.keys(targetField.options);
                                        if (optionKeys.length === 1) {
                                            targetField.options[optionKeys[0]] = boolValue;
                                            changed = true;
                                        } else if (typeof incomingValue === 'string' && optionKeys.includes(incomingValue)) {
                                            for (const k of optionKeys) targetField.options[k] = false;
                                            targetField.options[incomingValue] = boolValue;
                                            changed = true;
                                        }
                                    }
                                    targetField.value = boolValue;
                                    changed = changed || boolValue === true;
                                } else {
                                    targetField.value = s.value;
                                    changed = true;
                                }

                                if (changed) {
                                    completedThisCall.push(s.field);
                                }

                                const label = targetField.placeholder || targetField.label || s.field;
                                if (!this.aiCompletedFields.some(f => f.field === s.field)) {
                                    this.aiCompletedFields.push({
                                        field: s.field,
                                        label
                                    });
                                }
                            }

                            // Second pass: replay the form's native auto-fills for each
                            // field we just completed. Programmatic value assignment does
                            // NOT trigger the auto-fills that a user's dropdown selection
                            // would (e.g., state_abbr -> full state name, which the unique
                            // association ID depends on). Done after all AI values are set
                            // so parent fields (e.g., country) are available to dependents.
                            for (const name of completedThisCall) {
                                this.applyFieldAutoFills(name);
                            }
                        },

                        // Apply the form's native auto-fills for a single select_smart
                        // field whose value was just set programmatically (e.g., by AI).
                        // Mirrors the auto-fill behavior of the InputSection's
                        // process_smart_select, reusing buildSmartSelectFieldOpts to build
                        // the option column matrix, so completing a field also populates
                        // its declared dependent fields. Only fills empty destinations
                        // unless the auto_fill sets overwrite. Returns the fields filled.
                        applyFieldAutoFills(fieldName) {
                            const fld = fields[fieldName];
                            if (!fld || fld.type !== 'select_smart' || !fld.options) return [];
                            const value = (fld.value == null) ? '' : String(fld.value);
                            if (value === '') return [];

                            // Resolve parent value (for depends_on grouping) and (re)build
                            // the column matrix the auto-fills draw their sources from.
                            let parentValue = '';
                            if (fld.depends_on) {
                                const parent = fields[fld.depends_on];
                                parentValue = parent ? (parent.value || parent.default_value || '') : '';
                            }
                            if (typeof buildSmartSelectFieldOpts === 'function') {
                                try {
                                    buildSmartSelectFieldOpts(fld, parentValue);
                                } catch (e) {}
                            }
                            const cols = (fld.options && fld.options._columns) ? fld.options._columns : [];
                            const recordCol = (fld.options && fld.options._record_column) ?? 0;

                            // Locate the column row for the current recorded value.
                            let rowIndex = -1;
                            for (let r = 0; r < cols.length; r++) {
                                if (cols[r][recordCol] === value || cols[r][0] === value) {
                                    rowIndex = r;
                                    break;
                                }
                            }
                            if (rowIndex === -1) return [];
                            const key = cols[rowIndex][0];

                            // Read this option's auto_fills (handle depends_on grouping).
                            let optionEntry;
                            if (fld.depends_on) {
                                const group = fld.options[String(parentValue).toLowerCase()];
                                optionEntry = (group && typeof group === 'object') ? group[key] : undefined;
                            } else {
                                optionEntry = fld.options[key];
                            }
                            const autofills = (optionEntry && Array.isArray(optionEntry.auto_fills)) ? optionEntry.auto_fills : [];

                            const filled = [];
                            for (const af of autofills) {
                                const dest = af.dest_field ?? '';
                                const overwrite = !!af.overwrite;
                                if (dest === '' || typeof fields[dest] === 'undefined') continue;
                                const source = cols[rowIndex][af.source_column];
                                if (source === undefined) continue;
                                const destCurrent = (fields[dest].value == null) ? '' : String(fields[dest].value);
                                if (destCurrent === '' || overwrite) {
                                    fields[dest].value = source;
                                    filled.push({
                                        field: dest,
                                        value: source
                                    });
                                }
                            }
                            return filled;
                        },


                        // After AI completes empty fields from an uploaded document,
                        // persist the profile automatically IF it is already saveable
                        // (a unique association ID can be formed from address + zip +
                        // formal name + state). Governing documents such as CC&Rs
                        // rarely contain a street address or ZIP, so this is often
                        // deferred until the user completes the remaining fields and
                        // saves — the review banner guides them to do exactly that.
                        persistProfileIfReady() {
                            if (!this.aiCompletedFields || this.aiCompletedFields.length === 0) return;
                            // Author mode uses named test profiles (with prompts); skip.
                            if (typeof isAuthorMode === 'function' && isAuthorMode()) return;
                            const id = (typeof create_assn_ID === 'function') ? create_assn_ID() : '';
                            if (!id || id.length < 14) return; // Not enough info yet to form a unique ID.
                            if (typeof saveJsonProfile === 'function') saveJsonProfile(fields);
                        },

                        async fetchGoverningDocsRetentionStatus() {
                            try {
                                if (typeof isAuthorMode === 'function' && isAuthorMode()) {
                                    this.governingRetentionWarning = '';
                                    return;
                                }

                                const assn_ID = (typeof getAssnID === 'function') ? getAssnID() : '';
                                if (!assn_ID) {
                                    this.governingRetentionWarning = '';
                                    return;
                                }

                                const formData = new FormData();
                                formData.append('action', 'getGoverningDocsStatus');
                                formData.append('assn_ID', assn_ID);
                                formData.append('pathFile', 'governing_docs/');

                                const fileUtilsUrl = window.HOA_CONFIG?.url_path_file_utils || '../docs_factory/utilities/file_functions.php';
                                const response = await fetch(fileUtilsUrl, {
                                    method: 'POST',
                                    body: formData
                                });
                                const result = await response.json();
                                if (!response.ok || !result || result.success === false) {
                                    return;
                                }

                                this.governingRetentionWarning = result.requires_reupload ? (result.warning_message || '') : '';
                            } catch (error) {
                                // Non-blocking UI enhancement; ignore transient failures.
                            }
                        }
                    },

                    data: {
                        formsdata: formsdata, // Make forms data available to Vue instance
                        fields: fields, // Make fields available to Vue instance
                        // Fields completed from an AI analysis of uploaded governing
                        // documents (drives the review banner), plus AI-fill config.
                        aiCompletedFields: [],
                        authorModeActive: (typeof isAuthorMode === 'function') ? isAuthorMode() : false,
                        governingMinConfidence: Number(window.HOA_CONFIG?.governingSuggestions?.min_confidence ?? 0.5),
                        governingBannerMessage: window.HOA_CONFIG.governingSuggestions.banner_message,
                        governingRetentionWarning: '',
                        default_label_width: "",
                        lastSaved: null, // Record time of profile save
                        lastSavedDate: null,
                        lastSavedTime: null,
                        //layout: layout // Make layout available to Vue instance
                    },
                    mounted: function() {
                        // Setup panel should start hidden; authorized users can toggle it with Ctrl-Shift-P.
                        showAccordionTab("setup", false);
                        this.fetchGoverningDocsRetentionStatus();
                        // Cover the default/no-profile-loaded case; profile loads refresh this separately.
                        this.$nextTick(() => refreshAllFieldDisableStates());
                    }
                })

                // ============================================================
                // SECTION 6: ADDITIONAL JAVASCRIPT & INITIALIZATION
                // ============================================================
                //
                // This section contains additional JavaScript functions,
                // DOM initialization, event listeners, and final setup
                // that runs after all components are loaded.
                //
                // INCLUDES:
                // - Extended JavaScript utilities
                // - DOM initialization and event handlers  
                // - Bootstrap tooltip setup
                // - Author mode initialization
                // - Final cleanup and error handling
                // ============================================================

            } else {
                // Reached target server but returned  error
                console.warn.log("Failed to detect form fields information file.")
            }
        }
        request.send(); // Send request to load formfields.json
        request.onerror = function() {
            console.warn.log("Unable to read form fields information"); // Log error if unable to read form fields information
        }


        //===================== Functions =========================

        // Global variable to track current activity for info panels
        let currentInfoPanelActivity = null;

        // Slide-in Info Panel System
        function showInfoPanel(activity, forceShow = false) {
            console.log(`showInfoPanel called with activity: "${activity}" (type: ${typeof activity}), forceShow: ${forceShow}`);

            // Validate activity parameter
            if (!activity || activity === 'undefined' || activity === 'null') {
                console.error(`Invalid activity parameter: "${activity}". Aborting showInfoPanel.`);
                return;
            }

            // Store current activity globally for peek tab reference
            currentInfoPanelActivity = activity;

            // Update template tab visibility when activity changes
            updateTemplatePeekTabVisibility();

            // Check if user has disabled this panel for this activity (unless forced)
            const mode = isAuthorMode() ? 'author' : 'normal';
            const cookieName = `hideInfoPanel_${activity}_${mode}`;
            let cookieValue = getCookie(cookieName);

            // Default to false for missing cookies
            if (cookieValue === null || cookieValue === '') {
                cookieValue = 'false';
            }

            console.log(`Checking panel preference for ${activity} in ${mode} mode (cookie: ${cookieName} = ${cookieValue})`);

            if (!forceShow && cookieValue === 'true') {
                console.log(`Info panel disabled for ${activity} by user preference (cookie: ${cookieValue})`);

                // Even though panel won't show, we should show the peek tab since user disabled it
                const peekTab = document.getElementById('infoPanelPeekTab');
                if (peekTab) {
                    peekTab.classList.add('show');
                    peekTab.setAttribute('data-activity', activity);
                    console.log(`Peek tab shown for disabled activity: ${activity}`);
                }
                return;
            }

            const panel = document.getElementById('infoPanel');
            const title = document.getElementById('infoPanelTitle');
            const content = document.getElementById('infoPanelContent');
            const dontShowCheckbox = document.getElementById('dontShowAgain');
            const peekTab = document.getElementById('infoPanelPeekTab');

            if (!panel || !title || !content || !dontShowCheckbox) {
                console.error('Info panel elements not found');
                return;
            }

            // Hide peek tab when showing panel
            if (peekTab) {
                peekTab.classList.remove('show');
            }

            // If panel is already open with different content, close and reopen
            const isAlreadyOpen = panel.classList.contains('show');
            const currentActivity = dontShowCheckbox.getAttribute('data-activity');

            console.log(`Panel state: isOpen=${isAlreadyOpen}, currentActivity="${currentActivity}", newActivity="${activity}"`);

            if (isAlreadyOpen && currentActivity !== activity) {
                // Panel is open but for different activity - close and reopen
                console.log(`Switching info panel from "${currentActivity}" to "${activity}" - closing first`);

                // Close the panel first
                panel.classList.remove('show');

                // Wait for close animation, then reopen with new content
                setTimeout(() => {
                    console.log(`Reopening panel with "${activity}" content`);

                    // Set checkbox state to reflect cookie for new activity
                    const mode = isAuthorMode() ? 'author' : 'normal';
                    const newCookieName = `hideInfoPanel_${activity}_${mode}`;
                    let newCookieValue = getCookie(newCookieName);

                    // Ensure missing cookies default to false
                    if (newCookieValue === null || newCookieValue === '') {
                        newCookieValue = 'false';
                    }

                    const isDisabled = newCookieValue === 'true';
                    dontShowCheckbox.checked = isDisabled;
                    dontShowCheckbox.setAttribute('data-activity', activity);
                    dontShowCheckbox.setAttribute('data-mode', mode);

                    console.log(`Checkbox for ${activity} in ${mode} mode set to: ${isDisabled} (cookie: ${newCookieValue})`);

                    // Get mode-aware content for this activity
                    const isAuthor = isAuthorMode();
                    const panelData = getInfoPanelContent(activity, isAuthor);

                    // Update panel content
                    title.textContent = panelData.title;
                    content.innerHTML = panelData.content;

                    // Reopen panel
                    panel.classList.add('show');

                    console.log(`Info panel reopened for "${activity}" in ${isAuthor ? 'author' : 'normal'} mode`);
                }, 350); // Slightly longer wait for close animation to complete

                return;
            }

            // Set checkbox state to reflect cookie for this activity
            const isDisabled = cookieValue === 'true';
            dontShowCheckbox.checked = isDisabled;
            dontShowCheckbox.setAttribute('data-activity', activity);
            dontShowCheckbox.setAttribute('data-mode', mode);

            console.log(`Checkbox for ${activity} in ${mode} mode set to: ${isDisabled} (cookie: ${cookieValue})`);

            // Get mode-aware content for this activity
            const isAuthor = isAuthorMode();
            const panelData = getInfoPanelContent(activity, isAuthor);

            // Update panel content
            title.textContent = panelData.title;
            content.innerHTML = panelData.content;

            // Show panel with animation (if not already shown)
            if (!isAlreadyOpen) {
                panel.classList.add('show');
                console.log(`Info panel opened for "${activity}" in ${isAuthor ? 'author' : 'normal'} mode`);
            } else {
                console.log(`Panel already open for same activity: "${activity}"`);
            }
        }

        function delayedCloseInfoPanel() {
            console.log('Header clicked - starting 200ms delay before closing panel');
            setTimeout(() => {
                closeInfoPanel();
                console.log('Panel closed after 200ms delay');
            }, 200);
        }

        function closeInfoPanel() {
            const panel = document.getElementById('infoPanel');
            const peekTab = document.getElementById('infoPanelPeekTab');
            const dontShowCheckbox = document.getElementById('dontShowAgain');

            // Get activity from checkbox or fallback to global
            let activity = dontShowCheckbox.getAttribute('data-activity');
            if (!activity || activity === 'null' || activity === 'undefined') {
                activity = currentInfoPanelActivity;
                console.log(`Using global activity fallback: ${activity}`);
            }

            const checkboxState = dontShowCheckbox.checked;

            console.log(`closeInfoPanel called - activity: "${activity}", checkbox checked: ${checkboxState}`);

            // Save preference if checkbox is checked
            if (checkboxState) {
                if (activity) {
                    const currentMode = document.body.classList.contains('author-mode') ? 'author' : 'normal';
                    setCookie(`hideInfoPanel_${activity}_${currentMode}`, 'true', 365); // Store for 1 year
                    console.log(`Cookie set: hideInfoPanel_${activity}_${currentMode} = true`);
                } else {
                    console.warn('No activity found for checkbox state saving');
                }
            } else {
                // If checkbox is unchecked, remove the cookie to re-enable the panel
                if (activity) {
                    const currentMode = document.body.classList.contains('author-mode') ? 'author' : 'normal';
                    setCookie(`hideInfoPanel_${activity}_${currentMode}`, 'false', 365);
                    console.log(`Cookie set: hideInfoPanel_${activity}_${currentMode} = false (re-enabled)`);
                }
            }

            // Hide panel with animation
            panel.classList.remove('show');

            // Show peek tab if user has disabled the panel for this activity in current mode
            setTimeout(() => {
                const currentMode = document.body.classList.contains('author-mode') ? 'author' : 'normal';
                const cookieValue = getCookie(`hideInfoPanel_${activity}_${currentMode}`);
                console.log(`Checking if peek tab should show - activity: ${activity}, mode: ${currentMode}, cookie: ${cookieValue}`);

                if (activity && cookieValue === 'true') {
                    peekTab.classList.add('show');
                    peekTab.setAttribute('data-activity', activity); // Ensure activity is stored
                    peekTab.setAttribute('data-mode', currentMode); // Store mode as well
                    console.log(`Peek tab shown for disabled activity: ${activity} in ${currentMode} mode, peek tab data-activity set to: ${peekTab.getAttribute('data-activity')}`);
                } else {
                    console.log(`Peek tab not shown - activity enabled in ${currentMode} mode or no activity`);
                    // Clear the peek tab activity if not showing
                    peekTab.removeAttribute('data-activity');
                }
            }, 300); // Wait for panel hide animation to complete
        }

        function reopenInfoPanel() {
            console.log('=== PEEK TAB CLICKED ===');

            const peekTab = document.getElementById('infoPanelPeekTab');
            if (!peekTab) {
                console.error('Peek tab not found for reopening panel');
                return;
            }

            // Get activity from peek tab or fallback to global or current activity
            let activity = peekTab.getAttribute('data-activity');

            console.log(`reopenInfoPanel called for activity: "${activity}" (type: ${typeof activity})`);
            console.log(`Global activity: "${currentInfoPanelActivity}"`);
            console.log(`Peek tab classes: "${peekTab.className}"`);
            console.log(`Peek tab visible: ${peekTab.classList.contains('show')}`);

            if (!activity || activity === 'undefined' || activity === 'null') {
                console.error(`Invalid activity in peek tab: "${activity}". Trying fallbacks...`);

                // Try global activity first
                if (currentInfoPanelActivity) {
                    activity = currentInfoPanelActivity;
                    console.log(`Using global activity fallback: "${activity}"`);
                } else {
                    // Try to get activity from current page state
                    const inferredActivity = getCurrentActivity();
                    if (inferredActivity) {
                        activity = inferredActivity;
                        console.log(`Using inferred activity: "${activity}"`);
                    } else {
                        console.error('Could not determine current activity');
                        return;
                    }
                }
            }

            console.log(`Final activity to reopen: "${activity}"`);

            // Hide peek tab
            peekTab.classList.remove('show');
            console.log('Peek tab hidden');

            // Force show the panel since user explicitly clicked to reopen
            console.log(`Calling showInfoPanel("${activity}", true)`);
            showInfoPanel(activity, true);

            console.log('=== PEEK TAB CLICK COMPLETE ===');
        }

        // Handle immediate checkbox changes
        function handleDontShowAgainChange() {
            const dontShowCheckbox = document.getElementById('dontShowAgain');
            const activity = dontShowCheckbox.getAttribute('data-activity');
            const mode = dontShowCheckbox.getAttribute('data-mode') || (isAuthorMode() ? 'author' : 'normal');
            const isChecked = dontShowCheckbox.checked;

            console.log(`=== CHECKBOX CHANGED ===`);
            console.log(`Activity: "${activity}", Mode: "${mode}", Checked: ${isChecked}`);

            if (!activity || activity === 'null' || activity === 'undefined') {
                // Try to get activity from global variable
                const fallbackActivity = currentInfoPanelActivity;
                if (fallbackActivity) {
                    console.log(`Using global activity fallback for checkbox: ${fallbackActivity}`);
                    dontShowCheckbox.setAttribute('data-activity', fallbackActivity);
                    dontShowCheckbox.setAttribute('data-mode', mode);

                    // Save the preference (now using mode-specific format)
                    const cookieValue = isChecked ? 'true' : 'false';
                    setCookie(`hideInfoPanel_${fallbackActivity}_${mode}`, cookieValue, 365);
                    console.log(`Cookie saved immediately: hideInfoPanel_${fallbackActivity}_${mode} = ${cookieValue}`);
                } else {
                    console.error('Cannot save checkbox preference - no activity found');
                }
            } else {
                // Save the preference immediately (now using mode-specific format)
                const cookieValue = isChecked ? 'true' : 'false';
                setCookie(`hideInfoPanel_${activity}_${mode}`, cookieValue, 365);
                console.log(`Cookie saved immediately: hideInfoPanel_${activity}_${mode} = ${cookieValue}`);
            }

            console.log(`=== CHECKBOX CHANGE COMPLETE ===`);
        }

        function handleSessionWarningCheckbox() {
            const checkbox = document.getElementById('dontShowSessionWarning');
            if (checkbox) {
                const isChecked = checkbox.checked;
                const cookieValue = isChecked ? 'true' : 'false';
                setCookie('suppressSessionWarnings', cookieValue, 365);
                console.log(`Session warning preference saved: suppressSessionWarnings = ${cookieValue}`);
            }
        }

        function getInfoPanelContent(activity, isAuthorMode) {
            // Add Author mode detection if not passed as parameter
            if (isAuthorMode === undefined) {
                isAuthorMode = document.body.classList.contains('author-mode') || localStorage.getItem('isAuthorMode') === 'true';
            }

            // Map activities to content based mode
            const contentMap = {
                profile: {
                    normal: {
                        title: "Create Profile",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <span class="material-symbols-outlined" style="font-size: 44px; color: var(--icon-color);">quick_reference</span>
                    </div>
                    <h4>Create your association's profile by completing the forms below</h4>
                    <p>Once you have completed all five sections below and verified each by clicking its <em>Check Entries</em> button, you may proceed to the <em>Create Document</em> section, which contains a menu of documents you may have customized for your community association.</p>
                    <p style="font-size: 12px; color: #999;">(Information entered here will be used <em>exclusively</em> to generate your documents. It will never be sold or disclosed to any other party.)</p>
                `
                    },
                    author: {
                        title: "Create Test Profiles",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <span class="material-symbols-outlined" style="font-size: 44px; color: var(--icon-color);">quick_reference</span>
                    </div>
                    <h4>Create and edit your test profiles</h4>
                    <p>Here you can create and edit fictional (and real) association profiles you can use to test templates you develop to ensure they will work for a spectrum of HOA types. Use the <em>Check Entries</em> buttons below to validate each section. Once all are validated, you can use that profile for template testing.</p>
                `
                    }
                },
                edit: {
                    normal: {
                        title: "Edit Documents",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-edit" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                    <h4>Edit your customized document</h4>
                    <p>Your document has been customized from your association's Profile but now must be further optimized for your association. Substitute your own photos for placeholder graphics and tweak other aspects to <em>fine-tune</em> them before your directors and attorney review and approve them for release.</p>
                `
                    },
                    author: {
                        title: "Create Templates",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-edit" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                    <h4>Create and Edit Document Templates</h4>
                    <p>This is where you'll create and modify your own document templates for sharing on this site with users via their <em>Create Documents</em> page. Your templates allow associations to generate documents customized from their specific profile information.</p>
                `
                    }
                },
                create: {
                    normal: {
                        title: "Create Documents",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-file-alt" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                    <h4>Generate customized documents from templates</h4>
                    <p>Select from our library of document templates. Each template will be customized with your association's profile information to create documents specific to your community.</p>
                `
                    },
                    author: { // Note: This content is now in the "publish" section since author mode doesn't have a separate create section
                        title: "Publish",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-print" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                    <h4>Test your templates with different profiles</h4>
                    <p>Use this section to test how your document templates render with different association profiles, essential to verify compatibility with different association types and data configurations. You can preview the results to ensure your templates work correctly across various HOA scenarios.</p>
                    <p>Once your templates have been tested and refined, you can proceed to package them for sharing with users via their <em>Create Documents</em> page.</p>
                `
                    }
                },
                publish: {
                    normal: {
                        title: "Publish Documents",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-print" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                    <h4>Convert your documents to final formats</h4>
                    <p>Once you've edited and finalized your documents, use this section to convert them to PDF, Word, or HTML formats for distribution to your board members, residents, or legal counsel.</p>
                    <p>Select your preferred format and any specific publishing options to generate professional-quality documents ready for use.</p>
                `
                    },
                    author: {
                        title: "Publish",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <i class="fas fa-print" style="font-size: 36px; color: var(--icon-color);"></i>
                    </div>
                   <p>Use this section to test how your document templates render with different association profiles, essential to verify compatibility with different association types and data configurations. You can preview the results to ensure your templates work correctly across various HOA scenarios.</p>
                    <p>Once your templates have been tested and refined, you can proceed to package them for sharing with users via their <em>Create Documents</em> page.</p>
                    <h4>Package your template and submit for publishing</h4>
                    <p><strong>Test Publish</strong> only renders test files; it does not add a template to the catalog. After validating HTML and PDF, use <strong>Publish…</strong> to package and submit. <strong>Unpublish…</strong> works independently of test validation: publish an update without withdrawing first, temporarily withdraw or restore the chosen entry, or remove the entire distributed package. Package removal preserves your originals, member documents, and publishing history.</p>
                    <p>Use <strong>← Return to Publish</strong> at the top of either destination to return to the same selection and page state.</p>
                    <p>Package your completed templates with publication metadata and make them available in the template library for other users. You can</p>
                    <ul>
                        <li>Add template descriptions publiication metadata</li>
                        <li>Specify whether you want a Table of Contents, cover page, author id, color accents, etc.</li>
                        <li>Set template categories and keywords</li>
                        <li>Submit templates for publication</li>
                    </ul>`
                    }
                },
                "package-publish": { // No longer used as packaging is now part of publish section.
                    author: {
                        title: "Package & Publish",
                        content: `
                    <div style="text-align: center; margin-bottom: 20px;">
                        <span class="material-symbols-outlined" style="font-size: 44px; color: var(--icon-color);">package_2</span>
                    </div>
                    <h4>Package your template and submit for publishing</h4>
                    <p>Package your completed templates with  metadata and make them available in the template library for other users. This section allows you to:</p>
                    <ul>
                        <li>Add template descriptions and usage instructions</li>
                        <li>Set template categories and keywords</li>
                        <li>Submit templates for publication</li>
                    </ul>
                `
                    }
                }
            };

            const modeKey = isAuthorMode ? 'author' : 'normal';
            const result = contentMap[activity]?.[modeKey];

            if (result) {
                return result;
            } else {
                console.warn(`No content found for activity: ${activity}, mode: ${modeKey}`);
                console.log('Available activities:', Object.keys(contentMap));
                return {
                    title: "Information",
                    content: "<p>No specific information available for this section.</p>"
                };
            }
        }
        // ==============================
        //   TEMPLATE VARIABLES PANEL
        // ==============================

        function toggleTemplateVariablesPanel(editor = null) {
            // Only allow in author mode
            if (!isAuthorMode()) {
                Logger.debug('Template variables panel only available in author mode');
                return;
            }

            const panel = document.getElementById('templatePanel');

            if (panel && panel.classList.contains('show')) {
                // Panel is open, close it
                closeTemplatePanel();
            } else {
                // Panel is closed, open it
                showTemplateVariablesPanel(editor);
            }
        }

        window.templatePanelEditorContext = null;

        async function showTemplateVariablesPanel(editor = null) {
            console.log('showTemplateVariablesPanel called');

            // Only show in author mode
            if (!isAuthorMode()) {
                console.log('Template variables panel only available in author mode');
                return;
            }

            const panel = document.getElementById('templatePanel');
            const title = document.getElementById('templatePanelTitle');
            const content = document.getElementById('templatePanelContent');
            const peekTab = document.getElementById('templateVarsPeekTab');
            const infoPeekTab = document.getElementById('infoPanelPeekTab');

            if (!panel || !title || !content) {
                console.error('Template panel elements not found');
                return;
            }

            if (editor) {
                window.templatePanelEditorContext = editor;
            }

            // 🔄 Load publication metadata if we have a template context
            // Check multiple sources for template/publication name
            let templateName = sessionStorage.getItem('sel_pub_name'); // From edit.php template selection

            // If not found, check currentPathFile (from Test & Debug workflow)
            if (!templateName || templateName.trim() === '') {
                const currentPathFile = localStorage.getItem('currentPathFile'); // edit.php stores in localStorage
                if (currentPathFile && currentPathFile.trim() !== '') {
                    const normalizedPath = String(currentPathFile).replace(/^\/+/, '').trim();
                    const pathParts = normalizedPath.split('/').filter(Boolean);
                    const startIndex = (pathParts[0] === 'templates' || pathParts[0] === 'documents') ? 1 : 0;
                    templateName = pathParts[startIndex] || '';
                    console.log('📄 Extracted publication name from currentPathFile:', templateName, 'source path:', currentPathFile);
                }
            }

            if (templateName && templateName.trim() !== '') {
                console.log('📄 Loading publication metadata before showing Template Helper:', templateName);
                try {
                    await loadPublicationMetadata(templateName);
                    console.log('✅ Publication metadata loaded for Template Helper');
                } catch (error) {
                    console.warn('⚠️ Failed to load publication metadata:', error);
                }
            } else {
                console.log('ℹ️ No template name found - publication metadata not loaded');
            }

            // Hide both peek tabs when showing panel
            if (peekTab) {
                peekTab.classList.remove('show');
            }
            if (infoPeekTab) {
                infoPeekTab.classList.remove('show');
            }

            // Close info panel if it's open
            const infoPanel = document.getElementById('infoPanel');
            if (infoPanel && infoPanel.classList.contains('show')) {
                infoPanel.classList.remove('show');
            }

            // Set panel content
            title.textContent = 'Variables / Functions';
            content.innerHTML = getTemplateVariablesContent();

            // Show the panel
            panel.classList.add('show');
            panel.setAttribute('aria-hidden', 'false');

            // Apply styling to make template-panel-content use flex layout for pinned tabs
            setTimeout(() => {
                const panelContent = document.getElementById('templatePanelContent');
                if (panelContent) {
                    panelContent.style.setProperty('padding', '0', 'important');
                    panelContent.style.setProperty('display', 'flex', 'important');
                    panelContent.style.setProperty('flex-direction', 'column', 'important');
                    panelContent.style.setProperty('height', '100%', 'important');
                    panelContent.style.setProperty('overflow', 'hidden', 'important');
                }

                // Also ensure the panel itself is set up correctly
                const templatePanel = document.getElementById('templatePanel');
                if (templatePanel) {
                    templatePanel.style.setProperty('display', 'flex', 'important');
                    templatePanel.style.setProperty('flex-direction', 'column', 'important');
                }
            }, 0);

            // Restore the last selected tab (default to 'variables' if none saved)
            const lastTab = localStorage.getItem('templateHelperLastTab') || 'variables';
            // Use setTimeout to ensure DOM elements are ready
            setTimeout(() => {
                showPanelTab(lastTab);
            }, 0);

            Logger.debug('Template variables panel opened');
        }

        function closeTemplatePanel() {
            console.log('closeTemplatePanel called');

            const panel = document.getElementById('templatePanel');
            const peekTab = document.getElementById('templateVarsPeekTab');
            const infoPeekTab = document.getElementById('infoPanelPeekTab');

            if (panel) {
                panel.classList.remove('show');
                panel.setAttribute('aria-hidden', 'true');
            }

            window.templatePanelEditorContext = null;

            // Show template peek tab if in author mode
            if (peekTab && isAuthorMode()) {
                setTimeout(() => {
                    peekTab.classList.add('show');
                }, 300); // Wait for panel close animation
            }

            // Also show info peek tab if appropriate
            if (infoPeekTab) {
                setTimeout(() => {
                    infoPeekTab.classList.add('show');
                }, 300);
            }
        }

        window.templateHandleHeaderClick = function(event) {
            if (event && event.target && event.target.closest('button')) return;
            closeTemplatePanel();
        };

        document.addEventListener('keydown', e => {
            const panel = document.getElementById('templatePanel');
            if (e.key === 'Escape' && panel && panel.classList.contains('show')) {
                closeTemplatePanel();
            }
        });

        function getTemplateVariablesContent() {
            // Create tabbed content with pinned tabs at top
            let content = '<div style="height: 100%; display: flex; flex-direction: column; overflow: hidden;">';

            // Tab buttons - pinned at top (flex: 0 0 auto means fixed size)
            content += '<div style="flex: 0 0 auto; display: flex; border-bottom: 2px solid <?php echo $color_dev; ?>; margin-bottom: 0; background: white; z-index: 10;">';
            content += '<button id="panelVariablesTab" style="flex: 1; padding: 10px 16px; border: none; background: <?php echo $color_dev; ?>; color: white; cursor: pointer; font-weight: bold;" onclick="showPanelTab(\'variables\')">Variables</button>';
            content += '<button id="panelFunctionsTab" style="flex: 1; padding: 10px 16px; border: none; background: #f0f0f0; color: #666; cursor: pointer;" onclick="showPanelTab(\'functions\')">Functions</button>';
            content += '</div>';

            // Tab content containers - this scrolls (flex: 1 1 auto means takes remaining space)
            content += '<div style="flex: 1 1 auto; overflow-y: auto; overflow-x: hidden; padding: 15px 5px 5px 5px; font-family: Arial, sans-serif;">';

            // Variables tab content
            content += '<div id="panelVariablesContent" style="display: block;">';
            content += getVariablesTabContent();
            content += '</div>'; // End variables content

            // Functions tab content  
            content += '<div id="panelFunctionsContent" style="display: none;">';
            content += getFunctionsTabContent();
            content += '</div>'; // End functions content

            content += '</div>'; // End scrollable content area
            content += '</div>'; // End main container

            // Add CSS styling
            content += `
                <style>
                .variable-list {
                    margin-bottom: 20px;
                }
                .variable-item {
                    padding: 12px;
                    margin: 8px 0;
                    border: 1px solid #e0e0e0;
                    border-radius: 6px;
                    cursor: pointer;
                    transition: all 0.2s ease;
                }
                .variable-item:hover {
                    background-color: #f8f9fa;
                    border-color: #007bff;
                    box-shadow: 0 2px 4px rgba(0,123,255,0.1);
                }
                .variable-name {
                    font-family: 'Courier New', monospace;
                    font-weight: bold;
                    color: #0066cc;
                    margin-bottom: 4px;
                }
                .variable-desc {
                    font-size: 14px;
                    color: #666;
                    margin-bottom: 4px;
                }
                .variable-value {
                    font-size: 14px;
                    color: #888;
                    font-style: italic;
                }
                </style>
            `;

            return content;
        }

        function getVariablesTabContent() {
            const variables = getProfileVariables();
            let content = '';

            if (!variables || variables.length === 0) {
                return '<p>No variables found. Make sure a profile is loaded for template testing.</p>';
            }

            // Process variables by sections with promoted headings (h5 → h4, etc.)
            for (let section of variables) {
                content += '<div style="margin-bottom: 15px;">';
                // Promote section heading by 2 levels (h5 → h3)
                content += '<h3 style="color: <?php echo $color_dev; ?>; margin: 0 0 8px 0; border-bottom: 1px solid <?php echo $color_dev; ?>; padding-bottom: 4px; font-size: 1.2em; font-weight: bold;">' + section.sectionTitle + '</h3>';

                content += '<div class="variable-list">';

                // Process variables in section
                for (let variable of section.variables) {
                    // Remove braces from variable name for display
                    let displayKey = variable.key.replace(/^\{/, '').replace(/\}$/, '');

                    // Safely handle values for preview
                    let previewValue = '';
                    if (variable.value) {
                        if (typeof variable.value === 'string') {
                            previewValue = variable.value.substring(0, 25) + (variable.value.length > 25 ? '...' : '');
                        } else {
                            previewValue = String(variable.value).substring(0, 25);
                        }
                    }

                    // Use help message as description
                    let description = variable.helpMsg && variable.helpMsg.trim() ? variable.helpMsg.trim() : 'Click to insert variable';

                    content += `
                        <div class="variable-item" onclick="insertTemplateVariable('{${variable.key.replace(/^\{/, '').replace(/\}$/, '')}}')">
                            <div class="variable-name">${displayKey}</div>
                            <div class="variable-desc">${description}</div>
                            <div class="variable-value">Current: ${previewValue || 'no value'}</div>
                        </div>
                    `;
                }

                content += '</div></div>';
            }

            return content;
        }

        function getFunctionsTabContent() {
            let content = '';

            // Template Functions section - using centralized _functions array
            content += '<h3 style="color: <?php echo $color_dev; ?>; margin: 0 0 8px 0; border-bottom: 1px solid <?php echo $color_dev; ?>; padding-bottom: 4px; font-size: 1.2em; font-weight: bold;">Template Functions</h3>';
            content += '<div class="variable-list">';

            // Add functions from the _functions array defined in this file
            _functions.forEach(func => {
                const functionSignature = func[0]; // e.g., "{yearsSince(year)}"
                const functionDescription = func[1]; // Description text

                // Extract just the function name for display (remove braces and parameters)
                const displayName = functionSignature.replace(/^\{/, '').replace(/\}$/, '');

                // Special handling for include() function - opens file picker
                const isIncludeFunction = functionSignature.includes('include(');

                // Escape quotes in function signature for safe onclick attribute
                const escapedSignature = functionSignature.replace(/'/g, "\\'").replace(/"/g, '&quot;');

                const clickHandler = isIncludeFunction ?
                    `insertIncludeWithFilePicker()` :
                    `insertTemplateVariable('${escapedSignature}')`;

                content += `
                    <div class="variable-item" onclick="${clickHandler}">
                        <div class="variable-name">${displayName}</div>
                        <div class="variable-desc">${functionDescription}</div>
                        <div class="variable-value">Click to insert: ${functionSignature}</div>
                    </div>
                `;
            });

            content += '</div>';

            return content;
        }

        // Create temporary function to handle panel tab switching
        window.showPanelTab = function(tabName) {
            const variablesTab = document.getElementById('panelVariablesTab');
            const functionsTab = document.getElementById('panelFunctionsTab');
            const variablesContent = document.getElementById('panelVariablesContent');
            const functionsContent = document.getElementById('panelFunctionsContent');

            if (tabName === 'variables') {
                variablesTab.style.background = '<?php echo $color_dev; ?>';
                variablesTab.style.color = 'white';
                variablesTab.style.fontWeight = 'bold';
                functionsTab.style.background = '#f0f0f0';
                functionsTab.style.color = '#666';
                functionsTab.style.fontWeight = 'normal';
                variablesContent.style.display = 'block';
                functionsContent.style.display = 'none';
            } else if (tabName === 'functions') {
                functionsTab.style.background = '<?php echo $color_dev; ?>';
                functionsTab.style.color = 'white';
                functionsTab.style.fontWeight = 'bold';
                variablesTab.style.background = '#f0f0f0';
                variablesTab.style.color = '#666';
                variablesTab.style.fontWeight = 'normal';
                variablesContent.style.display = 'none';
                functionsContent.style.display = 'block';
            }

            // Remember the selected tab in localStorage
            localStorage.setItem('templateHelperLastTab', tabName);
        };



        function insertTemplateVariable(variableText) {
            console.log('insertTemplateVariable called with:', variableText);

            // Try Test & Debug textarea first
            const fixTextarea = document.getElementById('fixTextarea');
            if (fixTextarea) {
                // Use saved cursor position or default to end of text
                let startPos, endPos;
                if (window.fixTextareaCursorPos) {
                    startPos = window.fixTextareaCursorPos.start;
                    endPos = window.fixTextareaCursorPos.end;
                } else {
                    startPos = endPos = fixTextarea.value.length;
                }

                const currentValue = fixTextarea.value;
                fixTextarea.value = currentValue.substring(0, startPos) + variableText + currentValue.substring(endPos);

                // Set cursor position after inserted text
                const newCursorPos = startPos + variableText.length;
                fixTextarea.selectionStart = fixTextarea.selectionEnd = newCursorPos;

                // Update saved position
                window.fixTextareaCursorPos = {
                    start: newCursorPos,
                    end: newCursorPos
                };

                fixTextarea.focus();
                console.log('Variable inserted into fixTextarea:', variableText);
                return; // Exit early after successful insertion
            }

            // Prefer the caller-provided editor context from the toolbar button.
            if (window.templatePanelEditorContext && typeof window.templatePanelEditorContext.insertValue === 'function') {
                window.templatePanelEditorContext.insertValue(variableText);
                console.log('Variable inserted via templatePanelEditorContext:', variableText);
            }
            // Check if we have a global editor instance
            else if (typeof theEditor !== 'undefined' && theEditor) {
                // EasyMDE compatibility: Use the insertValue method if available
                if (theEditor.insertValue && typeof theEditor.insertValue === 'function') {
                    theEditor.insertValue(variableText);
                    console.log('Variable inserted into EasyMDE editor:', variableText);
                }
                // Fallback to CodeMirror API for EasyMDE
                else if (theEditor.codemirror) {
                    const cm = theEditor.codemirror;
                    const cursor = cm.getCursor();
                    cm.replaceRange(variableText, cursor);
                    cm.focus();
                    console.log('Variable inserted via CodeMirror API:', variableText);
                }
                // Legacy Editor.md support (fallback)
                else if (theEditor.getDoc) {
                    const doc = theEditor.getDoc();
                    const cursor = doc.getCursor();
                    doc.replaceRange(variableText, cursor);
                    const newPos = {
                        line: cursor.line,
                        ch: cursor.ch + variableText.length
                    };
                    doc.setCursor(newPos);
                    theEditor.focus();
                    console.log('Variable inserted via legacy Editor.md API:', variableText);
                } else {
                    console.error('Editor API not recognized - cannot insert variable');
                    alert('Editor not compatible. Please refresh the page and try again.');
                }
            } else {
                console.error('Editor not found - cannot insert variable');
                alert('Editor not available. Please open a document in the editor first.');
            }

            // Close the panel after insertion
            closeTemplatePanel();
        }

        // Special function for include() that opens file picker
        function insertIncludeWithFilePicker() {
            console.log('Opening file picker for include() function');

            // Close the template panel first
            closeTemplatePanel();

            // Open file browser in include file selection mode
            if (typeof openFileBrowser === 'function') {
                const assn_ID = getAuthorID(); // Use author ID for template files
                const currentPath = getCurrentTemplateDirectory() || ''; // Start at current template directory

                // Use the standard file browser in 'include_file_selection' mode
                openFileBrowser(assn_ID, currentPath, null, 'include_file_selection');
            } else {
                console.warn('openFileBrowser not available - falling back to template insertion');
                // Fallback if file browser isn't available - just insert template
                insertTemplateVariable('{include("filename.md")}');
            }
        }

        // Helper function to get current template directory
        function getCurrentTemplateDirectory() {
            // Try to get from localStorage (set when file is opened in edit.php)
            const currentPathFile = localStorage.getItem('currentPathFile');
            console.log('getCurrentTemplateDirectory: currentPathFile =', currentPathFile);

            if (currentPathFile && currentPathFile.includes('/')) {
                // Extract directory path (everything before the last slash)
                const currentDir = currentPathFile.substring(0, currentPathFile.lastIndexOf('/'));
                console.log('getCurrentTemplateDirectory: returning directory =', currentDir);
                return currentDir;
            }
            // Default to empty string - file browser base path already includes authorfiles/[author_ID]/templates/
            console.log('getCurrentTemplateDirectory: no current file with path, returning empty string');
            return '';
        }

        // Callback function used by edit.php when a file is selected in 'include_file_selection' mode
        window.onIncludeFileSelected = function(selectedFilePath) {
            console.log('Include file selected:', selectedFilePath);

            // Calculate relative path from current file to selected file
            const currentFile = localStorage.getItem('currentPathFile') || ''; // Use localStorage, not sessionStorage
            let relativePath = selectedFilePath;

            console.log('Current file from localStorage:', currentFile);
            console.log('Selected file path:', selectedFilePath);

            if (currentFile) {
                // Get directory of current file
                const currentDir = currentFile.substring(0, currentFile.lastIndexOf('/'));
                console.log('Current file directory:', currentDir);

                // Calculate relative path
                relativePath = calculateRelativePath(currentDir, selectedFilePath);
                console.log('Calculated relative path:', relativePath);
            } else {
                console.warn('No current file in localStorage, using selected path as-is');
            }

            // Insert the include statement into the editor
            const includeStatement = `{include("${relativePath}")}`;
            insertTemplateVariable(includeStatement);

            console.log(`Inserted: ${includeStatement}`);
        };

        // Calculate relative path from one directory to a file path
        function calculateRelativePath(fromDir, toFilePath) {
            console.log('calculateRelativePath called:');
            console.log('  fromDir:', fromDir);
            console.log('  toFilePath:', toFilePath);

            // Normalize paths - remove leading/trailing slashes
            fromDir = fromDir.replace(/^\/+|\/+$/g, '');
            toFilePath = toFilePath.replace(/^\/+|\/+$/g, '');

            console.log('  After normalization:');
            console.log('    fromDir:', fromDir);
            console.log('    toFilePath:', toFilePath);

            // Split paths into segments
            const fromSegments = fromDir.split('/').filter(s => s.length > 0);
            const toSegments = toFilePath.split('/').filter(s => s.length > 0);

            console.log('  fromSegments:', fromSegments);
            console.log('  toSegments:', toSegments);

            // Find common base path
            let commonLength = 0;
            const minLength = Math.min(fromSegments.length, toSegments.length);
            for (let i = 0; i < minLength; i++) {
                if (fromSegments[i] === toSegments[i]) {
                    commonLength++;
                } else {
                    break;
                }
            }

            console.log('  Common segments:', commonLength);

            // Calculate how many levels up we need to go
            const levelsUp = fromSegments.length - commonLength;

            console.log('  Levels up:', levelsUp);

            // Build relative path
            const upPath = Array(levelsUp).fill('..').join('/');
            const downPath = toSegments.slice(commonLength).join('/');

            console.log('  upPath:', upPath);
            console.log('  downPath:', downPath);

            let result;
            if (levelsUp === 0) {
                // Same directory or subdirectory
                result = downPath;
            } else if (downPath.length === 0) {
                // Going up only
                result = upPath;
            } else {
                // Going up then down
                result = upPath + '/' + downPath;
            }

            console.log('  Final relative path:', result);
            return result;
        }

        // Update peek tab positions based on info tab's actual position
        function updatePeekTabPositions() {
            const templateTab = document.getElementById('templateVarsPeekTab');
            const infoTab = document.getElementById('infoPanelPeekTab');

            if (templateTab && infoTab) {
                // First try to get the info tab's inline style top value
                let infoTabTop = parseInt(infoTab.style.top);

                // If no inline style, use computed style
                if (isNaN(infoTabTop)) {
                    const infoTabComputedStyle = window.getComputedStyle(infoTab);
                    infoTabTop = parseInt(infoTabComputedStyle.top) || 200;
                }

                // Position template tab exactly 85px BELOW info tab 
                const templateTabTop = infoTabTop + 85;

                // Set template tab position directly below info tab
                templateTab.style.top = templateTabTop + 'px';
            }
        }

        // Show template peek tab when in author mode and editor is active
        function updateTemplatePeekTabVisibility() {
            const peekTab = document.getElementById('templateVarsPeekTab');
            if (peekTab && isAuthorMode()) {
                // Use the reliable activity tracker 
                const currentActivity = currentInfoPanelActivity || getCurrentActivity() || currentActiveActivity;

                if (currentActivity === 'edit') {
                    peekTab.classList.add('show');
                } else {
                    peekTab.classList.remove('show');
                }
            } else if (peekTab) {
                peekTab.classList.remove('show');
            }

            // Update positions whenever visibility changes
            updatePeekTabPositions();
        }

        // Show info peek tab based on activity - ensure consistent positioning
        function updateInfoPeekTabVisibility() {
            const peekTab = document.getElementById('infoPanelPeekTab');
            if (peekTab) {
                // Info tab should show for all activities
                const currentActivity = getCurrentActivity();
                if (currentActivity && currentActivity !== 'undefined') {
                    peekTab.classList.add('show');
                } else {
                    peekTab.classList.remove('show');
                }
            }

            // Update positions whenever visibility changes
            updatePeekTabPositions();
        }

        // Cookie management functions
        function setCookie(name, value, days) {
            let expires = "";
            if (days) {
                const date = new Date();
                date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
                expires = "; expires=" + date.toUTCString();
            }
            document.cookie = name + "=" + (value || "") + expires + "; path=/";
        }

        function getCookie(name) {
            const nameEQ = name + "=";
            const ca = document.cookie.split(';');
            for (let i = 0; i < ca.length; i++) {
                let c = ca[i];
                while (c.charAt(0) === ' ') c = c.substring(1, c.length);
                if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
            }
            return null;
        }

        function getModeAwareActivity(buttonPosition, isAuthorMode) {
            // Map button positions to activities based on current mode
            // buttonPosition: "profile", "create", "edit", "publish" (the button IDs)
            // Returns the actual activity/page to show

            if (!isAuthorMode) {
                // Normal Mode: Direct mapping (no changes)
                return buttonPosition;
            } else {
                // Author Mode: Custom workflow mapping
                switch (buttonPosition) {
                    case "profile":
                        return "profile"; // 1st: Template Profiles (still use profile page)
                    case "create":
                        return "edit"; // 2nd: Create Templates (use editor page)
                    case "edit":
                        return "publish"; // 3rd: Publish (use publish page)
                    case "publish":
                        return "publish"; // Hidden in Author mode; keep safe fallback
                    default:
                        return buttonPosition;
                }
            }
        }

        function updateProgressButtonSvgs(isAuthorMode) {
            // Update all progress button SVGs based on current mode
            const progressButtons = document.querySelectorAll('.progress-img');

            progressButtons.forEach(img => {
                if (isAuthorMode) {
                    // Switch to author mode SVG and alt text
                    if (img.dataset.authorSrc) {
                        img.src = img.dataset.authorSrc;
                    }
                    if (img.dataset.authorAlt) {
                        img.alt = img.dataset.authorAlt;
                    }
                } else {
                    // Switch to normal mode SVG and alt text
                    if (img.dataset.normalSrc) {
                        img.src = img.dataset.normalSrc;
                    }
                    if (img.dataset.normalAlt) {
                        img.alt = img.dataset.normalAlt;
                    }
                }
            });

            console.log('Progress button SVGs updated for', isAuthorMode ? 'author' : 'normal', 'mode');
        }

        function updateButtonClickHandlers() {
            // Re-enable all buttons with updated mode-aware routing
            // This ensures button clicks route to the correct pages based on current mode
            activateActivityLink("profile", true);
            activateActivityLink("create", true);
            activateActivityLink("edit", true);
            activateActivityLink("publish", true);
        }

        function updateButtonStates(newlyActiveActivity) {
            currentActiveActivity = newlyActiveActivity; // Update the global active activity

            // Update template tab visibility and positioning when activity changes
            updateTemplatePeekTabVisibility();
            // Small delay to ensure positioning happens after layout updates
            setTimeout(() => {
                updatePeekTabPositions();
            }, 100);

            // In Author mode, we need to reverse-map the activity back to the button that should be highlighted
            const isAuthor = isAuthorMode();
            let activeButtonPosition = newlyActiveActivity;

            if (isAuthor) {
                // Reverse mapping for Author mode: activity -> button position
                switch (newlyActiveActivity) {
                    case "profile":
                        activeButtonPosition = "profile"; // Test Profiles -> profile button
                        break;
                    case "edit":
                        activeButtonPosition = "create"; // Create Templates -> create button
                        break;
                    case "publish":
                        activeButtonPosition = "edit"; // Publish -> edit button
                        break;
                    case "package-publish":
                        activeButtonPosition = "edit"; // Keep publish workflow highlighted on edit button
                        break;
                    default:
                        activeButtonPosition = newlyActiveActivity;
                }
                Logger.debug(`Author mode: activity "${newlyActiveActivity}" -> highlight button "${activeButtonPosition}"`);
            }

            const profileImgEl = document.getElementById('progress_profile_img');
            const createImgEl = document.getElementById('progress_create_img');
            const editImgEl = document.getElementById('progress_edit_img');
            const publishImgEl = document.getElementById('progress_publish_img');

            // Dispose of all existing tooltips first
            $('.progress-img').tooltip('dispose');

            // Profile Button State: Always enabled. Solid if active, outline otherwise.
            if (profileImgEl) {
                let profileTooltip;

                if (isAuthor) {
                    profileTooltip = activeButtonPosition === 'profile' ?
                        'Currently viewing: Create and manage test association profiles for template development' :
                        'Click to create and manage test association profiles for template development';
                } else {
                    profileTooltip = activeButtonPosition === 'profile' ?
                        'Currently viewing: Create your association\'s profile' :
                        'Click to return to profile creating/editing';
                }

                const profileSvg = profileImgEl.querySelector('.progress-img');
                if (profileSvg) {
                    const state = activeButtonPosition === 'profile' ? 'active' : 'outline';

                    // Remove all state classes
                    profileSvg.classList.remove('active', 'outline', 'disabled');
                    // Add appropriate state class
                    profileSvg.classList.add(state);

                    // Update tooltip attributes
                    profileSvg.setAttribute('title', profileTooltip);
                    profileSvg.setAttribute('alt', `Profile progress: ${activeButtonPosition === 'profile' ? 'Active' : 'Enabled'}`);
                    profileSvg.setAttribute('data-toggle', 'tooltip');
                    profileSvg.setAttribute('data-placement', 'bottom');
                }
                activateActivityLink("profile", true);
            }

            // Create Button State: Always enabled. Show appropriate feedback.
            if (createImgEl) {
                const isAuthor = isAuthorMode();
                let createTooltip;

                if (isAuthor) {
                    // In Author Mode, this button routes to the editor for template creation
                    createTooltip = activeButtonPosition === 'create' ?
                        'Currently viewing: Create and edit document templates' :
                        'Click to create and edit document templates';
                } else {
                    // Normal Mode behavior
                    if (isProfileComplete) {
                        createTooltip = activeButtonPosition === 'create' ?
                            'Currently viewing: Generate documents customized from your association\'s profile' :
                            'Click to generate customized documents';
                    } else {
                        createTooltip = 'Profile incomplete - templates will be limited until profile is verified';
                    }
                }

                const createSvg = createImgEl.querySelector('.progress-img');
                if (createSvg) {
                    const state = activeButtonPosition === 'create' ? 'active' : 'outline';

                    // Remove all state classes
                    createSvg.classList.remove('active', 'outline', 'disabled');
                    // Add appropriate state class
                    createSvg.classList.add(state);

                    // Update tooltip attributes
                    createSvg.setAttribute('title', createTooltip);
                    createSvg.setAttribute('alt', `Create progress: ${activeButtonPosition === 'create' ? 'Active' : 'Enabled'}`);
                    createSvg.setAttribute('data-toggle', 'tooltip');
                    createSvg.setAttribute('data-placement', 'bottom');
                }
                activateActivityLink("create", true);
            }

            // Edit Button State: Always enabled. Show appropriate feedback.
            if (editImgEl) {
                let editTooltip;

                if (isAuthor) {
                    // In Author Mode, this button routes to publish for template testing
                    editTooltip = activeButtonPosition === 'edit' ?
                        'Currently viewing: Publish templates for testing and validation' :
                        'Click to publish templates for testing and validation.';
                } else {
                    // Normal Mode behavior
                    if (isDocGenerated) {
                        editTooltip = activeButtonPosition === 'edit' ?
                            'Currently viewing: Edit your generated documents' :
                            'Click to edit your generated documents';
                    } else {
                        editTooltip = 'No documents generated yet - generate a document first to have content to edit';
                    }
                }

                const editSvg = editImgEl.querySelector('.progress-img');
                if (editSvg) {
                    const state = activeButtonPosition === 'edit' ? 'active' : 'outline';

                    // Remove all state classes
                    editSvg.classList.remove('active', 'outline', 'disabled');
                    // Add appropriate state class
                    editSvg.classList.add(state);

                    // Update tooltip attributes
                    editSvg.setAttribute('title', editTooltip);
                    editSvg.setAttribute('alt', `Edit progress: ${activeButtonPosition === 'edit' ? 'Active' : 'Enabled'}`);
                    editSvg.setAttribute('data-toggle', 'tooltip');
                    editSvg.setAttribute('data-placement', 'bottom');
                }
                activateActivityLink("edit", true);
            }

            // Publish Button State: Always enabled. Show appropriate feedback.
            if (publishImgEl) {
                let publishTooltip;

                if (isAuthor) {
                    // In Author Mode, this button is hidden; keep tooltip harmless as fallback
                    publishTooltip = activeButtonPosition === 'publish' ?
                        'Currently viewing: Publish' :
                        'Publish';
                } else {
                    // Normal Mode behavior
                    if (isDocGenerated) {
                        publishTooltip = activeButtonPosition === 'publish' ?
                            'Currently viewing: Publish your documents to PDF, Word and HTML.' :
                            'Click to publish your documents to PDF, Word and HTML.';
                    } else {
                        publishTooltip = 'No documents generated yet - generate a document first to have content to publish';
                    }
                }

                const publishSvg = publishImgEl.querySelector('.progress-img');
                if (publishSvg) {
                    // In normal mode, dim only when no doc is generated; otherwise use outline/active
                    let state = 'outline';
                    if (activeButtonPosition === 'publish') {
                        state = 'active';
                    } else if (!isAuthor && !isDocGenerated) {
                        state = 'disabled';
                    }

                    // Remove all state classes
                    publishSvg.classList.remove('active', 'outline', 'disabled');
                    // Add appropriate state class
                    publishSvg.classList.add(state);

                    // Update tooltip attributes
                    publishSvg.setAttribute('title', publishTooltip);
                    publishSvg.setAttribute('alt', `Publish progress: ${activeButtonPosition === 'publish' ? 'Active' : 'Enabled'}`);
                    publishSvg.setAttribute('data-toggle', 'tooltip');
                    publishSvg.setAttribute('data-placement', 'bottom');
                }
                activateActivityLink("publish", true);
            }

            // Initialize Bootstrap tooltips with proper configuration
            $('.progress-img').tooltip({
                delay: {
                    show: 500,
                    hide: 100
                },
                trigger: 'hover',
                container: 'body', // Helps with positioning
                boundary: 'window'
            });

            // Add event handlers to manually hide tooltips on click
            $('.progress-img').on('click', function() {
                $(this).tooltip('hide');
                // Hide all other tooltips
                $('.progress-img').not(this).tooltip('hide');
            });

            // Update peek tab visibility based on current activity
            updateTemplatePeekTabVisibility();
            updateInfoPeekTabVisibility();
        }

        // Add window resize listener to maintain proper positioning
        window.addEventListener('resize', function() {
            updatePeekTabPositions();
        });

        // Helper function to determine current activity from DOM state
        function getCurrentActivity() {
            // Check which accordion tab is currently active
            const activities = ['profile', 'edit', 'publish', 'package-publish'];

            for (const activity of activities) {
                const pageElement = document.getElementById(`page_${activity}`);
                if (pageElement && pageElement.classList.contains('show')) {
                    console.log(`getCurrentActivity determined: ${activity}`);
                    return activity;
                }
            }

            // Fallback: check if we can determine from button states or other indicators
            if (typeof currentActiveActivity !== 'undefined' && currentActiveActivity) {
                Logger.debug(`getCurrentActivity using currentActiveActivity: ${currentActiveActivity}`);
                return currentActiveActivity;
            }

            console.log('getCurrentActivity defaulting to: profile');
            return 'profile'; // Safe default
        }

        async function activateCollapsible(activity) { // Activate collapsible activity section
            $('.yaml-input, .yaml-label, .progress-img').tooltip('hide');

            console.log(`activateCollapsible called with: "${activity}" (type: ${typeof activity})`);

            // 🔒 SECURITY: Check session validity before allowing tab switch
            // This prevents users from continuing after long inactivity periods
            if (typeof window.sessionMonitor !== 'undefined' && window.sessionMonitor) {
                const sessionValid = await window.sessionMonitor.checkServerSession();
                if (!sessionValid) {
                    // Session expired, checkServerSession already redirected to logout
                    console.log('Session expired, aborting tab switch');
                    return;
                }
            }

            // Persist editor position before leaving the Edit tab
            if (currentActiveActivity === 'edit' && activity !== 'edit' && typeof rememberEditorViewState === 'function') {
                rememberEditorViewState();
            }

            // Close info panel when switching tabs
            const infoPanel = document.getElementById('infoPanel');
            if (infoPanel && infoPanel.classList.contains('show')) {
                closeInfoPanel();
            }

            // Ensure body scrolling is restored when switching tabs
            // This prevents the scroll-lock bug that can occur when modals don't clean up properly
            ensureBodyScrollEnabled();

            // Validate activity parameter
            if (!activity || activity === 'undefined' || activity === 'null') {
                console.error(`Invalid activity parameter in activateCollapsible: "${activity}". Using 'profile' as fallback.`);
                activity = 'profile'; // Default fallback
            }

            // No special routing needed - handle all activities normally
            let actualActivity = activity;

            console.log(`actualActivity resolved to: "${actualActivity}"`);

            // Check if we're coming from edit tab and have unsaved changes
            if (actualActivity === 'publish' && currentActiveActivity === 'edit') {
                // Check if we have a global editor instance with unsaved changes
                if (typeof theEditor !== 'undefined' && theEditor && typeof isDocumentChanged !== 'undefined' && isDocumentChanged) {
                    console.log("Auto-saving document before switching to Publish tab");
                    // Save the document without dialog (using the existing saveFile function)
                    if (typeof saveFile === 'function' && typeof fields !== 'undefined' && fields.assn_ID) {
                        saveFile(fields.assn_ID.value).then(() => {
                            console.log("Document auto-saved successfully before switching to Publish tab");
                        }).catch(error => {
                            console.error("Error auto-saving document:", error);
                        });
                    }
                }
            }

            for (let i = 0; i < activities.length; i++) {
                if (activities[i] !== actualActivity) {
                    showAccordionTab("page_" + activities[i], false);
                } else {
                    showAccordionTab("page_" + activities[i], true);
                }
            }
            updateButtonStates(activity); // Use original activity for button state tracking

            // Show info panel for the activated page (with delay to ensure page is visible)
            setTimeout(() => {
                console.log(`About to call showInfoPanel with: "${actualActivity}"`);
                showInfoPanel(actualActivity);
            }, 700); // 700ms delay for smoother panel deployment

            // Initialize editor when edit tab is activated for the first time
            if (activity === 'edit' && typeof initializeEditor === 'function') {
                setTimeout(() => {
                    initializeEditor();
                }, 100); // Small delay to ensure DOM is ready and visible
            }

            // Restore editor scroll/cursor when returning to Edit tab
            if (activity === 'edit' && typeof restoreEditorViewState === 'function') {
                setTimeout(() => {
                    restoreEditorViewState();
                }, 250);
            }

            if (activity === 'publish' && typeof onPublishTabActivated === 'function') {
                await onPublishTabActivated();
            }
            if (activity === 'create' && typeof loadPublications === 'function') {
                await loadPublications();
            }

            // Initialize Package & Publish tab when activated
            if (activity === 'package-publish' && !window.HOAAuthorPublication?.withdrawing && typeof onPackagePublishTabActivated === 'function') {
                onPackagePublishTabActivated();
            }
        }

        function activateActivityLink(activityBtn, act) { // Activate/Deactivate click activity with true/false
            const btnId = "progress_" + activityBtn + "_img"; // Get button ID
            const element = document.getElementById(btnId);
            if (element) { // Check if element exists
                if (act) { // If link should be active
                    element.onclick = async function() {
                        // Get the mode-aware activity for this button
                        const targetActivity = getModeAwareActivity(activityBtn, isAuthorMode());
                        console.log(`Button ${activityBtn} clicked in ${isAuthorMode() ? 'author' : 'normal'} mode, routing to: ${targetActivity}`);

                        await activateCollapsible(targetActivity); // Route to the appropriate activity based on mode
                    };
                    element.style.cursor = "pointer";
                } else {
                    element.onclick = null; // No action
                    element.style.cursor = "default";
                }
            }
        }

        // ================ Determine status of Profile, Document Generation, Document Editing and Document Publishing/Download

        function checkSectionsVerified(celebrate) { // Check if all sections have been verified
            if (sectionsVerify(true)) { // Check silently to see if all sections have been verified
                enableGenDocsButton(); // Enable button to generate documents
                if (!!celebrate) {
                    confetti({ // All verified. Celebrate!
                        particleCount: 100,
                        spread: 70,
                        origin: {
                            y: 0.6
                        },
                        zIndex: 1060 // Display above Bootstrap modals (z-index: 1050)
                    });
                }
            } else {
                disableGenDocsButton(); // Disable button to generate documents
            }
        }

        function sectionsVerify(silent) { // Check if all sections are verified
            let allVerified = true; // Assume all sections have been verified
            for (let i = 1; i < window.app.$refs["theSection"].length; i++) { // For each section (except setup)
                sec = window.app.$refs["theSection"][i]; // Get section
                if (sec.validateSec(silent)) { // If section has errors
                    allVerified = false; // Set flag
                    break; // Exit loop
                }
            }
            return allVerified;
        }

        async function genVerify(assn_ID) { // Check if document has been generated
            // Use the passed assn_ID parameter instead of accessing fields directly during initialization
            const safeAssnId = assn_ID || (fields && fields.assn_ID && fields.assn_ID.value) || '';
            const fileListResult = await getFileList(safeAssnId, ""); // Get list of files generated (or uploaded)
            if (fileListResult && Array.isArray(fileListResult) && fileListResult.length > 0) {
                //if (!!fileListResult) {
                filesExist = true;
            } else if (fileListResult && fileListResult.files && Array.isArray(fileListResult.files) && fileListResult.files.length > 0) {
                filesExist = true; // Handles { files: [...] } structure
            }

            if (filesExist) {
                isDocGenerated = true;
            } else {
                isDocGenerated = false;
                if (fields && fields.assn_ID && fields.assn_ID.value) {
                    console.warn("genVerify: No file list found for ID: " + fields.assn_ID.value);
                } else {
                    console.warn("genVerify: No file list found, and assn_ID not available.");
                }
            }
            updateButtonStates(currentActiveActivity);
        }

        function enableGenDocsButton() {
            isProfileComplete = true;
            formVerifiedAtLeastOnce = true; // Indicates form has been verified at least once

            // This part relates to the actual button in the "Create" tab, not the top progress images
            const createDocsBtn = document.getElementById('genDocsButton'); // This ID is in generate.php
            if (createDocsBtn) {
                createDocsBtn.removeAttribute("disabled");
                createDocsBtn.classList.add("pulse-button");
            }
            updateButtonStates(currentActiveActivity);

            // Update template availability in generate.php
            if (typeof updateTemplateAvailability === 'function') {
                updateTemplateAvailability();
            }
        }

        function disableGenDocsButton() {
            isProfileComplete = false;
            // This part relates to the actual button in the "Create" tab
            const createDocsBtn = document.getElementById('genDocsButton'); // This ID is in generate.php
            if (createDocsBtn) {
                createDocsBtn.setAttribute("disabled", "true");
                createDocsBtn.classList.remove("pulse-button");
            }
            updateButtonStates(currentActiveActivity);

            // Update template availability in generate.php
            if (typeof updateTemplateAvailability === 'function') {
                updateTemplateAvailability();
            }
        }

        /*         function goBack() { // Return to previous page
                    console.log("Going back: ");
                    window.history.back();
                }
         */
        function getObjName(obj) { // Get object name from object
            return Object.values(obj).join("");
        }

        //=============== Code to evaluate and resolve expressions in provided text ======================
        //================================================================================================

        // ==================================================================================
        // 🏗️ UNIFIED ERROR ANALYSIS SYSTEM - SINGLE SOURCE OF TRUTH
        // ==================================================================================
        // This function is the ONLY place for template expression error analysis.
        // Author-friendly messages come from: src/template-error-messages.json
        // HTML formatting happens in: pages/edit.php formatErrorMessage (NO analysis there!)
        // 
        // ⚠️ DO NOT duplicate error analysis logic elsewhere - it creates conflicts!
        // ==================================================================================
        // ✨ UNIFIED ERROR ANALYSIS SYSTEM ✨
        // Simplified error analysis that only detects error types
        // All messages and suggestions come from template-error-messages.json
        // ==================================================================================

        function analyzeExpressionSyntax(expression, errorMessage) {
            // 🚫 DISABLE VERBOSE LOGGING TO PREVENT CONSOLE SPAM
            // Logger.debug(`🔬 PATTERN ANALYZER: Starting analysis for expression: "${expression}"`);
            // Logger.debug(`🔬 PATTERN ANALYZER: Error message: "${errorMessage}"`);

            // 🔧 EXTRACT CORE ERROR MESSAGE from "Expression evaluation failed: ..." wrapper
            let coreErrorMessage = errorMessage;
            if (errorMessage.startsWith('Expression evaluation failed: ')) {
                coreErrorMessage = errorMessage.substring('Expression evaluation failed: '.length);
                // console.log(`🔧 PATTERN ANALYZER: Extracted core error: "${coreErrorMessage}"`);
            }

            const analysis = {
                errorType: 'unknown',
                suggestion: null,
                enhancedMessage: errorMessage,
                userFriendlyDescription: null, // Override for main error description
                canAutoFix: false,
                suggestedFix: null
            };

            // Pattern 0: Skip analysis for valid complex expressions that might fail due to missing context
            // These are syntactically correct but may fail evaluation due to undefined variables/functions
            const validPatterns = [
                /\w+\s*\([^)]*\)\s*[<>=!]+\s*\d+\s*\?\s*"[^"]*"\s*:\s*"[^"]*"/, // ternary with function call and comparison
                /\w+\s*[<>=!]+\s*\d+\s*\?\s*"[^"]*"\s*:\s*"[^"]*"/, // ternary with variable and comparison
                /\w+\s*\([^)]*\)\s*[<>=!]+\s*\w+/, // function call with comparison
                /"[^"]*"\s*[+]\s*\w+\s*\([^)]*\)/, // string concatenation with function
                /\w+\s*\([^)]*\)\s*[+]\s*"[^"]*"/ // function concatenation with string
            ];

            const isValidExpression = validPatterns.some(pattern => pattern.test(expression));
            // Disabled verbose logging
            // Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0 - isValidExpression: ${isValidExpression}`);

            // 🔧 REFINED PATTERN 0: Only apply to complex expressions, not simple function calls
            // Allow specific patterns (5, 5.5, 8) to handle simple function/variable errors first
            const isSimpleFunctionCall = /^\w+\([^)]*\)$/.test(expression.trim());
            const isSimpleVariable = /^\w+$/.test(expression.trim());
            // Disabled verbose logging
            // Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0 - isSimpleFunctionCall: ${isSimpleFunctionCall}`);
            // Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0 - isSimpleVariable: ${isSimpleVariable}`);

            if (isValidExpression && !isSimpleFunctionCall && !isSimpleVariable &&
                (coreErrorMessage.includes('ReferenceError') || coreErrorMessage.includes('is not defined') || coreErrorMessage.includes('not a function'))) {
                // Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0 TRIGGERED - Valid complex expression with context error`);
                analysis.errorType = 'context_error';
                analysis.suggestion = 'Expression syntax is valid - check that all functions and variables are defined';
                analysis.enhancedMessage = 'Valid expression syntax detected - error may be due to missing context (undefined variables or functions)';

                // 🎭 FIX: Set user-friendly description before early return
                analysis.userFriendlyDescription = getUserFriendlyDescription(analysis.errorType);
                // console.log("🎭 DIAGNOSTIC: Set userFriendlyDescription =", analysis.userFriendlyDescription, "for errorType =", analysis.errorType);

                // Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0 returning early with context_error`);
                return analysis; // Skip further pattern analysis
            }

            // Pattern 0.5: Spurious dollar sign before braces - prioritize over other patterns
            if (expression.includes('${') || (expression.includes('$') && expression.includes('{'))) {
                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0.5 TRIGGERED - Spurious dollar sign detected`);
                analysis.errorType = 'spurious_dollar';

                // Attempt to suggest a fix by removing $ before {
                const fixAttempt = expression.replace(/\$\{/g, '{');
                if (fixAttempt !== expression) {
                    analysis.canAutoFix = true;
                    // ✅ FIX: Set suggestedFix as object with type and fixed expression
                    analysis.suggestedFix = {
                        type: 'remove_spurious_dollar',
                        fixedExpression: fixAttempt
                    };
                    Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0.5 - Auto-fix suggested: "${expression}" → "${fixAttempt}"`);
                }

                // 🎭 FIX: Set user-friendly description before early return
                analysis.userFriendlyDescription = getUserFriendlyDescription(analysis.errorType);

                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 0.5 returning early with spurious_dollar`);
                return analysis; // Skip further pattern analysis
            }

            // Pattern 1: Double {} wrapper detection (including function arguments)
            const doubleWrapperPattern = /\{[^}]*\{[^}]*\}[^}]*\}/g;
            const functionWrapperPattern = /\w+\(\{(.+)\}\)/g; // matches functionName({any_content})

            if (doubleWrapperPattern.test(expression)) {
                analysis.errorType = 'double_wrapper';

                // Attempt to suggest a fix
                const fixAttempt = expression.replace(/\{([^{}]+)\}/g, '$1');
                if (fixAttempt !== expression) {
                    analysis.canAutoFix = true;
                    analysis.suggestedFix = {
                        type: 'remove_double_wrapper',
                        fixedExpression: fixAttempt
                    };
                }
                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 1 triggered - Double wrapper detected`);
            }
            // Pattern 1.5: Function argument wrapper detection (functionName({any_content}))
            else if (functionWrapperPattern.test(expression)) {
                analysis.errorType = 'double_wrapper';

                // Remove unnecessary {} wrapper from function arguments
                const fixAttempt = expression.replace(/(\w+)\(\{(.+)\}\)/g, '$1($2)');
                if (fixAttempt !== expression) {
                    analysis.canAutoFix = true;
                    analysis.suggestedFix = {
                        type: 'remove_function_argument_wrapper',
                        fixedExpression: fixAttempt
                    };
                }
                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 1.5 triggered - Function argument wrapper detected`);
            }

            // Pattern 2: Enhanced syntax error detection for quote/character issues (CHECK BEFORE bracket patterns)
            else if (coreErrorMessage.includes('SyntaxError') || coreErrorMessage.includes('Unexpected identifier') ||
                coreErrorMessage.includes('Unexpected string') || coreErrorMessage.includes('Invalid left-hand side') ||
                coreErrorMessage.includes('Unexpected number') || coreErrorMessage.includes('Unexpected character')) {

                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 2 (Quote/Character) triggered - Syntax/Character error`);

                // Check for common ternary operator issues
                const ternaryPattern = /\?\s*"[^"]*"\s*:\s*"[^"]*"/;
                const hasIncompleteTernary = expression.includes('?') && !expression.includes(':');
                const hasMismatchedQuotes = (expression.match(/"/g) || []).length % 2 !== 0;

                if (hasIncompleteTernary) {
                    analysis.errorType = 'incomplete_ternary';
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "incomplete_ternary"`);
                } else if (hasMismatchedQuotes) {
                    analysis.errorType = 'unmatched_quotes';
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unmatched_quotes"`);
                } else if (expression.includes('""') || expression.includes("''")) {
                    analysis.errorType = 'empty_string_literal';
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "empty_string_literal"`);
                } else if (coreErrorMessage.includes('Unexpected character')) {
                    // Enhanced character detection for various syntax issues
                    analysis.errorType = 'unmatched_quotes';
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unmatched_quotes" for unexpected character`);
                } else {
                    analysis.errorType = 'syntax_error';
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "syntax_error"`);
                }
            }

            // Pattern 3: EOF and unmatched brackets/parentheses - User-friendly messaging (moved after quote checks)
            else if (coreErrorMessage.includes('Unexpected EOF') || coreErrorMessage.includes('end of script') || coreErrorMessage.includes('missing') || coreErrorMessage.includes('Unclosed')) {

                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 3 (Brackets/EOF) triggered - Bracket/EOF error`);

                // Generic bracket counting for actual missing brackets
                let parenCount = 0;
                let braceCount = 0;
                let inString = false;
                let stringChar = null;
                let hasQuotes = false;

                for (let i = 0; i < expression.length; i++) {
                    const char = expression[i];
                    const prevChar = i > 0 ? expression[i - 1] : '';

                    if ((char === '"' || char === "'") && prevChar !== '\\') {
                        hasQuotes = true;
                        if (!inString) {
                            inString = true;
                            stringChar = char;
                        } else if (char === stringChar) {
                            inString = false;
                            stringChar = null;
                        }
                    }

                    if (!inString) {
                        if (char === '(') parenCount++;
                        else if (char === ')') parenCount--;
                        else if (char === '{') braceCount++;
                        else if (char === '}') braceCount--;
                    }
                }

                // Get theme-appropriate medium color with fallback detection
                const isAuthorMode = document.body.classList.contains('author-mode');
                const mediumColor = window.HOA_THEME_COLORS ?
                    window.HOA_THEME_COLORS.medium :
                    (isAuthorMode ? '#b66417ff' : '#3a7adbff');

                // USER-FRIENDLY EOF ERROR MESSAGES
                // Now that we support nested expressions, check for actual missing brackets
                if (errorMessage.includes('Unexpected EOF') || errorMessage.includes('end of script')) {
                    if (parenCount > 0) {
                        analysis.errorType = 'missing_closing_paren';
                        analysis.suggestion = `Add ${parenCount} missing closing <span style="color: ${mediumColor};">)</span>`;
                        analysis.enhancedMessage = `Missing ${parenCount} closing parenthes${parenCount === 1 ? 'is' : 'es'} <span style="color: ${mediumColor};">)</span>`;

                        // Generate auto-fix suggestion for missing closing parentheses in EOF errors
                        const fixAttempt = expression + ')'.repeat(parenCount);
                        analysis.canAutoFix = true;
                        analysis.suggestedFix = {
                            type: 'add_missing_paren',
                            fixedExpression: fixAttempt
                        };
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "missing_closing_paren"`);
                    } else if (braceCount > 0) {
                        analysis.errorType = 'missing_closing_brace';
                        analysis.suggestion = `Add ${braceCount} missing closing <span style="color: ${mediumColor};">}</span>`;
                        analysis.enhancedMessage = `Missing ${braceCount} closing brace${braceCount === 1 ? '' : 's'} <span style="color: ${mediumColor};">}</span>`;

                        // Generate auto-fix suggestion for missing closing braces in EOF errors
                        const fixAttempt = expression + '}'.repeat(braceCount);
                        analysis.canAutoFix = true;
                        analysis.suggestedFix = {
                            type: 'add_missing_brace',
                            fixedExpression: fixAttempt
                        };
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "missing_closing_brace"`);
                    } else if (inString || hasQuotes) {
                        analysis.errorType = 'missing_closing_quote';
                        analysis.suggestion = `Add missing closing quote <span style="color: ${mediumColor};">"</span> or <span style="color: ${mediumColor};">'</span>`;
                        analysis.enhancedMessage = `Missing closing quote - check for unmatched <span style="color: ${mediumColor};">"</span> or <span style="color: ${mediumColor};">'</span>`;
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "missing_closing_quote"`);
                    } else {
                        analysis.errorType = 'incomplete_expression';
                        analysis.suggestion = `Expression appears incomplete - check for missing closing <span style="color: ${mediumColor};">)</span> or <span style="color: ${mediumColor};">}</span>`;
                        analysis.enhancedMessage = 'Incomplete expression detected - check for missing closing punctuation';
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "incomplete_expression"`);
                    }
                } else {
                    // Handle other unmatched cases
                    if (parenCount !== 0) {
                        analysis.errorType = 'unmatched_parentheses';
                        analysis.suggestion = parenCount > 0 ? `Add missing closing <span style="color: ${mediumColor};">)</span>` : `Remove extra closing <span style="color: ${mediumColor};">)</span>`;
                        analysis.enhancedMessage = `Unmatched parentheses detected (${parenCount > 0 ? 'missing ' + parenCount + ' closing' : 'extra ' + Math.abs(parenCount) + ' closing'} parenthesis)`;

                        // Generate auto-fix suggestion for unmatched parentheses in Pattern 3
                        if (parenCount > 0) {
                            // Missing closing parentheses - add them at the end
                            const fixAttempt = expression + ')'.repeat(parenCount);
                            analysis.canAutoFix = true;
                            analysis.suggestedFix = {
                                type: 'add_missing_paren',
                                fixedExpression: fixAttempt
                            };
                        } else {
                            // Extra closing parentheses - remove from end
                            const extra = Math.abs(parenCount);
                            const fixAttempt = expression.replace(new RegExp('\\)' + '{' + extra + '}$'), '');
                            if (fixAttempt !== expression) {
                                analysis.canAutoFix = true;
                                analysis.suggestedFix = {
                                    type: 'remove_extra_paren',
                                    fixedExpression: fixAttempt
                                };
                            }
                        }
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unmatched_parentheses"`);
                    } else if (braceCount !== 0) {
                        analysis.errorType = 'unmatched_braces';
                        analysis.suggestion = braceCount > 0 ? `Add missing closing <span style="color: ${mediumColor};">}</span>` : `Remove extra closing <span style="color: ${mediumColor};">}</span>`;
                        analysis.enhancedMessage = `Unmatched braces detected (${braceCount > 0 ? 'missing ' + braceCount + ' closing' : 'extra ' + Math.abs(braceCount) + ' closing'} brace)`;

                        // Generate auto-fix suggestion for unmatched braces
                        if (braceCount > 0) {
                            // Missing closing braces - add them at the end
                            const fixAttempt = expression + '}'.repeat(braceCount);
                            analysis.canAutoFix = true;
                            analysis.suggestedFix = {
                                type: 'add_missing_brace',
                                fixedExpression: fixAttempt
                            };
                        } else {
                            // Extra closing braces - remove from end
                            const extra = Math.abs(braceCount);
                            const fixAttempt = expression.replace(new RegExp('\\}' + '{' + extra + '}$'), '');
                            if (fixAttempt !== expression) {
                                analysis.canAutoFix = true;
                                analysis.suggestedFix = {
                                    type: 'remove_extra_brace',
                                    fixedExpression: fixAttempt
                                };
                            }
                        }
                        Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unmatched_braces"`);
                    }
                }
            }

            // Pattern 4: String literal issues
            else if (coreErrorMessage.includes('Unexpected identifier') || coreErrorMessage.includes('Unexpected string')) {
                if (expression.includes('""') || expression.includes("''")) {
                    analysis.errorType = 'empty_string_literal';
                    analysis.suggestion = 'Check for missing content in empty quotes';
                    analysis.enhancedMessage = 'Empty string literals detected - check for missing content or remove empty quotes';
                } else {
                    // Count unmatched quotes
                    let singleQuotes = (expression.match(/'/g) || []).length;
                    let doubleQuotes = (expression.match(/"/g) || []).length;

                    if (singleQuotes % 2 !== 0 || doubleQuotes % 2 !== 0) {
                        analysis.errorType = 'unmatched_quotes';
                        analysis.suggestion = 'Add missing quote or escape quotes within strings';
                        analysis.enhancedMessage = 'Unmatched quotes detected - ensure all string literals are properly closed';
                    }
                }
            }

            // Pattern 5: Conditional expression issues (avoid "ternary operator" jargon)
            else if (coreErrorMessage.includes('Expected \':\' in ternary') || coreErrorMessage.includes('ternary operator')) {
                analysis.errorType = 'incomplete_conditional';
                analysis.suggestion = 'Complete conditional expression with: condition ? ifTrue : ifFalse';
                analysis.enhancedMessage = 'Incomplete conditional expression. Use format: condition ? valueIfTrue : valueIfFalse';
            }

            // Pattern 6: Function call issues
            else if (coreErrorMessage.includes('is not a function')) {
                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 6 triggered - Function call issue`);
                const functionMatch = coreErrorMessage.match(/(\w+) is not a function/);
                Logger.debug(`🔬 PATTERN ANALYZER: Function match result:`, functionMatch);
                if (functionMatch) {
                    analysis.errorType = 'unknown_function';
                    analysis.suggestion = `Check function name spelling: '${functionMatch[1]}'`;
                    analysis.enhancedMessage = `Unknown function '${functionMatch[1]}' - check spelling or ensure function is available`;
                    Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unknown_function" for function: ${functionMatch[1]}`);
                }
            }

            // Pattern 6.5: Variable/Function reference errors - differentiate between profile fields and expression functions
            else if (coreErrorMessage.includes("Can't find variable") || coreErrorMessage.includes('is not defined') || coreErrorMessage.includes('undefined') || coreErrorMessage.includes('does not exist')) {
                Logger.debug(`🔬 PATTERN ANALYZER: Pattern 6.5 triggered - Variable/Function reference error`);
                const variableMatch = coreErrorMessage.match(/Can't find variable: ([^\s.,]+)|(\w+) is not defined|The function "([^"]+)" does not exist|The variable "([^"]+)" does not exist/);
                Logger.debug(`🔬 PATTERN ANALYZER: Variable match result:`, variableMatch);
                if (variableMatch) {
                    const variableName = variableMatch[1] || variableMatch[2] || variableMatch[3] || variableMatch[4]; // Handle all capture groups
                    Logger.debug(`🔬 PATTERN ANALYZER: Variable name: "${variableName}", Expression includes it: ${expression.includes(variableName)}`);
                    // CRITICAL: Only apply this pattern if the variable name actually appears in the expression
                    if (expression.includes(variableName)) {
                        // Check if it's a function call (has parentheses) or a simple field reference
                        const isFunctionCall = expression.includes(variableName + '(');
                        Logger.debug(`🔬 PATTERN ANALYZER: Is function call: ${isFunctionCall}`);

                        if (isFunctionCall) {
                            analysis.errorType = 'unknown_function';
                            analysis.suggestion = `Unknown expression function: '${variableName}'. Check spelling or function availability.`;
                            analysis.enhancedMessage = `Expression function '${variableName}' not found - verify function name and availability`;
                            Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unknown_function"`);
                        } else {
                            analysis.errorType = 'unknown_field';
                            analysis.suggestion = `Unknown profile field: '${variableName}'. Check field name spelling.`;
                            analysis.enhancedMessage = `Profile field '${variableName}' not found - verify field name in profile data`;
                            Logger.debug(`🔬 PATTERN ANALYZER: Set errorType to "unknown_field"`);
                        }
                    }
                    // If variableName doesn't appear in expression, let it fall through to other patterns
                }
            }

            // Pattern 7: Unexpected token issues (often structural problems)
            else if (coreErrorMessage.includes('Unexpected token')) {
                // Check for common structural issues by analyzing the expression
                const openParens = (expression.match(/\(/g) || []).length;
                const closeParens = (expression.match(/\)/g) || []).length;
                const openBraces = (expression.match(/\{/g) || []).length;
                const closeBraces = (expression.match(/\}/g) || []).length;

                if (openParens !== closeParens) {
                    analysis.errorType = 'unmatched_parentheses';
                    analysis.suggestion = openParens > closeParens ?
                        `Add ${openParens - closeParens} missing closing parenthesis` :
                        `Remove ${closeParens - openParens} extra closing parenthesis`;
                    analysis.enhancedMessage = `Unmatched parentheses detected in expression`;

                    // Generate auto-fix suggestion for unmatched parentheses
                    if (openParens > closeParens) {
                        // Missing closing parentheses - add them at the end
                        const missing = openParens - closeParens;
                        const fixAttempt = expression + ')'.repeat(missing);
                        analysis.canAutoFix = true;
                        analysis.suggestedFix = {
                            type: 'add_missing_paren',
                            fixedExpression: fixAttempt
                        };
                    } else {
                        // Extra closing parentheses - remove from end
                        const extra = closeParens - openParens;
                        const fixAttempt = expression.replace(new RegExp('\\)' + '{' + extra + '}$'), '');
                        if (fixAttempt !== expression) {
                            analysis.canAutoFix = true;
                            analysis.suggestedFix = {
                                type: 'remove_extra_paren',
                                fixedExpression: fixAttempt
                            };
                        }
                    }
                } else if (openBraces !== closeBraces) {
                    analysis.errorType = 'unmatched_braces';
                    analysis.suggestion = openBraces > closeBraces ?
                        `Add ${openBraces - closeBraces} missing closing brace` :
                        `Remove ${closeBraces - openBraces} extra closing brace`;
                    analysis.enhancedMessage = `Unmatched braces detected in expression`;
                }
            }

            // Pattern 8: ReferenceError detection for better function/variable error messages  
            else if (coreErrorMessage.includes('ReferenceError') || coreErrorMessage.includes('not a function') ||
                coreErrorMessage.includes('is not a function') || coreErrorMessage.includes('not defined')) {

                // Extract the problematic identifier from the error message
                const refErrorPattern = /ReferenceError:\s*([^\s]+)\s+is not defined|([^\s]+)\s+is not a function|Can't find variable:\s*([^\s]+)/;
                const match = refErrorPattern.exec(coreErrorMessage);
                const problematicId = match ? (match[1] || match[2] || match[3]) : null;

                if (problematicId && expression.includes(problematicId)) {
                    const isFunctionCall = expression.includes(problematicId + '(');

                    if (isFunctionCall) {
                        analysis.errorType = 'unknown_function';
                        analysis.suggestion = `Function '${problematicId}' is not available. Check the function name spelling or verify it's defined.`;
                        analysis.enhancedMessage = `Unknown function: '${problematicId}' - verify spelling and availability`;
                    } else {
                        analysis.errorType = 'unknown_variable';
                        analysis.suggestion = `Variable '${problematicId}' is not defined. Check the variable name or profile field name.`;
                        analysis.enhancedMessage = `Unknown variable: '${problematicId}' - check variable or field name`;
                    }
                } else {
                    analysis.errorType = 'reference_error';
                    analysis.suggestion = 'Reference error - check that all variables and functions are properly defined';
                    analysis.enhancedMessage = 'Reference error detected - verify all identifiers are available';
                }
            }

            // Pattern 9: TypeError detection for method calls and property access
            else if (coreErrorMessage.includes('TypeError')) {
                if (coreErrorMessage.includes('Cannot read property') || coreErrorMessage.includes('Cannot read properties')) {
                    analysis.errorType = 'property_access_error';
                    analysis.suggestion = 'Trying to access a property on undefined or null value';
                    analysis.enhancedMessage = 'Property access error - check that the object exists before accessing its properties';
                } else if (coreErrorMessage.includes('is not a function')) {
                    analysis.errorType = 'not_a_function';
                    analysis.suggestion = 'Attempting to call something that is not a function';
                    analysis.enhancedMessage = 'Type error - trying to call a non-function as if it were a function';
                } else {
                    analysis.errorType = 'type_error';
                    analysis.suggestion = 'Type mismatch - check data types and operations';
                    analysis.enhancedMessage = 'Type error detected - verify data types and operations are compatible';
                }
            }

            // Pattern 10: Final fallback for any remaining unknown errors
            if (analysis.errorType === 'unknown') {
                // Provide a better generic message for unhandled cases
                analysis.errorType = 'evaluation_error';
                analysis.suggestion = 'Expression could not be evaluated - check syntax and available functions';
                analysis.enhancedMessage = 'Expression evaluation failed - verify syntax and context';
            }

            // 🎭 Populate user-friendly description based on detected error type
            analysis.userFriendlyDescription = getUserFriendlyDescription(analysis.errorType);
            Logger.debug(`🔬 PATTERN ANALYZER: Final result - errorType: "${analysis.errorType}" for expression: "${expression}"`);

            return analysis;
        }

        // 🔍 ENHANCED NESTING STRUCTURE ANALYZER
        function analyzeNestingStructure(text) {
            const analysis = {
                hasNesting: false,
                nestingLevels: 0,
                issues: [],
                totalExpressions: 0,
                nestedExpressions: 0
            };

            // Find all ${...} expressions with their positions
            const expressionPattern = /\$\{([^}]*(?:\{[^}]*\}[^}]*)*)\}/g;
            const expressions = [];
            let match;

            // Extract all expressions
            while ((match = expressionPattern.exec(text)) !== null) {
                expressions.push({
                    fullMatch: match[0],
                    innerExpression: match[1],
                    startPosition: match.index,
                    endPosition: match.index + match[0].length
                });
                analysis.totalExpressions++;
            }

            // Analyze each expression for nesting
            for (const expr of expressions) {
                const nestingInfo = analyzeExpressionNesting(expr);
                if (nestingInfo.isNested) {
                    analysis.hasNesting = true;
                    analysis.nestedExpressions++;
                    analysis.nestingLevels = Math.max(analysis.nestingLevels, nestingInfo.levels);
                    analysis.issues.push(nestingInfo);
                }
            }

            return analysis;
        }

        // ✨ ITERATIVE AUTO-FIX SIMULATION SYSTEM
        // Simulates complete repair sequences for multi-error expressions
        function simulateCompleteAutoFix(originalExpression, originalError) {
            Logger.debug(`🔄 ITERATIVE AUTO-FIX: Starting simulation for: "${originalExpression}"`);
            console.log(`🔄 ITERATIVE AUTO-FIX: Original error: "${originalError}"`);

            let currentExpression = originalExpression;
            let previousExpression = null; // Track previous expression to detect no-change loops
            let iterations = 0;
            const maxIterations = 5; // Prevent infinite loops
            const repairSteps = [];

            while (iterations < maxIterations) {
                Logger.debug(`🔄 Iteration ${iterations + 1}: Analyzing "${currentExpression}"`);
                iterations++; // ✅ FIX: Increment at start of loop to ensure it always increments

                // 🛑 SAFETY: Detect if expression hasn't changed from previous iteration
                if (previousExpression !== null && currentExpression === previousExpression) {
                    Logger.debug(`🛑 ITERATIVE AUTO-FIX: Expression unchanged after fix - stopping to prevent infinite loop`);
                    return {
                        isComplete: false,
                        blockedAt: currentExpression,
                        blockedError: simulateExpressionEvaluation(currentExpression),
                        repairSteps: repairSteps,
                        reasonStopped: 'Fix did not change expression (infinite loop prevention)'
                    };
                }

                // Analyze current expression
                const currentError = simulateExpressionEvaluation(currentExpression);

                if (!currentError) {
                    // Expression is now valid - simulation complete
                    console.log(`✅ ITERATIVE AUTO-FIX: Complete repair achieved in ${repairSteps.length} repair steps`);
                    Logger.debug(`✅ ITERATIVE AUTO-FIX: Final expression: "${currentExpression}"`);
                    return {
                        isComplete: true,
                        finalExpression: currentExpression,
                        repairSteps: repairSteps,
                        totalSteps: repairSteps.length
                    };
                }

                // Analyze this single error
                const singleErrorAnalysis = analyzeSingleError(currentExpression, currentError);

                if (!singleErrorAnalysis.canAutoFix) {
                    // Can't auto-fix this error - stop simulation
                    console.log(`🛑 ITERATIVE AUTO-FIX: Cannot auto-fix error at step ${iterations}`);
                    return {
                        isComplete: false,
                        blockedAt: currentExpression,
                        blockedError: currentError,
                        repairSteps: repairSteps,
                        reasonStopped: 'Cannot auto-fix remaining error'
                    };
                }

                // Apply the fix
                previousExpression = currentExpression; // Save before applying fix
                const repairedExpression = applySingleFix(currentExpression, singleErrorAnalysis);
                Logger.debug(`🔧 ITERATIVE AUTO-FIX: Applied fix: "${currentExpression}" → "${repairedExpression}"`);
                repairSteps.push({
                    step: iterations,
                    before: currentExpression,
                    error: currentError,
                    fix: singleErrorAnalysis.suggestedFix,
                    fixType: singleErrorAnalysis.fixType, // ✅ ADD: Track fix type
                    after: repairedExpression
                });

                currentExpression = repairedExpression;
            }

            // Max iterations reached
            Logger.debug(`⚠️ ITERATIVE AUTO-FIX: Max iterations reached for "${originalExpression}"`);
            return {
                isComplete: false,
                blockedAt: currentExpression,
                repairSteps: repairSteps,
                reasonStopped: 'Maximum iterations exceeded'
            };
        }

        // Helper: Analyze single error for auto-fix capability
        function analyzeSingleError(expression, errorMessage) {
            // Use existing pattern analyzer focused on single error detection
            const analysis = analyzeExpressionSyntax(expression, errorMessage);

            // ✅ SIMPLIFIED: Extract fix type and fixed expression from object format only
            let fixType = null;
            let fixedExpression = null;

            if (analysis.suggestedFix && typeof analysis.suggestedFix === 'object') {
                fixType = analysis.suggestedFix.type;
                fixedExpression = analysis.suggestedFix.fixedExpression;
            }

            return {
                canAutoFix: analysis.canAutoFix || false,
                suggestedFix: analysis.suggestedFix,
                errorType: analysis.errorType,
                description: analysis.description,
                fixType: fixType,
                fixedExpression: fixedExpression
            };
        }

        // Helper: Simulate expression evaluation to get error
        function simulateExpressionEvaluation(expression) {
            try {
                // ✅ FIX: Use actual evaluation instead of hardcoded patterns
                // Create a simple test template with the expression
                const testTemplate = `{${expression}}`;

                // Use JavaScript evaluation for quick simulation (fallback to simple patterns)
                try {
                    // Simple pattern-based detection for common issues
                    if (expression.includes('${')) {
                        return 'Unexpected token: $';
                    }
                    // REMOVED: Double wrapper check - causes false positives with nested ternaries
                    // that contain template expressions in strings like: condition ? "text {expr}" : ""
                    if (expression.includes('valueOf(')) {
                        return 'Deprecated valueOf syntax';
                    }

                    // Check for function argument wrappers: functionName({content})
                    const functionWrapperPattern = /\w+\(\{(.+)\}\)/;
                    if (functionWrapperPattern.test(expression)) {
                        return 'Function argument wrapper detected';
                    }

                    // Check for unmatched quotes and parentheses (respecting strings and nested structures)
                    let inString = false;
                    let stringChar = null;
                    let parenCount = 0;
                    let braceCount = 0;
                    let bracketCount = 0;

                    for (let i = 0; i < expression.length; i++) {
                        const char = expression[i];

                        if (inString) {
                            // Check if we're exiting the string (not escaped)
                            if (char === stringChar && expression[i - 1] !== '\\') {
                                inString = false;
                                stringChar = null;
                            }
                        } else {
                            // Not in string - track delimiters
                            if (char === '"' || char === "'") {
                                inString = true;
                                stringChar = char;
                            } else if (char === '(') {
                                parenCount++;
                            } else if (char === ')') {
                                parenCount--;
                            } else if (char === '{') {
                                braceCount++;
                            } else if (char === '}') {
                                braceCount--;
                            } else if (char === '[') {
                                bracketCount++;
                            } else if (char === ']') {
                                bracketCount--;
                            }
                        }
                    }

                    // Check for still being in a string at the end
                    if (inString) {
                        return 'Unmatched quotes';
                    }

                    // Check for unmatched delimiters
                    if (parenCount !== 0) {
                        return 'Unmatched parentheses';
                    }
                    if (braceCount !== 0) {
                        return 'Unmatched braces';
                    }
                    if (bracketCount !== 0) {
                        return 'Unmatched brackets';
                    }

                    // If no obvious errors, assume it's valid
                    return null;
                } catch (jsError) {
                    return jsError.message;
                }

            } catch (error) {
                return error.message;
            }
        }

        // Helper: Apply single fix to expression
        function applySingleFix(expression, singleErrorAnalysis) {
            if (!singleErrorAnalysis || !singleErrorAnalysis.canAutoFix) {
                return expression;
            }

            // ✅ SIMPLIFIED: Use fixedExpression directly from object format
            if (singleErrorAnalysis.fixedExpression) {
                Logger.debug(`✅ Applying complete fix: "${expression}" → "${singleErrorAnalysis.fixedExpression}"`);
                return singleErrorAnalysis.fixedExpression;
            }

            console.warn(`No fixedExpression available for error analysis - returning original expression`);
            return expression;
        }

        // 🧩 INDIVIDUAL EXPRESSION NESTING ANALYZER  
        function analyzeExpressionNesting(expressionObj) {
            const {
                fullMatch,
                innerExpression,
                startPosition,
                endPosition
            } = expressionObj;

            const nestingInfo = {
                isNested: false,
                levels: 0,
                originalExpression: fullMatch,
                startPosition: startPosition,
                endPosition: endPosition,
                description: '',
                suggestion: '',
                canAutoFix: false,
                suggestedFix: '',
                nestingType: 'none'
            };

            // Check for nested ${} patterns
            const nestedPattern = /\$\{[^}]*\$\{[^}]*\}[^}]*\}/;
            if (nestedPattern.test(fullMatch)) {
                nestingInfo.isNested = true;
                nestingInfo.levels = (fullMatch.match(/\$\{/g) || []).length;
                nestingInfo.nestingType = 'expression_in_expression';

                // Analyze common nesting patterns and suggest fixes
                const commonPatterns = [{
                        // Pattern: {valueExists('field') ? "{valueOf('field')}" : "fallback"}
                        pattern: /\{valueExists\(['"](.*?)['"]\)\s*\?\s*['"]\{valueOf\(['"](.*?)['"]\}['"]\s*:\s*['"](.*?)['"]\}/,
                        suggestion: (match) => `\{valueExists('${match[1]}') ? valueOf('${match[2]}') : "${match[3]}"}`,
                        description: 'Conditional valueOf with nested expression'
                    },
                    {
                        // Pattern: {condition ? "text {valueOf('field')} more" : ""}
                        pattern: /\{(.*?)\s*\?\s*['"](.*?)\{(.*?)\}(.*?)['"]\s*:\s*['"](.*?)['"]\}/,
                        suggestion: (match) => `\{${match[1]} ? "${match[2]}" + ${match[3]} + "${match[4]}" : "${match[5]}"}`,
                        description: 'Conditional text with nested expression'
                    },
                    {
                        // Pattern: {func("param {valueOf('field')}")}
                        pattern: /\{(\w+)\(['"](.*?)\{(.*?)\}(.*?)['"]\)\}/,
                        suggestion: (match) => `\{${match[1]}("${match[2]}" + ${match[3]} + "${match[4]}")}`,
                        description: 'Function call with nested expression in parameter'
                    }
                ];

                // Try to match against known patterns
                for (const patternInfo of commonPatterns) {
                    const match = fullMatch.match(patternInfo.pattern);
                    if (match) {
                        nestingInfo.canAutoFix = true;
                        nestingInfo.suggestedFix = patternInfo.suggestion(match);
                        nestingInfo.description = `${patternInfo.description}. Consider flattening: ${nestingInfo.suggestedFix}`;
                        nestingInfo.suggestion = 'Flatten nested expressions using string concatenation';
                        break;
                    }
                }

                // Fallback description if no pattern matched
                if (!nestingInfo.canAutoFix) {
                    nestingInfo.description = `Expression contains ${nestingInfo.levels} levels of nesting. This may cause evaluation errors.`;
                    nestingInfo.suggestion = 'Consider breaking into separate expressions or using string concatenation';
                    nestingInfo.suggestedFix = 'Manual refactoring required';
                }
            }

            // Check for incomplete bracket structures
            const openBrackets = (innerExpression.match(/\{/g) || []).length;
            const closeBrackets = (innerExpression.match(/\}/g) || []).length;

            if (openBrackets !== closeBrackets) {
                nestingInfo.isNested = true; // Treat as nesting issue
                nestingInfo.nestingType = 'incomplete_brackets';
                nestingInfo.description = `Incomplete bracket structure: ${openBrackets} opening, ${closeBrackets} closing brackets`;
                nestingInfo.suggestion = 'Balance brackets or remove unnecessary nesting';

                if (openBrackets > closeBrackets) {
                    const missing = openBrackets - closeBrackets;
                    nestingInfo.canAutoFix = true;
                    nestingInfo.suggestedFix = fullMatch + '}' + '}'.repeat(missing - 1);
                    nestingInfo.description += `. Missing ${missing} closing bracket(s)`;
                }
            }

            return nestingInfo;
        }

        // SYMFONY EXPRESSION EVALUATION FUNCTION
        // Enhanced template expression evaluation using Symfony ExpressionLanguage
        // 🎯 UNIFIED EVALUATION SYSTEM (Option A+ Hybrid)
        // Single function that handles all template expression evaluation
        // Prioritizes Symfony for superior error messages, falls back to JavaScript
        function recordExpressionEvalStat(expression, method, success) {
            if (!window._expressionEvalStats) {
                window._expressionEvalStats = {
                    total: 0,
                    methodCounts: {},
                    failed: 0,
                    adaptiveTopicTotal: 0,
                    adaptiveTopicMethodCounts: {},
                    legalExistsTotal: 0,
                    legalExistsMethodCounts: {},
                    legalVersionTotal: 0,
                    legalVersionMethodCounts: {}
                };
            }

            const stats = window._expressionEvalStats;
            const m = String(method || 'unknown');
            const expr = String(expression || '').trim();

            stats.total += 1;
            stats.methodCounts[m] = (stats.methodCounts[m] || 0) + 1;
            if (!success) {
                stats.failed += 1;
            }

            // "insert(" is the deprecated predecessor of adaptiveTopic() - matched too in case
            // any legacy content still calls it.
            if (/^(?:adaptiveTopic|insert)\s*\(/i.test(expr)) {
                stats.adaptiveTopicTotal += 1;
                stats.adaptiveTopicMethodCounts[m] = (stats.adaptiveTopicMethodCounts[m] || 0) + 1;
            }
            if (/^legalExists\s*\(/i.test(expr)) {
                stats.legalExistsTotal += 1;
                stats.legalExistsMethodCounts[m] = (stats.legalExistsMethodCounts[m] || 0) + 1;
            }
            if (/^legalVersion\s*\(/i.test(expr)) {
                stats.legalVersionTotal += 1;
                stats.legalVersionMethodCounts[m] = (stats.legalVersionMethodCounts[m] || 0) + 1;
            }
        }

        async function appendClientAdaptiveTopicTrace(expression, method, success, value, errorMsg = '', serverAdaptiveTopicTrace = null, forceRefreshEffective = null) {
            try {
                const expr = String(expression || '').trim();
                if (!/^(?:adaptiveTopic|insert)\s*\(/i.test(expr)) {
                    return;
                }

                const genCtx = (window && window._createDocGenerationContext) ? window._createDocGenerationContext : {};

                // Always feed the attorney summary accumulator regardless of trace verbosity setting.
                if (serverAdaptiveTopicTrace && typeof serverAdaptiveTopicTrace === 'object') {
                    if (!Array.isArray(window._adaptiveTopicAttorneySummary)) {
                        window._adaptiveTopicAttorneySummary = [];
                    }
                    window._adaptiveTopicAttorneySummary.push({
                        topic_key: serverAdaptiveTopicTrace.topic_key || expr,
                        jurisdiction_key: serverAdaptiveTopicTrace.jurisdiction_key || '',
                        overlay_source: serverAdaptiveTopicTrace.overlay_source || '',
                        overlay_applied: !!serverAdaptiveTopicTrace.overlay_applied,
                        changed_output: !!serverAdaptiveTopicTrace.changed_output,
                        additions_count: Number(serverAdaptiveTopicTrace.additions_count || 0),
                        conflicts_count: Number(serverAdaptiveTopicTrace.conflicts_count || 0),
                        skip_reason: serverAdaptiveTopicTrace.skip_reason || ''
                    });
                }

                // Detailed trace posting is gated by report_trace flag.
                if (!genCtx.report_trace) {
                    return;
                }
                const assnId = String(genCtx.assn_id || (window.fields?.assn_ID?.value ?? window.fields?.assn_ID ?? '') || '');
                const folder = String(genCtx.generated_doc_folder || window.sel_pub_generated_folder || '');
                const runId = String(genCtx.generation_run_id || '');
                if (!assnId || !folder || !runId) {
                    return;
                }

                const traceData = new FormData();
                traceData.append('action', 'appendGenerationReportTrace');
                traceData.append('assn_ID', assnId);
                traceData.append('generated_doc_folder', folder);
                traceData.append('generation_run_id', runId);
                traceData.append('mode', String(genCtx.mode || 'normal_create_document'));
                traceData.append('trace_stage', 'client_context_topic_eval');
                traceData.append('trace_payload', JSON.stringify({
                    expression: expr,
                    method,
                    success: !!success,
                    error: errorMsg || '',
                    value_length: success ? String(value ?? '').length : 0,
                    value_preview: success ? String(value ?? '').substring(0, 220) : '',
                    create_ai_enhance_enabled: !!genCtx.create_ai_enhance_enabled,
                    force_overlay_refresh: !!genCtx.force_overlay_refresh,
                    force_overlay_refresh_effective: forceRefreshEffective === null ? null : !!forceRefreshEffective,
                    disable_ai_overlay: !!genCtx.disable_ai_overlay,
                    server_context_topic_trace: serverAdaptiveTopicTrace || null
                }));

                await fetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: traceData
                });
            } catch (traceError) {
                console.warn('appendClientAdaptiveTopicTrace failed:', traceError);
            }
        }

        async function evaluateExpression(expression, templateData, context = {}) {
            try {
                // First, try Symfony for superior author-friendly error messages
                const symphonyResult = await callSymfonyProcessor(expression, templateData, context);

                // 🔄 CRITICAL: For let() expressions, ALSO call JavaScript version to update fields object
                // Symfony evaluation happens in separate PHP instance per AJAX call (no state persistence)
                // JavaScript let() updates the global fields object which persists across expressions
                if (expression.trim().startsWith('let(')) {
                    try {
                        evaluateWithJavaScript(expression, templateData);
                        Logger.debug(`🔄 let() expression also executed in JavaScript to update fields object`);

                        // 🔧 CRITICAL FIX: Update templateData with new variable from let()
                        // Extract variable name from let("varName", value) expression
                        const letMatch = expression.match(/let\s*\(\s*["']([^"']+)["']/);
                        if (letMatch && letMatch[1]) {
                            const varName = letMatch[1];
                            // Check window.fields AFTER JavaScript evaluation created it
                            if (window.fields && window.fields[varName] !== undefined) {
                                const varValue = (window.fields[varName] && typeof window.fields[varName] === 'object' && 'value' in window.fields[varName]) ?
                                    window.fields[varName].value :
                                    window.fields[varName];
                                templateData[varName] = varValue;
                                // Also update the full template data cache
                                if (window._fullTemplateData) {
                                    window._fullTemplateData[varName] = varValue;
                                }
                                Logger.debug(`✅ Updated templateData with let() variable: ${varName} = ${varValue}`);
                            } else {
                                console.warn(`⚠️ let() variable ${varName} not found in window.fields after evaluation`);
                            }
                        }
                    } catch (jsError) {
                        console.warn(`⚠️ JavaScript let() failed, but Symfony succeeded:`, jsError);
                    }
                }

                recordExpressionEvalStat(expression, 'symfony', true);
                const serverTrace = Array.isArray(symphonyResult.insertTraceBuffer) && symphonyResult.insertTraceBuffer.length > 0 ?
                    symphonyResult.insertTraceBuffer[symphonyResult.insertTraceBuffer.length - 1] :
                    null;
                appendClientAdaptiveTopicTrace(expression, 'symfony', true, symphonyResult.result, '', serverTrace, !!symphonyResult.forceOverlayRefreshUsed);

                return {
                    success: true,
                    value: symphonyResult.result,
                    expression: expression,
                    method: 'symfony',
                    occurrenceCacheStats: symphonyResult.occurrenceCacheStats || {
                        hits: 0,
                        misses: 0
                    },
                    error: null
                };
            } catch (symphonyError) {
                // Symfony failed - try JavaScript fallback before returning error
                Logger.debug(`⚠️ Symfony failed for "${expression}", trying JavaScript fallback...`);

                try {
                    const jsResult = evaluateWithJavaScript(expression, templateData);
                    Logger.debug(`✅ JavaScript fallback succeeded for "${expression}"`);
                    recordExpressionEvalStat(expression, 'javascript-fallback', true);
                    appendClientAdaptiveTopicTrace(expression, 'javascript-fallback', true, jsResult);
                    return {
                        success: true,
                        value: jsResult,
                        expression: expression,
                        method: 'javascript-fallback',
                        occurrenceCacheStats: {
                            hits: 0,
                            misses: 0
                        },
                        error: null
                    };
                } catch (jsError) {
                    console.log(`❌ JavaScript fallback also failed for "${expression}"`);

                    // Both failed - return Symfony's author-friendly error if available
                    if (symphonyError.authorFriendlyError) {
                        // 🧹 CLEAN THE COMPLEX SYMFONY FORMATTING to extract just the simple message
                        function extractSimpleErrorMessage(complexMessage) {
                            // Remove all HTML tags, icons, and technical formatting
                            let cleaned = complexMessage
                                .replace(/<[^>]*>/g, '') // Remove HTML tags
                                .replace(/❌|💡|📍|🔍/g, '') // Remove icons
                                .replace(/Expression Error|Missing Character|Exact location in your expression:/gi, '') // Remove technical headers
                                .replace(/Check your expression[^.]*\./gi, '') // Remove technical instructions
                                .replace(/around position \d+[^.]*\./gi, '') // Remove position references
                                .replace(/for expression `[^`]*`/gi, '') // Remove expression references
                                .replace(/\s+/g, ' ') // Normalize whitespace
                                .trim();

                            // Extract the main descriptive sentence (usually the first substantial sentence)
                            const sentences = cleaned.split(/[.!?]/).filter(s => s.trim().length > 20);
                            return sentences[0] ? sentences[0].trim() + '.' : cleaned;
                        }

                        const cleanMessage = extractSimpleErrorMessage(symphonyError.authorFriendlyError);
                        console.log(`🧹 CLEANED MESSAGE: "${cleanMessage}" from complex: "${symphonyError.authorFriendlyError.substring(0, 100)}..."`);

                        recordExpressionEvalStat(expression, 'both-failed', false);
                        appendClientAdaptiveTopicTrace(expression, 'both-failed', false, null, cleanMessage);

                        return {
                            success: false,
                            value: null,
                            expression: expression,
                            method: 'both-failed',
                            error: cleanMessage, // Use cleaned message for basic display
                            authorFriendlyError: symphonyError.authorFriendlyError // ✅ PRESERVE: Original detailed error for pattern analysis
                        };
                    }

                    // No author-friendly error from Symfony, use JavaScript error
                    const rawError = `Expression evaluation failed: ${jsError.message}`;
                    const translatedError = await translateErrorMessage(rawError, expression);

                    recordExpressionEvalStat(expression, 'both-failed', false);
                    appendClientAdaptiveTopicTrace(expression, 'both-failed', false, null, translatedError);

                    return {
                        success: false,
                        value: null,
                        expression: expression,
                        method: 'both-failed',
                        error: translatedError
                    };
                }
            }
        }

        // Translate JavaScript error messages using PHP pattern translation system
        async function translateErrorMessage(rawError, expression) {
            try {
                const response = await $.ajax({
                    url: '<?php echo $url_symfony_processor; ?>',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'translateError',
                        errorMessage: rawError,
                        expression: expression
                    }
                });

                if (response.success && response.translatedMessage) {
                    return response.translatedMessage;
                }
            } catch (error) {
                console.log('⚠️ Error translation failed, using original message');
            }

            return rawError; // Fallback to original message
        }

        function updateOccurrenceCacheBadge(stats) {
            const badgeId = 'occurrenceCacheBadge';
            let badge = document.getElementById(badgeId);

            if (!stats) {
                if (badge) {
                    badge.style.display = 'none';
                }
                return;
            }

            if (!badge) {
                badge = document.createElement('div');
                badge.id = badgeId;
                badge.style.position = 'fixed';
                badge.style.right = '18px';
                badge.style.bottom = '18px';
                badge.style.zIndex = '99999';
                badge.style.padding = '8px 12px';
                badge.style.borderRadius = '999px';
                badge.style.background = 'rgba(33, 37, 41, 0.92)';
                badge.style.color = '#fff';
                badge.style.fontSize = '12px';
                badge.style.fontWeight = '600';
                badge.style.boxShadow = '0 6px 18px rgba(0,0,0,0.2)';
                badge.style.pointerEvents = 'none';
                badge.style.display = 'none';
                document.body.appendChild(badge);
            }

            badge.textContent = `Occurrence cache: ${Number(stats.hits || 0)} hit(s), ${Number(stats.misses || 0)} miss(es)`;
            badge.style.display = 'block';
        }

        // Make expressions quote-tolerant for simple field references
        function makeQuoteTolerant(expression, templateData) {
            // Get list of available field names
            const fieldNames = Object.keys(templateData);

            // Pattern to match function calls with quoted field names like yearsSince("yr_assn")
            const quotedFieldPattern = /(\w+)\s*\(\s*["']([^"']+)["']\s*\)/g;

            let processedExpression = expression.replace(quotedFieldPattern, (match, funcName, fieldName) => {
                // Check if the quoted string is actually a field name
                if (fieldNames.includes(fieldName)) {
                    // Remove quotes to make it a direct field reference
                    return `${funcName}(${fieldName})`;
                }
                return match; // Keep original if not a field name
            });

            // Only log quote tolerance changes when verbose is enabled
            if (window.HOA_CONFIG?.verbose) {
                Logger.debug(`🔧 Quote tolerance: "${expression}" → "${processedExpression}"`);
            }
            return processedExpression;
        }

        // Helper function to call Symfony processor
        // rawContent bypasses single-expression wrapping so a batch of expressions can be sent in one request.
        async function callSymfonyProcessor(expression, templateData, context, rawContent = null) {
            return new Promise((resolve, reject) => {
                const symfonyUrl = '<?php echo $url_symfony_processor; ?>';
                Logger.debug(`🔗 Symfony URL: ${symfonyUrl}`);

                // Use the template data passed as parameter (includes let() variables)
                // Fall back to full template data if parameter is empty
                const dataToUse = (templateData && Object.keys(templateData).length > 0) ? templateData : (window._fullTemplateData || {});

                // Flatten templateData for Symfony - convert {field: {value: "x"}} to {field: "x"}
                // For checkbox fields, preserve the options object
                const flattenedData = {};
                let skippedRuntimeVars = 0;
                for (const key in dataToUse) {
                    // 🚨 CRITICAL: Skip runtime variables created by let() expressions
                    // They're sent separately via runtimeVariables param to prevent infinite loop
                    if (window._symphonyRuntimeVars && key in window._symphonyRuntimeVars) {
                        skippedRuntimeVars++;
                        continue; // Skip - this is a runtime var, not profile data
                    }

                    if (dataToUse[key] && typeof dataToUse[key] === 'object' && 'value' in dataToUse[key]) {
                        // Check if this is a CHECKBOX field with options (not select/radio)
                        if (dataToUse[key].type === 'checkbox' && dataToUse[key].options && typeof dataToUse[key].options === 'object') {
                            // For checkbox fields, pass the options object (not the value)
                            flattenedData[key] = dataToUse[key].options;
                        } else {
                            // For regular fields (including select, radio, text, etc.), pass the value
                            flattenedData[key] = dataToUse[key].value;
                        }
                    } else if (dataToUse[key] && typeof dataToUse[key] === 'object' && dataToUse[key] !== null) {
                        // Preserve nested objects as-is (like board.president, meeting.date, etc.)
                        flattenedData[key] = dataToUse[key];
                    } else {
                        flattenedData[key] = dataToUse[key];
                    }
                }

                if (skippedRuntimeVars > 0) {
                    Logger.debug(`🔥 FILTERED OUT ${skippedRuntimeVars} runtime vars from flattenedData to prevent loop`);
                }

                Logger.debug('🔍 FLATTENED DATA: Has mg_type:', 'mg_type' in flattenedData);
                Logger.debug('🔍 FLATTENED DATA: mg_type value:', flattenedData.mg_type);
                Logger.debug('🔍 FLATTENED DATA: Has formal_name:', 'formal_name' in flattenedData);
                Logger.debug('🔍 FLATTENED DATA: formal_name value:', flattenedData.formal_name);
                Logger.debug('🔍 FLATTENED DATA: Total keys:', Object.keys(flattenedData).length);
                Logger.debug('🔍 FLATTENED DATA: Sample keys:', Object.keys(flattenedData).slice(0, 10));

                // Log runtime variables being sent
                if (window._symphonyRuntimeVars && Object.keys(window._symphonyRuntimeVars).length > 0) {
                    Logger.debug('📤 SENDING RUNTIME VARS:', Object.keys(window._symphonyRuntimeVars));
                    Logger.debug('📤 RUNTIME VAR VALUES:', window._symphonyRuntimeVars);
                }

                Logger.debug('📦 FLATTENED DATA INCLUDES:', Object.keys(flattenedData).filter(k => k.startsWith('mo_') || k.startsWith('month_')));

                // Resolve legal optimization flag: author can disable via per-template checkbox;
                // normal users always get legal optimization (checkbox does not exist in their UI).
                const legalOptEl = context?.templateId ? document.getElementById(`legalOpt_${context.templateId}`) : null;
                const legalOptEnabled = !legalOptEl || legalOptEl.checked;
                const generationContext = (window && window._createDocGenerationContext) ? window._createDocGenerationContext : {};
                const assnIdFallback = (window.fields && window.fields.assn_ID) ?
                    String(window.fields.assn_ID.value ?? window.fields.assn_ID) :
                    '';
                const generatedFolderFallback = (typeof window.sel_pub_generated_folder !== 'undefined' && window.sel_pub_generated_folder) ?
                    String(window.sel_pub_generated_folder) :
                    '';
                // Controlled live refresh budget: only first N adaptiveTopic() calls in a run
                // bypass cache to keep UI responsive while refreshing stale entries.
                const exprTrimmed = String(expression || '').trim();
                const isInsertExpr = /^adaptiveTopic\s*\(/i.test(exprTrimmed);
                if (window._overlayRefreshRemaining === undefined || window._overlayRefreshRemaining === null) {
                    const rawBudget = Number(generationContext.overlay_refresh_budget || 0);
                    window._overlayRefreshRemaining = rawBudget < 0 ? Number.POSITIVE_INFINITY : rawBudget;
                }
                let forceRefreshForThisExpr = !!generationContext.force_overlay_refresh;
                if (!forceRefreshForThisExpr && isInsertExpr && window._overlayRefreshRemaining > 0) {
                    forceRefreshForThisExpr = true;
                    if (Number.isFinite(window._overlayRefreshRemaining)) {
                        window._overlayRefreshRemaining = Math.max(0, Number(window._overlayRefreshRemaining) - 1);
                    }
                }

                const contextWithLegal = Object.assign({}, generationContext, context, {
                    assn_id: (generationContext.assn_id || context?.assn_id || assnIdFallback || ''),
                    generated_doc_folder: (generationContext.generated_doc_folder || context?.generated_doc_folder || generatedFolderFallback || ''),
                    generation_run_id: (generationContext.generation_run_id || context?.generation_run_id || ''),
                    create_ai_enhance_enabled: (
                        generationContext.create_ai_enhance_enabled !== undefined ?
                        generationContext.create_ai_enhance_enabled :
                        !!(window.isCreateAiEnhanceEnabled && window.isCreateAiEnhanceEnabled())
                    ),
                    is_author_mode_test_publish: !!(generationContext.is_author_mode_test_publish || context?.is_author_mode_test_publish),
                    force_overlay_refresh: forceRefreshForThisExpr,
                    legal_optimization: legalOptEnabled
                });

                $.ajax({
                    url: symfonyUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'processTemplate',
                        content: rawContent !== null ? rawContent : `{${expression}}`, // Wrap in braces for processing
                        variables: flattenedData, // Send flattened data
                        runtimeVariables: window._symphonyRuntimeVars || {}, // Send accumulated runtime variables
                        context: contextWithLegal,
                        // Flat fallbacks for robust PHP parsing when nested context
                        // arrives incomplete through URL-encoded form transport.
                        assn_id: contextWithLegal.assn_id || '',
                        generated_doc_folder: contextWithLegal.generated_doc_folder || '',
                        generation_run_id: contextWithLegal.generation_run_id || '',
                        create_ai_enhance_enabled: contextWithLegal.create_ai_enhance_enabled ? '1' : '0',
                        is_author_mode_test_publish: contextWithLegal.is_author_mode_test_publish ? '1' : '0',
                        force_overlay_refresh: contextWithLegal.force_overlay_refresh ? '1' : '0',
                        disable_ai_overlay: contextWithLegal.disable_ai_overlay ? '1' : '0'
                    },
                    success: function(response) {
                        Logger.debug(`🔍 Symfony Response:`, response);

                        // Update runtime variables if Symfony returned them
                        if (response.runtimeVariables) {
                            window._symphonyRuntimeVars = response.runtimeVariables;
                            Logger.debug(`📥 Updated runtime variables from Symfony:`, Object.keys(window._symphonyRuntimeVars));

                            // ✅ Merge runtime variables into window.fields for JavaScript evaluation
                            // NOW SAFE: Runtime vars are filtered out when building flattenedData for Symfony
                            // So they won't create a feedback loop, but JavaScript still has access
                            if (!window.fields) {
                                window.fields = {};
                            }
                            for (const varName in response.runtimeVariables) {
                                // Only merge if this variable is NOT already in fields (prevents re-merging 277 times!)
                                if (!(varName in window.fields)) {
                                    window.fields[varName] = {
                                        value: response.runtimeVariables[varName]
                                    };
                                    Logger.debug(`  ✅ Merged NEW runtime var into fields: ${varName} = ${response.runtimeVariables[varName]}`);
                                }
                            }
                        }

                        if (response.occurrenceCacheStats) {
                            Logger.debug(`🧮 Occurrence cache stats: ${response.occurrenceCacheStats.hits || 0} hit(s), ${response.occurrenceCacheStats.misses || 0} miss(es)`);
                        }

                        if (response.success && response.errorCount === 0) {
                            // Empty string is valid output for let()/assignment-style expressions.
                            if (!Object.prototype.hasOwnProperty.call(response, 'processedContent')) {
                                console.warn(`⚠️ Symfony response missing processedContent:`, response);
                                reject(new Error('Symfony response missing processedContent'));
                                return;
                            }

                            resolve({
                                result: response.processedContent,
                                method: 'symfony',
                                insertTraceBuffer: response.insertTraceBuffer || [],
                                forceOverlayRefreshUsed: !!contextWithLegal.force_overlay_refresh,
                                occurrenceCacheStats: response.occurrenceCacheStats || {
                                    hits: 0,
                                    misses: 0
                                }
                            });
                        } else if (response.errorCount > 0 && response.errors) {
                            // Symfony detected an error - extract the error message and context
                            let errorMessage = 'Unknown Symfony error';
                            let contextBefore = '';
                            let contextAfter = '';

                            if (Array.isArray(response.errors) && response.errors.length > 0) {
                                const firstError = response.errors[0];
                                errorMessage = firstError.error || firstError.message || 'Symfony parsing error';
                                // Extract smart context if available
                                contextBefore = firstError.contextBefore || '';
                                contextAfter = firstError.contextAfter || '';
                                Logger.debug('🎯 EXTRACTED SYMFONY CONTEXT:', {
                                    contextBefore: contextBefore,
                                    contextAfter: contextAfter,
                                    hasContext: !!(contextBefore || contextAfter)
                                });
                            } else if (typeof response.errors === 'object') {
                                // Handle errors as object (get first error)
                                const errorKeys = Object.keys(response.errors);
                                if (errorKeys.length > 0) {
                                    const firstError = response.errors[errorKeys[0]];
                                    errorMessage = firstError.error || firstError.message || firstError || 'Symfony parsing error';
                                    // Extract smart context if available
                                    if (typeof firstError === 'object') {
                                        contextBefore = firstError.contextBefore || '';
                                        contextAfter = firstError.contextAfter || '';
                                    }
                                }
                            }
                            reject({
                                authorFriendlyError: errorMessage,
                                contextBefore: contextBefore,
                                contextAfter: contextAfter,
                                method: 'symfony'
                            });
                        } else {
                            reject({
                                error: response.error || 'Unknown Symfony error'
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        reject({
                            error: `Symfony AJAX error: ${error}`
                        });
                    }
                });
            });
        }

        // Profile data, then JavaScript let() variables, then Symfony runtime variables.
        function buildCurrentEvaluationData(templateData) {
            const currentDataForEvaluation = {};

            for (const key in templateData) {
                if (templateData[key] && typeof templateData[key] === 'object' && 'value' in templateData[key]) {
                    currentDataForEvaluation[key] = templateData[key].value;
                } else {
                    currentDataForEvaluation[key] = templateData[key];
                }
            }

            if (window.fields) {
                for (const key in window.fields) {
                    if (window.fields[key] && typeof window.fields[key] === 'object' && 'value' in window.fields[key]) {
                        currentDataForEvaluation[key] = window.fields[key].value;
                    } else if (window.fields[key] !== undefined) {
                        currentDataForEvaluation[key] = window.fields[key];
                    }
                }
            }

            if (window._symphonyRuntimeVars) {
                for (const key in window._symphonyRuntimeVars) {
                    currentDataForEvaluation[key] = window._symphonyRuntimeVars[key];
                }
            }

            return currentDataForEvaluation;
        }

        function expressionBatchKey(storedExpr) {
            return `${storedExpr.startIndex}|${storedExpr.innerExpression}`;
        }

        // Side-effect expressions keep one request each: inserts consume the overlay refresh
        // budget per call, and let()/include ordering must stay sequential.
        function isBatchableExpression(storedExpr) {
            const text = String(storedExpr?.innerExpression || '').trim();
            if (!text || storedExpr.hasSyntaxError || storedExpr.isLetExpression) {
                return false;
            }
            if (/^(let|adaptiveTopic|insert|include|includeOnce|require|requireOnce)\s*\(/i.test(text)) {
                return false;
            }
            // The PHP matcher stops at the first closing brace, so nested braces stay unbatched.
            return !text.includes('}');
        }

        // Evaluates expressions in grouped requests. Returns a Map of results; any expression
        // missing from the Map is evaluated individually by the caller, preserving full diagnostics.
        async function evaluateExpressionsInBatches(expressions, templateData, context) {
            const resultsByKey = new Map();

            if (!window.HOA_CONFIG?.batchExpressionEvaluation) {
                return resultsByKey;
            }

            const batchSize = Math.max(2, Number(window.HOA_CONFIG?.expressionBatchSize || 50));
            const batchable = (expressions || []).filter(isBatchableExpression);
            if (batchable.length < 2) {
                return resultsByKey;
            }

            const separator = `__HOA_EXPR_SEP_${Date.now()}_${Math.random().toString(36).slice(2, 10)}__`;
            let batchedCount = 0;
            let requestCount = 0;

            for (let start = 0; start < batchable.length; start += batchSize) {
                const chunk = batchable.slice(start, start + batchSize);
                const content = chunk.map(e => `{${e.innerExpression}}`).join(separator);

                try {
                    requestCount++;
                    const response = await callSymfonyProcessor(null, templateData, context, content);
                    const parts = String(response.result ?? '').split(separator);

                    if (parts.length !== chunk.length) {
                        Logger.debug(`↩️ Batch returned ${parts.length} slot(s) for ${chunk.length} expression(s); using per-expression evaluation`);
                        continue;
                    }

                    chunk.forEach((storedExpr, idx) => {
                        resultsByKey.set(expressionBatchKey(storedExpr), {
                            success: true,
                            value: parts[idx],
                            method: 'symfony-batch',
                            occurrenceCacheStats: {
                                hits: 0,
                                misses: 0
                            }
                        });
                    });
                    batchedCount += chunk.length;
                } catch (batchError) {
                    // Leave the whole batch to per-expression evaluation so the author still
                    // gets precise error attribution, position data, and auto-fix suggestions.
                    Logger.debug(`↩️ Batch failed; ${chunk.length} expression(s) will be evaluated individually`);
                }
            }

            if (batchedCount > 0) {
                Logger.debug(`⚡ Batched ${batchedCount} expression(s) into ${requestCount} request(s)`);
            }
            return resultsByKey;
        }

        // Helper function for JavaScript evaluation fallback
        function evaluateWithJavaScript(expression, templateData) {
            const evalId = Date.now() + Math.random();

            // 🔧 CRITICAL FIX: Strip outer {} braces if present
            // Expression might come wrapped from evalExpressions: "{expression}"
            // Need to unwrap for JavaScript Function constructor to work correctly
            let unwrappedExpression = expression.trim();
            if (unwrappedExpression.startsWith('{') && unwrappedExpression.endsWith('}')) {
                unwrappedExpression = unwrappedExpression.slice(1, -1).trim();
                console.log(`🔧 Unwrapped expression: "${expression}" → "${unwrappedExpression}"`);
            }

            // Apply quote tolerance preprocessing
            unwrappedExpression = makeQuoteTolerant(unwrappedExpression, templateData);

            // 🛡️ FORMATTER-PROOF: Build variable declarations separately to avoid template literal corruption
            // Create const declarations for all profile fields (e.g., "const city = data.city;")
            const variableDeclarations = Object.keys(templateData)
                .filter(key => {
                    const value = templateData[key];
                    // Exclude variables already destructured in the function
                    if (key === 'association' || key === 'board' || key === 'meeting') {
                        return false;
                    }
                    // Include if it's a primitive value (string, number, boolean) or a simple object
                    return value !== null && value !== undefined && /^[a-zA-Z_$][a-zA-Z0-9_$]*$/.test(key);
                })
                .map(key => 'const ' + key + ' = data.' + key + ';')
                .join('\n                ');

            // Create evaluation context with all template functions
            const evalFunction = new Function('data', `
                const {
                    association = {}, 
                    board = {}, 
                    meeting = {}
                } = data;
                
                ${variableDeclarations}
                
                // Include all template functions
                function upperCase(text) {
                    if (typeof text !== 'string') text = String(text);
                    return text.toUpperCase();
                }
                
                function lowerCase(text) {
                    if (typeof text !== 'string') text = String(text);
                    return text.toLowerCase();
                }
                
                function titleCase(text) {
                    if (typeof text !== 'string') text = String(text);
                    const lowercaseWords = ['a','an','and','as','at','but','by','for','if','in','is','nor','of','on','or','the','to','up','yet','with','from'];
                    const words = text.toLowerCase().split(/(\\s+)/);
                    for (let i = 0; i < words.length; i++) {
                        const word = words[i].trim();
                        if (!word || /^\\s+$/.test(words[i])) continue;
                        if (i === 0 || i === words.length - 1) {
                            words[i] = words[i].charAt(0).toUpperCase() + words[i].slice(1);
                        } else if (!lowercaseWords.includes(word)) {
                            words[i] = words[i].charAt(0).toUpperCase() + words[i].slice(1);
                        }
                    }
                    return words.join('');
                }
                
                // Math functions - Common mathematical operations
                function round(num, precision = 0) {
                    return Math.round(num * Math.pow(10, precision)) / Math.pow(10, precision);
                }
                
                function floor(num) {
                    return Math.floor(num);
                }
                
                function ceil(num) {
                    return Math.ceil(num);
                }
                
                function abs(num) {
                    return Math.abs(num);
                }
                
                function min(a, b) {
                    return Math.min(a, b);
                }
                
                function max(a, b) {
                    return Math.max(a, b);
                }
                
                /**
                 * ifThen() - Clean conditional logic without ternary operator syntax issues
                 * Usage: ifThen(condition, valueIfTrue, valueIfFalse)
                 * Example: ifThen(zip > 94000, "Northern CA", "Southern CA")
                 * Example with default: ifThen(zip > 94000, "Northern CA") - returns "" if false
                 * Supports nesting: ifThen(test1, ifThen(test2, "A", "B"), "C")
                 */
                function ifThen(condition, trueValue, falseValue = '') {
                    return condition ? trueValue : falseValue;
                }

                /**
                 * ifThenElse() - Chained conditional logic with optional final else value
                 * Usage: ifThenElse(cond1, val1, cond2, val2, ..., elseValue)
                 */
                function ifThenElse(...args) {
                    if (!args || args.length < 2) {
                        return '';
                    }
                    const hasElse = (args.length % 2) === 1;
                    const pairLimit = hasElse ? args.length - 1 : args.length;
                    for (let i = 0; i < pairLimit; i += 2) {
                        if (args[i]) {
                            return args[i + 1];
                        }
                    }
                    return hasElse ? args[args.length - 1] : '';
                }
                
                /**
                 * let() - Runtime variable assignment
                 * Usage: let("varName", value)
                 * Example: let("total", 100 + 50)
                 * Creates a variable in window.fields for use in subsequent expressions
                 */
                function let(varName, value) {
                    // Ensure window.fields exists
                    if (!window.fields) {
                        window.fields = {};
                    }
                    
                    Logger.debug('🔧 let() called: varName="' + varName + '", value="' + value + '" (type: ' + typeof value + ')');
                    
                    // Store the variable in window.fields
                    window.fields[varName] = { value: value };
                    
                    Logger.debug('✅ Stored in window.fields:', window.fields[varName]);
                    
                    // Return empty string (variable assignment doesn't produce output)
                    return '';
                }
                
                // -------------------------------------------------------
                // Legal package functions — JS fallbacks
                // These delegate to symfony_expression_processor.php which
                // holds the single LegalPackageResolver source of truth.
                // The functions are synchronous-looking wrappers over a
                // cached async fetch so they can be used inline in templates.
                // -------------------------------------------------------

                // Internal cache: keyed by "type:topicKey:stateAbbr"
                // Persist on window so repeated Test & Debug runs can produce cache hits.
                window._legalCache = window._legalCache || {};
                const _legalCache = window._legalCache;
                if (!window._legalCacheEvalStats) {
                    window._legalCacheEvalStats = { hits: 0, misses: 0 };
                }
                // Synchronous wrapper — returns '' on any failure (graceful)
                function _resolveLegal(type, topicKey, arg1 = '', arg2 = '') {
                    const stateAbbr = (window.fields && window.fields.state_abbr)
                        ? String(window.fields.state_abbr.value ?? window.fields.state_abbr)
                        : '';
                    const country = (window.fields && window.fields.country)
                        ? String(window.fields.country.value ?? window.fields.country)
                        : '';
                    const genCtx = (window && window._createDocGenerationContext) ? window._createDocGenerationContext : {};
                    const forceOverlayRefresh = !!genCtx.force_overlay_refresh;
                    const cacheKey = [
                        type,
                        topicKey,
                        arg1,
                        arg2,
                        stateAbbr,
                        country,
                        String(genCtx.assn_id || ''),
                        String(genCtx.generated_doc_folder || ''),
                        String(genCtx.generation_run_id || ''),
                        String(genCtx.create_ai_enhance_enabled ? '1' : '0'),
                        String(forceOverlayRefresh ? '1' : '0')
                    ].join(':');
                    if (_legalCache[cacheKey] !== undefined) {
                        window._legalCacheEvalStats.hits += 1;
                        return _legalCache[cacheKey];
                    }
                    window._legalCacheEvalStats.misses += 1;

                    // Synchronous XHR to the already-wired Symfony processor.
                    // Sends a minimal single-expression template such as:
                    // {adaptiveTopic("topic/key")}
                    try {
                        const xhr = new XMLHttpRequest();
                        xhr.open('POST', '<?php echo $url_symfony_processor; ?>', false); // false = synchronous
                        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                        let expr = type + '("' + topicKey.replace(/"/g, '\\"') + '"';
                        if (arg1) {
                            expr += ', "' + String(arg1).replace(/"/g, '\\"') + '"';
                            if (arg2) {
                                expr += ', "' + String(arg2).replace(/"/g, '\\"') + '"';
                            }
                        }
                        expr += ')';
                        const body = 'action=processTemplate'
                            + '&content=' + encodeURIComponent('{' + expr + '}')
                            + '&variables[state_abbr]=' + encodeURIComponent(stateAbbr)
                            + '&variables[country]=' + encodeURIComponent(country)
                            + '&context[assn_id]=' + encodeURIComponent(String(genCtx.assn_id || ''))
                            + '&context[generated_doc_folder]=' + encodeURIComponent(String(genCtx.generated_doc_folder || ''))
                            + '&context[generation_run_id]=' + encodeURIComponent(String(genCtx.generation_run_id || ''))
                            + '&context[mode]=' + encodeURIComponent(String(genCtx.mode || ''))
                            + '&context[create_ai_enhance_enabled]=' + encodeURIComponent(genCtx.create_ai_enhance_enabled ? '1' : '0')
                            + '&context[is_author_mode_test_publish]=' + encodeURIComponent(genCtx.is_author_mode_test_publish ? '1' : '0')
                            + '&context[force_overlay_refresh]=' + encodeURIComponent(forceOverlayRefresh ? '1' : '0')
                            // Critical UX guard: sync fallback calls block the UI thread.
                            // Disable live AI overlay in this path to prevent spinner freezes.
                            + '&context[disable_ai_overlay]=' + encodeURIComponent('1')
                            + '&context[legal_fallback_call]=1';
                        xhr.send(body);
                        if (xhr.status === 200) {
                            const resp = JSON.parse(xhr.responseText);
                            const resolved = resp.processedContent ?? '';
                            _legalCache[cacheKey] = resolved;
                            return resolved;
                        }
                    } catch (e) {
                        console.warn('insert JS fallback XHR failed:', e);
                    }
                    _legalCache[cacheKey] = '';
                    return '';
                }

                function adaptiveTopic(topicKey) {
                    return _resolveLegal('adaptiveTopic', topicKey);
                }

                function legalExists(topicKey) {
                    const resolved = _resolveLegal('legalExists', topicKey);
                    return resolved === 'true' || resolved === '1' || resolved === true;
                }

                function legalVersion(topicKey) {
                    return _resolveLegal('legalVersion', topicKey);
                }

                function numberToWords(num) {
                    num = Number(num);
                    if (num === 0) return 'zero';
                    const belowTwenty = ['one','two','three','four','five','six','seven','eight','nine','ten','eleven','twelve','thirteen','fourteen','fifteen','sixteen','seventeen','eighteen','nineteen'];
                    const tens = ['twenty','thirty','forty','fifty','sixty','seventy','eighty','ninety'];
                    function helper(n) {
                        if (n === 0) return '';
                        else if (n < 20) return belowTwenty[n - 1] + ' ';
                        else if (n < 100) return tens[Math.floor(n / 10) - 2] + ' ' + helper(n % 10);
                        else return belowTwenty[Math.floor(n / 100) - 1] + ' hundred ' + helper(n % 100);
                    }
                    let result = '';
                    let thousandCounter = 0;
                    while (num > 0) {
                        if (num % 1000 !== 0) {
                            result = helper(num % 1000) + (['', 'thousand', 'million', 'billion', 'trillion'][thousandCounter] || '') + ' ' + result;
                        }
                        num = Math.floor(num / 1000);
                        thousandCounter++;
                    }
                    return result.trim();
                }
                
                function yearsSince(year) {
                    if (typeof year === "string" && data[year]) year = Number(data[year]);
                    return new Date().getFullYear() - Number(year);
                }
                
                function pluralize(num, word) {
                    return num > 1 ? word + "s" : word;
                }
                
                function objJoined(fieldNameOrObj, divider = ', ') {
                    let obj = fieldNameOrObj;
                    
                    // If it's a string (field name), look up the field's options
                    if (typeof fieldNameOrObj === 'string') {
                        const field = data[fieldNameOrObj];
                        if (field && typeof field === 'object') {
                            obj = field;
                        } else {
                            return "[No items selected]";
                        }
                    }
                    
                    // Collect selected items
                    const selected = [];
                    for (const key in obj) {
                        if (obj[key] === true) {
                            selected.push(key);
                        }
                    }
                    
                    return selected.length > 0 ? selected.join(divider) : "[Nothing selected from list of items]";
                }
                
                function commafy(num) {
                    if (typeof num !== 'number') num = Number(num);
                    if (isNaN(num)) return num;
                    return num.toLocaleString('en-US', { maximumFractionDigits: 0 });
                }
                
                function monthify(n, spelled = false) {
                    // Convert to 1-12 range using modulo arithmetic
                    // Handle 0 and negative numbers by adding 12 until positive
                    let monthNum = Number(n);
                    while (monthNum <= 0) {
                        monthNum += 12;
                    }
                    monthNum = ((monthNum - 1) % 12) + 1;
                    
                    if (!spelled) {
                        return monthNum;
                    }
                    
                    const months = ['January', 'February', 'March', 'April', 'May', 'June',
                                    'July', 'August', 'September', 'October', 'November', 'December'];
                    return months[monthNum - 1];
                }
                
                function monthNum(month) {
                    // Convert month name to number (1-12)
                    const months = ['january', 'february', 'march', 'april', 'may', 'june',
                                    'july', 'august', 'september', 'october', 'november', 'december'];
                    const monthLower = String(month).toLowerCase().trim();
                    const index = months.indexOf(monthLower);
                    return index !== -1 ? index + 1 : null;
                }
                
                // Validation functions for form errCheck
                function requireFieldLength(fieldValue, minsize, emsg = "This field is required.") {
                    const value = fieldValue || "";
                    return String(value).length >= minsize ? "" : emsg;
                }
                
                function requireFieldMin(fieldValue, minval, emsg = "This value must be at least " + minval + ".") {
                    const value = fieldValue || "";
                    const numValue = Number(value);
                    return (value && !isNaN(numValue) && numValue >= minval) ? "" : emsg;
                }
                
                function requireFieldRange(fieldValue, minval, maxval, emsg = "This value must be between " + minval + " and " + maxval + ".") {
                    const value = fieldValue || "";
                    const numValue = Number(value);
                    return (value && !isNaN(numValue) && numValue >= minval && numValue <= maxval) ? "" : emsg;
                }
                
                return ${unwrappedExpression};
            `);

            try {
                const result = evalFunction(templateData);

                // 🚨 CRITICAL: Check for undefined results that indicate missing variables
                if (result === undefined) {
                    const undefinedVariableError = new Error(`Variable not found in expression: "${Logger.truncate(unwrappedExpression)}". Check that all variable names are spelled correctly and exist in your profile.`);
                    Logger.debug(`❌ JS Eval ${evalId}: Undefined variable in "${Logger.truncate(unwrappedExpression)}" → "${Logger.truncate(undefinedVariableError.message)}"`);
                    throw undefinedVariableError;
                }

                // Only log successful evaluations when verbose is enabled
                if (window.HOA_CONFIG?.verbose) {
                    Logger.debug(`✅ JS Eval ${evalId}: Success for "${unwrappedExpression}" → "${result}" (type: ${typeof result})`);
                    Logger.debug(`🔍 JS Eval ${evalId}: Template data keys:`, Object.keys(templateData));
                }
                return result;
            } catch (error) {
                Logger.debug(`❌ JS Eval ${evalId}: Error for "${Logger.truncate(unwrappedExpression)}" → "${Logger.truncate(error.message)}"`);
                throw error;
            }
        }

        // Helper function to get profile data for expression evaluation
        function getProfileDataForExpressions() {
            const profileData = {};

            // Extract data from Vue.js form fields
            if (typeof hoaProfileApp !== 'undefined' && hoaProfileApp.fields) {
                for (const fieldName in hoaProfileApp.fields) {
                    const field = hoaProfileApp.fields[fieldName];
                    profileData[fieldName] = field.value || '';
                }
            }

            // Add calculated fields
            const currentYear = new Date().getFullYear();
            if (profileData.yr_assn) {
                profileData.years_since_formation = currentYear - parseInt(profileData.yr_assn);
            }

            return profileData;
        }

        // 🎯 SYNCHRONOUS WRAPPER for backward compatibility
        // Used in Vue.js contexts where async/await is not easily supported
        function evalExpressionsSync(fld, itemBeingChecked, text) {
            // Only log in developer mode to avoid console noise for normal users
            if (typeof isDeveloperMode !== 'undefined' && isDeveloperMode) {
                Logger.debug('⚠️ Using synchronous wrapper - falling back to JavaScript evaluation only');
            }

            // For synchronous calls, use only JavaScript evaluation (no Symfony)
            text = text ?? "";
            let result = text;

            // Simple expression replacement using JavaScript only
            const expressionPattern = /\{([^{}]+)\}/g;
            const templateData = (typeof fields !== 'undefined' && fields !== null) ? fields : {};

            // Convert fields object to simple key-value pairs
            // For checkbox fields, preserve the options object
            const dataForEvaluation = {};
            for (const key in templateData) {
                if (templateData[key] && typeof templateData[key] === 'object' && 'value' in templateData[key]) {
                    // Check if this is a CHECKBOX field with options (not select/radio)
                    if (templateData[key].type === 'checkbox' && templateData[key].options && typeof templateData[key].options === 'object') {
                        // For checkbox fields, pass the options object (not the value)
                        dataForEvaluation[key] = templateData[key].options;
                    } else {
                        // For regular fields (including select, radio, text, etc.), pass the value
                        dataForEvaluation[key] = templateData[key].value;
                    }
                } else {
                    dataForEvaluation[key] = templateData[key];
                }
            }

            // Replace expressions
            result = result.replace(expressionPattern, (match, expression) => {
                try {
                    const value = evaluateWithJavaScript(expression.trim(), dataForEvaluation);
                    // Only log successful evaluations when verbose is enabled
                    if (window.HOA_CONFIG?.verbose) {
                        Logger.debug(`🔍 Expression "${expression}" evaluated to:`, value, `(type: ${typeof value})`);
                    }
                    return value !== null && value !== undefined ? String(value) : match;
                } catch (error) {
                    console.warn(`Sync evaluation failed for "${Logger.truncate(expression)}":`, error);
                    return match; // Keep original expression on error
                }
            });

            return result;
        }

        async function resolveExpressions(text) {
            result = await evalExpressions(null, "substitution expression", text);
            return result;
        }

        // Shared HTML escaping for every page this entry point loads (edit.php, publish.php, ...); define it only here.
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Depth (1-6) of the nearest ATX heading before offset in fullText, or 0 if none.
        // adaptiveTopic() is always evaluated as an isolated single-expression server call (see
        // callSymfonyProcessor), so this must be computed here and sent as context.heading_level_in_effect;
        // the server has no surrounding document text to detect it from. Mirrors PHP's
        // TemplateExpressionHandler::headingLevelBeforeOffset().
        function headingLevelBeforeOffset(fullText, offset) {
            if (!fullText || !(offset > 0)) return 0;
            let level = 0;
            let running = 0;
            let inFence = false;
            const lines = String(fullText).split(/\r\n|\n|\r/);
            for (const line of lines) {
                if (running >= offset) break;
                const trimmed = line.replace(/^\s+/, '');
                if (trimmed.startsWith('```') || trimmed.startsWith('~~~')) {
                    inFence = !inFence;
                } else if (!inFence) {
                    const m = trimmed.match(/^(#{1,6})\s+\S/);
                    if (m) level = m[1].length;
                }
                running += line.length + 1;
            }
            return level;
        }

        // 🔔 NOTE: showUnclosedExpressionNotification() is now defined in edit.php
        // (profiler_form.php loads edit.php, so the function is globally available)

        // 🎯 MAIN EVALUATION FUNCTION (Unified Option A+ Hybrid)
        // Uses unified evaluation that prioritizes Symfony for superior error messages
        //
        // 📝 AUTHOR OPERATOR GUIDANCE:
        // Use '+' for string concatenation in ALL templates - the system handles conversion:
        //   • Symfony (primary): Smart conversion + → ~ for strings, preserves + for math
        //   • JavaScript (fallback): Native + operator works for both strings and math
        //   • Result: Consistent behavior across both evaluation levels
        // Falls back to JavaScript when needed
        async function evalExpressions(fld, itemBeingChecked, text, live = false) {
            text = text ?? ""; // Ensure text exists
            window._legalCacheEvalStats = {
                hits: 0,
                misses: 0
            };

            function updateGenerationProgressStatus(message) {
                try {
                    const statusCtx = window._genStatusContext || null;

                    // Debug popup status window (when enabled)
                    if (statusCtx && !statusCtx.isAuthorModeTestPublish && statusCtx.docWindow && !statusCtx.docWindow.closed) {
                        statusCtx.docWindow.document.getElementById('genStatus').innerHTML = message;
                    }

                    // Normal-mode in-page status banner shown to users
                    const topStatus = document.getElementById('pubGenErrMsgTop');
                    const bottomStatus = document.getElementById('pubGenErrMsg');
                    if (!String(message || '').trim()) {
                        if (topStatus) {
                            topStatus.innerHTML = '';
                            topStatus.style.display = 'none';
                        }
                        if (bottomStatus) {
                            bottomStatus.innerHTML = '';
                            bottomStatus.style.display = 'none';
                        }
                        return;
                    }

                    const processingMsg = `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${message}</span>`;
                    if (topStatus) {
                        topStatus.style.display = '';
                        topStatus.innerHTML = processingMsg;
                    }
                    if (bottomStatus) {
                        bottomStatus.style.display = '';
                        bottomStatus.innerHTML = processingMsg;
                    }
                } catch (statusErr) {
                    console.warn('Could not update generation progress status:', statusErr);
                }
            }

            // 🔒 Protect fenced code blocks (``` ... ```) from expression evaluation.
            // R chunks like ```{r ...} and inline code may contain {braces} that must NOT
            // be evaluated as template expressions.
            let fencedCodeBlocks = [];
            const hasFencedCode = /```[\s\S]*?```/.test(text);
            if (hasFencedCode) {
                const fenceRegex = /```[\s\S]*?```/g;
                let fenceMatch;
                let fenceIdx = 0;
                // Reset lastIndex before looping
                fenceRegex.lastIndex = 0;
                const fenceCopy = text;
                const fencePlaceholders = [];
                let fResult;
                while ((fResult = fenceRegex.exec(fenceCopy)) !== null) {
                    const fp = `__FENCED_CODE_${fenceIdx}__`;
                    fencePlaceholders.push({
                        placeholder: fp,
                        original: fResult[0]
                    });
                    fenceIdx++;
                }
                for (const item of fencePlaceholders) {
                    fencedCodeBlocks.push(item);
                    text = text.replace(item.original, item.placeholder);
                }
                if (fencedCodeBlocks.length > 0) {
                    console.log(`🔒 evalExpressions: Protected ${fencedCodeBlocks.length} fenced code block(s) from evaluation`);
                }
            }

            // � CRITICAL FIX: Protect include patterns from evaluation
            // Include patterns should be processed by genDoc2's pattern matching, not expression evaluation
            let includePatterns = [];
            const hasIncludePatterns = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/.test(text);

            if (hasIncludePatterns) {
                const includeRegex = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/g;
                let match;
                let placeholderIndex = 0;

                while ((match = includeRegex.exec(text)) !== null) {
                    const placeholder = `__INCLUDE_PLACEHOLDER_${placeholderIndex}__`;
                    includePatterns.push({
                        placeholder,
                        original: match[0],
                        index: match.index
                    });
                    text = text.replace(match[0], placeholder);
                    placeholderIndex++;
                }

                if (includePatterns.length > 0) {
                    console.log(`🔧 evalExpressions: Protected ${includePatterns.length} include patterns from evaluation`);
                }
            }

            // �🚨 INFINITE LOOP DETECTOR: Track evaluation calls to detect runaway recursion
            // ALWAYS reset timer for each new evaluation (prevents stale timestamp)
            if (!window._evalCallCount || window._evalCallCount === 0) {
                window._evalCallCount = 0;
                window._evalCallStartTime = Date.now();
            }
            window._evalCallCount++;

            const MAX_EVAL_CALLS = 50; // Maximum evaluations before breaking infinite loop
            const MAX_EVAL_TIME = (window.HOA_CONFIG?.maxDocEvalTimeSecs || 240) * 1000; // Convert seconds to milliseconds

            // 🔄 TIMER RESET FUNCTION: Call this when evaluation is paused (e.g., for error dialogs)
            // Prevents false timeout errors when scan is interrupted
            window.resetEvaluationTimer = function() {
                console.log("🔄 Resetting evaluation timer (was paused for dialog)");
                window._evalCallStartTime = Date.now();
                window._evalCallCount = 0;
            };

            if (window._evalCallCount > MAX_EVAL_CALLS) {
                console.error(`🚨 INFINITE LOOP DETECTED: evalExpressions called ${window._evalCallCount} times!`);
                console.error(`🚨 Breaking infinite loop. This is likely due to let() expressions triggering re-evaluation.`);
                window._evalCallCount = 0; // Reset for next test
                throw new Error(`Infinite evaluation loop detected after ${MAX_EVAL_CALLS} calls. Check let() expressions in calculated_values.md.`);
            }

            if (Date.now() - window._evalCallStartTime > MAX_EVAL_TIME) {
                console.error(`🚨 TIMEOUT: Evaluation took longer than ${MAX_EVAL_TIME}ms`);
                window._evalCallCount = 0;
                throw new Error(`Evaluation timeout after ${MAX_EVAL_TIME}ms`);
            }

            if (text.includes('{')) {
                const braceMatches = text.match(/\{[^}]*\}/g);
                Logger.debug(`🔍 Found ${braceMatches ? braceMatches.length : 0} brace patterns:`, braceMatches ? braceMatches.slice(0, 5) : 'none');
            }

            // Preserve existing errors from processing file 'include' - don't reset if include errors exist
            const startingErrorCount = genErrNum || 0;
            if (genErrNum === 0) {
                genErrors = [];
            }

            // Template expression pattern: {expression} - handle nested braces with balanced parsing
            Logger.debug("🔍 Using balanced bracket parser to find expressions");

            // Parse expressions with proper balanced bracket handling
            function parseBalancedExpressions(text) {
                const expressions = [];
                const debugLog = []; // Track all { } patterns found
                const nonEvaluatedMarkers = ['formline']; // Markers consumed by downstream formatting (facelift) and must bypass expression evaluation
                let i = 0;
                let totalBracesFound = 0;

                while (i < text.length) {
                    if (text[i] === '{') {
                        totalBracesFound++;
                        const startIndex = i;
                        const contextBefore = text.substring(Math.max(0, startIndex - 20), startIndex);

                        // ✅ FILTER OUT MARKDOWN SYNTAX: if '{' follows ')' or ']',
                        // skip only when it actually looks like markdown/Pandoc
                        // options (e.g., ){width=50%} or ]{#id}), not real template
                        // expressions like ){ifThenElse(...)}.
                        if (startIndex > 0 && (text[startIndex - 1] === ')' || text[startIndex - 1] === ']')) {
                            const quickClose = text.indexOf('}', startIndex);
                            const innerQuick = quickClose > startIndex ?
                                text.substring(startIndex + 1, quickClose).trim() :
                                '';
                            const optionToken = '(?:[a-zA-Z_][\\w.-]*\\s*=\\s*[^\\s]+|\\.[a-zA-Z_][\\w-]*|#[a-zA-Z_][\\w-]*)';
                            const looksLikeMarkdownOptions = innerQuick.length > 0 &&
                                new RegExp(`^${optionToken}(\\s+${optionToken})*$`).test(innerQuick);

                            if (looksLikeMarkdownOptions) {
                                const preview = text.substring(startIndex, Math.min(text.length, startIndex + 30));
                                debugLog.push({
                                    type: 'SKIPPED_MARKDOWN',
                                    pos: startIndex,
                                    preview,
                                    reason: 'markdown options after ) or ]'
                                });
                                Logger.debug(`🔗 SKIPPING: Found markdown attribute syntax at position ${startIndex}: ${text.substring(Math.max(0, startIndex - 10), startIndex + 20)}`);
                                // Skip to the closing brace
                                i = quickClose >= 0 ? quickClose + 1 : i + 1;
                                continue;
                            }
                        }

                        // ✅ FILTER OUT PANDOC ATTRIBUTES: Check if content starts with # or . (ID or class attributes)
                        // - ### Header{#id} = header with ID
                        // - Text{.class} = span with class
                        // - {#id .class} = standalone attributes
                        const nextChar = text[startIndex + 1];
                        if (nextChar === '#' || nextChar === '.') {
                            const preview = text.substring(startIndex, Math.min(text.length, startIndex + 30));
                            debugLog.push({
                                type: 'SKIPPED_PANDOC',
                                pos: startIndex,
                                preview,
                                reason: 'starts with # or .'
                            });
                            Logger.debug(`🏷️ SKIPPING: Found Pandoc attribute syntax at position ${startIndex}: ${text.substring(Math.max(0, startIndex - 10), startIndex + 20)}`);
                            // Skip to the closing brace
                            let skipTo = text.indexOf('}', startIndex);
                            i = skipTo >= 0 ? skipTo + 1 : i + 1;
                            continue;
                        }

                        // 🎨 FACELIFT STYLE MARKERS: {style: ...} or {style ...}
                        const styleSlice = text.substring(startIndex, Math.min(text.length, startIndex + 400));
                        const styleMatch = styleSlice.match(/^\{\s*style\s*:?-?\s*([^}]*)\}/i);
                        if (styleMatch) {
                            const matchText = styleMatch[0];
                            const matchLen = matchText.length;
                            const styleBody = styleMatch[1] || '';

                            const allowedKeys = new Set(['align', 'size', 'weight', 'style', 'font', 'color', 'lineheight', 'offset']);
                            const isFormatOverride = (k) => /^(html|pdf|docx)\.(align|size|weight|style|font|color|lineheight|offset)$/.test(k);
                            const problems = [];
                            const rawParts = styleBody.split(/;|\s+/).map(p => p.trim()).filter(p => p.length > 0);
                            rawParts.forEach(part => {
                                if (!part.includes('=')) {
                                    problems.push(`Missing '=' in "${part}"`);
                                    return;
                                }
                                const kv = part.split('=');
                                const key = (kv[0] || '').trim();
                                const val = (kv.slice(1).join('=') || '').trim();
                                if (!key) {
                                    problems.push('Empty style key');
                                    return;
                                }
                                if (!allowedKeys.has(key) && !isFormatOverride(key)) {
                                    problems.push(`Unknown style key "${key}"`);
                                }
                                if (!val) {
                                    problems.push(`Empty value for "${key}"`);
                                }
                            });

                            if (problems.length > 0) {
                                const errMsg = `Invalid style spec: ${problems[0]}`;
                                genErrNum++;
                                const errObj = {
                                    full: matchText,
                                    expression: styleBody,
                                    index: startIndex,
                                    error: errMsg,
                                    isBlockingError: false,
                                    errorType: 'style_syntax',
                                    canAutoFix: false,
                                    startPosition: startIndex,
                                    endPosition: startIndex + matchLen,
                                    contextBefore: text.substring(Math.max(0, startIndex - 30), startIndex),
                                    contextAfter: text.substring(startIndex + matchLen, startIndex + matchLen + 30)
                                };
                                genErrors[genErrNum] = errObj;
                                expressions.push(errObj);
                                debugLog.push({
                                    type: 'STYLE_ERROR',
                                    pos: startIndex,
                                    preview: matchText.substring(0, 50),
                                    reason: errMsg
                                });
                                i += matchLen;
                                continue;
                            }

                            debugLog.push({
                                type: 'SKIPPED_STYLE',
                                pos: startIndex,
                                preview: matchText.substring(0, 50),
                                reason: 'facelift style marker'
                            });
                            i += matchLen;
                            continue;
                        }

                        let braceCount = 1;
                        i++; // Move past the opening brace

                        // ✅ NO SIZE LIMIT: Scan to document end to support large valid expressions (multi-paragraph conditionals)
                        // Valid expressions can contain literal \n\n strings and span template source lines

                        while (i < text.length && braceCount > 0) {
                            if (text[i] === '{') {
                                braceCount++;
                            } else if (text[i] === '}') {
                                braceCount--;
                            }
                            i++;
                        }

                        if (braceCount === 0) {
                            // Found a complete balanced expression (not a markdown image option)
                            const fullMatch = text.substring(startIndex, i);
                            const expression = text.substring(startIndex + 1, i - 1);
                            const expressionTrim = expression.trim();

                            // ✅ FILTER OUT STANDALONE MARKDOWN ATTRIBUTE BLOCKS
                            // Some formatters split image/link attributes onto a new line, e.g.:
                            //   ![...](...)
                            //   {position=float-right width=45%}
                            // Treat these as markdown options, not template expressions.
                            const isStandaloneMarkdownOptions = (() => {
                                // Do not suppress real template expressions/functions.
                                if (/[(){}]/.test(expressionTrim)) return false;
                                if (/\b(ifThen|let|include|includeOnce|require|requireOnce)\b/i.test(expressionTrim)) return false;

                                // Markdown/Pandoc option tokens can be key=value and/or class/id shorthand.
                                // Examples: width=50px height=1px .inline-icon #my-id
                                const optionToken = '(?:[a-zA-Z_][\\w.-]*\\s*=\\s*[^\\s]+|\\.[a-zA-Z_][\\w-]*|#[a-zA-Z_][\\w-]*)';
                                return new RegExp(`^${optionToken}(\\s+${optionToken})*$`).test(expressionTrim);
                            })();

                            if (isStandaloneMarkdownOptions) {
                                debugLog.push({
                                    type: 'SKIPPED_MD_OPTIONS',
                                    pos: startIndex,
                                    preview: fullMatch.substring(0, 80),
                                    reason: 'standalone markdown options block'
                                });
                                continue;
                            }

                            // 🚫 NON-EVAL MARKERS (e.g., {formline ...}) – keep in document but skip evaluation
                            const exprTrim = expressionTrim.toLowerCase();
                            if (nonEvaluatedMarkers.some(k => exprTrim.startsWith(k))) {
                                debugLog.push({
                                    type: 'SKIPPED_NON_EVAL',
                                    pos: startIndex,
                                    preview: fullMatch.substring(0, 80),
                                    reason: 'non-evaluated marker'
                                });
                                continue;
                            }

                            debugLog.push({
                                type: 'KEPT',
                                pos: startIndex,
                                preview: fullMatch.substring(0, 50)
                            });

                            expressions.push({
                                full: fullMatch,
                                expression: expression,
                                index: startIndex
                            });
                        } else if (braceCount > 0) {
                            // 🚨 UNCLOSED EXPRESSION: Scanned to document end without finding closing brace
                            // Too large to fix in Test & Debug - must fix in main editor
                            const malformedText = text.substring(startIndex, i);
                            const preview = malformedText.substring(0, 200); // First 200 chars for notification

                            // Calculate line number for error location
                            const textBeforeError = text.substring(0, startIndex);
                            const lineNumber = (textBeforeError.match(/\n/g) || []).length + 1;

                            const errorMsg = `Unclosed expression starting at line ${lineNumber} - reached end of document without finding closing brace`;

                            console.error(`🚨 ${errorMsg}`);
                            console.error(`📝 Preview (first 200 chars): "${preview}..."`);

                            // Report as blocking error that cannot be fixed in debugger
                            genErrNum++;
                            genErrors.push({
                                full: malformedText,
                                expression: malformedText.substring(1),
                                index: startIndex,
                                error: errorMsg,
                                isBlockingError: true,
                                errorType: 'unclosed_expression',
                                canAutoFix: false,
                                cannotFixInDebugger: true, // 🔑 Special flag: must fix in main editor
                                lineNumber: lineNumber,
                                preview: preview
                            });

                            // 🔑 CRITICAL: Add to expressions array so it appears in UI
                            expressions.push({
                                full: malformedText,
                                expression: malformedText.substring(1),
                                index: startIndex,
                                isSyntaxError: true,
                                syntaxErrorType: 'unclosed_expression',
                                canAutoFix: false,
                                cannotFixInDebugger: true,
                                lineNumber: lineNumber,
                                preview: preview,
                                isBlockingError: true
                            });

                            debugLog.push({
                                type: 'BLOCKING_ERROR',
                                pos: startIndex,
                                preview: preview,
                                reason: errorMsg
                            });
                        }
                    } else {
                        i++;
                    }
                }

                // 🐛 DEBUG: Log summary of what was found/filtered
                Logger.debug(`📊 BALANCED PARSER SUMMARY:`);
                Logger.debug(`   Total { braces found: ${totalBracesFound}`);
                Logger.debug(`   Expressions kept: ${expressions.length}`);
                Logger.debug(`   Filtered out: ${debugLog.filter(d => d.type.startsWith('SKIPPED')).length}`);

                // Show first 10 of each type
                const kept = debugLog.filter(d => d.type === 'KEPT').slice(0, 10);
                const skippedMD = debugLog.filter(d => d.type === 'SKIPPED_MARKDOWN').slice(0, 5);
                const skippedPandoc = debugLog.filter(d => d.type === 'SKIPPED_PANDOC').slice(0, 5);

                if (kept.length > 0) {
                    Logger.debug(`   First ${kept.length} kept expressions:`, kept.map(d => `${d.pos}:${d.preview}`));
                }
                if (skippedMD.length > 0) {
                    Logger.debug(`   Skipped markdown (${skippedMD.length}):`, skippedMD.map(d => `${d.pos}:${d.preview}`));
                }
                if (skippedPandoc.length > 0) {
                    Logger.debug(`   Skipped Pandoc (${skippedPandoc.length}):`, skippedPandoc.map(d => `${d.pos}:${d.preview}`));
                }

                // 🐛 DEBUG: Compare with simple regex patterns to find what we're missing
                // Silence missed-pattern diagnostics when style markers are stripped

                Logger.debug(`🔍 Balanced parser found ${expressions.length} expressions (after filtering markdown image options)`);
                return expressions;
            }

            // 🔍 SYNTAX ERROR DETECTION: Find orphaned opening braces (missing closing brace)
            // These are expressions that started but never completed - common author mistakes
            function findOrphanedExpressions(text, validExpressions) {
                const orphans = [];
                const validPositions = new Set(validExpressions.map(e => e.index));

                for (let i = 0; i < text.length; i++) {
                    if (text[i] === '{' && !validPositions.has(i)) {
                        // Found an opening brace that's not part of a valid expression
                        // Check if it looks like a template expression (not markdown or other syntax)

                        // Skip if it's a markdown image: ![text](url){...}
                        if (i > 0 && text[i - 1] === ')') continue;

                        // Skip if it's a Pandoc attribute: # Heading{#id}
                        const beforeContext = text.substring(Math.max(0, i - 50), i);
                        if (beforeContext.match(/[#]+[^{]*$/)) continue; // After heading markers

                        // This looks like an orphaned template expression
                        // Scan to document end to find closing brace (no size or newline limits)
                        let endPos = i + 1;
                        let braceDepth = 1;

                        // Track if we're inside quotes to handle braces in strings correctly
                        let inString = false;
                        let stringChar = null;

                        while (endPos < text.length && braceDepth > 0) {
                            const char = text[endPos];
                            const prevChar = endPos > 0 ? text[endPos - 1] : '';

                            // Handle quoted strings (don't count braces inside strings)
                            if ((char === '"' || char === "'") && prevChar !== '\\') {
                                if (!inString) {
                                    inString = true;
                                    stringChar = char;
                                } else if (char === stringChar) {
                                    inString = false;
                                    stringChar = null;
                                }
                            }

                            // Only count braces outside of strings
                            if (!inString) {
                                if (char === '{') braceDepth++;
                                else if (char === '}') braceDepth--;
                            }

                            endPos++;
                        }

                        // If we didn't find a closing brace, this is an unclosed expression
                        if (braceDepth > 0) {
                            const orphanText = text.substring(i, endPos);
                            const preview = orphanText.substring(0, 200);

                            // Calculate line number
                            const textBeforeError = text.substring(0, i);
                            const lineNumber = (textBeforeError.match(/\n/g) || []).length + 1;

                            orphans.push({
                                full: orphanText,
                                expression: orphanText.substring(1), // Remove opening {
                                index: i,
                                isSyntaxError: true,
                                syntaxErrorType: 'missing_closing_brace',
                                canAutoFix: false,
                                hasQuickFix: false,
                                cannotFixInDebugger: true, // Must fix in main editor
                                lineNumber: lineNumber,
                                preview: preview
                            });
                            Logger.debug(`🔍 Found orphaned expression at line ${lineNumber}, position ${i}: "${preview}..."`);
                        }
                    }
                }

                return orphans;
            }

            // Find all expressions using balanced parsing
            // 🆕 NEW ARCHITECTURE: Only parse let() expressions initially
            // Regular expressions will be parsed AFTER let() removal for stable positions
            const allExpressions = parseBalancedExpressions(text);

            // 🔍 ADD SYNTAX ERROR DETECTION: Find expressions with missing closing braces
            const orphanedExpressions = findOrphanedExpressions(text, allExpressions);
            if (orphanedExpressions.length > 0) {
                console.log(`🚨 Found ${orphanedExpressions.length} orphaned expression(s) with missing closing braces`);
                console.log(`⚠️ These are BLOCKING ERRORS - fixing them may reveal additional hidden errors`);
                // Mark as blocking errors
                orphanedExpressions.forEach(expr => {
                    expr.isBlockingError = true;
                    expr.blockingReason = 'Incomplete expression prevents evaluation of nested content';
                });
                // Add them to the expression list so they get evaluated and flagged as errors
                allExpressions.push(...orphanedExpressions);
            }

            const letExpressions = allExpressions.filter(e => e.expression.trim().startsWith('let('));

            Logger.debug(`�� NEW ARCHITECTURE: Found ${letExpressions.length} let() expressions (will parse others after removal)`);

            // 🎯 CRITICAL FIX: Build evalExpressionsArray from ALL expressions in ORIGINAL text
            // This ensures positions are valid for editor content (which still has let())
            Logger.debug(`📊 Total expressions found: ${allExpressions.length} (including ${letExpressions.length} let())`);

            // 🔍 VALIDATE EXPRESSIONS FOR SYNTAX ERRORS
            // Check each expression for unmatched quotes, parentheses, etc.
            // Add syntax error markers for expressions that will fail to parse
            // 🔧 SYNTAX CHECK DISABLED: The parenthesis/quote checker produces too many false positives
            // when expressions use string concatenation with + operator (e.g., "text" + var + "more")
            // The evaluator will catch real syntax errors anyway, so this pre-check is not needed.
            /*
            for (const expr of allExpressions) {
                if (expr.isSyntaxError) continue; // Already marked as syntax error

                // Check for unmatched quotes and parentheses INSIDE the expression
                const exprContent = expr.expression;
                let parenCount = 0;
                let inString = false;
                let stringChar = null;
                let lastChar = '';

                for (let i = 0; i < exprContent.length; i++) {
                    const char = exprContent[i];

                    // Handle string delimiters (not escaped)
                    if ((char === '"' || char === "'") && lastChar !== '\\') {
                        if (!inString) {
                            inString = true;
                            stringChar = char;
                        } else if (char === stringChar) {
                            inString = false;
                            stringChar = null;
                        }
                    }

                    // Count parentheses outside of strings
                    if (!inString) {
                        if (char === '(') parenCount++;
                        else if (char === ')') parenCount--;
                    }

                    lastChar = char;
                }

                // Mark expression as having syntax error if unmatched
                if (parenCount !== 0) {
                    expr.hasSyntaxError = true;
                    expr.syntaxErrorType = parenCount > 0 ? 'missing_closing_paren' : 'extra_closing_paren';
                    console.log(`🚨 Syntax error detected in expression at position ${expr.index}: ${expr.syntaxErrorType}`);
                    console.log(`   Expression: "${expr.expression.substring(0, 80)}..."`);
                }

                if (inString) {
                    expr.hasSyntaxError = true;
                    expr.syntaxErrorType = 'unmatched_quotes';
                    console.log(`🚨 Syntax error detected in expression at position ${expr.index}: unmatched quotes`);
                    console.log(`   Expression: "${expr.expression.substring(0, 80)}..."`);
                }
            }
            */

            window.evalExpressionsArray = [];
            for (const expr of allExpressions) {
                // Check if this is a let() expression - need to handle potential whitespace and braces
                const cleanExpr = expr.expression.trim().replace(/^\{|\}$/g, '');
                const isLet = cleanExpr.startsWith('let(');

                window.evalExpressionsArray.push({
                    innerExpression: expr.expression,
                    fullMatch: expr.full,
                    startIndex: expr.index, // 🔑 Position in ORIGINAL text (before let() removal)
                    hasSyntaxError: expr.hasSyntaxError || false,
                    syntaxErrorType: expr.syntaxErrorType || null,
                    endIndex: expr.index + expr.full.length,
                    isComplete: true,
                    evaluatedResult: null,
                    isLetExpression: isLet,
                    // 🚨 PROGRESSIVE ERROR DISCOVERY: Preserve blocking error flag
                    isBlockingError: expr.isBlockingError || false,
                    blockingReason: expr.blockingReason || null,
                    // 🔔 UNCLOSED EXPRESSION: Preserve special flags for editor navigation
                    cannotFixInDebugger: expr.cannotFixInDebugger || false,
                    lineNumber: expr.lineNumber || null,
                    preview: expr.preview || null,
                    canAutoFix: expr.canAutoFix !== undefined ? expr.canAutoFix : true
                });
            }
            Logger.debug(`✅ Built evalExpressionsArray with ${window.evalExpressionsArray.length} expressions (positions valid for original text)`);

            // � UPDATE UI: Show that we're checking for blocking errors
            if (typeof window.updateCurrentExpressionDisplay === 'function') {
                window.updateCurrentExpressionDisplay(
                    'Scanning for blocking errors (JavaScript outside braces)...',
                    0,
                    window.evalExpressionsArray.length
                );
            }

            // �🚨 BLOCKING ERROR DETECTION: Check for JavaScript code outside template braces
            // Scan the text between template expressions for common JavaScript patterns
            const javascriptPatterns = [{
                    pattern: /new\s+Date\s*\(\)/gi,
                    name: 'new Date()'
                },
                {
                    pattern: /Math\.\w+/gi,
                    name: 'Math.*'
                },
                {
                    pattern: /\w+\s*\(\s*\)/g,
                    name: 'function calls'
                }, // Generic function calls
                {
                    pattern: /\.getFullYear\s*\(\)/gi,
                    name: '.getFullYear()'
                },
                {
                    pattern: /\.getMonth\s*\(\)/gi,
                    name: '.getMonth()'
                },
                {
                    pattern: /\.getDate\s*\(\)/gi,
                    name: '.getDate()'
                }
            ];

            let firstBlockingError = null;

            /* DISABLED: Check text BEFORE the first expression
            // Previous bug: only checked text between expressions, missing errors at start of file
            if (window.evalExpressionsArray.length > 0) {
                const firstExpr = window.evalExpressionsArray[0];
                const textBeforeFirst = text.substring(0, firstExpr.startIndex);

                if (textBeforeFirst.trim().length >= 3) {
                    for (const {
                            pattern,
                            name
                        }
                        of javascriptPatterns) {
                        const matches = textBeforeFirst.matchAll(pattern);
                        for (const match of matches) {
                            firstBlockingError = {
                                position: match.index,
                                code: match[0],
                                pattern: name,
                                contextBefore: text.substring(Math.max(0, match.index - 50), match.index),
                                contextAfter: text.substring(match.index + match[0].length, Math.min(text.length, match.index + match[0].length + 50))
                            };

                            console.log(`🚨 BLOCKING ERROR FOUND: JavaScript "${match[0]}" outside braces at position ${match.index} (before first expression)`);
                            console.log(`   Context: "...${text.substring(Math.max(0, match.index - 30), Math.min(text.length, match.index + match[0].length + 30))}..."`);
                            break;
                        }
                        if (firstBlockingError) break;
                    }
                }
            }

            // Check text between each expression for JavaScript patterns
            for (let i = 0; i < window.evalExpressionsArray.length && !firstBlockingError; i++) {
                const currentExpr = window.evalExpressionsArray[i];
                const nextExpr = window.evalExpressionsArray[i + 1];

                // Get text between current expression end and next expression start
                const startPos = currentExpr.endIndex;
                const endPos = nextExpr ? nextExpr.startIndex : text.length;
                const textBetween = text.substring(startPos, endPos);

                // Skip if text is too short or just whitespace
                if (textBetween.trim().length < 3) continue;

                // Check for JavaScript patterns - STOP at first match
                for (const {
                        pattern,
                        name
                    }
                    of javascriptPatterns) {
                    const matches = textBetween.matchAll(pattern);
                    for (const match of matches) {
                        const absolutePos = startPos + match.index;

                        firstBlockingError = {
                            position: absolutePos,
                            code: match[0],
                            pattern: name,
                            contextBefore: text.substring(Math.max(0, absolutePos - 50), absolutePos),
                            contextAfter: text.substring(absolutePos + match[0].length, Math.min(text.length, absolutePos + match[0].length + 50))
                        };

                        console.log(`🚨 BLOCKING ERROR FOUND: JavaScript "${match[0]}" outside braces at position ${absolutePos}`);
                        console.log(`   Context: "...${text.substring(Math.max(0, absolutePos - 30), Math.min(text.length, absolutePos + match[0].length + 30))}..."`);
                        console.log(`🛑 STOPPING ERROR DETECTION - Blocking error must be fixed first`);

                        // 🔄 UPDATE UI: Show the blocking error that was found
                        if (typeof window.updateCurrentExpressionDisplay === 'function') {
                            window.updateCurrentExpressionDisplay(
                                `BLOCKING ERROR: ${match[0]} (not in braces)`,
                                0,
                                1
                            );
                        }

                        break; // Stop at first match
                    }
                    if (firstBlockingError) break; // Break outer loop too
                }
            }

            END OF DISABLED BLOCKING ERROR DETECTION CODE */

            // If blocking error found, clear evalExpressionsArray and add ONLY this error
            /* DISABLED: firstBlockingError will always be null now
            if (firstBlockingError) {
                console.log(`🚨 BLOCKING ERROR DETECTED - Clearing all other errors and showing only blocking error`);

                // Clear the array and add only the blocking error
                window.evalExpressionsArray = [{
                    startIndex: firstBlockingError.position,
                    endIndex: firstBlockingError.position + firstBlockingError.code.length,
                    fullMatch: firstBlockingError.code,
                    innerExpression: firstBlockingError.code,
                    evaluationSuccess: false,
                    evaluatedResult: null,
                    isLetExpression: false,
                    isBlockingError: true,
                    blockingReason: 'javascript_outside_braces',
                    blockingErrorDetails: {
                        pattern: firstBlockingError.pattern,
                        suggestion: `Wrap in curly braces: {${firstBlockingError.code}}`
                    },
                    expressionIndex: 0 // 🔑 ADD: Required for buildFixQueueFromEvaluation to find it
                }];

                // 🔑 CRITICAL FIX: Add blocking error to genErrors array so buildFixQueueFromEvaluation can find it
                window.genErrNum = 1;
                window.genErrors = [];
                window.genErrors[1] = {
                    error: `BLOCKING ERROR: JavaScript code "${firstBlockingError.code}" found outside template braces`,
                    expression: firstBlockingError.code,
                    expressionIndex: 0, // Points to evalExpressionsArray[0]
                    isBlockingError: true,
                    blockingReason: 'javascript_outside_braces'
                };

                // Set a flag that blocking error was found
                window.hasBlockingError = true;
                console.log(`✅ Set hasBlockingError flag - only blocking error will be shown`);

                // 🚨 RETURN EARLY: Stop evaluation and show ONLY the blocking error
                // User must fix this before other errors can be discovered (progressive error discovery)
                console.log(`🛑 Returning early due to blocking error - evaluation stopped`);
                return text; // Return original text unchanged - no expression evaluation performed
            } else {
                window.hasBlockingError = false;
            }
            END OF DISABLED firstBlockingError HANDLING */

            // ✅ Blocking error detection disabled - focus on template expression errors only
            window.hasBlockingError = false;

            // ❌ DISABLED BLOCKING ERROR DETECTION - Code removed above (lines ~7201-7365)
            // The blocking error detection for JavaScript patterns outside braces has been removed.
            // REASON: Cannot determine where non-braced expressions end (e.g., "new Date().getFullYear()")
            //         This created false blocking errors with no clear fix path for authors.
            // DECISION: Focus only on errors within actual template expressions (starting with "{")
            //           Authors will discover non-working code through testing.
            // 
            // PRESERVED PATTERN DEFINITIONS (for potential future use):
            // - /new\s+Date\s*\(\)/gi - Detects: new Date()
            // - /Math\.\w+/gi - Detects: Math.floor, Math.random, etc.
            // - /\w+\s*\(\s*\)/g - Detects: Generic function calls like someFunction()
            // - /\.getFullYear\s*\(\)/gi - Detects: .getFullYear()
            // - /\.getMonth\s*\(\)/gi - Detects: .getMonth()
            // - /\.getDate\s*\(\)/gi - Detects: .getDate()

            // Get template data
            const templateData = (typeof fields !== 'undefined' && fields !== null) ? fields : {};

            // Convert fields object to simple key-value pairs for evaluation
            const dataForEvaluation = {};
            for (const key in templateData) {
                if (templateData[key] && typeof templateData[key] === 'object' && 'value' in templateData[key]) {
                    dataForEvaluation[key] = templateData[key].value;
                } else {
                    dataForEvaluation[key] = templateData[key];
                }
            }

            // Process expressions with unified evaluation system
            let result = text;

            // 🎯 PHASE 1: Evaluate let() expressions (no array building yet)
            for (const expr of letExpressions) {
                try {
                    // 🔧 CRITICAL FIX: Rebuild dataForEvaluation from window.fields to include 
                    // variables created by previous let() expressions in this evaluation
                    const currentDataForEvaluation = {};

                    // First, add original templateData
                    for (const key in templateData) {
                        if (templateData[key] && typeof templateData[key] === 'object' && 'value' in templateData[key]) {
                            currentDataForEvaluation[key] = templateData[key].value;
                        } else {
                            currentDataForEvaluation[key] = templateData[key];
                        }
                    }

                    // Then overlay any new variables from window.fields (created by previous let() calls)
                    if (window.fields) {
                        for (const key in window.fields) {
                            if (window.fields[key] && typeof window.fields[key] === 'object' && 'value' in window.fields[key]) {
                                currentDataForEvaluation[key] = window.fields[key].value;
                            } else if (window.fields[key] !== undefined) {
                                currentDataForEvaluation[key] = window.fields[key];
                            }
                        }
                    }

                    // Finally, overlay Symfony runtime variables (created by previous Symfony let() calls)
                    if (window._symphonyRuntimeVars) {
                        for (const key in window._symphonyRuntimeVars) {
                            currentDataForEvaluation[key] = window._symphonyRuntimeVars[key];
                        }
                    }

                    // Get current template directory for include() path resolution
                    const currentPathFile = localStorage.getItem("currentPathFile") || "";
                    let templateDir = currentPathFile ? currentPathFile.substring(0, currentPathFile.lastIndexOf('/')) : "";
                    const templatesIndex = templateDir.indexOf('templates/');
                    if (templatesIndex !== -1) {
                        templateDir = templateDir.substring(templatesIndex + 'templates/'.length);
                    }

                    const evalResult = await evaluateExpression(expr.expression, currentDataForEvaluation, {
                        templateDir
                    });

                    if (evalResult.success) {
                        Logger.debug(`✅ let() expression "${expr.expression}" evaluated (variable set)`);
                    } else {
                        Logger.debug(`❌ let() expression "${expr.expression}" failed: ${evalResult.error}`);
                        // Store error for later (will add to array after parsing)
                        genErrNum++;
                        genErrors[genErrNum] = {
                            expressionIndex: -1, // Will be set after array is built
                            expression: expr.expression,
                            error: evalResult.error,
                            authorFriendlyError: evalResult.authorFriendlyError,
                            method: evalResult.method,
                            startPosition: expr.index,
                            endPosition: expr.index + expr.full.length
                        };
                    }
                } catch (error) {
                    console.error(`❌ Error evaluating let() expression "${expr.expression}":`, error);
                    genErrNum++;
                    genErrors[genErrNum] = {
                        expressionIndex: -1,
                        expression: expr.expression,
                        error: error.message || String(error),
                        method: 'exception',
                        startPosition: expr.index,
                        endPosition: expr.index + expr.full.length
                    };
                }
            }

            // 🎯 PHASE 2: Remove all let() expressions from text (right-to-left to preserve positions)
            // Also clean up whitespace to avoid large blank spaces where let() expressions were
            const sortedLetExpressions = [...letExpressions].sort((a, b) => b.index - a.index);
            for (const expr of sortedLetExpressions) {
                const before = result.substring(0, expr.index);
                const after = result.substring(expr.index + expr.full.length);

                // Smart whitespace cleanup:
                // If the let() expression is on its own line (preceded and followed by newlines),
                // remove one of the newlines to avoid leaving blank lines
                let cleanBefore = before;
                let cleanAfter = after;
                let actualRemovedLength = expr.full.length; // Track total characters removed

                // Check if expression has newline before and after (it's on its own line)
                const hasNewlineBefore = before.endsWith('\n') || before.endsWith('\r\n');
                const hasNewlineAfter = after.startsWith('\n') || after.startsWith('\r\n');

                if (hasNewlineBefore && hasNewlineAfter) {
                    // Remove one newline to prevent double-spacing
                    // Remove the trailing newline from before, keep the leading newline in after
                    if (cleanBefore.endsWith('\r\n')) {
                        cleanBefore = cleanBefore.slice(0, -2);
                        actualRemovedLength += 2; // Account for removed \r\n
                    } else if (cleanBefore.endsWith('\n')) {
                        cleanBefore = cleanBefore.slice(0, -1);
                        actualRemovedLength += 1; // Account for removed \n
                    }
                }

                // Store the actual removed length in the expression object for offset calculation
                expr.actualRemovedLength = actualRemovedLength;

                // Also update the corresponding entry in evalExpressionsArray
                const arrayIndex = window.evalExpressionsArray.findIndex(stored =>
                    stored.fullMatch === expr.full && stored.startIndex === expr.index
                );
                if (arrayIndex >= 0) {
                    window.evalExpressionsArray[arrayIndex].actualRemovedLength = actualRemovedLength;
                }

                result = cleanBefore + cleanAfter;
                Logger.debug(`🗑️ Removed let() expression from text: "${expr.expression}" (${actualRemovedLength} chars including whitespace)`);
            }

            // 🔧 UPDATE: Store the content after let() removal for display
            if (window.templateDebugger) {
                window.templateDebugger.originalContent = result;
                Logger.debug(`✅ Updated templateDebugger.originalContent after let() removal (${result.length} chars)`);
            }

            // 🎯 SKIP RE-PARSING: evalExpressionsArray already built from original text with correct positions
            // The positions are still valid because they reference the ORIGINAL text (before let() removal)
            // which matches the editor content

            Logger.debug(`✅ Skipping re-parse - using ${window.evalExpressionsArray.length} expressions with original positions`);

            // Get non-let() expressions for evaluation
            const nonLetExpressions = window.evalExpressionsArray.filter(e => !e.isLetExpression);
            Logger.debug(`📊 Will evaluate ${nonLetExpressions.length} non-let() expressions`);
            Logger.debug(`🔍 First 3 non-let expressions:`, nonLetExpressions.slice(0, 3).map(e => ({
                innerExpression: e.innerExpression?.substring(0, 50),
                startIndex: e.startIndex
            })));

            // 🎯 PHASE 4: Evaluate remaining expressions (positions stay correct!)
            // Sort right-to-left for potential text replacement (though we don't replace during evaluation)
            const sortedNonLetExpressions = [...nonLetExpressions].sort((a, b) => b.startIndex - a.startIndex);
            Logger.debug(`🔍 Sorted ${sortedNonLetExpressions.length} expressions for evaluation`);

            // 🚨 SAFETY LIMIT: For template testing with many errors, limit processing to prevent browser hang
            const MAX_EXPRESSIONS_TO_PROCESS = Number(window.HOA_CONFIG?.validationExpressionCap || 400);
            const expressionsToProcess = sortedNonLetExpressions.slice(0, MAX_EXPRESSIONS_TO_PROCESS);
            Logger.debug(`🔍 Will process ${expressionsToProcess.length} expressions (limit: ${MAX_EXPRESSIONS_TO_PROCESS})`);

            // "insert(" is the deprecated predecessor of adaptiveTopic() - no current template
            // calls it, but old author drafts or saved output may still contain one, so both
            // are counted together for progress purposes.
            const isTrackedTopicExpression = expr => /^\s*(?:adaptiveTopic|insert)\s*\(/i.test(String(expr?.innerExpression || ''));
            const totalAdaptiveTopicExpressions = expressionsToProcess.filter(isTrackedTopicExpression).length;
            let processedAdaptiveTopicExpressions = 0;

            if (sortedNonLetExpressions.length > MAX_EXPRESSIONS_TO_PROCESS) {
                // Not a failure: the uncapped multi-pass stage below resolves the remainder.
                Logger.debug(`📦 Staged evaluation: ${MAX_EXPRESSIONS_TO_PROCESS} of ${sortedNonLetExpressions.length} expressions in this stage, remainder handled by multi-pass`);
            }

            // Resolved once per run rather than per expression; used for include() path resolution.
            const currentPathFile = localStorage.getItem("currentPathFile") || ""; // edit.php stores in localStorage
            let templateDir = currentPathFile ? currentPathFile.substring(0, currentPathFile.lastIndexOf('/')) : "";
            const templatesIndex = templateDir.indexOf('templates/');
            if (templatesIndex !== -1) {
                templateDir = templateDir.substring(templatesIndex + 'templates/'.length);
            }

            const batchResults = await evaluateExpressionsInBatches(
                expressionsToProcess,
                buildCurrentEvaluationData(templateData), {
                    templateDir
                }
            );

            Logger.debug(`🔍 Starting evaluation loop for ${expressionsToProcess.length} expressions`);
            for (let i = 0; i < expressionsToProcess.length; i++) {
                const storedExpr = expressionsToProcess[i]; // From evalExpressionsArray

                const isAdaptiveTopicExpression = isTrackedTopicExpression(storedExpr);
                if (isAdaptiveTopicExpression) {
                    processedAdaptiveTopicExpressions++;
                    try {
                        const topicKeyMatch = /^\s*(?:adaptiveTopic|insert)\s*\(\s*["']([^"']+)["']/i.exec(String(storedExpr.innerExpression || ''));
                        const topicSuffix = topicKeyMatch ? `: ${topicKeyMatch[1]}` : '';
                        const statusText = `Processing legal content topic [${processedAdaptiveTopicExpressions}/${Math.max(1, totalAdaptiveTopicExpressions)}]${topicSuffix}...`;
                        updateGenerationProgressStatus(statusText);
                    } catch (statusErr) {
                        // Non-fatal: progress UI should never block evaluation.
                        console.warn('Could not update context topic progress status:', statusErr);
                    }
                }

                // Progress indicator every 50 expressions (reduced frequency)
                if (i % 50 === 0) {
                    Logger.debug(`📊 Processing expression ${i + 1} of ${expressionsToProcess.length}...`);
                }

                // � UPDATE UI: Show current expression being processed
                if (typeof window.updateCurrentExpressionDisplay === 'function') {
                    window.updateCurrentExpressionDisplay(
                        storedExpr.innerExpression,
                        i + 1,
                        expressionsToProcess.length
                    );
                }

                // �🔍 CHECK FOR PRE-DETECTED SYNTAX ERRORS
                // If expression has syntax error, add to error queue immediately without trying to evaluate
                if (storedExpr.hasSyntaxError) {
                    console.log(`🚨 Skipping evaluation of expression with syntax error: ${storedExpr.syntaxErrorType}`);
                    console.log(`   Expression: "${storedExpr.innerExpression.substring(0, 80)}..."`);

                    genErrNum++;
                    genErrors[genErrNum] = {
                        expressionIndex: i,
                        expression: storedExpr.innerExpression,
                        error: `Syntax error: ${storedExpr.syntaxErrorType.replace(/_/g, ' ')}`,
                        authorFriendlyError: `Syntax error detected: ${storedExpr.syntaxErrorType.replace(/_/g, ' ')}. Check for missing or extra characters.`,
                        enhancedError: `Syntax error: ${storedExpr.syntaxErrorType.replace(/_/g, ' ')}`,
                        errorType: storedExpr.syntaxErrorType,
                        suggestion: `Check for ${storedExpr.syntaxErrorType === 'missing_closing_paren' ? 'missing closing parenthesis )' : storedExpr.syntaxErrorType === 'unmatched_quotes' ? 'unmatched quote marks' : 'syntax issues'}`,
                        canAutoFix: false,
                        suggestedFix: null,
                        startPosition: storedExpr.startIndex,
                        endPosition: storedExpr.endIndex,
                        fullMatch: storedExpr.fullMatch,
                        evaluationMethod: 'syntax-check'
                    };

                    // Also mark in evalExpressionsArray
                    if (window.evalExpressionsArray[i]) {
                        window.evalExpressionsArray[i].evaluationSuccess = false;
                        window.evalExpressionsArray[i].evaluationMethod = 'syntax-error';
                        window.evalExpressionsArray[i].evaluatedResult = null;
                        window.evalExpressionsArray[i].occurrenceCacheStats = {
                            hits: 0,
                            misses: 0
                        };
                    }

                    continue; // Skip to next expression
                }

                try {
                    // Rebuilt per expression because let() can introduce variables mid-run.
                    const currentDataForEvaluation = buildCurrentEvaluationData(templateData);

                    const evalContext = {
                        templateDir
                    };
                    if (/^\s*adaptiveTopic\s*\(/i.test(String(storedExpr.innerExpression || ''))) {
                        evalContext.heading_level_in_effect = headingLevelBeforeOffset(text, storedExpr.startIndex);
                    }

                    const batchedResult = batchResults.get(expressionBatchKey(storedExpr));
                    const evalResult = batchedResult || await evaluateExpression(storedExpr.innerExpression, currentDataForEvaluation, evalContext);

                    // Update the stored expression with results
                    const arrayIndex = window.evalExpressionsArray.findIndex(stored =>
                        stored.innerExpression === storedExpr.innerExpression &&
                        stored.startIndex === storedExpr.startIndex
                    );
                    if (arrayIndex !== -1) {
                        window.evalExpressionsArray[arrayIndex].evaluatedResult = evalResult.success ? evalResult.value : null;
                        window.evalExpressionsArray[arrayIndex].evaluationSuccess = evalResult.success;
                        window.evalExpressionsArray[arrayIndex].evaluationMethod = evalResult.method;
                        window.evalExpressionsArray[arrayIndex].occurrenceCacheStats = evalResult.occurrenceCacheStats || {
                            hits: 0,
                            misses: 0
                        };
                        if (!evalResult.success && evalResult.authorFriendlyError) {
                            window.evalExpressionsArray[arrayIndex].authorFriendlyError = evalResult.authorFriendlyError;
                        }
                    }

                    if (evalResult.success) {
                        // Note: We don't replace in 'result' during evaluation anymore
                        // The 'result' is for display only (with let() removed)
                        Logger.debug(`✅ Expression "${storedExpr.innerExpression}" → "${evalResult.value}" (${evalResult.method})`);
                    } else {
                        // Expression failed - store error but leave expression in text
                        Logger.debug(`❌ Expression "${storedExpr.innerExpression}" failed: ${evalResult.error} (${evalResult.method})`);

                        // Array index already found above
                        genErrNum++;
                        genErrors[genErrNum] = {
                            expressionIndex: arrayIndex >= 0 ? arrayIndex : i,
                            expression: storedExpr.innerExpression,
                            error: evalResult.error,
                            authorFriendlyError: (arrayIndex >= 0 && window.evalExpressionsArray[arrayIndex].authorFriendlyError) ?
                                window.evalExpressionsArray[arrayIndex].authorFriendlyError : evalResult.authorFriendlyError,
                            enhancedError: evalResult.error,
                            errorType: "evaluation",
                            suggestion: "Check expression syntax and variable names",
                            canAutoFix: false,
                            suggestedFix: null,
                            itemBeingChecked: itemBeingChecked,
                            fieldContext: fld ? fld.placeholder : null,
                            startPosition: storedExpr.startIndex, // Use position from original text
                            endPosition: storedExpr.endIndex,
                            fullMatch: storedExpr.fullMatch,
                            evaluationMethod: evalResult.method
                        };
                    }
                } catch (error) {
                    // Store error result in expression array
                    // 🎯 FIX POSITION DUPLICATION: Match by BOTH expression text AND position
                    const arrayIndex = window.evalExpressionsArray.findIndex(stored =>
                        stored.innerExpression === expr.expression &&
                        stored.startIndex === expr.index
                    );
                    if (arrayIndex !== -1) {
                        window.evalExpressionsArray[arrayIndex].evaluatedResult = null;
                        window.evalExpressionsArray[arrayIndex].evaluationSuccess = false;
                        window.evalExpressionsArray[arrayIndex].evaluationMethod = 'error';
                        window.evalExpressionsArray[arrayIndex].occurrenceCacheStats = {
                            hits: 0,
                            misses: 0
                        };
                        if (error.authorFriendlyError) {
                            window.evalExpressionsArray[arrayIndex].authorFriendlyError = error.authorFriendlyError;
                        }
                    }

                    // Unexpected evaluation error
                    genErrNum++;
                    genErrors[genErrNum] = {
                        expressionIndex: arrayIndex >= 0 ? arrayIndex : i,
                        expression: expr.expression,
                        error: error.message || 'Unknown evaluation error',
                        authorFriendlyError: error.authorFriendlyError || null, // ✅ PRESERVE: Detailed error if available
                        enhancedError: error.message || 'Unknown evaluation error',
                        errorType: "error",
                        suggestion: "Check expression for syntax errors",
                        canAutoFix: false,
                        itemBeingChecked: itemBeingChecked,
                        fieldContext: fld ? fld.placeholder : null,
                        startPosition: expr.index,
                        endPosition: expr.index + expr.full.length,
                        fullMatch: expr.full,
                        evaluationMethod: 'error'
                    };
                }
            }

            // 🔧 CRITICAL FIX: Apply evaluated results using EXACT POSITIONS
            // Uses the same position adjustment logic as error marker insertion (lines 7781-7792)
            Logger.debug(`🔧 Applying ${window.evalExpressionsArray.length} evaluated results using position-based replacement...`);

            try {
                // Get non-let expressions that evaluated successfully
                const nonLetExpressions = window.evalExpressionsArray
                    .filter(e => !e.isLetExpression && e.evaluationSuccess && e.evaluatedResult !== null && e.evaluatedResult !== undefined)
                    .sort((a, b) => b.startIndex - a.startIndex); // REVERSE order (right-to-left) to preserve positions

                Logger.debug(`📝 Processing ${nonLetExpressions.length} evaluated expressions in reverse order...`);

                let replacementCount = 0;
                for (const expr of nonLetExpressions) {
                    // Calculate position in result text (which has let() removed)
                    // Same logic as error marker insertion (lines 7781-7792)
                    const letExpressionsBeforeThis = window.evalExpressionsArray.filter(e =>
                        e.isLetExpression && e.startIndex < expr.startIndex
                    );

                    let offsetAdjustment = 0;
                    for (const letExpr of letExpressionsBeforeThis) {
                        offsetAdjustment += letExpr.actualRemovedLength || letExpr.fullMatch.length;
                    }

                    const adjustedStart = expr.startIndex - offsetAdjustment;
                    const adjustedEnd = expr.endIndex - offsetAdjustment;

                    // Validate positions
                    if (adjustedStart < 0 || adjustedEnd < 0 || adjustedStart >= result.length || adjustedEnd > result.length || adjustedStart >= adjustedEnd) {
                        console.error(`❌ Invalid position for expression "${expr.innerExpression}": adjustedStart=${adjustedStart}, adjustedEnd=${adjustedEnd}, result length=${result.length}, original=${expr.startIndex}, offset=${offsetAdjustment}`);
                        continue;
                    }

                    // Replace at exact position
                    const before = result.substring(0, adjustedStart);
                    const originalText = result.substring(adjustedStart, adjustedEnd);
                    const after = result.substring(adjustedEnd);
                    result = before + String(expr.evaluatedResult) + after;
                    replacementCount++;

                    if (replacementCount <= 5) { // Log first few
                        Logger.debug(`   ✅ [${adjustedStart}-${adjustedEnd}] (offset ${offsetAdjustment}): "${originalText.substring(0, 30)}..." → "${String(expr.evaluatedResult).substring(0, 30)}..."`);
                    }
                }

                Logger.debug(`✅ Position-based replacement complete: ${replacementCount} expression(s) replaced. Final length: ${result.length}`);
            } catch (error) {
                console.error(`❌ Error applying evaluated results:`, error);
                console.error(`   Stack trace:`, error.stack);
            }

            // 🔄 MULTI-PASS RECURSIVE EVALUATION
            // Continue evaluating expressions until no more are found (handles nested expressions in function results)
            // This solves: {ifThen(condition, "text with {num_homes} {dwelling_type}...")} where inner expressions need evaluation
            {
                const statusCtx = window._genStatusContext || null;
                const statusText = `Insert evaluation complete. Finalizing nested expressions...`;
                updateGenerationProgressStatus(statusText);
            }
            Logger.debug(`🔄 Starting multi-pass recursive evaluation on result (${result.length} chars)...`);

            // 🔧 CRITICAL FIX: Protect include patterns from multi-pass evaluation
            // Store them before multi-pass and restore after
            const multiPassIncludePatterns = [];
            if (hasIncludePatterns) {
                const includeRegex = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/g;
                let match;
                let placeholderIndex = 0;

                while ((match = includeRegex.exec(result)) !== null) {
                    const placeholder = `__MULTIPASS_INCLUDE_${placeholderIndex}__`;
                    multiPassIncludePatterns.push({
                        placeholder,
                        original: match[0]
                    });
                    result = result.replace(match[0], placeholder);
                    placeholderIndex++;
                }

                if (multiPassIncludePatterns.length > 0) {
                    console.log(`🔧 Multi-pass: Protected ${multiPassIncludePatterns.length} include patterns from evaluation`);
                }
            }

            let processedText = result;
            let passNumber = 1;
            const maxPasses = 10; // Safety limit to prevent infinite loops

            while (passNumber <= maxPasses) {
                // 🔧 CRITICAL FIX: dataForEvaluation was captured once at the top of this
                // function, BEFORE Phase 1's let() expressions ran, and was never refreshed.
                // Nested/deferred expressions evaluated below (e.g. bare reads of let()-defined
                // variables like acting_secretary, edu_org_logo, month_budget_start) would fail
                // with "Variable X is not valid" because their value never made it into this
                // stale snapshot. Refresh from window.fields/_symphonyRuntimeVars every pass.
                Object.assign(dataForEvaluation, buildCurrentEvaluationData(templateData));

                {
                    const statusText = `Finalizing nested expressions...`;
                    updateGenerationProgressStatus(statusText);
                }
                Logger.debug(`🔄 Pass ${passNumber}: Checking for nested expressions...`);

                // 🔧 CRITICAL: Convert any remaining " + expr + " patterns to {expr} format
                // This handles nested expressions that were inside string literals returned by outer expressions

                let conversionsMade = 0;

                // Pattern 1: Simple variables: " + varName + "
                const simpleVarPattern = /"\s*\+\s*(\w+)\s*\+\s*"/g;
                let newText = processedText.replace(simpleVarPattern, (match, varName) => {
                    conversionsMade++;
                    return `{${varName}}`;
                });

                // Pattern 2: Function calls with balanced parentheses: " + funcName(...) + "
                // This needs to handle nested parentheses properly
                const funcPattern = /"\s*\+\s*(\w+\([^)]*(?:\([^)]*\)[^)]*)*\))\s*\+\s*"/g;
                newText = newText.replace(funcPattern, (match, funcCall) => {
                    conversionsMade++;
                    return `{${funcCall}}`;
                });

                if (conversionsMade > 0) {
                    Logger.debug(`   🔧 Converted ${conversionsMade} " + expr + " pattern(s) to {expr} format`);
                    processedText = newText;
                }

                // Find any remaining expressions in the processed text
                const remainingExpressions = parseBalancedExpressions(processedText);

                if (remainingExpressions.length === 0) {
                    Logger.debug(`✅ Multi-pass complete: No more expressions found after ${passNumber - 1} pass(es)`);
                    break;
                }

                Logger.debug(`🔍 Pass ${passNumber}: Found ${remainingExpressions.length} nested expression(s) to evaluate`);

                // 🐛 DEBUG: Check if dataForEvaluation has the needed variables
                if (passNumber === 1) {
                    Logger.debug(`🐛 DEBUG dataForEvaluation keys:`, Object.keys(dataForEvaluation).slice(0, 20));
                    Logger.debug(`🐛 DEBUG has mg_reference:`, 'mg_reference' in dataForEvaluation, `value:`, dataForEvaluation.mg_reference);
                    Logger.debug(`🐛 DEBUG has mg_type:`, 'mg_type' in dataForEvaluation, `value:`, dataForEvaluation.mg_type);
                }

                // Process expressions right-to-left to preserve positions
                const sortedExpressions = [...remainingExpressions].sort((a, b) => b.index - a.index);
                let replacementsMade = 0;

                const nestedTotal = sortedExpressions.length;
                for (let nestedIdx = 0; nestedIdx < nestedTotal; nestedIdx++) {
                    const expr = sortedExpressions[nestedIdx];
                    if (nestedIdx === 0 || nestedIdx % 5 === 0 || nestedIdx === nestedTotal - 1) {
                        const statusText = `Finalizing nested expressions [${nestedIdx + 1}/${nestedTotal}]...`;
                        updateGenerationProgressStatus(statusText);
                    }
                    try {
                        // Evaluate the nested expression WITH FULL TEMPLATE DATA CONTEXT
                        // Use dataForEvaluation which contains all profile data + let() variables
                        const evalResult = await evaluateExpression(expr.expression, dataForEvaluation, {
                            templateDir: '' // Multi-pass doesn't need template directory context
                        });

                        if (evalResult.success) {
                            // Replace the expression with its evaluated result
                            const before = processedText.substring(0, expr.index);
                            const after = processedText.substring(expr.index + expr.full.length);
                            processedText = before + evalResult.value + after; // 🔧 FIX: Use .value not .result
                            replacementsMade++;

                            if (replacementsMade <= 3) { // Log first few replacements
                                Logger.debug(`   ✅ Replaced: "${expr.full.substring(0, 40)}..." → "${String(evalResult.value).substring(0, 40)}..."`);
                            }
                        } else {
                            // Failed evaluation - leave expression in place and log error
                            console.log(`   ❌ Failed to evaluate nested expression: ${expr.expression}`);
                            genErrNum++;
                            genErrors[genErrNum] = {
                                expressionIndex: -1,
                                expression: expr.expression,
                                error: evalResult.error || 'Nested expression evaluation failed',
                                errorType: "error",
                                suggestion: "Check nested expression syntax",
                                canAutoFix: false,
                                startPosition: expr.index,
                                endPosition: expr.index + expr.full.length,
                                fullMatch: expr.full,
                                evaluationMethod: 'error',
                                passNumber: passNumber
                            };
                        }
                    } catch (error) {
                        console.error(`❌ Error evaluating nested expression in pass ${passNumber}:`, error);
                    }
                }

                Logger.debug(`✅ Pass ${passNumber} complete: ${replacementsMade} replacement(s) made`);

                if (replacementsMade === 0) {
                    // No replacements made - either all failed or loop detected
                    console.log(`⚠️ No replacements in pass ${passNumber} - stopping to prevent infinite loop`);
                    break;
                }

                passNumber++;
            }

            if (passNumber > maxPasses) {
                console.warn(`⚠️ Reached maximum ${maxPasses} passes - possible circular reference or complex nesting`);
            }

            Logger.debug(`🏁 Multi-pass evaluation complete: Processed ${passNumber - 1} pass(es), final text length ${processedText.length}`);

            // 🎯 FINAL SUMMARY - Will appear at end of log even if earlier messages truncated
            console.log(`\n\n========== EVALUATION SUMMARY ==========`);
            Logger.debug(`📊 Total expressions found: ${window.evalExpressionsArray.length}`);
            Logger.debug(`✅ Successful evaluations: ${window.evalExpressionsArray.filter(e => e.evaluationSuccess).length}`);
            Logger.debug(`❌ Failed evaluations: ${window.evalExpressionsArray.filter(e => !e.evaluationSuccess).length}`);
            Logger.debug(`🔄 Multi-pass iterations: ${passNumber - 1}`);
            Logger.debug(`📏 Final text length: ${processedText.length} chars`);
            Logger.debug(`⚠️  Error count: ${genErrNum}`);

            const occurrenceStats = window.evalExpressionsArray.reduce((stats, expr) => {
                const exprStats = expr?.occurrenceCacheStats || {};
                stats.hits += Number(exprStats.hits || 0);
                stats.misses += Number(exprStats.misses || 0);
                return stats;
            }, {
                hits: 0,
                misses: 0
            });
            Logger.debug(`🧮 Occurrence cache stats: ${occurrenceStats.hits} hit(s), ${occurrenceStats.misses} miss(es)`);
            console.log(`========================================\n\n`);

            // 🔧 CRITICAL FIX: Restore protected include patterns from multi-pass
            if (multiPassIncludePatterns.length > 0) {
                {
                    const statusCtx = window._genStatusContext || null;
                    const statusText = `Pass ${statusCtx?.passNumber || '?'}: Restoring include placeholders...`;
                    updateGenerationProgressStatus(statusText);
                }
                for (const item of multiPassIncludePatterns.reverse()) {
                    processedText = processedText.replace(item.placeholder, item.original);
                }
                console.log(`🔧 Multi-pass: Restored ${multiPassIncludePatterns.length} include patterns`);
            }

            // 🔧 Restore initial include placeholders protected before the first evaluation pass
            if (includePatterns.length > 0) {
                for (const item of includePatterns.reverse()) {
                    processedText = processedText.replace(item.placeholder, item.original);
                }
                console.log(`🔧 Initial pass: Restored ${includePatterns.length} include patterns`);
            }

            // 🔒 Restore fenced code blocks protected before evaluation
            if (fencedCodeBlocks.length > 0) {
                {
                    const statusCtx = window._genStatusContext || null;
                    const statusText = `Pass ${statusCtx?.passNumber || '?'}: Restoring protected code blocks...`;
                    updateGenerationProgressStatus(statusText);
                }
                for (const item of fencedCodeBlocks) {
                    processedText = processedText.split(item.placeholder).join(item.original);
                }
                console.log(`🔒 Restored ${fencedCodeBlocks.length} fenced code block(s)`);
            }

            {
                const statusCtx = window._genStatusContext || null;
                Logger.debug(`Expression finalization complete.`);
                updateGenerationProgressStatus('');
            }

            // Reset evaluation timer so subsequent runs start fresh instead of accumulating elapsed time
            if (typeof window.resetEvaluationTimer === 'function') {
                window.resetEvaluationTimer();
            }

            return processedText; // Return the fully processed text with all nested expressions evaluated
        }

        // Extract all expressions using balanced brace parsing (handles nested expressions)
        function findBalancedExpressions(content) {
            const expressions = [];
            let pos = 0;

            const optionToken = '(?:[a-zA-Z_][\\w.-]*\\s*=\\s*[^\\s]+|\\.[a-zA-Z_][\\w-]*|#[a-zA-Z_][\\w-]*)';
            const markdownOptionsPattern = new RegExp(`^${optionToken}(\\s+${optionToken})*$`);

            while (pos < content.length) {
                // Find the start of an expression - look for simple { pattern, not ${
                const startPos = content.indexOf('{', pos);
                if (startPos === -1) break;

                // Find the matching closing brace
                let braceCount = 0;
                let endPos = startPos + 1; // Start after {
                let inString = false;
                let stringChar = null;

                while (endPos < content.length) {
                    const char = content[endPos];
                    const prevChar = endPos > 0 ? content[endPos - 1] : '';

                    // Handle string literals (ignore braces inside strings)
                    if ((char === '"' || char === "'") && prevChar !== '\\') {
                        if (!inString) {
                            inString = true;
                            stringChar = char;
                        } else if (char === stringChar) {
                            inString = false;
                            stringChar = null;
                        }
                    }

                    // Only count braces when not inside strings
                    if (!inString) {
                        if (char === '{') {
                            braceCount++;
                        } else if (char === '}') {
                            if (braceCount === 0) {
                                // Found the matching closing brace
                                break;
                            }
                            braceCount--;
                        }
                    }

                    endPos++;
                }

                if (endPos < content.length) {
                    // Successfully found a complete expression
                    const fullMatch = content.substring(startPos, endPos + 1);
                    const innerExpression = content.substring(startPos + 1, endPos); // Skip only one { character
                    const innerTrim = innerExpression.trim();

                    // Skip markdown/pandoc attribute blocks so they remain literal text.
                    const prevChar = startPos > 0 ? content[startPos - 1] : '';
                    const looksLikeMarkdownOptions = innerTrim.length > 0 && markdownOptionsPattern.test(innerTrim);
                    const startsLikePandocAttribute = innerTrim.startsWith('#') || innerTrim.startsWith('.');

                    if (startsLikePandocAttribute || looksLikeMarkdownOptions ||
                        ((prevChar === ')' || prevChar === ']') && looksLikeMarkdownOptions)) {
                        pos = endPos + 1;
                        continue;
                    }

                    expressions.push({
                        fullMatch: fullMatch,
                        innerExpression: innerExpression,
                        startIndex: startPos,
                        endIndex: endPos + 1
                    });

                    pos = endPos + 1;
                } else {
                    // Incomplete expression (missing closing brace)
                    const fullMatch = content.substring(startPos);
                    const innerExpression = content.substring(startPos + 1); // Skip only one { character

                    expressions.push({
                        fullMatch: fullMatch,
                        innerExpression: innerExpression,
                        startIndex: startPos,
                        endIndex: content.length,
                        isIncomplete: true
                    });

                    break; // No more complete expressions possible
                }
            }

            return expressions;
        }

        // Build fix queue from evaluation results using unified evaluation system
        async function buildFixQueueFromEvaluation(content, templateData) {
            // Building fix queue using unified evaluation system

            // Reset the included files registry at the start of each evaluation
            resetIncludedFiles();

            // Reset Symfony runtime variables at the start of each evaluation
            window._symphonyRuntimeVars = {};

            // Set up global fields object for evaluation
            const originalFields = window.fields;

            // Store the full templateData for Symfony to access
            window._fullTemplateData = templateData;

            // Convert templateData to fields format for JavaScript evaluation
            const testFields = {};
            for (const key in templateData) {
                if (typeof templateData[key] === 'object' && templateData[key] !== null) {
                    // For objects, preserve them as-is (for nested structures like board.president)
                    testFields[key] = templateData[key];
                } else {
                    // For primitives, wrap in field format with value property
                    testFields[key] = {
                        value: templateData[key]
                    };
                }
            }
            window.fields = testFields;

            // Reset error tracking
            window.genErrNum = 0;
            window.genErrors = [];

            Logger.debug("🧪 Running unified evalExpressions on template content...");

            // Use the unified evaluation system
            try {
                const evaluatedText = await evalExpressions(null, "template test", content);
                const result = continueTemplateProcessing(evaluatedText, content, originalFields);

                // Update templateDebugger with text after let() removal
                if (window.templateDebugger && result.evaluatedText) {
                    window.templateDebugger.originalContent = result.evaluatedText;
                    window.templateDebugger.occurrenceCacheStats = result.occurrenceCacheStats || {
                        hits: 0,
                        misses: 0
                    };
                    updateOccurrenceCacheBadge(window.templateDebugger.occurrenceCacheStats);
                    Logger.debug(`✅ Updated templateDebugger.originalContent with evaluated text (${result.evaluatedText.length} chars, let() expressions removed)`);
                }

                window.currentFixQueue = result.fixQueue || result; // Handle both old and new format

                // 🔑 CRITICAL FIX: Return the FULL result object {fixQueue, evaluatedText}, not just fixQueue!
                // OLD BUG: return result.fixQueue || result; ← This stripped evaluatedText!
                return result; // Returns {fixQueue: [...], evaluatedText: "cleaned text"}
            } catch (error) {
                console.error("Unified evaluation failed:", error);
                // Still restore original fields even on error
                if (originalFields !== undefined) {
                    window.fields = originalFields;
                }
                throw error;
            }
        }

        // Helper function to continue template processing after evaluation
        function continueTemplateProcessing(evaluatedText, originalContent, originalFields = null) {

            Logger.debug(`📊 evalExpressions completed: ${genErrNum} errors found`);
            console.log("📋 Error details:", genErrors);

            // � FIX: Use evaluatedText (without let()) for context extraction
            // The positions in evalExpressionsArray are relative to the CLEANED text (after let() removal)
            // because that's what gets displayed in the UI. So context must be extracted from cleaned text.
            // evaluatedText = text WITHOUT let() expressions AND with includes processed
            const contentForContext = originalContent;

            Logger.debug(`🔍 Context source: originalContent with let() (${originalContent.length} chars)`);
            Logger.debug(`🔍 Display text: evaluatedText without let() (${evaluatedText.length} chars)`);

            // Build fix queue from expressions that actually failed
            const fixQueue = [];

            // Ensure evalExpressionsArray exists
            if (!window.evalExpressionsArray) {
                window.evalExpressionsArray = [];
                console.warn("⚠️ window.evalExpressionsArray was undefined, initializing empty array");
            }

            // Process errors - handles both regular errors AND blocking errors
            // Blocking errors are in evalExpressionsArray even when genErrNum is 0
            if (genErrNum > 0 || (window.hasBlockingError && window.evalExpressionsArray.length > 0)) {
                Logger.debug(`📋 Found.*evalExpressionsArray.length} total expressions from evalExpressions`);
                console.log(`📋 Error details with position data:`, genErrors.slice(1));

                // 🎯 POSITION-BASED APPROACH: Direct lookup using expression indices
                for (let errorIndex = 1; errorIndex < genErrors.length; errorIndex++) {
                    const errorData = genErrors[errorIndex];
                    if (!errorData || typeof errorData !== 'object') continue;

                    // Get the expression directly using the stored index
                    const expressionIndex = errorData.expressionIndex;

                    // Skip nesting errors (expressionIndex: -1) - these are handled separately in error display
                    if (expressionIndex === -1) {
                        continue;
                    }

                    if (expressionIndex !== undefined && expressionIndex < window.evalExpressionsArray.length) {
                        const failingExpression = window.evalExpressionsArray[expressionIndex];

                        // 🚫 Skip let() expressions - they're evaluated separately and removed from display
                        if (failingExpression.isLetExpression) {
                            Logger.debug(`⏭️ Skipping let() expression from fix queue: ${failingExpression.innerExpression}`);
                            continue;
                        }

                        // 🚫 Skip expressions that were successfully evaluated - prevents false positives
                        if (failingExpression.evaluationSuccess === true) {
                            continue;
                        }

                        // Use the technical error directly since author-friendly formatting 
                        // happens later via userFriendlyDescription transfer
                        // 🔧 FIX: Use authorFriendlyError if available (contains detailed Symfony messages)
                        const rawError = errorData.authorFriendlyError || errorData.error;
                        const errorMessage = rawError.replace(/\(Line \d+\)/g, '').trim();

                        // 🔍 DEBUG: Extract context with logging
                        const contextStart = Math.max(0, failingExpression.startIndex - 50);
                        const contextEnd = Math.min(contentForContext.length, failingExpression.endIndex + 50);

                        Logger.debug(`🔍 Extracting context for error at position ${failingExpression.startIndex}:`);
                        console.log(`   - Expression: ${failingExpression.innerExpression.substring(0, 50)}...`);
                        console.log(`   - contentForContext length: ${contentForContext.length}`);
                        console.log(`   - Context range: ${contextStart} to ${contextEnd}`);
                        console.log(`   - Before text: "${contentForContext.substring(contextStart, failingExpression.startIndex)}"`);
                        console.log(`   - After text: "${contentForContext.substring(failingExpression.endIndex, contextEnd)}"`);

                        const fixItem = {
                            id: fixQueue.length + 1,
                            expression: failingExpression.innerExpression,
                            fullMatch: failingExpression.fullMatch,
                            errorMessage: errorMessage.replace(/<[^>]*>/g, ''), // Strip HTML for plain text
                            htmlErrorMessage: errorMessage, // Keep HTML version for parsing analysis
                            startPosition: failingExpression.startIndex, // ✅ FIX: Use startPosition for ExpressionReplacer
                            endPosition: failingExpression.endIndex, // ✅ FIX: Use endPosition for ExpressionReplacer
                            originalPosition: failingExpression.startIndex, // Keep for backward compatibility
                            contextBefore: contentForContext.substring(contextStart, failingExpression.startIndex),
                            contextAfter: contentForContext.substring(failingExpression.endIndex, contextEnd),
                            isFixed: false,
                            // 🚨 PROGRESSIVE ERROR DISCOVERY: Preserve blocking error flag from expression detection
                            isBlockingError: failingExpression.isBlockingError || false,
                            blockingReason: failingExpression.blockingReason || null,
                            // 🔔 UNCLOSED EXPRESSION: Preserve special flags for editor navigation
                            cannotFixInDebugger: failingExpression.cannotFixInDebugger || false,
                            lineNumber: failingExpression.lineNumber || null,
                            preview: failingExpression.preview || null
                        };

                        // 🚨 BLOCKING ERROR: JavaScript code outside braces
                        if (failingExpression.isBlockingError && failingExpression.blockingReason === 'javascript_outside_braces') {
                            console.log(`🚨 Processing blocking error: JavaScript outside braces at position ${failingExpression.startIndex}`);

                            fixItem.errorType = 'javascript_outside_braces';
                            fixItem.hasQuickFix = false;
                            fixItem.canAutoFix = false;
                            fixItem.suggestedFix = failingExpression.blockingErrorDetails?.suggestion || null;

                            fixItem.errorMessage = `BLOCKING ERROR: JavaScript code "${failingExpression.innerExpression}" found outside template braces. This must be wrapped in {curly braces} to be evaluated as a template expression.`;
                            fixItem.userFriendlyDescription = `**BLOCKING ERROR:** JavaScript code must be enclosed in {curly braces}. Change \`${failingExpression.innerExpression}\` to \`{${failingExpression.innerExpression}}\``;

                            // Mark as blocking so it's highlighted prominently
                            fixItem.isBlockingError = true;
                            fixItem.blockingReason = 'javascript_outside_braces';

                            // Add to queue and continue (skip normal analysis)
                            fixQueue.push(fixItem);
                            continue;
                        }

                        // 🎯 RUN EXISTING SYNTAX ANALYSIS to determine error type
                        const quickFixAnalysis = analyzeExpressionSyntax(failingExpression.innerExpression, errorMessage);
                        if (quickFixAnalysis) {
                            fixItem.errorType = quickFixAnalysis.errorType;
                            // 🚨 ORPHANED EXPRESSION OVERRIDE: Don't allow auto-fix for orphaned expressions
                            // Check if this is an orphaned expression (has canAutoFix explicitly set to false)
                            const isOrphanedExpression = (failingExpression.canAutoFix === false ||
                                failingExpression.hasQuickFix === false ||
                                failingExpression.syntaxErrorType === 'missing_closing_brace');

                            if (isOrphanedExpression) {
                                // Preserve the disabled auto-fix from orphaned expression detection
                                console.log("🚫 Orphaned expression detected - disabling auto-fix");
                                fixItem.hasQuickFix = false;
                                fixItem.canAutoFix = false;
                                fixItem.suggestedFix = null; // Don't suggest fixes for orphaned expressions
                            } else {
                                fixItem.hasQuickFix = quickFixAnalysis.canAutoFix;
                                fixItem.canAutoFix = quickFixAnalysis.canAutoFix; // ✅ ADD: UI looks for both properties
                                fixItem.suggestedFix = quickFixAnalysis.suggestedFix;
                            }

                            // ✨ ITERATIVE AUTO-FIX ENHANCEMENT - DISABLED FOR INITIAL LOAD
                            // 🚫 PERFORMANCE FIX: Do NOT run expensive iterative simulation during initial error detection
                            // This was causing infinite loops and performance issues
                            // Instead, iterative fix will be calculated on-demand when user clicks "Apply Fix"
                            // 
                            // Original code (now disabled):
                            // if (quickFixAnalysis.canAutoFix && quickFixAnalysis.suggestedFix) {
                            //     const iterativeResult = simulateCompleteAutoFix(...);
                            // }

                            // Mark that iterative fix is available but not yet calculated
                            if (quickFixAnalysis.canAutoFix && quickFixAnalysis.suggestedFix) {
                                fixItem.iterativeAutoFix = {
                                    available: true,
                                    calculated: false, // Will be calculated on-demand when needed
                                    note: 'Iterative fix available - will be calculated when Apply Fix is clicked'
                                };
                            }

                            // 🎭 TRANSFER USER-FRIENDLY DESCRIPTION from analysis to fix item
                            if (quickFixAnalysis.userFriendlyDescription) {
                                fixItem.userFriendlyDescription = quickFixAnalysis.userFriendlyDescription;
                                console.log(`🎭 Transferred userFriendlyDescription: "${quickFixAnalysis.userFriendlyDescription}" to fix item`);
                            }
                            console.log(`🔧 Added error type "${quickFixAnalysis.errorType}" with canAutoFix: ${quickFixAnalysis.canAutoFix} to fix item`);
                        }

                        // 🎯 EXTRACT SUB-EXPRESSION ANALYSIS from profiler_form.php error message
                        const subExpressionData = extractSubExpressionAnalysisFromError(errorMessage, failingExpression.innerExpression);
                        if (subExpressionData) {
                            // 🔀 SORT SUB-EXPRESSIONS BY DEPENDENCY ORDER
                            Logger.debug("🔄 Sorting sub-expressions by dependency order...");
                            const sortedSubExpressions = sortSubExpressionsByDependency(
                                subExpressionData.subExpressions,
                                failingExpression.innerExpression
                            );

                            fixItem.subExpressions = sortedSubExpressions;
                            fixItem.hasSubExpressions = subExpressionData.hasSubExpressions;
                            fixItem.analysisType = subExpressionData.analysisType; // 'tree', 'subexpression', or 'basic'
                            fixItem.dependencySorted = true; // Flag to indicate dependency sorting applied
                            Logger.debug(`🧩 Extracted and sorted ${sortedSubExpressions.length} sub-expressions using ${subExpressionData.analysisType} analysis`);
                        } else {
                            fixItem.hasSubExpressions = false;
                            fixItem.analysisType = 'basic';
                            fixItem.dependencySorted = false;
                            Logger.debug(`📝 No sub-expression analysis available for: ${failingExpression.fullMatch}`);
                        }

                        fixQueue.push(fixItem);
                        Logger.debug(`📋 Added to fix queue via direct lookup (ID: ${fixItem.id}): ${failingExpression.innerExpression} - Error: ${errorMessage.substring(0, 100)}...`);
                        console.log(`   📍 Position: ${fixItem.startPosition}-${fixItem.endPosition}, Context: "${fixItem.contextBefore.substring(Math.max(0, fixItem.contextBefore.length - 20))}|${fixItem.contextAfter.substring(0, 20)}"`);
                    } else {
                        console.warn(`⚠️ Invalid expression index ${expressionIndex} for error: ${errorData.error}`);
                    }
                }
            }

            // 📅 TWO-LEVEL SORT: Zero-level expressions by document order, preserve dependency order within groups
            // Authors expect zero-level expressions in document order, but sub-expressions must stay in dependency order for repair

            // ⚠️ CRITICAL FIX: Pre-calculate parent relationships BEFORE sorting
            // Cannot call fixQueue.find() inside sort comparator - array is mutating during sort!
            const parentMap = new Map();
            for (const item of fixQueue) {
                const parentExpression = fixQueue.find(other =>
                    other.id !== item.id &&
                    other.originalPosition < item.originalPosition &&
                    other.originalPosition + (other.expression?.length || 50) > item.originalPosition + (item.expression?.length || 0)
                );
                parentMap.set(item.id, parentExpression ? parentExpression.id : null);
            }

            fixQueue.sort((a, b) => {
                // Step 1: Identify zero-level expressions using pre-calculated map
                const aIsZeroLevel = !parentMap.get(a.id);
                const bIsZeroLevel = !parentMap.get(b.id);

                // Step 2: If both are zero-level, sort by document position (author-friendly)
                if (aIsZeroLevel && bIsZeroLevel) {
                    if (a.originalPosition !== b.originalPosition) {
                        return a.originalPosition - b.originalPosition;
                    }
                    return a.id - b.id; // Fallback
                }

                // Step 3: If one is zero-level and one is sub-expression, zero-level comes first
                if (aIsZeroLevel !== bIsZeroLevel) {
                    return aIsZeroLevel ? -1 : 1;
                }

                // Step 4: If both are sub-expressions, preserve existing order (dependency order for repair)
                return a.id - b.id;
            });

            // Renumber IDs after sorting to match array positions
            // This ensures "Error 1 of 24" displays the first error in document, not creation order
            fixQueue.forEach((item, index) => {
                item.id = index + 1; // ID starts at 1, array index at 0
            });

            // Restore original fields object if provided
            if (originalFields !== null) {
                window.fields = originalFields;
            }

            // 🎯 INSERT ERROR MARKERS: Add data-error-id markers to failed expressions in evaluatedText
            // This allows scrollProcessedOutputToError() to find and scroll to errors in the left pane
            //
            // 🔑 KEY INSIGHT: We must extract error text from ORIGINAL content, not evaluatedText!
            //    - evaluatedText has been transformed (successful expressions replaced, let() removed)
            //    - Error positions are from ORIGINAL content before any transformations
            //    - We need to extract from ORIGINAL content and insert into evaluatedText
            // Therefore, we CANNOT use numeric positions from original text!
            // Instead, we search for the expression text or [EVAL: ...] pattern.

            let markedText = evaluatedText;
            console.log(`📍 Inserting error markers for ${fixQueue.length} errors into text of length ${evaluatedText.length}`);
            console.log(`📍 Original content length: ${originalContent.length}`);
            let successfulInsertions = 0;
            let failedInsertions = 0;

            // Process errors in order (no need to sort by position since we're searching)
            for (const errorItem of fixQueue) {
                // 🎯 EXTRACT ERROR TEXT FROM ORIGINAL CONTENT
                // Use the stored position to get the ACTUAL text from the original template
                // 🎯 EXTRACT ERROR TEXT - Use expression text directly for orphaned, position for others
                // Orphaned expressions have unreliable positions due to let() removal shifting text
                let originalErrorText;
                let isOrphanedExpression = errorItem.fullMatch && errorItem.fullMatch.length >= 199 && !errorItem.fullMatch.endsWith('}');

                if (isOrphanedExpression) {
                    // For orphaned: use the stored fullMatch or reconstruct from expression
                    originalErrorText = errorItem.fullMatch || `{${errorItem.expression}`;
                    if (errorItem.id <= 3) {
                        console.log(`   🔍 Orphaned expression - using stored fullMatch (${originalErrorText.length} chars)`);
                    }
                } else {
                    // For regular expressions: extract from original content using positions
                    originalErrorText = originalContent.substring(errorItem.startPosition, errorItem.endPosition);
                }

                // For search, use first 80 chars for orphaned expressions
                let searchText = isOrphanedExpression ?
                    originalErrorText.substring(0, Math.min(80, originalErrorText.length)) :
                    originalErrorText;

                // � CRITICAL FIX: Calculate adjusted position to find correct occurrence
                // When the same expression appears multiple times, we need to search near the expected position
                const letExpressionsBeforeThis = window.evalExpressionsArray.filter(e =>
                    e.isLetExpression && e.startIndex < errorItem.startPosition
                );
                let offsetAdjustment = 0;
                for (const letExpr of letExpressionsBeforeThis) {
                    offsetAdjustment += letExpr.actualRemovedLength || letExpr.fullMatch.length;
                }
                const adjustedPosition = Math.max(0, errorItem.startPosition - offsetAdjustment);

                // 🐛 DEBUG: Log what we're trying to find for first 3 errors
                if (errorItem.id <= 3) {
                    Logger.debug(`🔍 Looking for error ${errorItem.id}:`);
                    console.log(`   Expression: "${errorItem.expression.substring(0, 80)}..."`);
                    console.log(`   Is orphaned: ${isOrphanedExpression}`);
                    console.log(`   Original position: ${errorItem.startPosition}, Adjusted position: ${adjustedPosition}, Offset: ${offsetAdjustment}`);
                    console.log(`   Search text (${searchText.length} chars): "${searchText.substring(0, 60)}..."`);
                }

                // Search for this text starting near the adjusted position
                // Find ALL occurrences, then pick the one closest to adjustedPosition
                let matchIndex = -1;
                const allMatches = [];
                let searchIndex = 0;
                while ((searchIndex = markedText.indexOf(searchText, searchIndex)) !== -1) {
                    allMatches.push(searchIndex);
                    searchIndex++;
                }

                if (allMatches.length > 0) {
                    // Pick the match closest to adjustedPosition
                    matchIndex = allMatches.reduce((closest, current) =>
                        Math.abs(current - adjustedPosition) < Math.abs(closest - adjustedPosition) ? current : closest
                    );

                    if (allMatches.length > 1 && errorItem.id <= 3) {
                        console.log(`   ℹ️ Found ${allMatches.length} occurrences at positions: ${allMatches.join(', ')}`);
                        console.log(`   ✅ Selected occurrence at ${matchIndex} (closest to adjusted ${adjustedPosition})`);
                    }
                }

                if (matchIndex === -1) {
                    if (errorItem.id <= 3) {
                        console.log(`   ❌ Original text not found in evaluatedText`);
                        console.log(`   Trying [EVAL: wrapper...`);
                    }
                    // Try with [EVAL: wrapper in case it was added
                    const evalPattern = `[EVAL: ${searchText.substring(1, searchText.length - (searchText.endsWith('}') ? 1 : 0))}]`;
                    matchIndex = markedText.indexOf(evalPattern);
                }

                if (matchIndex === -1) {
                    console.warn(`⚠️ Could not find error ${errorItem.id} original text in evaluatedText`);
                    console.warn(`   Original text: "${originalErrorText.substring(0, 80)}..."`);
                    failedInsertions++;
                    continue;
                }

                // For orphaned expressions, extract the FULL text that's actually in markedText
                // Continue from matchIndex until we find a reasonable stopping point
                let matchedText = originalErrorText;

                if (isOrphanedExpression) {
                    // Extract up to 1000 chars, then truncate at first MATCHING closing brace } or newline \n
                    const maxExtract = 1000;
                    const textAfterMatch = markedText.substring(matchIndex, Math.min(markedText.length, matchIndex + maxExtract));

                    // Find stopping points: matching-level closing brace or newline
                    let braceLevel = 0;
                    let matchingClosingBracePos = -1;
                    let firstNewlinePos = -1;

                    // Scan through the text tracking brace depth
                    for (let i = 0; i < textAfterMatch.length; i++) {
                        const char = textAfterMatch[i];

                        // Track newline position
                        if (char === '\n' && firstNewlinePos === -1) {
                            firstNewlinePos = i;
                        }

                        // Track brace levels (skip if inside strings)
                        // Simple approach: count braces outside of quotes
                        if (char === '{') {
                            braceLevel++;
                        } else if (char === '}') {
                            if (braceLevel === 0) {
                                // Found matching closing brace at same level as opening
                                matchingClosingBracePos = i + 1; // Include the closing brace
                                break;
                            }
                            braceLevel--;
                        }
                    }

                    // Determine which comes first
                    let extractEnd = matchIndex + maxExtract; // Default to max

                    const stoppingPoints = [
                        matchingClosingBracePos !== -1 ? matchingClosingBracePos : Infinity,
                        firstNewlinePos !== -1 ? firstNewlinePos : Infinity
                    ].filter(point => point !== Infinity);

                    if (stoppingPoints.length > 0) {
                        const earliestStop = Math.min(...stoppingPoints);
                        extractEnd = matchIndex + earliestStop;
                    }

                    matchedText = markedText.substring(matchIndex, extractEnd);

                    // 🔧 UPDATE ERROR ITEM: Replace truncated expression with full extracted text
                    // This ensures the edit field shows the complete expression for repair
                    const fullExpression = matchedText.startsWith('{') && matchedText.endsWith('}') ?
                        matchedText.slice(1, -1) // Remove braces for expression field
                        :
                        matchedText.startsWith('{') ?
                        matchedText.slice(1) // Remove opening brace only (orphaned)
                        :
                        matchedText;

                    errorItem.expression = fullExpression;
                    errorItem.fullMatch = matchedText; // Update fullMatch too

                    if (errorItem.id <= 3) {
                        const stopReason = matchingClosingBracePos !== -1 && matchingClosingBracePos < (firstNewlinePos !== -1 ? firstNewlinePos : Infinity) ?
                            'matching closing brace' :
                            firstNewlinePos !== -1 ?
                            'newline' :
                            'max length';
                        console.log(`   🔧 Orphaned: Extracting ${matchedText.length} chars for display (stopped at ${stopReason})`);
                        console.log(`   🔧 Updated errorItem.expression to ${fullExpression.length} chars for editing`);
                    }
                }

                if (errorItem.id <= 3) {
                    console.log(`   ✅ Found at position ${matchIndex}`);
                }

                // 🐛 DEBUG: Log what we're wrapping for first 10 errors
                if (errorItem.id <= 10) {
                    const contextBefore = markedText.substring(Math.max(0, matchIndex - 50), matchIndex);
                    const contextAfter = markedText.substring(matchIndex + matchedText.length, matchIndex + matchedText.length + 50);
                    console.log(`🐛 Error ${errorItem.id}:`);
                    console.log(`   Found at position: ${matchIndex}`);
                    console.log(`   Context before: "...${contextBefore}"`);
                    console.log(`   Wrapping: "${matchedText.substring(0, 100)}${matchedText.length > 100 ? '...' : ''}"`);
                    console.log(`   Context after: "${contextAfter}..."`);
                }

                // Split text and insert marker
                const before = markedText.substring(0, matchIndex);
                const after = markedText.substring(matchIndex + matchedText.length);

                // 🔒 HTML-escape the matched text
                const escapedText = matchedText
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;')
                    .replace(/\r\n/g, '<br>')
                    .replace(/\n/g, '<br>')
                    .replace(/\r/g, '<br>');

                markedText = before +
                    `<span data-error-id="${errorItem.id}" id="template-error-${errorItem.id}" class="template-error template-error-${errorItem.id}" style="background-color: #ffebee; border: 1px solid #f44336; padding: 2px 4px; border-radius: 3px;">` +
                    `<strong style="color: #d32f2f;">ERROR-${errorItem.id}:</strong> ` +
                    escapedText +
                    `</span>` +
                    after;

                successfulInsertions++;
            }

            console.log(`✅ Inserted ${successfulInsertions} error markers into processed output (${failedInsertions} failed)`);

            const occurrenceStats = window.evalExpressionsArray.reduce((stats, expr) => {
                const exprStats = expr?.occurrenceCacheStats || {};
                stats.hits += Number(exprStats.hits || 0);
                stats.misses += Number(exprStats.misses || 0);
                return stats;
            }, {
                hits: 0,
                misses: 0
            });
            const fallbackStats = window._legalCacheEvalStats || {
                hits: 0,
                misses: 0
            };
            const combinedOccurrenceStats = {
                hits: Number(occurrenceStats.hits || 0) + Number(fallbackStats.hits || 0),
                misses: Number(occurrenceStats.misses || 0) + Number(fallbackStats.misses || 0)
            };
            // Return both the fix queue and the evaluated text (with let() expressions removed)
            return {
                fixQueue: fixQueue,
                evaluatedText: markedText, // 🔑 Now includes error markers for scrolling
                occurrenceCacheStats: combinedOccurrenceStats
            };
        }

        // Extract the failing expression from an error message by matching with available expressions
        function extractFailingExpressionFromError(errorData, allExpressions, usedExpressions = new Set()) {
            // SMART MATCHING APPROACH: Handle malformed expressions and find best matches
            if (typeof errorData === 'object' && errorData.expression) {
                // Filter out already used expressions
                const availableExpressions = allExpressions.filter(expr => !usedExpressions.has(expr.fullMatch));

                // Strategy 1: Try exact match first
                for (const expr of availableExpressions) {
                    if (expr.innerExpression === errorData.expression) {
                        return expr;
                    }
                }

                // Strategy 2: Precise pattern matching for malformed expressions
                const errorExpression = errorData.expression;

                // Handle malformed expressions by extracting meaningful parts
                let cleanErrorExpression = errorExpression;

                // Remove trailing malformed syntax like ")") or extra quotes
                cleanErrorExpression = cleanErrorExpression.replace(/[")]+$/, '');
                // Remove leading malformed syntax
                cleanErrorExpression = cleanErrorExpression.replace(/^[")]+/, '');

                Logger.debug(`🔧 Cleaned error expression: "${cleanErrorExpression}"`);

                // PRECISE MATCHING: Use specific patterns instead of bidirectional containment
                for (const expr of availableExpressions) {
                    let isMatch = false;

                    // For simple expressions, require near-exact match
                    if (expr.innerExpression.length <= 20) {
                        isMatch = expr.innerExpression === cleanErrorExpression ||
                            cleanErrorExpression === expr.innerExpression;
                        Logger.debug(`🔍 Simple expression match: "${expr.innerExpression}" === "${cleanErrorExpression}" = ${isMatch}`);
                    }
                    // For complex expressions, require the error expression to be contained in the available expression
                    // (not the other way around to avoid cross-matching)
                    else {
                        isMatch = cleanErrorExpression.length > 10 && expr.innerExpression.includes(cleanErrorExpression);
                        Logger.debug(`🔍 Complex expression match: "${expr.innerExpression}" contains "${cleanErrorExpression}" = ${isMatch}`);
                    }

                    if (isMatch) {
                        Logger.debug(`✅ Found precise match for errorData expression: ${expr.fullMatch}`);
                        return expr;
                    }
                }

                // Strategy 3: Pattern-based matching for complex expressions
                if (errorExpression.includes('state_abbr') || errorExpression.includes('Davis-Stirling') || errorExpression.includes('numberToWords')) {
                    for (const expr of availableExpressions) {
                        if (expr.innerExpression.includes('state_abbr') ||
                            expr.innerExpression.includes('Davis-Stirling') ||
                            expr.innerExpression.includes('numberToWords')) {
                            Logger.debug(`✅ Found pattern match for complex expression: ${expr.fullMatch}`);
                            return expr;
                        }
                    }
                }

                console.warn(`❌ Could not find smart match for errorData expression: "${errorData.expression}"`);
                console.warn(`❌ Available expressions:`, availableExpressions.map(e => e.innerExpression));
            }

            // Handle both old string format and new object format (fallback)
            const errorMessage = typeof errorData === 'object' ?
                `Problem with expression "${errorData.expression}": ${errorData.error}` :
                errorData;

            Logger.debug(`🔍 Error message: "${errorMessage.substring(0, 150)}..."`);

            // Filter out already used expressions
            const availableExpressions = allExpressions.filter(expr => !usedExpressions.has(expr.fullMatch));
            Logger.debug(`🔄.*expressions available (${usedExpressions.size} already used)`);

            // Strategy 1: Extract expression directly from error message format (fallback)
            // Format: 'Problem with expression "EXPRESSION": ERROR_TYPE'
            // Handle nested quotes and embedded error markers by using more flexible matching
            let expressionMatch = errorMessage.match(/Problem with expression "([^"]*(?:\*\*\[Error \d+\]\*\*[^"]*)*)": /);

            // Fallback to original pattern if the enhanced one doesn't work
            if (!expressionMatch) {
                expressionMatch = errorMessage.match(/Problem with expression "(.*)": /);
            }

            // If still no match, try to extract from truncated messages
            if (!expressionMatch) {
                // Handle cases where the message is cut off or malformed
                const truncatedMatch = errorMessage.match(/Problem with expression "([^"]*)/);
                if (truncatedMatch) {
                    expressionMatch = [null, truncatedMatch[1]]; // Create compatible array
                    Logger.debug(`🔧 Using truncated expression extraction: "${truncatedMatch[1]}"`);
                }
            }

            if (expressionMatch) {
                let failingExpression = expressionMatch[1];

                // Clean embedded error markers from the extracted expression
                failingExpression = failingExpression.replace(/\*\*\[Error \d+\]\*\*/g, '').trim();

                Logger.debug(`🎯 Extracted failing expression from error message: "${failingExpression}"`);
                Logger.debug(`🔍 Available expressions for matching:`, availableExpressions.map(e => `"${e.innerExpression}"`));

                // Find expression that exactly matches this failing expression
                for (const expr of availableExpressions) {
                    Logger.debug(`🔍 Checking exact match: "${expr.innerExpression}" === "${failingExpression}"`);
                    if (expr.innerExpression === failingExpression) {
                        Logger.debug(`✅ Found exact match for failing expression: ${expr.fullMatch}`);
                        return expr;
                    }
                }

                // Try partial matches if no exact match
                for (const expr of availableExpressions) {
                    const isPartialMatch = expr.innerExpression.includes(failingExpression) || failingExpression.includes(expr.innerExpression);
                    Logger.debug(`🔍 Checking partial match: "${expr.innerExpression}" ↔ "${failingExpression}" = ${isPartialMatch}`);
                    if (isPartialMatch) {
                        Logger.debug(`✅ Found partial match for failing expression: ${expr.fullMatch}`);
                        return expr;
                    }
                }

                console.warn(`❌ Could not find expression matching: "${failingExpression}"`);
                console.warn(`❌ Available expressions were:`, availableExpressions.map(e => e.innerExpression));
            } else {
                Logger.debug(`❌ Could not extract expression from error message format. Message: "${errorMessage.substring(0, 200)}"`);
            }

            // Strategy 2: Look for expressions mentioned directly in the error message
            // Parse the error message to extract the problematic expression
            const errorCodeMatch = errorMessage.match(/<span class="errorCode">"([^"]+)"/);
            let errorToken = null;
            if (errorCodeMatch) {
                errorToken = errorCodeMatch[1];
                console.log(`🎯 Extracted error token: "${errorToken}"`);

                // Find expression containing this token (prefer unused expressions)
                for (const expr of availableExpressions) {
                    if (expr.innerExpression.includes(errorToken)) {
                        Logger.debug(`✅ Found unused expression containing error token: ${expr.fullMatch}`);
                        return expr;
                    }
                }

                // If no unused expressions found, check all expressions as fallback
                for (const expr of allExpressions) {
                    if (expr.innerExpression.includes(errorToken) && !usedExpressions.has(expr.fullMatch)) {
                        Logger.debug(`✅ Found expression containing error token (fallback): ${expr.fullMatch}`);
                        return expr;
                    }
                }
            }

            // Strategy 3: Look for patterns in error messages that indicate specific functions
            const functionMatches = errorMessage.match(/(?:function|variable).*?[:"]([^"]+)["]/);
            if (functionMatches) {
                const functionName = functionMatches[1];
                Logger.debug(`�� Looking for expression with function: "${functionName}"`);

                for (const expr of availableExpressions) {
                    if (expr.innerExpression.includes(functionName)) {
                        Logger.debug(`✅ Found unused expression containing function: ${expr.fullMatch}`);
                        return expr;
                    }
                }
            }

            // Strategy 4: Check for variable access errors - prefer simple expressions
            if (errorMessage.includes("Can't find variable") || errorMessage.includes('undefined variable')) {
                Logger.debug(`🎯 Processing variable error...`);
                // Extract the variable name from the error
                const variableMatch = errorMessage.match(/Can't find variable: ([^\s.,]+)/);
                if (variableMatch) {
                    const variableName = variableMatch[1];
                    Logger.debug(`🎯 Looking for expression with undefined variable: "${variableName}"`);
                    Logger.debug(`🔍 Available expressions for variable matching:`, availableExpressions.map(e => `"${e.innerExpression}"`));

                    // Find expression containing this variable
                    for (const expr of availableExpressions) {
                        const containsVariable = expr.innerExpression.includes(variableName);
                        Logger.debug(`🔍 Checking variable match: "${expr.innerExpression}" contains "${variableName}" = ${containsVariable}`);
                        if (containsVariable) {
                            Logger.debug(`✅ Found unused expression containing variable: ${expr.fullMatch}`);
                            return expr;
                        }
                    }
                    console.warn(`❌ No expressions found containing variable: "${variableName}"`);
                }

                // Find the simplest unused expression that likely contains undefined variables
                const simpleExpressions = availableExpressions.filter(expr =>
                    expr.innerExpression.length < 50 &&
                    !expr.innerExpression.includes('?') &&
                    !expr.innerExpression.includes('(')
                );

                if (simpleExpressions.length > 0) {
                    Logger.debug(`🎯 Found simple unused expression for variable error: ${simpleExpressions[0].fullMatch}`);
                    return simpleExpressions[0];
                }
            }

            // Strategy 5: Check for conditional expressions (? :) if error mentions syntax
            if (errorMessage.includes('Unexpected token') || errorMessage.includes('unexpected') || errorMessage.includes('syntax')) {
                for (const expr of availableExpressions) {
                    if (expr.innerExpression.includes('?') && expr.innerExpression.includes(':')) {
                        Logger.debug(`🎯 Found unused conditional expression for syntax error: ${expr.fullMatch}`);
                        return expr;
                    }
                }
            }

            // Strategy 6: As last resort, return the first available unused expression (instead of most complex)
            // This reduces randomness and provides more consistent behavior
            if (availableExpressions.length > 0) {
                const firstAvailable = availableExpressions[0];
                Logger.debug(`🎯 Using fallback strategy - Selected first available unused expression: ${firstAvailable.fullMatch}`);
                Logger.debug(`🎯 Fallback selection from available expressions:`, availableExpressions.map(e => e.innerExpression));
                return firstAvailable;
            }

            console.warn(`❌ Could not identify unused failing expression from error message - no available expressions`);
            console.warn(`❌ All expressions in use:`, Array.from(usedExpressions));
            return null;
        }

        // Load centralized error messages from JSON configuration
        let templateErrorMessages = null;

        // Initialize error messages from PHP-generated JSON
        function initializeErrorMessages() {
            try {
                templateErrorMessages = <?php
                                        require_once __DIR__ . '/../docs_factory/src/ErrorMessages.php';
                                        echo HOAKit\ErrorMessages::getJavaScriptMessages();
                                        ?>;
                console.log('📋 Template error messages loaded successfully');
            } catch (error) {
                console.error('❌ Failed to load template error messages:', error);
                templateErrorMessages = null;
            }
        }

        // Provide specific guidance for different problematic tokens
        function getTokenGuidanceJS(token, expression) {
            if (!templateErrorMessages) {
                // Fallback messages if JSON fails to load
                const fallbackMessages = {
                    ')': "You have too many closing parentheses ')'. Check if you have an extra one or missing an opening '(' somewhere.",
                    '(': "There's an unexpected opening parenthesis '('. Check if you need a function name before it or if it should be removed.",
                    '}': "You have too many closing braces '}'. Check if you have an extra one - remember expressions use { } not ${ }.",
                    '{': "Unexpected opening brace within an opening brace. Use parentheses ( ) if you need to group anything within { } braces.",
                    '"': "You have an unmatched quote. Every opening quote needs a closing quote.",
                    "'": "You have an unmatched quote. Every opening quote needs a closing quote.",
                    ',': "There's an extra comma ',' or it's in the wrong place. Commas separate function parameters.",
                    '?': "There's a problem with your conditional expression (? :). Check the format: condition ? \"if true\" : \"if false\"",
                    ':': "There's a problem with your conditional expression (? :). Check the format: condition ? \"if true\" : \"if false\""
                };
                return fallbackMessages[token] || `The character '${token}' is in the wrong place or not needed here.`;
            }

            return templateErrorMessages.tokens?.[token]?.message ||
                templateErrorMessages.default_messages?.unknown_token?.replace('{TOKEN}', token) ||
                `The character '${token}' is in the wrong place or not needed here.`;
        }

        // Get user-friendly description for error types from template-error-messages.json
        function getUserFriendlyDescription(errorType) {
            console.log("🎭 Getting user-friendly description for error type:", errorType);

            // Check if we have template error messages loaded
            if (templateErrorMessages && templateErrorMessages.default_messages) {
                const message = templateErrorMessages.default_messages[errorType];
                if (message) {
                    console.log("🎭 Found message in template error messages for", errorType, ":", message);
                    return message;
                }
            }

            // Fallback messages if templateErrorMessages not available or doesn't have the error type
            const fallbackDescriptions = {
                'unmatched_braces': 'Missing opening or closing brace { }',
                'unmatched_parentheses': 'Missing opening or closing parenthesis ( )',
                'unmatched_quotes': 'Missing opening or closing quote " "',
                'syntax_error': 'There is a syntax error in your expression',
                'undefined_variable': 'Variable name not found or misspelled',
                'undefined_function': 'Function name not found or misspelled',
                'unknown_function': 'Expression function not found or misspelled',
                'unknown_field': 'Profile field name not found or misspelled',
                'unknown_variable': 'Variable or field name not found or misspelled',
                'invalid_operator': 'Invalid operator or character used',
                'unexpected_token': 'Unexpected character or token found',
                'incomplete_ternary': 'Ternary operator (condition ? true : false) is incomplete',
                'reference_error': 'Cannot find the specified variable or function',
                'property_access_error': 'Trying to access a property on something that does not exist',
                'not_a_function': 'Attempting to call something that is not a function',
                'type_error': 'Data type mismatch or incompatible operation detected',
                'evaluation_error': 'Expression evaluation failed - check syntax and available functions',
                'missing_closing_paren': 'Missing one or more closing parentheses )',
                'missing_closing_brace': 'Missing one or more closing braces }',
                'missing_closing_quote': 'Missing one or more closing quotes "',
                'incomplete_expression': 'Expression appears to be incomplete',
                'spurious_dollar': 'Spurious \'$\' character before opening brace - remove the \'$\'',
                'double_wrapper': 'Double ${} wrapper detected - remove inner wrappers',
                'context_error': 'Expression syntax is valid but missing required context'
            };

            const description = fallbackDescriptions[errorType];
            if (description) {
                console.log("🎭 Found fallback description for", errorType, ":", description);
                return description;
            }

            console.log("🎭 Using final fallback for error type:", errorType);
            return templateErrorMessages?.default_messages?.evaluation_error || 'Expression evaluation failed - check syntax and available functions';
        }

        // Initialize messages when this section loads
        initializeErrorMessages();

        // 🧩 DIRECT SUB-EXPRESSION ANALYZER - Parses expression structure directly
        // 🔬 MERGED ANALYZER: Combines sophisticated edit.php logic with correct data format
        // This is the SINGLE SOURCE OF TRUTH for expression structure analysis
        // 🚨 ARCHITECTURAL RULE: This function was MIGRATED from edit.php to eliminate conflicts
        // 🚫 DO NOT create a duplicate function in edit.php - it will override this one!
        // 📍 Location: profiler_form.php (main entry point - loads all other files)
        // 🎯 Purpose: Parse complex expressions into sub-components for progressive debugging
        function analyzeExpressionStructure(expression) {
            Logger.debug(`🔬 MERGED ANALYZER: Analyzing expression: "${expression}"`);

            const subExpressions = [];
            let idCounter = 1;

            // Normalize input - handle both string and object formats
            const expr = typeof expression === 'string' ? {
                    innerExpression: expression,
                    startIndex: 0
                } :
                expression;

            const innerExpr = expr.innerExpression || expression;

            Logger.debug(`🔬 MERGED: Processing inner expression: "${innerExpr}"`);

            // Pattern 1: Nested expressions (contains ${...} templates)
            if (innerExpr.includes('${')) {
                Logger.debug(`🔬 MERGED: Detected nested template expressions`);
                const nestedExprs = findBalancedDollarExpressions(innerExpr);

                subExpressions.push({
                    id: idCounter++,
                    fullMatch: `{${innerExpr}}`,
                    innerExpression: innerExpr,
                    originalFullMatch: `{${innerExpr}}`,
                    startPos: expr.startIndex || 0,
                    endPos: (expr.startIndex || 0) + innerExpr.length,
                    nestingLevel: 2,
                    isFixed: false,
                    analysisType: 'merged-nested-template',
                    category: 'nested-expression',
                    description: 'Expression containing nested ${...} templates'
                });

                // Add individual nested expressions as sub-expressions
                nestedExprs.forEach((nested, index) => {
                    subExpressions.push({
                        id: idCounter++,
                        fullMatch: nested.fullMatch,
                        innerExpression: nested.innerExpression,
                        originalFullMatch: nested.fullMatch,
                        startPos: nested.startIndex,
                        endPos: nested.endIndex,
                        nestingLevel: 3,
                        isFixed: false,
                        analysisType: 'merged-nested-component',
                        category: 'nested-component',
                        description: `Nested template component ${index + 1}`
                    });
                });

            } else if (innerExpr.includes('(') && innerExpr.includes(')')) {
                // Pattern 2: Function calls - extract components with balanced parsing
                console.log(`🔬 MERGED: Detected function call pattern`);
                const functionComponents = extractFunctionComponentsMerged(innerExpr);

                if (functionComponents.isValid) {
                    subExpressions.push({
                        id: idCounter++,
                        fullMatch: `{${innerExpr}}`,
                        innerExpression: innerExpr,
                        originalFullMatch: `{${innerExpr}}`,
                        startPos: expr.startIndex || 0,
                        endPos: (expr.startIndex || 0) + innerExpr.length,
                        nestingLevel: 1,
                        isFixed: false,
                        analysisType: 'merged-function-call',
                        category: 'function-call',
                        description: `Function ${functionComponents.functionName} with arguments`,
                        functionName: functionComponents.functionName,
                        arguments: functionComponents.arguments
                    });

                    // Add complex function arguments as individual sub-expressions
                    functionComponents.arguments.forEach((arg, index) => {
                        if (arg.isComplex) {
                            subExpressions.push({
                                id: idCounter++,
                                fullMatch: `{${arg.content}}`,
                                innerExpression: arg.content,
                                originalFullMatch: `{${arg.content}}`,
                                startPos: (expr.startIndex || 0) + arg.startPos,
                                endPos: (expr.startIndex || 0) + arg.endPos,
                                nestingLevel: 2,
                                isFixed: false,
                                analysisType: 'merged-function-argument',
                                category: 'function-argument',
                                description: `Argument ${index + 1} of function ${functionComponents.functionName}`,
                                argumentIndex: index
                            });
                        }
                    });
                }

            } else if (innerExpr.includes('?') && innerExpr.includes(':')) {
                // Pattern 3: Ternary conditional expressions
                console.log(`🔬 MERGED: Detected ternary conditional pattern`);
                const ternaryComponents = extractTernaryComponentsMerged(innerExpr);
                console.log(`🔬 MERGED: Ternary extraction result:`, ternaryComponents);

                if (ternaryComponents.isValid) {
                    subExpressions.push({
                        id: idCounter++,
                        fullMatch: `{${innerExpr}}`,
                        innerExpression: innerExpr,
                        originalFullMatch: `{${innerExpr}}`,
                        startPos: expr.startIndex || 0,
                        endPos: (expr.startIndex || 0) + innerExpr.length,
                        nestingLevel: 1,
                        isFixed: false,
                        analysisType: 'merged-conditional',
                        category: 'conditional-expression',
                        description: 'Ternary conditional expression',
                        condition: ternaryComponents.condition,
                        trueValue: ternaryComponents.trueValue,
                        falseValue: ternaryComponents.falseValue
                    });

                    // Add condition as sub-expression if it's complex (contains function calls)
                    if (ternaryComponents.condition.includes('(') && ternaryComponents.condition.includes(')')) {
                        subExpressions.push({
                            id: idCounter++,
                            fullMatch: `{${ternaryComponents.condition}}`,
                            innerExpression: ternaryComponents.condition,
                            originalFullMatch: `{${ternaryComponents.condition}}`,
                            startPos: expr.startIndex || 0,
                            endPos: (expr.startIndex || 0) + ternaryComponents.condition.length,
                            nestingLevel: 2,
                            isFixed: false,
                            analysisType: 'merged-conditional-condition',
                            category: 'conditional-condition',
                            description: 'Condition part of ternary expression'
                        });
                    }

                    // Add true/false values if they contain template expressions
                    if (ternaryComponents.trueValue.includes('{') && ternaryComponents.trueValue.length > 2) {
                        subExpressions.push({
                            id: idCounter++,
                            fullMatch: `{${ternaryComponents.trueValue}}`,
                            innerExpression: ternaryComponents.trueValue,
                            originalFullMatch: `{${ternaryComponents.trueValue}}`,
                            startPos: expr.startIndex || 0,
                            endPos: (expr.startIndex || 0) + ternaryComponents.trueValue.length,
                            nestingLevel: 2,
                            isFixed: false,
                            analysisType: 'merged-conditional-true',
                            category: 'conditional-true-value',
                            description: 'True value of ternary expression'
                        });
                    }

                    if (ternaryComponents.falseValue.includes('{') && ternaryComponents.falseValue.length > 2) {
                        subExpressions.push({
                            id: idCounter++,
                            fullMatch: `{${ternaryComponents.falseValue}}`,
                            innerExpression: ternaryComponents.falseValue,
                            originalFullMatch: `{${ternaryComponents.falseValue}}`,
                            startPos: expr.startIndex || 0,
                            endPos: (expr.startIndex || 0) + ternaryComponents.falseValue.length,
                            nestingLevel: 2,
                            isFixed: false,
                            analysisType: 'merged-conditional-false',
                            category: 'conditional-false-value',
                            description: 'False value of ternary expression'
                        });
                    }
                } else {
                    // Fallback: Even if ternary parsing fails, create basic sub-expressions for step-by-step navigation
                    Logger.debug(`🔬 MERGED: Ternary parsing failed, creating fallback sub-expressions`);

                    // Create a basic sub-expression for the malformed ternary
                    subExpressions.push({
                        id: idCounter++,
                        fullMatch: `{${innerExpr}}`,
                        innerExpression: innerExpr,
                        originalFullMatch: `{${innerExpr}}`,
                        startPos: expr.startIndex || 0,
                        endPos: (expr.startIndex || 0) + innerExpr.length,
                        nestingLevel: 1,
                        isFixed: false,
                        analysisType: 'merged-malformed-ternary',
                        category: 'malformed-ternary',
                        description: 'Malformed ternary conditional expression - check quotes and syntax'
                    });
                }

            } else {
                // Pattern 4: Simple variable/literal - but check for nested braces anyway
                Logger.debug(`🔬 MERGED: Simple expression, checking for nested braces`);

                // Check for any nested braces patterns like numberToWords({yearsSince(...)})
                const nestedBraceMatches = innerExpr.match(/(\w+)\(\s*\{([^{}]*)\}\s*\)/g);
                if (nestedBraceMatches) {
                    nestedBraceMatches.forEach((match, index) => {
                        const fullMatch = match;
                        const functionMatch = match.match(/(\w+)\(\s*\{([^{}]*)\}\s*\)/);
                        if (functionMatch) {
                            const [, funcName, braceContent] = functionMatch;
                            subExpressions.push({
                                id: idCounter++,
                                fullMatch: `{${match}}`,
                                innerExpression: braceContent,
                                originalFullMatch: `{${match}}`,
                                startPos: expr.startIndex || 0,
                                endPos: (expr.startIndex || 0) + match.length,
                                nestingLevel: 2,
                                isFixed: false,
                                analysisType: 'merged-nested-braces',
                                category: 'nested-braces',
                                description: `Function ${funcName} with nested braces`,
                                functionName: funcName
                            });
                        }
                    });
                }

                // If no sub-expressions found, add the main expression
                if (subExpressions.length === 0) {
                    subExpressions.push({
                        id: idCounter++,
                        fullMatch: `{${innerExpr}}`,
                        innerExpression: innerExpr,
                        originalFullMatch: `{${innerExpr}}`,
                        startPos: expr.startIndex || 0,
                        endPos: (expr.startIndex || 0) + innerExpr.length,
                        nestingLevel: 1,
                        isFixed: false,
                        analysisType: 'merged-simple',
                        category: 'simple-expression',
                        description: 'Simple variable or literal expression'
                    });
                }
            }

            // Remove duplicates and log results
            const uniqueSubExpressions = [];
            const seen = new Set();

            for (const sub of subExpressions) {
                const key = `${sub.startPos}-${sub.fullMatch}`;
                if (!seen.has(key)) {
                    seen.add(key);
                    uniqueSubExpressions.push(sub);
                }
            }

            Logger.debug(`🔬 MERGED ANALYZER: Found ${uniqueSubExpressions.length} unique sub-expressions`);
            uniqueSubExpressions.forEach(sub => {
                Logger.debug(`  📍 ${sub.category}: "${sub.fullMatch}" → inner: "${sub.innerExpression}"`);
            });

            // 🔍 VALIDATION FILTER: Only include sub-expressions that actually have errors
            // This prevents valid sub-expressions from being presented for step-by-step repair
            Logger.debug(`🔍 VALIDATION: Testing ${uniqueSubExpressions.length} sub-expressions for actual errors...`);
            const problematicSubExpressions = [];

            for (const sub of uniqueSubExpressions) {
                try {
                    // Test if this sub-expression evaluates successfully
                    Logger.debug(`🧪 Testing sub-expression: "${sub.innerExpression}"`);

                    // Create a simple evaluation test (synchronous check)
                    const testResult = quickValidateExpression(sub.innerExpression);

                    if (testResult.hasError) {
                        Logger.debug(`❌ Sub-expression.*has error: ${testResult.error}`);
                        problematicSubExpressions.push(sub);
                    } else {
                        Logger.debug(`✅ Sub-expression.*is valid - excluding from repair list`);
                    }
                } catch (error) {
                    Logger.debug(`❌ Sub-expression.*validation failed: ${error.message}`);
                    // If validation fails, include it (better to include than miss a real error)
                    problematicSubExpressions.push(sub);
                }
            }

            Logger.debug(`🎯 VALIDATION COMPLETE: ${problematicSubExpressions.length} of ${uniqueSubExpressions.length} sub-expressions need repair`);

            // Return in expected format for extractSubExpressionAnalysisFromError
            return {
                subExpressions: problematicSubExpressions,
                hasSubExpressions: problematicSubExpressions.length > 0,
                analysisType: 'merged-structure-analysis',
                // 📊 METADATA: Preserve original counts for UI consistency
                originalSubExpressionCount: uniqueSubExpressions.length,
                filteredSubExpressionCount: problematicSubExpressions.length,
                validationFiltered: uniqueSubExpressions.length !== problematicSubExpressions.length
            };
        }

        // 🚨 CRITICAL AI AGENT REMINDER: SORT ORDER ARCHITECTURE
        // 📍 EVALUATION ORDER ≠ DISPLAY ORDER 
        // 
        // Phase 1 - Document Order (Evaluation):
        //   Expressions processed in document appearance order (top to bottom)
        //   Debug logs show this order: "Main Eval" messages appear in document sequence
        //   
        // Phase 2 - Two-Level Display Order (UI):  
        //   Zero-level expressions: Document order (author-friendly reading sequence)
        //   Sub-expressions within each: Dependency order (logical repair sequence)
        //   
        // 🎯 WHY: Authors expect main expressions in reading order, but sub-expressions in repair order
        // 📅 LOCATION: Two-level sort at line ~5374

        // � DEPENDENCY ANALYSIS FUNCTIONS
        // 🚨 ARCHITECTURAL RULE: All analysis functions belong in profiler_form.php
        // 📍 Purpose: Sort sub-expressions by evaluation dependency order
        // 🎯 Used by: Progressive debugging system for logical expression ordering

        // Function to analyze sub-expression dependencies and sort them by evaluation order
        function sortSubExpressionsByDependency(subExpressions, fullExpression) {
            Logger.debug("🔍 DEPENDENCY ANALYZER: Processing expression:", fullExpression);
            Logger.debug("📋 Original sub-expressions:", subExpressions);

            if (!subExpressions || subExpressions.length <= 1) {
                Logger.debug("✅ No sorting needed - single or no sub-expressions");
                return subExpressions;
            }

            // Create dependency analysis with improved nesting depth calculation
            const analyzed = subExpressions.map((subExpr, index) => {
                // Use the inner expression for more reliable analysis
                const innerExpr = subExpr.innerExpression || subExpr.fullMatch || '';
                const fullMatch = subExpr.fullMatch || subExpr.innerExpression || '';

                // Calculate nesting depth by counting braces in the inner expression itself
                const openingBraces = (innerExpr.match(/\{/g) || []).length;
                const closingBraces = (innerExpr.match(/\}/g) || []).length;
                const nestingDepth = openingBraces; // Inner expressions with more braces are deeper

                // Check if this sub-expression contains other sub-expressions (is a parent)
                const containsOthers = subExpressions.some(other =>
                    other !== subExpr &&
                    innerExpr.includes(other.innerExpression || other.fullMatch || '')
                );

                // Additional logic: shorter expressions are often inner/simpler
                const length = innerExpr.length;
                const isSimpler = !containsOthers && openingBraces <= 1;

                Logger.debug(`📊 Sub-expression.*depth=${nestingDepth}, containsOthers=${containsOthers}, length=${length}, isSimpler=${isSimpler}`);
                console.log(`   Inner: ${innerExpr}`);
                console.log(`   Full: ${fullMatch}`);

                return {
                    ...subExpr,
                    originalIndex: index,
                    nestingDepth: nestingDepth,
                    containsOthers: containsOthers,
                    isSimpler: isSimpler,
                    length: length,
                    dependencies: []
                };
            });

            // Sort by dependency order: simpler/inner expressions first
            analyzed.sort((a, b) => {
                // First priority: simpler expressions (no nested content) come first
                if (a.isSimpler !== b.isSimpler) {
                    return a.isSimpler ? -1 : 1; // Simpler expressions first
                }

                // Second priority: expressions that don't contain others come first
                if (a.containsOthers !== b.containsOthers) {
                    return a.containsOthers ? 1 : -1; // Non-containing expressions first
                }

                // Third priority: shorter expressions (often simpler) come first
                if (a.length !== b.length) {
                    return a.length - b.length; // Shorter first
                }

                // Fourth priority: maintain original order for similar expressions
                return a.originalIndex - b.originalIndex;
            });

            console.log("✅ DEPENDENCY ANALYZER: Sorted by evaluation order:");
            analyzed.forEach((expr, index) => {
                const flags = [];
                if (expr.isSimpler) flags.push('Simple');
                if (expr.containsOthers) flags.push('Parent');
                console.log(`${index + 1}. [${flags.join(', ') || 'Complex'}] ${expr.innerExpression || expr.fullMatch}`);
            });

            return analyzed;
        }

        // Function to check if current sub-expression must be fixed before advancing
        function canAdvanceToNextSubExpression(currentError, currentIndex) {
            console.log("🚦 DEPENDENCY CHECKER: Checking advancement from index", currentIndex);

            if (!currentError || !currentError.subExpressions || currentIndex >= currentError.subExpressions.length - 1) {
                Logger.debug("❌ Cannot advance - no more sub-expressions");
                return {
                    canAdvance: false,
                    reason: "No more sub-expressions"
                };
            }

            const currentSubExpr = currentError.subExpressions[currentIndex];
            const nextSubExpr = currentError.subExpressions[currentIndex + 1];

            Logger.debug("🔍 Current:", currentSubExpr.fullMatch || currentSubExpr.innerExpression);
            Logger.debug("🔍 Next:", nextSubExpr.fullMatch || nextSubExpr.innerExpression);
            console.log("🔍 Current isSimpler:", currentSubExpr.isSimpler);
            console.log("🔍 Next containsOthers:", nextSubExpr.containsOthers);

            // NEW LOGIC: Check if next expression depends on current expression
            const currentExprText = currentSubExpr.innerExpression || currentSubExpr.fullMatch || '';
            const nextExprText = nextSubExpr.innerExpression || nextSubExpr.fullMatch || '';

            // If next expression contains the current expression, current must be fixed first
            const nextContainsCurrent = nextExprText.includes(currentExprText.replace(/[{}]/g, ''));

            // Also check if current is simpler and next is more complex (dependency relationship)
            const hasDependencyRelationship = currentSubExpr.isSimpler && nextSubExpr.containsOthers;

            console.log("🔍 Next contains current text:", nextContainsCurrent);
            console.log("🔍 Has dependency relationship:", hasDependencyRelationship);

            if (nextContainsCurrent || hasDependencyRelationship) {
                Logger.debug("🚫 BLOCKED: Current expression must be fixed before next expression");
                return {
                    canAdvance: false,
                    reason: "This expression must be corrected first because the next expression depends upon it."
                };
            }

            // Allow advancement for truly independent expressions only
            Logger.debug("✅ ALLOWED: Expressions are independent");
            return {
                canAdvance: true,
                reason: ""
            };
        }

        // Debounced re-analysis function to handle rapid changes (Cmd-Z, etc.)
        let reAnalysisTimeout = null;

        function scheduleExpressionReAnalysis(currentError, newExpression, callback) {
            Logger.debug("⏱️ SCHEDULER: Scheduling re-analysis for:", newExpression);

            // Clear existing timeout to prevent multiple rapid analyses
            if (reAnalysisTimeout) {
                clearTimeout(reAnalysisTimeout);
                console.log("🚫 Cancelled previous analysis (debounced)");
            }

            // Schedule new analysis with 500ms delay
            reAnalysisTimeout = setTimeout(() => {
                console.log("🔄 EXECUTOR: Running debounced re-analysis");
                reAnalyzeExpressionStructure(currentError, newExpression, callback);
                reAnalysisTimeout = null;
            }, 500);
        }

        // Re-analyze expression structure after user edits
        function reAnalyzeExpressionStructure(currentError, newExpression, callback) {
            Logger.debug("🔄 RE-ANALYZER: Processing edited expression:", newExpression);

            // Check if expression actually changed
            const originalExpression = currentError.expression;
            if (newExpression === originalExpression) {
                console.log("⚪ No change detected - skipping re-analysis");
                if (callback) callback(null, currentError);
                return;
            }

            try {
                // Run full analysis pipeline on new expression
                Logger.debug("🧪 Running unified evaluation on edited expression...");

                // Create temporary error object for analysis
                const tempError = {
                    ...currentError,
                    expression: newExpression,
                    fullMatch: `{${newExpression}}` // Wrap in braces for analysis
                };

                // Re-run structure analysis
                const newAnalysis = analyzeExpressionStructure(newExpression);

                if (newAnalysis.hasSubExpressions) {
                    // Sort by dependency order
                    const sortedSubExpressions = sortSubExpressionsByDependency(
                        newAnalysis.subExpressions,
                        newExpression
                    );

                    // Update error object with new sub-expressions
                    tempError.subExpressions = sortedSubExpressions;
                    tempError.hasSubExpressions = true;
                    tempError.reAnalyzed = true;

                    Logger.debug("✅ RE-ANALYZER: Found", sortedSubExpressions.length, "sub-expressions in edited expression");
                } else {
                    tempError.subExpressions = [];
                    tempError.hasSubExpressions = false;
                    console.log("📝 RE-ANALYZER: No sub-expressions in edited expression");
                }

                if (callback) callback(null, tempError);

            } catch (error) {
                console.error("❌ RE-ANALYZER: Failed to re-analyze expression:", error);
                if (callback) callback(error, currentError);
            }
        }

        // �🔧 HELPER FUNCTIONS for merged analyzer
        // 🚨 ARCHITECTURAL RULE: These functions support analyzeExpressionStructure()
        // 🚫 DO NOT duplicate these in edit.php - they will override these versions!
        // 📍 Location: profiler_form.php (single source of truth for expression analysis)

        // 🔍 VALIDATION HELPER: Quick synchronous expression validation
        // 📍 Purpose: Check if sub-expression is valid before including in step-by-step repair
        // 🎯 Used by: analyzeExpressionStructure() to filter out valid sub-expressions
        function quickValidateExpression(expression) {
            try {
                Logger.debug(`🧪 QUICK VALIDATE: Testing "${expression}"`);

                // Basic syntax checks first - these are fast

                // ✅ UPDATED: Don't flag ${} patterns as errors since we now have proper detection & auto-fix
                // Instead, only flag truly problematic $ usage (like standalone $ characters)
                if (expression.includes('$') && !expression.includes('${')) {
                    Logger.debug(`❌ QUICK VALIDATE: Found problematic standalone $ syntax in "${expression}"`);
                    return {
                        hasError: true,
                        error: 'Contains problematic standalone $ syntax'
                    };
                }
                // Note: ${} patterns are now handled by Pattern 0.5 in analyzeExpressionSyntax with auto-fix

                // Check for unmatched quotes
                const quotes = expression.match(/"/g) || [];
                if (quotes.length % 2 !== 0) {
                    Logger.debug(`❌ QUICK VALIDATE: Unmatched quotes in "${expression}"`);
                    return {
                        hasError: true,
                        error: 'Unmatched quotes'
                    };
                }

                // Check for unmatched parentheses
                let parenCount = 0;
                for (let char of expression) {
                    if (char === '(') parenCount++;
                    if (char === ')') parenCount--;
                    if (parenCount < 0) {
                        Logger.debug(`❌ QUICK VALIDATE: Unmatched parentheses in "${expression}"`);
                        return {
                            hasError: true,
                            error: 'Unmatched parentheses'
                        };
                    }
                }
                if (parenCount !== 0) {
                    Logger.debug(`❌ QUICK VALIDATE: Unmatched parentheses in "${expression}"`);
                    return {
                        hasError: true,
                        error: 'Unmatched parentheses'
                    };
                }

                // Check for obvious invalid patterns
                if (expression.includes('}}') || expression.includes('{{')) {
                    Logger.debug(`❌ QUICK VALIDATE: Double braces in "${expression}"`);
                    return {
                        hasError: true,
                        error: 'Double braces'
                    };
                }

                // If we get here, it looks syntactically valid
                Logger.debug(`✅ QUICK VALIDATE: Expression "${expression}" appears valid`);
                return {
                    hasError: false,
                    error: null
                };

            } catch (error) {
                Logger.debug(`❌ QUICK VALIDATE: Exception validating "${expression}": ${error.message}`);
                return {
                    hasError: true,
                    error: error.message
                };
            }
        }

        // Enhanced function component extraction with balanced parentheses parsing
        function extractFunctionComponentsMerged(expression) {
            const components = {
                functionName: '',
                arguments: [],
                isValid: false
            };

            const openParenPos = expression.indexOf('(');
            if (openParenPos === -1) return components;

            components.functionName = expression.substring(0, openParenPos).trim();

            // Find matching closing parenthesis with proper string/brace handling
            let parenCount = 0;
            let pos = openParenPos;
            let closeParenPos = -1;
            let inString = false;
            let stringChar = null;
            let braceCount = 0;

            while (pos < expression.length) {
                const char = expression[pos];

                if (inString) {
                    if (char === stringChar && expression[pos - 1] !== '\\') {
                        inString = false;
                        stringChar = null;
                    }
                } else {
                    if (char === '"' || char === "'") {
                        inString = true;
                        stringChar = char;
                    } else if (char === '(') {
                        parenCount++;
                    } else if (char === ')') {
                        parenCount--;
                        if (parenCount === 0) {
                            closeParenPos = pos;
                            break;
                        }
                    } else if (char === '{') {
                        braceCount++;
                    } else if (char === '}') {
                        braceCount--;
                    }
                }
                pos++;
            }

            if (closeParenPos === -1) return components;

            const argsString = expression.substring(openParenPos + 1, closeParenPos);
            components.isValid = true;

            // Parse arguments - simple comma split for now, can be enhanced
            if (argsString.trim()) {
                const rawArgs = argsString.split(',');
                components.arguments = rawArgs.map((arg, index) => {
                    const trimmedArg = arg.trim();
                    return {
                        content: trimmedArg,
                        startPos: openParenPos + 1 + argsString.indexOf(trimmedArg),
                        endPos: openParenPos + 1 + argsString.indexOf(trimmedArg) + trimmedArg.length,
                        isComplex: trimmedArg.includes('(') || trimmedArg.includes('{') || trimmedArg.length > 10
                    };
                });
            }

            return components;
        }

        // Enhanced ternary component extraction  
        function extractTernaryComponentsMerged(expression) {
            const components = {
                condition: '',
                trueValue: '',
                falseValue: '',
                isValid: false
            };

            // Find ? and : positions while respecting string boundaries and nested structures
            let questionPos = -1;
            let colonPos = -1;
            let inString = false;
            let stringChar = null;
            let parenCount = 0;
            let braceCount = 0;

            for (let i = 0; i < expression.length; i++) {
                const char = expression[i];

                if (inString) {
                    if (char === stringChar && expression[i - 1] !== '\\') {
                        inString = false;
                        stringChar = null;
                    }
                } else {
                    if (char === '"' || char === "'") {
                        inString = true;
                        stringChar = char;
                    } else if (char === '(') {
                        parenCount++;
                    } else if (char === ')') {
                        parenCount--;
                    } else if (char === '{') {
                        braceCount++;
                    } else if (char === '}') {
                        braceCount--;
                    } else if (char === '?' && parenCount === 0 && braceCount === 0 && questionPos === -1) {
                        questionPos = i;
                    } else if (char === ':' && parenCount === 0 && braceCount === 0 && questionPos !== -1 && colonPos === -1) {
                        colonPos = i;
                        break;
                    }
                }
            }

            if (questionPos === -1 || colonPos === -1) return components;

            components.condition = expression.substring(0, questionPos).trim();
            components.trueValue = expression.substring(questionPos + 1, colonPos).trim();
            components.falseValue = expression.substring(colonPos + 1).trim();
            components.isValid = true;

            return components;
        }

        // Universal Smart Context Function - Works for ALL error types across Symfony and JavaScript evaluation paths
        function getUniversalSmartContext(content, errorPosition, contextLength = 150) {
            Logger.debug('🌟 UNIVERSAL SMART CONTEXT: Processing context at position', errorPosition);

            if (!content || typeof errorPosition !== 'number' || errorPosition < 0) {
                console.log('❌ Invalid parameters for universal smart context');
                return {
                    contextBefore: '',
                    contextAfter: ''
                };
            }

            // Ensure we don't exceed content bounds
            const safePosition = Math.min(errorPosition, content.length);

            // Calculate initial context boundaries
            const beforeStart = Math.max(0, safePosition - contextLength);
            const afterEnd = Math.min(content.length, safePosition + contextLength);

            // Extract raw context
            let contextBefore = content.substring(beforeStart, safePosition);
            let contextAfter = content.substring(safePosition, afterEnd);

            // Smart boundary detection for contextBefore
            if (beforeStart > 0) {
                // Look for sentence boundaries (period, exclamation, question mark followed by space/newline)
                const sentenceBoundaryRegex = /[.!?]\s+/g;
                let match;
                let lastBoundary = -1;

                while ((match = sentenceBoundaryRegex.exec(contextBefore)) !== null) {
                    lastBoundary = match.index + match[0].length;
                }

                if (lastBoundary > 0 && lastBoundary > contextBefore.length * 0.3) {
                    // Found a good sentence boundary that's not too close to the start
                    contextBefore = contextBefore.substring(lastBoundary);
                    console.log('✂️ SMART CONTEXT: Trimmed contextBefore at sentence boundary');
                } else {
                    // Look for paragraph breaks as secondary boundary
                    const paragraphBreak = contextBefore.lastIndexOf('\n\n');
                    if (paragraphBreak > 0 && paragraphBreak > contextBefore.length * 0.3) {
                        contextBefore = contextBefore.substring(paragraphBreak + 2);
                        console.log('✂️ SMART CONTEXT: Trimmed contextBefore at paragraph boundary');
                    } else {
                        // Look for single line breaks as tertiary boundary
                        const lineBreak = contextBefore.lastIndexOf('\n');
                        if (lineBreak > 0 && lineBreak > contextBefore.length * 0.5) {
                            contextBefore = contextBefore.substring(lineBreak + 1);
                            console.log('✂️ SMART CONTEXT: Trimmed contextBefore at line boundary');
                        }
                    }
                }
            }

            // Smart boundary detection for contextAfter
            if (afterEnd < content.length) {
                // Look for sentence boundaries
                const sentenceBoundaryMatch = contextAfter.match(/[.!?]\s+/);
                if (sentenceBoundaryMatch && sentenceBoundaryMatch.index < contextAfter.length * 0.7) {
                    // Found a good sentence boundary that's not too close to the end
                    contextAfter = contextAfter.substring(0, sentenceBoundaryMatch.index + sentenceBoundaryMatch[0].length - 1);
                    console.log('✂️ SMART CONTEXT: Trimmed contextAfter at sentence boundary');
                } else {
                    // Look for paragraph breaks as secondary boundary
                    const paragraphBreak = contextAfter.indexOf('\n\n');
                    if (paragraphBreak > 0 && paragraphBreak < contextAfter.length * 0.7) {
                        contextAfter = contextAfter.substring(0, paragraphBreak);
                        console.log('✂️ SMART CONTEXT: Trimmed contextAfter at paragraph boundary');
                    } else {
                        // Look for single line breaks as tertiary boundary
                        const lineBreak = contextAfter.indexOf('\n');
                        if (lineBreak > 0 && lineBreak < contextAfter.length * 0.5) {
                            contextAfter = contextAfter.substring(0, lineBreak);
                            console.log('✂️ SMART CONTEXT: Trimmed contextAfter at line boundary');
                        }
                    }
                }
            }

            // Clean up context - remove leading/trailing whitespace but preserve internal structure
            contextBefore = contextBefore.replace(/^\s+/, '').replace(/\s+$/, '');
            contextAfter = contextAfter.replace(/^\s+/, '').replace(/\s+$/, '');

            console.log('🎯 UNIVERSAL SMART CONTEXT RESULT:', {
                originalLength: contextLength,
                beforeLength: contextBefore.length,
                afterLength: contextAfter.length,
                contextBefore: contextBefore.substring(Math.max(0, contextBefore.length - 50)),
                contextAfter: contextAfter.substring(0, 50)
            });

            return {
                contextBefore: contextBefore,
                contextAfter: contextAfter
            };
        }

        // Extract sub-expression analysis from profiler_form.php enhanced error messages
        function extractSubExpressionAnalysisFromError(htmlErrorMessage, originalExpression) {
            Logger.debug("🔍 Extracting sub-expression analysis from profiler_form.php error message...");

            // Phase 3: Check for tree-based analysis (most precise)
            if (htmlErrorMessage.includes('Precise error location')) {
                return extractTreeAnalysisFromError(htmlErrorMessage, originalExpression);
            }

            // Phase 2: Check for sub-expression analysis  
            if (htmlErrorMessage.includes('Specific problem in sub-expression')) {
                return extractSubExpressionFromError(htmlErrorMessage, originalExpression);
            }

            // Phase 1: Use direct structure analysis as intelligent fallback
            Logger.debug("📝 No advanced sub-expression analysis found - using direct structure analysis");
            Logger.debug(`🔬 CALLING DIRECT ANALYZER with: "${originalExpression}"`);
            const directAnalysis = analyzeExpressionStructure(originalExpression);

            if (directAnalysis.hasSubExpressions) {
                Logger.debug(`🎯 Direct analysis successful: Found ${directAnalysis.subExpressions.length} sub-expressions`);
                return directAnalysis;
            }

            // Final fallback: truly basic error with no sub-expressions
            Logger.debug("📝 Direct analysis found no sub-expressions - returning basic error");
            return {
                subExpressions: [],
                hasSubExpressions: false,
                analysisType: 'basic'
            };
        }

        // Extract Phase 3 tree analysis data
        function extractTreeAnalysisFromError(htmlErrorMessage, originalExpression) {
            console.log("🌳 Extracting Phase 3 tree analysis...");

            // Parse tree-based error details
            const preciseLocationMatch = htmlErrorMessage.match(/Precise error location \([^)]+\): <\/span><span class="errorCode">"([^"]+)"/);
            const specificErrorMatch = htmlErrorMessage.match(/Specific error: <\/span><span class="errorCode">([^<]+)/);
            const positionMatch = htmlErrorMessage.match(/Position in expression: <\/span><span class="errorCode">characters (\d+)-(\d+)/);

            if (preciseLocationMatch && specificErrorMatch && positionMatch) {
                const faultyExpression = preciseLocationMatch[1];
                const specificError = specificErrorMatch[1];
                const startPos = parseInt(positionMatch[1]);
                const endPos = parseInt(positionMatch[2]);

                // 🎯 ENHANCED: For complex expressions with syntax errors, 
                // provide the COMPLETE original expression for editing
                let editableExpression = originalExpression; // Default to full expression
                let editableStartPos = 0;
                let editableEndPos = originalExpression.length;

                // Only use precise location for simple, fixable errors
                // For syntax errors (missing quotes, parentheses, etc.), give full expression
                const isSyntaxError = specificError.includes('Unexpected') ||
                    specificError.includes('end of script') ||
                    specificError.includes('unexpected') ||
                    originalExpression.includes('${') && !originalExpression.includes('}');

                if (isSyntaxError || faultyExpression.length <= 5) {
                    Logger.debug("🔧 Syntax error or short error detected, providing complete expression for editing...");
                    // Use the full original expression for meaningful editing
                    editableExpression = originalExpression;
                    editableStartPos = 0;
                    editableEndPos = originalExpression.length;
                    Logger.debug(`�� Complete expression for editing: "${editableExpression}" (${editableStartPos}-${editableEndPos})`);
                } else {
                    // For specific token errors in well-formed expressions, use precise location
                    editableExpression = faultyExpression;
                    editableStartPos = startPos;
                    editableEndPos = endPos;
                    Logger.debug(`🔧 Precise error location: "${editableExpression}" (${editableStartPos}-${editableEndPos})`);
                }

                const subExpression = {
                    fullMatch: editableExpression.startsWith('${') ? editableExpression : `\${${editableExpression}}`,
                    innerExpression: editableExpression,
                    originalFullMatch: editableExpression,
                    startPos: editableStartPos,
                    endPos: editableEndPos,
                    nestingLevel: 1,
                    id: 1,
                    isFixed: false,
                    analysisType: 'tree',
                    specificError: specificError,
                    // Calculate precise error position relative to the editable expression
                    preciseErrorPos: isSyntaxError || faultyExpression.length <= 5 ?
                        startPos : // For complete expressions, use original position
                        0, // For precise locations, position is at start
                    preciseErrorToken: faultyExpression,
                    // Store original data for reference
                    originalPreciseErrorPos: startPos,
                    originalErrorToken: faultyExpression
                };

                Logger.debug("🌳 Successfully extracted tree-based faulty node with enhanced context:", subExpression);

                return {
                    subExpressions: [subExpression],
                    hasSubExpressions: true,
                    analysisType: 'tree'
                };
            }

            console.log("⚠️ Could not parse tree analysis data - falling back");
            return null;
        }

        // Extract Phase 2 sub-expression analysis data
        function extractSubExpressionFromError(htmlErrorMessage, originalExpression) {
            Logger.debug("🧩 Extracting Phase 2 sub-expression analysis...");

            // Parse sub-expression error details
            const subExprMatch = htmlErrorMessage.match(/Specific problem in sub-expression: <\/span><span class="errorCode">"([^"]+)"/);
            const subErrorMatch = htmlErrorMessage.match(/Sub-expression error: <\/span><span class="errorCode">([^<]+)/);

            if (subExprMatch && subErrorMatch) {
                const faultySubExpression = subExprMatch[1];
                const subError = subErrorMatch[1];

                // Find position within the original expression
                const position = originalExpression.indexOf(faultySubExpression);

                const subExpression = {
                    fullMatch: faultySubExpression.startsWith('${') ? faultySubExpression : `\${${faultySubExpression}}`,
                    innerExpression: faultySubExpression.startsWith('${') ? faultySubExpression.slice(2, -1) : faultySubExpression,
                    originalFullMatch: faultySubExpression,
                    startPos: position >= 0 ? position : 0,
                    endPos: position >= 0 ? position + faultySubExpression.length : faultySubExpression.length,
                    nestingLevel: 1,
                    id: 1,
                    isFixed: false,
                    analysisType: 'subexpression',
                    specificError: subError
                };

                Logger.debug("🧩 Successfully extracted sub-expression:", subExpression);

                return {
                    subExpressions: [subExpression],
                    hasSubExpressions: true,
                    analysisType: 'subexpression'
                };
            }

            Logger.debug("⚠️ Could not parse sub-expression analysis data - falling back");
            return null;
        }


        //=============== Code to add functions to expressions to be evaluated ======================
        // 
        // 🚨 CRITICAL: MULTI-LOCATION FUNCTION MAINTENANCE
        // ============================================================================
        // When adding or modifying template functions, you MUST update ALL THREE locations:
        // 
        // 1️⃣ SYMFONY (PRIMARY EVALUATION) - src/TemplateExpressionHandler.php
        //    Location: registerCustomFunctions() method
        //    Purpose: Primary evaluation engine with superior error messages
        //    Example:
        //    $this->expressionLanguage->register('functionName',
        //        function ($params) { return sprintf('functionName(%s)', $params); },
        //        function ($arguments, $params) { return $this->functionName($params); }
        //    );
        //
        // 2️⃣ JAVASCRIPT FALLBACK - profiler_form.php (this file, below at ~line 9970)
        //    Location: JavaScript FALLBACK FUNCTIONS section
        //    Purpose: Emergency fallback when Symfony evaluation fails
        //    Example:
        //    function functionName(params) {
        //        // Implementation matching Symfony behavior
        //    }
        //
        // 3️⃣ INSERTION MENU - profiler_form.php (this file, _functions array below)
        //    Location: const _functions array (this section)
        //    Purpose: Shows function in Template Helper insertion menu
        //    Format: ['{functionName(params)}', 'Description and usage example']
        //
        // ⚠️ VALIDATION FUNCTIONS SPECIAL NOTE:
        // For validation functions (requireFieldLength, requireFieldMin, requireFieldRange):
        // - They accept FIELD VALUES directly (not field names)
        // - Used in errCheck field of formfields.json
        // - Example: {requireFieldLength(city, 2, "Please enter city")}
        //   NOT: {requireFieldLength("city", 2, "Please enter city")}
        // ============================================================================

        const _functions = [
            ['{ifThen(condition, "Text_if_true", "Text_if_false")}', 'Conditional text. If condition evaluates to true, returns first text; if false, returns second text. The third parameter is optional (defaults to empty string). E.g., {ifThen(state_abbr == "CA", "the Davis-Stirling Act", "our state regulations governing residential common interest developments")} or simply {ifThen(has_pool, "Pool maintenance is required")} for true-only conditions.'],
            ['{ifThenElse(cond1, "value1", cond2, "value2", ..., "else_value")}', 'Use condition/value pairs in left-to-right order. Returns the value paired with the first true condition. If no condition is true, returns the optional final else value (or empty string if omitted). E.g., {ifThenElse(state_abbr == "CA", "the Davis-Stirling Act", state_abbr == "FL", "Florida statutes", "our state regulations")}.'],
            ['{include("filename")}', 'Includes the contents of a file at this location. Always includes even if duplicate. Silent if file not found. E.g., include("myfile.md")'],
            ['{includeOnce("filename")}', 'Includes the contents of a file only once per evaluation. If already included, skips silently. Silent if file not found. Useful for shared value definitions. E.g., includeOnce("shared_values.md")'],
            ['{require("filename")}', 'Includes the contents of a file at this location. Always includes even if duplicate. Shows ERROR if file not found. E.g., require("required_section.md")'],
            ['{requireOnce("filename")}', 'Includes the contents of a file only once per evaluation. If already included, skips silently. Shows ERROR if file not found. Best for critical dependencies. E.g., requireOnce("essential_values.md")'],
            ['{adaptiveTopic("topic/subtopic")}', 'Inserts a legal Adaptive Topic resolved by topic/subtopic. Single parameter only. E.g., {adaptiveTopic("disclosures/annual_disclosure")}.'],
            ['{let("variable_name", value)}', 'Creates a runtime variable for use in subsequent expressions. Returns empty string (no inline output). E.g., {let("total_dues_income", num_homes * dues_monthly * 12)} creates variable for use as {total_dues_income}.'],
            ['{requireFieldLength(fieldname, minimum_length, "error message")}', 'Validation function that returns an error message if the field value is shorter than the minimum length. Returns empty string if valid. Used in errCheck field. Pass the field value directly (no quotes). E.g., {requireFieldLength(city, 2, "Please enter the city name.")}'],
            ['{requireFieldMin(fieldname, minimum_value, "error message")}', 'Validation function that returns an error message if the numeric field value is below the minimum. Returns empty string if valid. Used in errCheck field. Pass the field value directly (no quotes). E.g., {requireFieldMin(num_directors, 3, "A minimum of 3 directors is required.")}'],
            ['{requireFieldRange(fieldname, min_value, max_value, "error message")}', 'Validation function that returns an error message if the numeric field value is outside the range. Returns empty string if valid. Used in errCheck field. Pass the field value directly (no quotes). E.g., {requireFieldRange(num_homes, 2, 10000, "Not within required range.")}'],
            ['{commafy(number)}', 'Formats a number with thousand separators. E.g., {commafy(1170000)} displays as "1,170,000". Useful for financial values.'],
            ['{upperCase(text)}', 'Converts text to uppercase. E.g., {upperCase(assn_name)}'],
            ['{lowerCase(text)}', 'Converts text to lowercase. E.g., {lowerCase(assn_name)}'],
            ['{titleCase(text)}', 'Converts text to title case while preserving small connector words (except first/last). E.g., {titleCase(assn_name)}'],
            ['{monthify(n, true)}', 'Normalizes a number to a valid month (1-12) using modulo arithmetic, with optional spelling. Default returns month number; pass true to get month name spelled out. Handles negatives and overflow. E.g., {monthify(14)} returns 2 (February as number), {monthify(mo_fiscal_start + 2, true)} returns "March" if fiscal year starts in January, {monthify(mo_annual_meeting - 2)} returns 9 (September as number) if annual meeting is held in November.'],
            ['{monthNum("month")}', 'Converts a month name to its corresponding number (1-12). Case-insensitive. E.g., {monthNum("June")} returns 6, {monthNum("december")} returns 12. Returns 0 if month name is invalid.'],
            ['{number(value)}', 'Explicitly converts a value to a number for mathematical operations. E.g., {annual_budget / number(total_units)} ensures division works correctly.'],
            ['{typeOf(value)}', 'Returns the JavaScript type of a value. E.g., {typeOf(num_homes)} may return "number" or "string" depending on source data.'],
            ['{round(number, precision)}', 'Rounds a number to an optional number of decimal places (precision defaults to 0). E.g., {round(dues_monthly / 3, 2)}'],
            ['{floor(number)}', 'Rounds a number down to the nearest integer. E.g., {floor(num_homes / 8)}'],
            ['{ceil(number)}', 'Rounds a number up to the nearest integer. E.g., {ceil(num_homes / 8)}'],
            ['{abs(number)}', 'Returns the absolute value of a number. E.g., {abs(mo_budget_due)}'],
            ['{min(a, b)}', 'Returns the smaller of two numbers. E.g., {min(num_directors, 7)}'],
            ['{max(a, b)}', 'Returns the larger of two numbers. E.g., {max(num_directors, 5)}'],
            ['{valueExists(variable_name)}', "Returns true if a field has a legitimate value. Pass the field value directly (no quotes)."],
            ['{lengthOf(variable_name)}', 'Returns the length of a field\'s value. Pass the field value directly (no quotes).'],
            ['{hasText(address1, "Cherry Lane")}', "Returns true if a field contains a specific string. Pass the field value directly as first parameter."],
            ['{objJoined(fields.fieldname.options, ", ")}', 'Joins selected checkbox options with a divider string. Pass the checkbox field\'s options object and optional divider (defaults to ", "). E.g., {objJoined(fields.restricted_commons.options, ", ")} returns "patios, garages" if those checkboxes are selected.'],
            ['{pluralize(number, "any word")}', 'If number is 1, returns "word". If not, returns "words". E.g., if we have 2 tennis courts, the expression \'We have {pluralize(tennis_courts, "tennis court")\' would yield, \'We have tennis courts\''],
            ['{conditionalPlural(fieldname, format, "any word", "post")}', 'If number of items in field is greater than 1, adds "s" to string. If "format" number is not 0, includes number of items before string. If "format" number is 2, the number of items is spelled out. Adds "post" string if it exists. E.g., \'We have {conditionalPlural("num_homes", 2, "home", ". ")}\' If the number of homes is 21, the result would be \"We have twenty-one homes. \")'],
            ['{yearsSince(year)}', 'Returns the number of years between the year specified and the present. E.g., if your association was created 15 years ago, \'{assn_name} has been in operation for {yearsSince("yr_assn")} years.\' might be rendered as \'Redwood Acres has been in operation for 15 years.\''],
            ['{numberToWords(num)}', 'Returns the specified number spelled-out. E.g., \'Our association is about {numberToWords({yearsSince("yr_assn")})} years old.\' should yield \'Our association is about fifteen years old.\'']
        ]

        // ============================================================================
        // JAVASCRIPT FALLBACK FUNCTIONS (Emergency Use Only)
        // ============================================================================
        // These simplified functions provide basic emergency fallback if Symfony 
        // evaluation fails. They use modern syntax (field values, not field names).
        // PRIMARY EVALUATION: Symfony ExpressionLanguage (PHP) - full features
        // FALLBACK EVALUATION: JavaScript (below) - simplified implementations
        // 
        // 🚨 CRITICAL: MULTI-LOCATION FUNCTION MAINTENANCE
        // When adding or modifying functions here, ALSO update:
        // 1️⃣ src/TemplateExpressionHandler.php (Symfony primary evaluation)
        // 2️⃣ const _functions array above (~line 9669) (insertion menu)
        // See detailed instructions in comment block above _functions array
        // ============================================================================

        function valueExists(value) { // SIMPLIFIED FALLBACK: Check if value exists directly
            try {
                return !!value; // Return true if value is truthy
            } catch (e) {
                return false; // Fallback to false on error
            }
        }

        function valueOf(fldname) { // Get value of field
            try {
                result = fields[fldname].value ?? "";
            } catch (e) {
                result = "Missing value for field " + fldname + ".";
            }
            return result;
        }

        // Synchronize publication YAML metadata into the global fields object for expression evaluation
        function syncPublicationMetadataFieldsFromYaml(yamlObj = {}) {
            if (typeof fields === 'undefined' || !fields) {
                console.warn('⚠️ syncPublicationMetadataFieldsFromYaml: fields object not ready');
                return false;
            }

            const defaultDate = (() => {
                const now = new Date();
                const months = ['January', 'February', 'March', 'April', 'May', 'June',
                    'July', 'August', 'September', 'October', 'November', 'December'
                ];
                return `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()}`;
            })();

            const data = (yamlObj && typeof yamlObj === 'object') ? yamlObj : {};
            const authorByline = data.author_byline || data.byline || (data.cover && data.cover.byline) || '';

            const assignPubField = (key, value) => {
                fields[key] = {
                    value: value ?? '',
                    type: 'text'
                };
            };

            assignPubField('pub_title', data.title || '');
            assignPubField('pub_subtitle', data.subtitle || '');
            assignPubField('pub_description', data.description || '');
            assignPubField('pub_author', data.author || '');
            assignPubField('pub_author_prefix', data.author_prefix || '');
            assignPubField('pub_author_suffix', data.author_suffix || '');
            assignPubField('pub_author_position', data.author_position || '');
            assignPubField('pub_author_organization', data.author_organization || '');
            assignPubField('pub_author_complete', data.author_complete || authorByline || '');
            assignPubField('pub_date', data.date || defaultDate);

            // Optional author overrides for budget/reserves examples.
            // Keep these as flattened pub_ fields so templates can consume them
            // without depending on nested object access support.
            const sao = (data.special_author_overrides && typeof data.special_author_overrides === 'object') ? data.special_author_overrides : {};
            const saoBudget = (sao.budget && typeof sao.budget === 'object') ? sao.budget : {};
            const saoUtils = (sao.utilities_pct_of_utilities && typeof sao.utilities_pct_of_utilities === 'object') ? sao.utilities_pct_of_utilities : {};

            assignPubField('pub_override_enabled', !!sao.enabled);
            assignPubField('pub_override_budget_operating_pct', saoBudget.operating_pct ?? '');
            assignPubField('pub_override_budget_reserves_pct', saoBudget.reserves_pct ?? '');
            assignPubField('pub_override_util_electricity_pct', saoUtils.electricity ?? '');
            assignPubField('pub_override_util_water_pct', saoUtils.water ?? '');
            assignPubField('pub_override_util_sewer_pct', saoUtils.sewer ?? '');
            assignPubField('pub_override_util_garbage_pct', saoUtils.garbage ?? '');
            assignPubField('pub_override_util_gas_pct', saoUtils.gas ?? '');
            assignPubField('pub_override_util_telecom_pct', saoUtils.telecom ?? '');

            Logger.debug('📄 Publication metadata synced to fields', {
                pub_title: fields.pub_title?.value || '',
                pub_author: fields.pub_author?.value || '',
                pub_date: fields.pub_date?.value || ''
            });
            return true;
        }

        async function evaluatePublicationMetadataFields(yamlObj) {
            if (!syncPublicationMetadataFieldsFromYaml(yamlObj)) {
                throw new Error('Profile fields are not available for publication metadata evaluation.');
            }
            const resolved = {};
            for (const key of ['title', 'subtitle', 'description', 'author', 'author_prefix',
                'author_suffix', 'author_position', 'author_organization', 'author_complete', 'date']) {
                const raw = String(fields[`pub_${key}`].value ?? '');
                let value = '';
                let offset = 0;
                for (const expression of findBalancedExpressions(raw)) {
                    if (expression.isIncomplete) {
                        throw new Error(`Publication ${key}: incomplete expression ${expression.fullMatch}`);
                    }
                    // Evaluate individual expressions, never the document/include pipeline.
                    const data = {};
                    for (const [name, field] of Object.entries(fields)) {
                        data[name] = field && typeof field === 'object' && 'value' in field ?
                            (field.type === 'checkbox' && field.options ? field.options : field.value) : field;
                    }
                    const result = await evaluateExpression(expression.innerExpression, data);
                    if (!result.success) {
                        throw new Error(`Publication ${key}: ${result.error || 'Expression evaluation failed'}`);
                    }
                    value += raw.slice(offset, expression.startIndex) + String(result.value ?? '');
                    offset = expression.endIndex;
                }
                resolved[key] = value + raw.slice(offset);
                fields[`pub_${key}`].value = resolved[key];
            }
            return resolved;
        }

        // Load publication metadata from YAML file and merge into fields object
        async function loadPublicationMetadata(publicationName) {
            console.log('📄 Loading publication metadata for:', publicationName);

            try {
                const assn_ID = fields.assn_ID.value;
                const yamlFileName = `${publicationName}_YAML.yaml`;
                const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

                // Fetch YAML data from server
                const formData = new FormData();
                formData.append('assn_ID', assn_ID);
                formData.append('action', 'getYamlData');
                formData.append('yamlFileRelativePath', yamlPathToFetch);
                formData.append('publicationTitle', publicationName);
                formData.append('publicationSubtitle', '');
                formData.append('publicationAuthor', '');

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();

                if (!result.success || !result.data) {
                    console.warn('⚠️ Failed to load YAML data:', result.message);
                    return false;
                }

                // Parse YAML content
                let yamlContentToParse = result.data;
                let parsedYaml = {};

                if (typeof yamlContentToParse === 'string') {
                    let cleaned = yamlContentToParse.trim();
                    // Remove starting delimiter if present
                    if (cleaned.startsWith('---')) {
                        const firstDelimiterEnd = cleaned.indexOf('\n');
                        if (firstDelimiterEnd !== -1) {
                            cleaned = cleaned.substring(firstDelimiterEnd + 1);
                        }
                    }
                    // Remove ending delimiter if present
                    const lastDelimiterPos = cleaned.lastIndexOf('\n---');
                    if (lastDelimiterPos !== -1) {
                        cleaned = cleaned.substring(0, lastDelimiterPos);
                    }
                    cleaned = cleaned.trim();

                    parsedYaml = jsyaml.load(cleaned, {
                        schema: jsyaml.CORE_SCHEMA
                    }) || {};
                }

                // Merge publication metadata into fields object with pub_ prefix
                if (parsedYaml && typeof parsedYaml === 'object' && !Array.isArray(parsedYaml)) {
                    await evaluatePublicationMetadataFields(parsedYaml);

                    console.log('✅ Publication metadata loaded:', {
                        title: fields.pub_title.value,
                        subtitle: fields.pub_subtitle.value,
                        author: fields.pub_author.value,
                        author_complete: fields.pub_author_complete.value,
                        date: fields.pub_date.value
                    });
                    return true;
                } else {
                    console.warn('⚠️ Parsed YAML is not an object');
                    return false;
                }

            } catch (error) {
                console.error('❌ Error loading publication metadata:', error);
                return false;
            }
        }

        // Initialize default publication metadata (for when no YAML file exists yet)
        function initializeDefaultPublicationMetadata() {
            syncPublicationMetadataFieldsFromYaml({});

            console.log('📋 Default publication metadata initialized');
        }

        // Make functions globally accessible
        window.loadPublicationMetadata = loadPublicationMetadata;
        window.initializeDefaultPublicationMetadata = initializeDefaultPublicationMetadata;
        window.syncPublicationMetadataFieldsFromYaml = syncPublicationMetadataFieldsFromYaml;

        function
        let (varName, value) { // Runtime variable assignment - adds to fields object
            try {
                // Create or update field in global fields object
                if (typeof fields[varName] === 'undefined') {
                    fields[varName] = {
                        value: value,
                        type: 'text'
                    };
                } else {
                    fields[varName].value = value;
                }

                // Also add to _fullTemplateData so it's available for Symfony evaluations
                if (window._fullTemplateData) {
                    window._fullTemplateData[varName] = value;
                }

                console.log(`📝 let(): Created variable '${varName}' = '${value}'`);
                return ''; // Return empty string (variable assignment doesn't produce output)
            } catch (e) {
                console.error(`❌ let(): Failed to create variable '${varName}':`, e);
                return ''; // Return empty string even on error
            }
        }

        function number(value) { // Explicit number conversion for mathematical operations
            try {
                const num = Number(value);
                return isNaN(num) ? 0 : num;
            } catch (e) {
                console.error(`❌ number(): Failed to convert '${value}' to number:`, e);
                return 0; // Fallback to 0 on error
            }
        }

        function lengthOf(value) { // SIMPLIFIED FALLBACK: Get length of value directly
            try {
                return String(value).length;
            } catch (e) {
                return 0; // Fallback to 0 on error
            }
        }

        function requireFieldLength(fieldValue, minsize, emsg) { // Check if field value is at least this long
            if (emsg === undefined) {
                emsg = "This field is required.";
            }
            // Field value is passed directly (not field name)
            const value = fieldValue || "";
            if (value.length >= minsize) { // If value exists and is of minimum size
                return ""; // Return no error message
            } else {
                return emsg; // Return error message
            }
        }

        function requireFieldMin(fieldValue, minval, emsg) { // Check if numeric field value is at least this value
            if (emsg === undefined) {
                emsg = "This value must be at least " + minval + ".";
            }
            // Field value is passed directly (not field name)
            const value = fieldValue || "";
            const numValue = Number(value);
            if (value && !isNaN(numValue) && numValue >= minval) { // If value exists and is of minimum size
                return ""; // Return no error message
            } else {
                return emsg; // Return error message
            }
        }

        function requireFieldRange(fieldValue, minval, maxval, emsg) { // Check if numeric field value is within limits
            if (emsg === undefined) {
                emsg = "This value must be between " + minval + " and " + maxval + ".";
            }
            // Field value is passed directly (not field name)
            const value = fieldValue || "";
            const numValue = Number(value);
            if (value && !isNaN(numValue) && numValue >= minval && numValue <= maxval) { // If value exists and is within range
                return ""; // Return no error message
            } else {
                return emsg; // Return error message
            }
        }

        function objJoined(fieldNameOrObj, divider) { // Join selected checkbox items in object list that have a value of true
            divider = divider || ', '; // Default divider
            let result = ""; // Initialize result
            let obj = fieldNameOrObj; // Assume it's already an object

            // If it's a string (field name), look up the field's options
            if (typeof fieldNameOrObj === 'string') {
                try {
                    const field = fields[fieldNameOrObj];
                    if (field && field.options) {
                        obj = field.options;
                    } else {
                        console.warn(`objJoined: Field "${fieldNameOrObj}" not found or has no options`);
                        return "[No items selected]";
                    }
                } catch (e) {
                    console.error(`objJoined: Error accessing field "${fieldNameOrObj}":`, e);
                    return "[Error accessing field]";
                }
            }

            // Iterate through object and collect selected items
            for (let key in obj) {
                if (obj[key] === true) { // If checkbox is checked
                    result += key + divider; // Join object name with divider
                }
            }

            if (result === "") {
                return "[Nothing selected from list of items]";
            }

            // Remove trailing divider
            return result.substring(0, result.length - divider.length);
        }

        function hasText(haystack, needle) { // SIMPLIFIED FALLBACK: Check if value contains search string
            try {
                return String(haystack).toLowerCase().includes(String(needle).toLowerCase());
            } catch (e) {
                return false; // Fallback to false on error
            }
        }

        function insertFile(file) { // Insert template file into document
            const result = []; // Initialize result as array
            let f = sel_pub_folder + file;
            result = getFile(f); // Get file from server
            return result; // Return result
        }

        function include(file) { // Include file in document without conditions; not used in expressions
            var result = []; // Initialize result as array
            let f = sel_pub_folder + file;
            result = getFile(f); // Get file from server
            /*             if (result[1].length > 0) { // If error message exists
                            return ` [$ {
                    result[1]
                }] `; // Return error message
                        } else {
                            return result[0]; // Return file
                        }
             */
            return result; // Return result
        }

        // Global registry for tracking included files (reset per evaluation)
        window._includedFiles = window._includedFiles || new Set();

        function includeOnce(file) { // Include file only once, silent if not found
            const fullPath = sel_pub_folder + file;

            // Check if already included
            if (window._includedFiles.has(fullPath)) {
                console.log(`📝 includeOnce: File already included, skipping: ${file}`);
                return ''; // Return empty string
            }

            // Mark as included before loading to prevent circular dependencies
            window._includedFiles.add(fullPath);

            try {
                const result = getFile(fullPath);
                return result;
            } catch (error) {
                console.log(`⚠️ includeOnce: File not found (silent): ${file}`);
                return ''; // Silent failure for includeOnce
            }
        }

        function require(file) { // Include file, always load, error if not found
            const fullPath = sel_pub_folder + file;

            try {
                const result = getFile(fullPath);
                return result;
            } catch (error) {
                const errorMsg = `[ERROR: Required file not found: ${file}]`;
                console.error(`❌ require: ${errorMsg}`);
                return errorMsg; // Return error in output
            }
        }

        function requireOnce(file) { // Include file only once, error if not found
            // 🚨 NOTE: This should never run for template include markup. If it does,
            // we return the original include string so genDoc2's pattern-matcher can
            // process it on the next pass instead of leaving a placeholder.
            console.warn(`⚠️ requireOnce() evaluated as a function; returning original include for later processing. File: ${file}`);
            return `{requireOnce("${file}")}`;
        }

        // Make includeOnce, require, and include aliases
        function includeOnce(file) {
            return `{includeOnce("${file}")}`;
        }

        function require(file) {
            console.warn(`⚠️ require() evaluated as a function; returning original include for later processing. File: ${file}`);
            return `{require("${file}")}`;
        }

        function include(file) {
            console.warn(`⚠️ include() evaluated as a function; returning original include for later processing. File: ${file}`);
            return `{include("${file}")}`;
        }

        // Helper function to reset the included files registry (called at start of each evaluation)
        function resetIncludedFiles() {
            window._includedFiles = new Set();
            console.log('🔄 Include registry reset');
        }

        function markPublicationSource(content, sourcePath) {
            return '\n\n<!--hoa-source:start:' + encodeURIComponent(sourcePath) + '-->\n\n' +
                content + '\n\n<!--hoa-source:end-->\n\n';
        }

        async function getFile(file) {
            // Included/required template files are fetched by direct URL, so the browser's HTTP
            // cache can otherwise serve pre-edit content during Generate/Test Publish.
            const bustedFile = file + (file.includes('?') ? '&' : '?') + 'cb=' + Date.now();
            let filePromise = new Promise(function(resolve, reject) {
                let req = new XMLHttpRequest();
                req.open('GET', bustedFile);
                req.setRequestHeader('Cache-Control', 'no-cache, no-store, max-age=0');
                req.setRequestHeader('Pragma', 'no-cache');
                req.timeout = 2000; // timeout in milliseconds
                req.onload = function() {
                    if (req.status == 200) {
                        resolve(req.response);
                    } else {
                        reject(new Error(`File not found: ${file}`));
                    }
                };
                req.onerror = function() {
                    reject(new Error(`Network error loading file: ${file}`));
                };
                req.ontimeout = function() {
                    reject(new Error(`Timeout loading file: ${file}`));
                };
                req.send();
            });
            return await filePromise; // Return file contents or throw error
        }

        // Add an "s" to string 'str' if number in field 'fn' is greater than 1. Include number of items if 'form' is not false or 0. If 'form' is equal to 2, express number in written form. Add 'post' string if it exists.
        function conditionalPlural(fn, form, str, post) { // If number of items in field is greater than 1, add 's' to string
            post = post ?? ""; // Ensure post string exists
            let result = ""; // Initialize result
            try {
                let rawValue;
                if (typeof fn === 'string' && fields && fields[fn] && typeof fields[fn] === 'object' && 'value' in fields[fn]) {
                    // Legacy mode: field name passed in
                    rawValue = fields[fn].value;
                } else if (fn && typeof fn === 'object' && 'value' in fn) {
                    // Modern mode: field wrapper object passed directly
                    rawValue = fn.value;
                } else {
                    // Modern mode: direct numeric value passed in
                    rawValue = fn;
                }

                const num = Number(rawValue);
                if (!num) { // If no items or undefined
                    return ""; // Return empty string if no items
                }
                result = num > 1 ? str + "s" : str;
                if (!!form) {
                    if (form === 2) {
                        result = numberToWords(num) + " " + result; // Include number of items in written form
                    } else {
                        result = num + " " + result // Include number of items;
                    }
                    result = result + post; // Add post string
                }
            } catch (e) {
                Logger.debug("Cannot determine if plural is needed for field '" + fn + "'.");
            }
            return result; // Return result                                   
        }

        function pluralize(num, word) { // Add "s" if number more than one
            return num > 1 ? word + "s" : word;
        }

        function typeOf(value) { // Returns type of value (number, string, boolean, object, undefined)
            return typeof value;
        }

        function yearsSince(year) {
            // A field name ("yr_assn") reads that field; a value ("2030", as profile values arrive) is used as is.
            const yr = (typeof year === "string" && fields[year]) ? Number(fields[year].value) : Number(year);
            const currentYear = new Date().getFullYear();
            return currentYear - yr;
        }

        function numberToWords(num) {
            num = Number(num); // Ensure it's a number
            if (num === 0) return 'zero';
            const belowTwenty = [
                'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
                'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'
            ];
            const tens = [
                'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'
            ];
            const thousands = [
                '', 'thousand', 'million', 'billion', 'trillion'
            ];

            function helper(n) {
                if (n === 0) return '';
                else if (n < 20) return belowTwenty[n - 1] + ' ';
                else if (n < 100) return tens[Math.floor(n / 10) - 2] + ' ' + helper(n % 10);
                else return belowTwenty[Math.floor(n / 100) - 1] + ' hundred ' + helper(n % 100);
            }
            let result = '';
            let thousandCounter = 0;
            while (num > 0) {
                if (num % 1000 !== 0) {
                    result = helper(num % 1000) + thousands[thousandCounter] + ' ' + result;
                }
                num = Math.floor(num / 1000);
                thousandCounter++;
            }
            return result.trim();
        }

        function upperCase(text) {
            if (typeof text !== 'string') {
                text = String(text);
            }
            return text.toUpperCase();
        }

        function lowerCase(text) {
            if (typeof text !== 'string') {
                text = String(text);
            }
            return text.toLowerCase();
        }

        function titleCase(text) {
            if (typeof text !== 'string') {
                text = String(text);
            }

            // List of words that should not be capitalized (articles, prepositions, conjunctions)
            const lowercaseWords = [
                'a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'if', 'in', 'is',
                'nor', 'of', 'on', 'or', 'the', 'to', 'up', 'yet', 'with', 'from',
                'into', 'onto', 'upon', 'over', 'under', 'above', 'below', 'across',
                'through', 'during', 'before', 'after', 'until', 'while', 'since'
            ];

            // Split into words while preserving whitespace
            const words = text.toLowerCase().split(/(\s+)/);

            for (let i = 0; i < words.length; i++) {
                const word = words[i].trim();

                // Skip if it's just whitespace
                if (!word || /^\s+$/.test(words[i])) {
                    continue;
                }

                // Always capitalize first and last words, regardless of type
                if (i === 0 || i === words.length - 1) {
                    words[i] = words[i].charAt(0).toUpperCase() + words[i].slice(1);
                }
                // For middle words, check if they should remain lowercase
                else if (lowercaseWords.includes(word)) {
                    // Keep lowercase
                } else {
                    // Capitalize significant words
                    words[i] = words[i].charAt(0).toUpperCase() + words[i].slice(1);
                }
            }

            return words.join('');
        }

        // Function to get profile variables organized by section for template development
        function getProfileVariables() {
            console.log('getProfileVariables called');

            var variables = [];

            // Check if we have the required data
            if (typeof sectionNames === 'undefined' || typeof formsdata === 'undefined') {
                console.error('Required variables not available for getProfileVariables');
                return [];
            }

            console.log('sectionNames available:', sectionNames);
            console.log('formsdata available:', Object.keys(formsdata || {}).length + ' sections');

            // Determine data source: use selectedTemplateProfile in author mode if available, otherwise use fields
            let dataSource = fields; // Default to current form fields
            let isUsingTestProfile = false;

            // Check if we're in developer mode and have a selected test profile
            if (typeof isDeveloperMode !== 'undefined' && isDeveloperMode &&
                typeof selectedTemplateProfile !== 'undefined' && selectedTemplateProfile) {
                console.log('Developer mode detected with test profile available');
                console.log('selectedTemplateProfile structure:', selectedTemplateProfile);
                console.log('Sample field structure:', selectedTemplateProfile.assn_name);
                dataSource = selectedTemplateProfile;
                isUsingTestProfile = true;
            }

            console.log('Using data source:', isUsingTestProfile ? 'selectedTemplateProfile' : 'fields object');

            // Always use formsdata for section organization, but get current values from appropriate data source
            // Iterate through sections in order
            for (let sectionName of sectionNames) {
                if (sectionName === 'setup' || sectionName === 'appearance') continue; // Skip system sections

                var sectionData = formsdata[sectionName];
                if (!sectionData) continue;

                var sectionVariables = [];

                // Get all fields in this section
                for (let fieldKey in sectionData) {
                    if (fieldKey.startsWith('section') || fieldKey.startsWith('_')) continue; // Skip metadata

                    var field = sectionData[fieldKey];
                    // Include fields that have either placeholder OR label (radio buttons have labels, not placeholders)
                    if (field && (field.placeholder || field.label)) {
                        // Get current value from appropriate data source
                        let currentValue = '';
                        if (isUsingTestProfile) {
                            // For test profile, handle nested object structure
                            const profileData = dataSource[fieldKey];
                            if (profileData && typeof profileData === 'object') {
                                // If it's an object, try to get the 'value' property
                                currentValue = profileData.value || profileData.default_value || '';
                            } else {
                                // If it's a simple value, use it directly
                                currentValue = profileData || '';
                            }
                        } else {
                            // For fields object, use the standard structure
                            if (typeof fields !== 'undefined' && fields[fieldKey]) {
                                currentValue = fields[fieldKey].value || '';
                            } else {
                                currentValue = field.value || field.default_value || '';
                            }
                        }

                        // Evaluate hlpMsg expressions before using as tooltip
                        let evaluatedHelpMsg = '';
                        if (field.hlpMsg) {
                            try {
                                evaluatedHelpMsg = evalExpressionsSync(field, "'hlpMsg' help message field text", field.hlpMsg);
                            } catch (e) {
                                console.warn('Error evaluating hlpMsg for field ' + fieldKey + ':', e);
                                evaluatedHelpMsg = field.hlpMsg; // Use original if evaluation fails
                            }
                        }

                        sectionVariables.push({
                            key: fieldKey,
                            placeholder: field.placeholder || field.label, // Use label if placeholder doesn't exist
                            value: currentValue,
                            helpMsg: evaluatedHelpMsg
                        });
                    }
                }

                // Keep variables in their original order from formsdata (no sorting)

                if (sectionVariables.length > 0) {
                    variables.push({
                        sectionName: sectionName,
                        sectionTitle: sectionData.section_descrip || sectionName,
                        variables: sectionVariables
                    });
                }
            }

            // Add Publication Metadata section (always available, after profile sections)
            // Use the same dataSource logic as profile variables
            const getPubValue = (fieldKey) => {
                if (isUsingTestProfile) {
                    const profileData = dataSource[fieldKey];
                    if (profileData && typeof profileData === 'object') {
                        return profileData.value || profileData.default_value || '';
                    }
                    return profileData || '';
                } else {
                    const value = fields[fieldKey]?.value || '';
                    return value;
                }
            };

            const pubMetadataVars = [{
                    key: 'pub_title',
                    placeholder: 'Publication Title',
                    value: getPubValue('pub_title'),
                    helpMsg: 'The title of this publication from YAML metadata'
                },
                {
                    key: 'pub_subtitle',
                    placeholder: 'Publication Subtitle',
                    value: getPubValue('pub_subtitle'),
                    helpMsg: 'The subtitle of this publication from YAML metadata'
                },
                {
                    key: 'pub_description',
                    placeholder: 'Publication Description',
                    value: getPubValue('pub_description'),
                    helpMsg: 'Description of this publication from YAML metadata'
                },
                {
                    key: 'pub_author',
                    placeholder: 'Author Name',
                    value: getPubValue('pub_author'),
                    helpMsg: 'Author name from YAML metadata'
                },
                {
                    key: 'pub_author_prefix',
                    placeholder: 'Author Prefix',
                    value: getPubValue('pub_author_prefix'),
                    helpMsg: 'Author prefix (e.g., "Dr.") from YAML metadata'
                },
                {
                    key: 'pub_author_suffix',
                    placeholder: 'Author Suffix',
                    value: getPubValue('pub_author_suffix'),
                    helpMsg: 'Author suffix (e.g., "Jr.") from YAML metadata'
                },
                {
                    key: 'pub_author_position',
                    placeholder: 'Author Position',
                    value: getPubValue('pub_author_position'),
                    helpMsg: 'Author position/title from YAML metadata'
                },
                {
                    key: 'pub_author_organization',
                    placeholder: 'Author Organization',
                    value: getPubValue('pub_author_organization'),
                    helpMsg: 'Author organization from YAML metadata'
                },
                {
                    key: 'pub_author_complete',
                    placeholder: 'Formatted Author Display',
                    value: getPubValue('pub_author_complete'),
                    helpMsg: 'Complete formatted author display from YAML metadata'
                },
                {
                    key: 'pub_date',
                    placeholder: 'Publication Date',
                    value: getPubValue('pub_date'),
                    helpMsg: 'Publication date from YAML metadata'
                }
            ];

            variables.push({
                sectionName: 'publication',
                sectionTitle: 'Publication',
                variables: pubMetadataVars
            });

            console.log('Final variables result:', variables.length + ' sections (including Publication)');
            console.log('Data source used:', isUsingTestProfile ? 'Test Profile' : 'Current Form Fields');
            console.log('Publication section variables count:', pubMetadataVars.length);
            console.log('Sample pub values:', {
                pub_title: pubMetadataVars[0].value,
                pub_author: pubMetadataVars[3].value
            });
            return variables;
        }

        // Make function globally accessible
        window.getProfileVariables = getProfileVariables;

        // Function to show the variable/functions picker in the slide-in Template Helper panel.
        function showVariablePicker(editor) {
            toggleTemplateVariablesPanel(editor);
        }

        // Make function globally accessible
        window.showVariablePicker = showVariablePicker;

        //=============== Code to save formfields.json object back to file - Not currently used
        // This is not currently used. It was intended to save the form fields back to the server, but it is not implemented.
        /*         function saveFormFields(formsdata) {
                    var request = new XMLHttpRequest();
                    request.open('POST', '<?php echo ($path_utilities) ?>save_config_file.php', true);
                    request.setRequestHeader('Content-Type', 'application/json;charset=UTF-8');
                    request.onload = function() {
                        if (request.status >= 200 && request.status < 400) {
                            console.log('Form fields saved successfully.');
                        } else {
                            console.error('Error saving form fields.');
                        }
                    };
                    request.onerror = function() {
                        console.error('Request failed.');
                    };
                    request.send(JSON.stringify(formsdata));
                }
         */
        //=============== Code to calculate unique association identifier
        // 1st 14-digits of string composed of (5-digit zip + 3-digit address + first 20 chars of (formal name + state) with no spaces or punctuation. From that, the first 4 digits of a calculated checksum is added (to prevent 'guessing' another association's id) and inserted after the 5-digit zip.
        // Returns '' until the required fields are filled. Has no side effects.
        function computeAssnIdFromFields() {
            try {
                if (fields.zip.value.length >= 5 && fields.address1.value.length >= 3 && fields.formal_name.value.length >= 6 && fields.state.value.length >= 3) { // Ensure fields are filled
                    let id = fields.zip.value.substr(0, 5) + fields.address1.value.substr(0, 3) + fields.formal_name.value.substr(0, 20) + fields.state.value;
                    id = id.match(/\w/g).join("").substr(0, 14).toUpperCase(); // Remove whitespace and Limit to 14 characters
                    let chksm = (generateChecksum(id) * 9).toString().substr(0, 4); // Get checksum digits
                    return id.substr(0, 5) + chksm + id.substr(5, 99); // Insert checksum after 5-digit zip
                }
            } catch (e) {
                console.warn("Error getting fields to calculate unique assn id: " + e);
            }
            return "";
        }

        // Normal mode: compute the association ID, show it, and remember it (cookie) for the next visit.
        function create_assn_ID() {
            const id = computeAssnIdFromFields();
            if (!id) {
                return "";
            }
            formsdata.setup.assn_ID.value = id; // Update association ID in form fields
            saveCookie(); // Save association ID in cookie
            return id;
        }

        //=============== Test profile association ID
        // A test profile is identified by its file name, Profile_<assn_ID>.json, which Test Publish
        // already uses as the association ID. A profile created by editing another one can still
        // carry the original's assn_ID, so loading and saving take the ID from the file name. Test
        // profiles never call create_assn_ID(): that would overwrite the normal-mode cookie.
        function testProfileAssnIdFromFilename(filename) {
            const match = String(filename || '').match(/^Profile_([A-Za-z0-9]+)\.json$/);
            return match ? match[1] : '';
        }

        // fallbackToFields: when the file name holds no ID, use the ID computed from the profile's
        // own address and name (used when saving).
        function applyTestProfileAssnId(filename, fallbackToFields = false) {
            if (typeof fields === 'undefined' || !fields || !fields.assn_ID) {
                return;
            }
            const id = testProfileAssnIdFromFilename(filename) || (fallbackToFields ? computeAssnIdFromFields() : '');
            if (!id || fields.assn_ID.value === id) {
                return;
            }
            if (fields.assn_ID.value) {
                console.warn(`Test profile ${filename} has association ID "${fields.assn_ID.value}"; using "${id}". Saving the profile records the correction.`);
            }
            fields.assn_ID.value = id;
        }

        //=============== Code to calculate unique author identifier
        // 1st 14-digits of string composed of (uid + last_name + first_name + zip) with no spaces or punctuation. 
        // From that, the first 4 digits of a calculated checksum is added (to prevent 'guessing' another author's id).
        async function create_author_ID() {
            try {
                // Get user info from server to get uid, last_name, first_name
                const userInfo = await getUserInfo();

                if (!userInfo.success || !userInfo.data) {
                    console.warn("Error getting user info for author ID creation");
                    return "";
                }

                const {
                    uid,
                    last_name,
                    first_name
                } = userInfo.data;
                const zip = fields.zip?.value || "";

                if (!uid || !last_name || !first_name || zip.length < 5) {
                    console.warn("Missing required fields for author ID: uid, last_name, first_name, zip");
                    return "";
                }

                // Create base string: uid + last_name + first_name + zip
                let id = uid + last_name + first_name + zip;
                id = id.match(/\w/g).join("").substr(0, 14).toUpperCase(); // Remove whitespace and limit to 14 characters

                // Generate checksum using same method as assn_ID
                let chksm = (generateChecksum(id) * 9).toString().substr(0, 4); // Get checksum digits
                id = id.substr(0, 5) + chksm + id.substr(5, 99); // Insert 4-digit checksum after first 5 characters

                console.log('Generated author ID:', id);
                return id;

            } catch (e) {
                console.warn("Error creating author ID: " + e);
                return "";
            }
        }

        // Helper function to get user info from server
        async function getUserInfo() {
            try {
                const response = await fetch('../docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'getUserInfo'
                    })
                });

                return await response.json();
            } catch (error) {
                console.error('Error getting user info:', error);
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // ================ Save the association ID into a cookie so can automatically reload on next visit
        function saveCookie() {
            const value = formsdata.setup.assn_ID.value; // Retrieve the value from formsdata.setup.assn_ID.value
            // Define the cookie name and expiration date
            const cookieName = "assn_ID";
            const expirationDays = 2 * 365; // Cookie will expire in 2 years
            const date = new Date(); // Create the expiration date string
            date.setTime(date.getTime() + (expirationDays * 24 * 60 * 60 * 1000));
            const expires = "expires=" + date.toUTCString();
            document.cookie = cookieName + "=" + value + ";" + expires + ";path=/"; // Save the cookie
        }

        function loadCookie() {
            // First try to load from cookie
            const cookieName = "assn_ID="; // Indicate the cookie name
            const decodedCookie = decodeURIComponent(document.cookie);
            const cookieArray = decodedCookie.split(';'); // Split the cookie string into an array
            for (let i = 0; i < cookieArray.length; i++) {
                let cookie = cookieArray[i].trim();
                if (cookie.indexOf(cookieName) === 0) { // Find the cookie with the specified name
                    const value = cookie.substring(cookieName.length, cookie.length);
                    formsdata.setup.assn_ID.value = value;
                    console.log('loadCookie: Loaded assn_ID from cookie:', value);
                    // Restore to PHP session in case it expired
                    restoreAssnIdToSession(value);
                    return value;
                }
            }

            // If cookie not found, try localStorage as fallback (more persistent)
            const localStorageValue = localStorage.getItem('assn_ID');
            if (localStorageValue) {
                formsdata.setup.assn_ID.value = localStorageValue;
                // Also restore the cookie for consistency
                setCookie('assn_ID', localStorageValue, 3650);
                console.log('loadCookie: Loaded assn_ID from localStorage (cookie was deleted):', localStorageValue);
                // Restore to PHP session
                restoreAssnIdToSession(localStorageValue);
                return localStorageValue;
            }

            return null; // Return null if neither cookie nor localStorage has the value
        }

        /**
         * Restore assn_ID to PHP session
         * Syncs client-side localStorage/cookie value back to server-side session
         */
        async function restoreAssnIdToSession(assn_ID) {
            if (!assn_ID) return;

            try {
                const response = await fetch('/restore_assn_id_session.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'assn_ID=' + encodeURIComponent(assn_ID)
                });

                const result = await response.json();
                if (result.success) {
                    console.log('✅ Session restored: assn_ID synced to PHP session');
                } else if (result.requiresLogin) {
                    console.log('ℹ️ Session restoration skipped: User not logged in');
                } else {
                    console.warn('⚠️ Session restoration failed:', result.error);
                }
            } catch (error) {
                console.log('ℹ️ Session restoration request failed (may be normal):', error.message);
            }
        }

        // Shows when the profile on screen was last saved: the file's time on load, now on
        // save, blank for a profile not yet saved. (edit.php has its own editor label.)
        function updateProfileLastSaved(dateInput) {
            const saveInfoDiv = document.getElementById('lastSavedSpan');
            if (!saveInfoDiv) return;

            const dateValue = dateInput instanceof Date ? dateInput : new Date(dateInput ?? NaN);
            if (dateInput == null || Number.isNaN(dateValue.getTime())) {
                saveInfoDiv.innerHTML = '&nbsp;';
                return;
            }

            const localTimeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            const formatter = new Intl.DateTimeFormat(undefined, {
                year: 'numeric',
                month: 'numeric',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                second: '2-digit',
                timeZone: localTimeZone
            });

            saveInfoDiv.textContent = formatter.format(dateValue);
        }

        function showProfileSaveSuccess(errorDiv, message, color) {
            updateProfileLastSaved(new Date());

            if (!errorDiv) return;

            errorDiv.innerHTML = '<span style="color: ' + color + ';">' + message + '</span>';
            setTimeout(() => {
                if (errorDiv) errorDiv.innerHTML = '';
            }, 2000);
        }

        function generateChecksum(key) { // This will be included in ID to prevent guessing
            let checksum = 0; // Initialize checksum
            for (let i = 0; i < key.length; i++) { // Calculate checksum by summing ASCII values of characters
                checksum += key.charCodeAt(i);
            }
            return checksum;
        }

        //=============== Code to save user-entered form fields to Json file
        function saveJsonProfile(fields) {
            // Check if we're in author mode and should save as test profile
            if (isAuthorMode()) {
                return saveTestProfile(fields);
            }

            // Normal mode: proceed with standard profile save
            return saveUserProfile(fields);
        }

        function saveUserProfile(fields) {
            //fields.app_version = "<?php echo $app_version; ?>"; // Record app version to address upgrade management
            Object.defineProperty(fields, "app_version", {
                value: "<?php echo $app_version; ?>"
            });
            let msg = ""; // Initialize message
            console.log('saveUserProfile: Starting save process');

            // Clear any previous error messages
            const errorDiv = document.getElementById('errMsgID_btn_save_profile');
            if (errorDiv) errorDiv.innerHTML = '';

            //assn_ID = create_assn_ID() ?? ""; // Get unique associaton id
            // create_assn_ID() returns undefined when required fields are not yet
            // filled; coalesce to "" so the length check below is safe and the
            // missing-fields alert (else branch) is reached instead of throwing.
            assn_ID = create_assn_ID() ?? ""; // Get unique associaton id
            console.log('saveUserProfile: Generated assn_ID:', assn_ID);

            if (assn_ID.length >= 14) { // Require at least this many characters for unique identifier

                const JsonData = JSON.stringify(fields); // Convert fields object to JSON string
                console.log('saveUserProfile: JsonData length:', JsonData.length);

                let request = new XMLHttpRequest();
                request.open('POST', '<?php echo $url_save_json_profile; ?>', true);
                request.setRequestHeader('Content-Type', 'application/json;charset=UTF-8');
                request.onload = function() {
                    console.log('saveUserProfile: Request completed with status:', request.status);
                    console.log('saveUserProfile: Response text:', request.responseText);

                    if (request.status >= 200 && request.status < 400) {
                        try {
                            let response = JSON.parse(request.responseText);
                            msg = "Successfully saved.";
                            console.log('saveUserProfile: Success response:', response);

                            // Store assn_ID in both cookie and localStorage for maximum persistence
                            setCookie('assn_ID', assn_ID, 3650); // Store for 10 years (effectively permanent)
                            localStorage.setItem('assn_ID', assn_ID);
                            console.log('saveUserProfile: Stored assn_ID in cookie and localStorage:', assn_ID);

                            showProfileSaveSuccess(errorDiv, 'Profile saved successfully!', 'green');
                        } catch (e) {
                            msg = "Error parsing server response.";
                            console.error('saveUserProfile: JSON parse error:', e);
                            console.error('saveUserProfile: Raw response:', request.responseText);
                            if (errorDiv) errorDiv.innerHTML = msg;
                        }
                    } else {
                        msg = "Error saving profile.";
                        console.error('saveUserProfile: Server error:', request.responseText);
                        if (errorDiv) errorDiv.innerHTML = msg + ' (Status: ' + request.status + ')';
                    }
                };
                request.onerror = function() {
                    msg = "Connection error while saving profile.";
                    console.error('saveUserProfile: Connection error');
                    if (errorDiv) errorDiv.innerHTML = msg;
                };
                const payload = {
                    JsonData: JsonData,
                    //assn_ID: assn_ID
                    assn_ID: assn_ID
                };
                console.log('saveUserProfile: Sending payload:', payload);
                request.send(JSON.stringify(payload));
            } else {
                msg = "You must enter the physical address and formal name before a unique association identifier can be created.";
                console.log('saveUserProfile: Missing required fields for assn_ID');
                console.log('saveUserProfile: Current field values:');
                console.log('  zip:', fields.zip?.value || 'undefined');
                console.log('  address1:', fields.address1?.value || 'undefined');
                console.log('  formal_name:', fields.formal_name?.value || 'undefined');

                // Identify exactly which required fields are still missing so the
                // alert can guide the user. These are the inputs create_assn_ID()
                // needs to form the unique association identifier.
                const requiredForSave = [{
                        name: 'formal_name',
                        label: 'Formal name',
                        minLen: 6
                    },
                    {
                        name: 'address1',
                        label: 'Street address',
                        minLen: 3
                    },
                    {
                        name: 'state',
                        label: 'State',
                        minLen: 3
                    },
                    {
                        name: 'zip',
                        label: 'ZIP/postal code',
                        minLen: 5
                    }
                ];
                const missing = requiredForSave.filter(f => {
                    const v = fields[f.name]?.value ?? '';
                    return String(v).trim().length < f.minLen;
                }).map(f => f.label);

                const missingList = missing.length ?
                    '<ul style="margin: 8px 0 0 18px; padding: 0;">' +
                    missing.map(l => '<li>' + l + '</li>').join('') + '</ul>' :
                    '';

                const alertMessage =
                    'Before your profile can be saved, please provide the association\u2019s name and physical address. ' +
                    'These are used to create a unique identifier for your association.' +
                    (missingList ? '<p style="margin: 10px 0 0 0;">Still needed:</p>' + missingList : '');

                if (typeof showAlert === 'function') {
                    showAlert({
                        message: alertMessage,
                        title: 'Profile not yet saved',
                        type: 'warning'
                    });
                }

                const errorDiv = document.getElementById('errMsgID_btn_save_profile');
                if (errorDiv) errorDiv.innerHTML = msg;
            }
        }

        //=============== Test Profile Save Function
        async function saveTestProfile(fields) {
            console.log('saveTestProfile: Starting test profile save process');

            const currentProfile = getCurrentTestProfile();
            const errorDiv = document.getElementById('errMsgID_btn_save_profile');

            // Clear any previous error messages
            if (errorDiv) errorDiv.innerHTML = '';

            // Determine filename
            let filename = currentProfile.filename;
            if (!filename) {
                // Prompt for filename if not set
                filename = prompt("Enter a name for this test profile:", "test_profile");
                if (!filename) {
                    if (errorDiv) errorDiv.innerHTML = "Test profile save cancelled.";
                    return;
                }
                if (!filename.endsWith('.json')) {
                    filename += '.json';
                }
            }

            // Get association ID for directory access
            const assn_ID = resolveProfileAssociationId();
            if (!assn_ID || assn_ID.length < 14) {
                if (errorDiv) errorDiv.innerHTML = "You must enter a valid physical address and formal name before saving test profiles.";
                return;
            }

            try {
                applyTestProfileAssnId(filename, true);

                // Add app version to fields
                Object.defineProperty(fields, "app_version", {
                    value: "<?php echo $app_version; ?>"
                });

                const JsonData = JSON.stringify(fields);
                console.log('saveTestProfile: JsonData length:', JsonData.length);

                const formData = new FormData();
                formData.append('action', 'saveProfile');
                formData.append('assn_ID', assn_ID);
                formData.append('filename', filename);
                formData.append('profileData', JsonData);

                const response = await fetch('<?php echo $url_path_file_utils; ?>', {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();

                if (result.success) {
                    // Update current profile state
                    setCurrentTestProfile(filename, false);

                    showProfileSaveSuccess(errorDiv, 'Test profile saved successfully!', 'orange');

                    console.log('saveTestProfile: Test profile saved successfully:', filename);

                } else {
                    throw new Error(result.message || 'Failed to save test profile');
                }

            } catch (error) {
                console.error('saveTestProfile: Error saving test profile:', error);
                if (errorDiv) errorDiv.innerHTML = `Error saving test profile: ${error.message}`;
            }
        }

        //=============== Code to load user-entered form fields from saved json file
        async function loadJsonProfile(assn_ID) {
            const data = new URLSearchParams();
            data.append("assn_ID", assn_ID);

            try {
                const response = await fetch('<?php echo $url_load_json_profile ?>', {
                    method: 'POST',
                    body: data,
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    }
                });

                if (!response.ok) {
                    // Show error in the dialog's error message area
                    const errorDisplay = document.getElementById('loadMsg_red');
                    if (errorDisplay) {
                        errorDisplay.innerHTML = "Profile not found.";
                    }

                    throw new Error("Profile not found.");
                }

                const profileData = await response.json();
                const savedAt = Number(response.headers.get('X-Profile-Saved-At'));

                // Profile loaded successfully - NOW close the dialog
                const loadDialog = document.getElementById('modal_dialog') ?? document.getElementById('nonModal_dialog');
                if (loadDialog && loadDialog.style.display !== 'none') {
                    const modalOverlay = document.getElementById('modalOverlay');
                    if (modalOverlay) modalOverlay.style.display = 'none';
                    loadDialog.remove();
                }

                assignFields(profileData); // Assign field values from loaded json file
                // Profile load may have changed `country` / `mg_country` (or any other
                // parent of a `depends_on` dropdown). Re-build each dependent's options
                // and clear stale selections so the UI matches the loaded data.
                refreshAllDependentSelectFields();
                // Loaded values (e.g. assn_type) may control other fields' disabled
                // state; a bulk value assignment never fires the change event that
                // normally triggers this, so refresh it explicitly.
                refreshAllFieldDisableStates();
                for (const key in fields) {
                    if (fields.hasOwnProperty(key) && profileData.hasOwnProperty(key)) {
                        // This direct assignment might be enough if Vue reacts to changes in fields[key].value
                        // eval(key + " = fields[key].value"); // Avoid eval if possible
                        fields.key = "profileData.key";
                    }
                }

                // Store the loaded assn_ID in cookie and localStorage for persistence
                setCookie('assn_ID', assn_ID, 3650); // Store for 10 years (effectively permanent)
                localStorage.setItem('assn_ID', assn_ID);
                console.log('loadJsonProfile: Stored assn_ID in cookie and localStorage:', assn_ID);

                let loadInfoDiv = document.getElementById('lastLoadedSpan');
                if (loadInfoDiv && fields.formal_name) { // Check if elements/data exist
                    loadInfoDiv.innerHTML = fields.formal_name.value;
                }
                updateProfileLastSaved(savedAt > 0 ? new Date(savedAt * 1000) : null);

                checkSectionsVerified(false); // Check if all sections verified

                // --- Clear any previous error messages ---
                const errorDisplay = document.getElementById('loadMsg_red');
                if (errorDisplay) errorDisplay.innerHTML = "";


                console.log("Profile loaded successfully for " + assn_ID);
                return true; // Indicate success

            } catch (error) {
                console.error('Could not load Profile:', error);

                // Error message already displayed in dialog's loadMsg_red element
                // Dialog remains open so user can try again or cancel

                return false; // Indicate failure
            }
        }

        //=============== Load profile from association ID (Called by button in dialog)
        function loadProfile() {
            let profileID = document.getElementById('profileID').value ?? "";
            let errMsg = ""; // Init error message
            console.log('Profile ID Entered:', profileID);

            if (!profileID) {
                const errorDisplay = document.getElementById('loadMsg_red'); // Error display inside the dialog
                if (errorDisplay) errorDisplay.innerHTML = "Please enter an Association ID.";
                return; // Don't proceed if ID is empty
            }

            // --- Call loadJsonProfile (which now handles closing the dialog itself) ---
            loadJsonProfile(profileID);
            // The result (true/false) isn't directly used here, errors are handled within loadJsonProfile
        };

        function assignFields(data) { // Assign field values from loaded json file
            console.log('assignFields: Starting to assign fields from loaded data');
            for (const key in data) {
                console.log('assignFields: Processing field:', key);
                if (data.hasOwnProperty(key) && fields.hasOwnProperty(key)) { // If field from profile exists in form
                    if (fields[key].type === 'checkbox') { // If field is a checkbox
                        if (data[key]["options"] !== undefined) { // If field has options
                            for (op in data[key]["options"]) { // For each option
                                if (data[key]["options"].hasOwnProperty(op) && fields[key]["options"].hasOwnProperty(op)) { // If option exists in form
                                    fields[key]["options"][op] = data[key]["options"][op] ?? ""; // Load option
                                    fields[key].value = data[key]["options"][op] ?? ""; // Load value for single checkbox
                                }
                            }
                        }
                    } else {
                        // Check if data[key] has a value property, otherwise use the data[key] directly
                        if (data[key] && typeof data[key] === 'object' && data[key].hasOwnProperty('value')) {
                            fields[key].value = data[key]["value"] ? data[key]["value"].toString() : ""; // Load value
                        } else {
                            // Handle case where data[key] might be a direct value or different structure
                            fields[key].value = data[key] ? data[key].toString() : "";
                        }
                    }
                } else {
                    console.log('assignFields: Field', key, 'exists in data but not in form fields');
                }
            }
            console.log('assignFields: Completed field assignment');

            window.hoaEdOrgCapture.applyToFields(fields, data);
            if (typeof loadPublications === 'function') {
                loadPublications();
            }
        }

        //=============== Test Profile Management for Author Mode ===============

        async function showTestProfileDialog() {
            console.log('showTestProfileDialog: Function called - CODE VERSION: 2024-11-22-17:00');
            try {
                // Get current association ID for profile access
                let assn_ID = resolveProfileAssociationId();
                console.log('showTestProfileDialog: assn_ID from resolver:', assn_ID);

                // In author mode, if we don't have a proper assn_ID, use a test ID
                if (!assn_ID || assn_ID.length < 14) {
                    assn_ID = "TEST123456789012345"; // Use a test ID for author mode
                    console.log('showTestProfileDialog: Using test assn_ID:', assn_ID);
                }

                // Fetch available test profiles
                console.log('showTestProfileDialog: Fetching test profiles...');
                const profiles = await getTestProfiles(assn_ID);
                console.log('showTestProfileDialog: Retrieved profiles:', profiles);

                // Get the currently loaded test profile
                const currentProfile = getCurrentTestProfile();
                const currentFilename = currentProfile?.filename || '';
                console.log('showTestProfileDialog: Current profile filename:', currentFilename);

                let profileOptions = '<option value="">-- Select a test profile --</option>';
                if (profiles && profiles.length > 0) {
                    profiles.forEach(profile => {
                        const selected = profile.filename === currentFilename ? ' selected' : '';
                        profileOptions += `<option value="${profile.filename}"${selected}>${profile.displayName}</option>`;
                    });
                }

                const dialogMsg = `
                    <div class="profile-context-indicator profile-context-test">Test Profile Mode</div>
                    <p>In <strong>Author Mode</strong>, you can create and manage test profiles for template development. These profiles are stored separately from your association's actual profile data.</p>
                    
                    <div style="margin: 15px 0;">
                        <label for="testProfileSelectDialog"><strong>Load Existing Test Profile:</strong></label>
                        <select id="testProfileSelectDialog" name="testProfileSelectDialog" style="width: 100%; margin-top: 5px; padding: 5px;" data-version="v2024">
                            ${profileOptions}
                        </select>
                        <div style="font-size: 10px; color: #999; margin-top: 2px;">CODE: v2024-11-22</div>
                    </div>
                    
                    <div style="margin: 15px 0;">
                        <label for="newProfileName"><strong>Or Create New Test Profile:</strong></label>
                        <input type="text" id="newProfileName" name="newProfileName" placeholder="Enter profile name..." style="width: 100%; margin-top: 5px; padding: 5px;">
                        <small style="color: #666;">Leave blank to load existing profile</small>
                    </div>
                    
                    <div id="testProfileMsg" style="color: red; margin-top: 10px;"></div>
                `;

                console.log('showTestProfileDialog: dialogMsg HTML being passed to showDialog:', dialogMsg.substring(0, 500));

                showDialog({
                    modal: true,
                    title: "Author Profile Management",
                    dialogMsg: dialogMsg,
                    buttons: [{
                            class: "dialog-button",
                            text: "Cancel",
                            onClick: "closeDialog(event)"
                        },
                        {
                            class: "dialog-button",
                            text: "Create New",
                            onClick: "createNewTestProfile()"
                        },
                        {
                            class: "dialog-button button-default",
                            text: "Load Selected",
                            onClick: "loadSelectedTestProfile()"
                        }
                    ]
                });

            } catch (error) {
                console.error('Error showing test profile dialog:', error);
                showAlert("Error loading test profiles. Please try again.");
            }
        }

        async function getTestProfiles(assn_ID) {
            console.log('getTestProfiles: Function called with assn_ID:', assn_ID);
            const formData = new FormData();
            formData.append('action', 'getProfileList');
            formData.append('assn_ID', assn_ID);

            try {
                console.log('getTestProfiles: Making fetch request to:', '<?php echo $url_path_file_utils; ?>');
                const response = await fetch('<?php echo $url_path_file_utils; ?>', {
                    method: 'POST',
                    body: formData
                });

                console.log('getTestProfiles: Response status:', response.status);
                console.log('getTestProfiles: Response ok:', response.ok);

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();
                console.log('getTestProfiles: Response result:', result);

                if (result.success) {
                    console.log('getTestProfiles: Success, returning profiles:', result.profiles);
                    return result.profiles || [];
                } else {
                    console.error('getTestProfiles: Error from server:', result.message);
                    return [];
                }
            } catch (error) {
                console.error('getTestProfiles: Fetch error:', error);
                return [];
            }
        }

        function createNewTestProfile() {
            const newProfileName = document.getElementById('newProfileName')?.value?.trim();
            const errorDiv = document.getElementById('testProfileMsg');

            if (!newProfileName) {
                if (errorDiv) errorDiv.innerHTML = "Please enter a profile name.";
                return;
            }

            // Validate profile name
            if (!/^[a-zA-Z0-9_\-\s]+$/.test(newProfileName)) {
                if (errorDiv) errorDiv.innerHTML = "Profile name can only contain letters, numbers, spaces, hyphens, and underscores.";
                return;
            }

            // Clear current form to start fresh
            clearFormForNewTestProfile();
            updateProfileLastSaved(null);

            // Set test profile context
            setCurrentTestProfile(newProfileName + '.json', true);

            // Close dialog
            closeDialog();

            showAlert(`New test profile "${newProfileName}" created. You can now enter test data and save it.`);
        }

        function loadSelectedTestProfile(event) {
            const selectElement = document.getElementById('testProfileSelectDialog');
            const errorDiv = document.getElementById('testProfileMsg');

            console.log('loadSelectedTestProfile: called');
            console.log('loadSelectedTestProfile: event =', event);
            console.log('loadSelectedTestProfile: selectElement =', selectElement);
            console.log('loadSelectedTestProfile: selectedIndex =', selectElement?.selectedIndex);
            console.log('loadSelectedTestProfile: value =', selectElement?.value);

            // Ignore onchange events - only respond to explicit button clicks
            // This prevents auto-loading when user is just browsing the dropdown
            if (event && event.type === 'change') {
                console.log('loadSelectedTestProfile: Ignoring onchange event, waiting for button click');
                return;
            }

            const selectedProfile = selectElement?.value;
            console.log('loadSelectedTestProfile: selectedProfile after reading =', selectedProfile);

            if (!selectedProfile || selectedProfile === '') {
                if (errorDiv) errorDiv.innerHTML = "Please select a profile to load.";
                return;
            }

            // Load the selected test profile
            loadTestProfile(selectedProfile);
        }

        async function loadTestProfile(filename, showError = true) {
            try {
                const assn_ID = resolveProfileAssociationId();

                const formData = new FormData();
                formData.append('action', 'loadProfile');
                formData.append('assn_ID', assn_ID);
                formData.append('filename', filename);

                const response = await fetch('<?php echo $url_path_file_utils; ?>', {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.json();

                if (result.success) {
                    // Close dialog first
                    closeDialog();

                    // Assign the loaded profile data to form fields
                    assignFields(result.profileData);
                    applyTestProfileAssnId(filename);
                    // Loaded values (e.g. assn_type) may control other fields' disabled
                    // state; a bulk value assignment never fires the change event that
                    // normally triggers this, so refresh it explicitly.
                    refreshAllFieldDisableStates();

                    // Force Vue to update and display the new data
                    if (window.app && window.app.$forceUpdate) {
                        window.app.$forceUpdate();
                    }

                    // Update the profile label above the Load Test Profile button
                    const loadInfoDiv = document.getElementById('lastLoadedSpan');
                    if (loadInfoDiv && fields.formal_name) {
                        loadInfoDiv.innerHTML = fields.formal_name.value || '';
                    }
                    updateProfileLastSaved(result.savedAt ? new Date(result.savedAt * 1000) : null);

                    // Set test profile context
                    setCurrentTestProfile(filename, false);

                    // Update UI
                    updateProfileContextIndicators();

                    // Update global profile selector display
                    updateProfileSelectorDisplay();

                    // Profile loaded successfully - label will show this
                    Logger.verbose('✅ Test profile loaded successfully:', filename);

                } else {
                    throw new Error(result.message || 'Failed to load profile');
                }

            } catch (error) {
                console.error('Error loading test profile:', error);
                // Only show error alert if explicitly requested AND this is a user-initiated action
                // Don't show for automatic/background loads that might recover
                if (showError) {
                    Logger.debug(`Test profile load error (showError=${showError}):`, error.message);
                    showAlert(`Error loading test profile: ${error.message}`);
                }
                throw error; // Re-throw for caller to handle
            }
        }

        function clearFormForNewTestProfile() {
            // Clear all form fields except system fields
            for (const key in fields) {
                if (fields.hasOwnProperty(key) && !key.startsWith('_') && key !== 'app_version') {
                    if (fields[key].type === 'checkbox') {
                        if (fields[key].options) {
                            for (const option in fields[key].options) {
                                if (fields[key].options.hasOwnProperty(option)) {
                                    fields[key].options[option] = false;
                                }
                            }
                        }
                        fields[key].value = false;
                    } else {
                        fields[key].value = '';
                    }
                }
            }

            window.hoaEdOrgCapture.applyToFields(fields);
            if (typeof loadPublications === 'function') {
                loadPublications();
            }

            // Force Vue to update
            this.$forceUpdate && this.$forceUpdate();
        }

        // Global state for current test profile (accessible from publish.php)
        window.currentTestProfile = {
            filename: null,
            isNew: false,
            isTestProfile: false
        };

        //=============== Global Profile Loading State Management (Shared Scope)
        // Prevents duplicate profile loading across all included files

        const profileLoadingState = {
            loadingProfileData: new Set(), // Track individual profile loads by filename
            loadingProfileLists: new Set(), // Track profile list loads by context
            profileDataCache: new Map(), // Cache loaded profile data
            profileListCache: new Map(), // Cache profile lists by context
            lastCacheUpdate: 0 // Cache timestamp
        };

        // Clear caches after 5 minutes to ensure fresh data
        const PROFILE_CACHE_TIMEOUT = 5 * 60 * 1000;

        /**
         * Check if profile data is currently being loaded
         * @param {string} filename - Profile filename to check
         * @returns {boolean} True if loading is in progress
         */
        function isProfileDataLoading(filename) {
            return profileLoadingState.loadingProfileData.has(filename);
        }

        /**
         * Mark profile data as loading to prevent duplicates
         * @param {string} filename - Profile filename
         */
        function setProfileDataLoading(filename) {
            profileLoadingState.loadingProfileData.add(filename);
        }

        /**
         * Mark profile data loading as complete
         * @param {string} filename - Profile filename
         * @param {object} data - Profile data to cache (optional)
         */
        function setProfileDataLoaded(filename, data = null) {
            profileLoadingState.loadingProfileData.delete(filename);
            if (data) {
                profileLoadingState.profileDataCache.set(filename, {
                    data: data,
                    timestamp: Date.now()
                });
            }
        }

        /**
         * Get cached profile data if available and fresh
         * @param {string} filename - Profile filename
         * @returns {object|null} Cached profile data or null
         */
        function getCachedProfileData(filename) {
            const cached = profileLoadingState.profileDataCache.get(filename);
            if (cached && (Date.now() - cached.timestamp < PROFILE_CACHE_TIMEOUT)) {
                return cached.data;
            }
            return null;
        }

        /**
         * Check if profile list is currently being loaded
         * @param {string} context - Loading context (e.g., 'test-publish', 'edit-dropdown')
         * @returns {boolean} True if loading is in progress
         */
        function isProfileListLoading(context) {
            return profileLoadingState.loadingProfileLists.has(context);
        }

        /**
         * Mark profile list as loading to prevent duplicates
         * @param {string} context - Loading context
         */
        function setProfileListLoading(context) {
            profileLoadingState.loadingProfileLists.add(context);
        }

        /**
         * Mark profile list loading as complete
         * @param {string} context - Loading context
         * @param {array} list - Profile list to cache (optional)
         */
        function setProfileListLoaded(context, list = null) {
            profileLoadingState.loadingProfileLists.delete(context);
            if (list) {
                profileLoadingState.profileListCache.set(context, {
                    list: list,
                    timestamp: Date.now()
                });
            }
        }

        /**
         * Get cached profile list if available and fresh
         * @param {string} context - Loading context
         * @returns {array|null} Cached profile list or null
         */
        function getCachedProfileList(context) {
            const cached = profileLoadingState.profileListCache.get(context);
            if (cached && (Date.now() - cached.timestamp < PROFILE_CACHE_TIMEOUT)) {
                return cached.list;
            }
            return null;
        }

        /**
         * Clear all profile caches (useful for data refresh)
         */
        function clearProfileCaches() {
            profileLoadingState.profileDataCache.clear();
            profileLoadingState.profileListCache.clear();
            profileLoadingState.lastCacheUpdate = Date.now();
            console.log('Profile caches cleared');
        }

        function setCurrentTestProfile(filename, isNew) {
            window.currentTestProfile = {
                filename: filename,
                isNew: isNew,
                isTestProfile: true
            };

            // Store in localStorage for persistence across sessions
            localStorage.setItem('currentTestProfile', JSON.stringify(window.currentTestProfile));

            console.log('Current test profile set:', window.currentTestProfile);
        }

        function getCurrentTestProfile() {
            // Try to get from localStorage first
            const stored = localStorage.getItem('currentTestProfile');
            if (stored) {
                try {
                    window.currentTestProfile = JSON.parse(stored);
                } catch (e) {
                    console.warn('Failed to parse stored test profile data');
                }
            }
            return window.currentTestProfile;
        }

        function clearCurrentTestProfile() {
            window.currentTestProfile = {
                filename: null,
                isNew: false,
                isTestProfile: false
            };
            sessionStorage.removeItem('currentTestProfile');
            localStorage.removeItem('currentTestProfile'); // Clear from localStorage too
        }

        //=============== Global Profile Selector Bar ===============

        /**
         * Create and display the global profile selector bar
         * Shows on all pages in Author Mode for quick profile switching
         */
        function createProfileSelectorBar() {
            console.log('🔍 createProfileSelectorBar: Function called');

            // Check if bar already exists
            if (document.getElementById('globalProfileSelector')) {
                console.log('🔍 createProfileSelectorBar: Bar already exists, returning');
                return;
            }

            console.log('🔍 createProfileSelectorBar: Creating new bar...');

            // Create bar to insert below activity chevrons
            const bar = document.createElement('div');
            bar.id = 'globalProfileSelector';
            bar.className = 'profile-selector-bar';
            bar.innerHTML = `
                <div class="profile-selector-content">
                    <label for="globalTestProfileSelect">
                        <strong>Test Profile:</strong>
                    </label>
                    <select id="globalTestProfileSelect" class="profile-selector-dropdown">
                        <option value="">Loading profiles...</option>
                    </select>
                    <span class="profile-status" id="profileStatusIndicator">
                        <span class="profile-name" id="currentProfileName"></span>
                    </span>
                    <button class="btn-manage-profiles" onclick="showTestProfileDialog()">
                        Manage Profiles...
                    </button>
                </div>
            `;

            // Insert after the container div that holds the activity chevrons
            // (not inside it, to avoid inheriting its left padding)
            const mainNavHr = document.getElementById('mainNavHr');
            if (mainNavHr && mainNavHr.parentNode && mainNavHr.parentNode.parentNode) {
                // Insert after the padded container div
                mainNavHr.parentNode.parentNode.insertBefore(bar, mainNavHr.parentNode.nextSibling);
            } else {
                // Fallback: insert at top of body if hr not found
                document.body.insertBefore(bar, document.body.firstChild);
            }

            // Load available profiles into dropdown
            populateGlobalProfileSelector();

            // Attach change handler
            document.getElementById('globalTestProfileSelect').addEventListener('change', async (e) => {
                if (e.target.value) {
                    console.log('Global selector: Loading profile:', e.target.value);
                    // Save to localStorage for persistence
                    localStorage.setItem('lastSelectedTestProfile', e.target.value);
                    console.log('💾 Saved test profile to localStorage:', e.target.value);
                    try {
                        // Don't show error alert - if there's a transient error, profile may still load
                        await loadTestProfile(e.target.value, false);
                    } catch (error) {
                        // Silently handle - error already logged
                        Logger.debug('Profile selector: Load failed, but profile may recover:', error.message);
                    }
                } else {
                    // Clear localStorage when deselected
                    localStorage.removeItem('lastSelectedTestProfile');
                    console.log('🗑️ Cleared test profile from localStorage');
                }
            });

            console.log('Global profile selector bar created');
        }

        /**
         * Remove the global profile selector bar
         */
        function removeProfileSelectorBar() {
            const bar = document.getElementById('globalProfileSelector');
            if (bar) {
                bar.remove();
                console.log('Global profile selector bar removed');
            }
        }

        /**
         * Populate the global selector with available profiles
         */
        function resolveProfileAssociationId() {
            const fromFields = (typeof fields !== 'undefined' && fields && fields.assn_ID) ?
                fields.assn_ID.value :
                '';

            // IMPORTANT: Do NOT call create_assn_ID() here because it mutates
            // formsdata.setup.assn_ID and writes cookie/localStorage as a side effect.
            // In author mode, that can overwrite the user's normal-mode profile ID.
            const fromCookie = (typeof loadCookie === 'function') ? (loadCookie() || '') : '';
            const fromLocalStorage = localStorage.getItem('assn_ID') || '';

            // In author mode, backend uses author_id from session and only requires non-empty assn_ID.
            return fromFields || fromCookie || fromLocalStorage || '1';
        }

        async function populateGlobalProfileSelector() {
            const dropdown = document.getElementById('globalTestProfileSelect');
            if (!dropdown) {
                console.warn('Global profile selector dropdown not found');
                return;
            }

            console.log('🔍 Populating global profile selector...');

            try {
                // In author mode, server uses author_id from session, not assn_ID
                // We just need to pass a non-empty string to satisfy server validation
                const assn_ID_from_fields = (typeof fields !== 'undefined' && fields && fields.assn_ID) ? fields.assn_ID.value : '';
                const assn_ID = resolveProfileAssociationId();

                console.log('🔍 assn_ID from fields:', assn_ID_from_fields);
                console.log('🔍 Final assn_ID used:', assn_ID);

                const profiles = await getTestProfiles(assn_ID);

                console.log('🔍 Profiles returned:', profiles);
                console.log('🔍 Profiles count:', profiles?.length || 0);

                dropdown.innerHTML = '<option value="">-- Select Test Profile --</option>';

                if (profiles && profiles.length > 0) {
                    // Successful load: clear any transient retry counter.
                    window._profileSelectorRetryCount = 0;

                    // Check for last selected profile from localStorage
                    const lastSelectedProfile = localStorage.getItem('lastSelectedTestProfile');

                    profiles.forEach(profile => {
                        const option = document.createElement('option');
                        option.value = profile.filename;
                        option.textContent = profile.displayName;

                        // Auto-select if this matches localStorage
                        if (lastSelectedProfile && profile.filename === lastSelectedProfile) {
                            option.selected = true;
                        }

                        dropdown.appendChild(option);
                    });
                    console.log(`✅ Loaded ${profiles.length} profiles into global selector`);

                    // Load the auto-selected profile
                    if (lastSelectedProfile && dropdown.value === lastSelectedProfile) {
                        console.log('📥 Auto-loading profile from localStorage:', lastSelectedProfile);
                        try {
                            await loadTestProfile(lastSelectedProfile, false);
                            // DON'T call updateProfileSelectorDisplay() - it will override our selection
                            return; // Exit early to skip the updateProfileSelectorDisplay call below
                        } catch (autoLoadErr) {
                            // Startup timing can race initial profile hydration; retry once shortly after init.
                            console.warn('Auto-load profile failed on first attempt, retrying once:', autoLoadErr?.message || autoLoadErr);
                            setTimeout(async () => {
                                try {
                                    await loadTestProfile(lastSelectedProfile, false);
                                } catch (retryErr) {
                                    console.warn('Auto-load profile retry failed:', retryErr?.message || retryErr);
                                    updateProfileSelectorDisplay();
                                }
                            }, 450);
                            return;
                        }
                    }
                } else {
                    dropdown.innerHTML = '<option value="">No profiles available</option>';
                    console.log('❌ No profiles available for global selector');
                }

                // Set current selection if profile is loaded (only if we didn't auto-load from localStorage)
                updateProfileSelectorDisplay();
            } catch (error) {
                console.error('Error populating global profile selector:', error);

                // Startup/login can race field/session hydration. Retry briefly before showing hard failure.
                const retryCount = window._profileSelectorRetryCount || 0;
                if (isAuthorMode() && retryCount < 2) {
                    window._profileSelectorRetryCount = retryCount + 1;
                    console.warn(`Retrying global profile selector load (${window._profileSelectorRetryCount}/2)...`);
                    setTimeout(() => populateGlobalProfileSelector(), 500);
                    return;
                }

                window._profileSelectorRetryCount = 0;
                dropdown.innerHTML = '<option value="">Error loading profiles</option>';
            }
        }

        /**
         * Update display to show currently loaded profile
         */
        function updateProfileSelectorDisplay() {
            const dropdown = document.getElementById('globalTestProfileSelect');
            const profileNameElem = document.getElementById('currentProfileName');
            const statusElem = document.getElementById('profileStatusIndicator');

            if (!dropdown) {
                return; // Selector not created yet (not in author mode or page not loaded)
            }

            // Get current profile from context
            const currentProfile = getCurrentTestProfile();

            if (currentProfile && currentProfile.filename) {
                // Set dropdown to current profile
                dropdown.value = currentProfile.filename;

                // Update status indicator with evaluated template expression
                if (profileNameElem && statusElem) {
                    try {
                        // Evaluate the short template expression
                        const shortDescription = evaluateTemplateExpression(TEMPLATE_HOAINFO_SHORT);
                        const longDescription = evaluateTemplateExpression(TEMPLATE_HOAINFO_LONG);

                        profileNameElem.textContent = shortDescription;

                        // Add tooltip with long description
                        statusElem.setAttribute('data-toggle', 'tooltip');
                        statusElem.setAttribute('data-placement', 'top');
                        statusElem.setAttribute('title', longDescription);
                        statusElem.classList.add('active');

                        // Re-initialize Bootstrap tooltip
                        if (typeof $ !== 'undefined' && $.fn.tooltip) {
                            $(statusElem).tooltip('dispose').tooltip();
                        }
                    } catch (error) {
                        console.error('Error evaluating profile description:', error);
                        const displayName = fields.formal_name?.value || currentProfile.filename.replace('.json', '').replace('Profile_', '');
                        profileNameElem.textContent = displayName;
                        statusElem.classList.add('active');
                    }
                }

                console.log('Global selector updated to show:', currentProfile.filename);
            } else {
                // No profile loaded
                dropdown.value = '';
                if (profileNameElem) {
                    profileNameElem.textContent = 'No profile loaded';
                }
                if (statusElem) {
                    statusElem.classList.remove('active');
                    statusElem.removeAttribute('data-toggle');
                    statusElem.removeAttribute('title');
                }

                console.log('Global selector updated: No profile loaded');
            }
        }

        /**
         * Evaluate a template expression using current profile data
         * Supports:
         * - Simple field replacement: {field_name}
         * - Ternary conditionals: {condition ? 'true' : 'false'}
         * - Nested ternaries: {a ? (b ? 'c' : 'd') : 'e'}
         * - String concatenation: {'text' + field + 'more'}
         * - Comparison operators: ==, !=, >, <, >=, <=
         * - Logical operators: &&, ||, !
         */
        function evaluateTemplateExpression(templateStr) {
            if (!templateStr || !fields) {
                return '';
            }

            try {
                // Check if this is a simple template string with multiple {field} references
                // or a single expression within {braces}
                const outerBraceMatch = templateStr.match(/^\{(.+)\}$/);

                if (outerBraceMatch) {
                    // Single expression: {expression}
                    return evaluateSingleExpression(outerBraceMatch[1]);
                } else {
                    // Template string with multiple {field} references
                    return templateStr.replace(/\{([^}]+)\}/g, (match, expr) => {
                        return evaluateSingleExpression(expr);
                    });
                }
            } catch (e) {
                console.error('Template expression evaluation error:', e, 'Expression:', templateStr);
                return '[Error: ' + e.message + ']';
            }
        }

        /**
         * Evaluate a single expression (without outer braces)
         * Handles field references, ternaries, string concatenation, etc.
         */
        function evaluateSingleExpression(expression) {
            if (!expression) return '';

            expression = expression.trim();

            // Check if this contains operators that require evaluation
            const hasOperators = /[?:+\-*/<>=!&|]/.test(expression);

            if (!hasOperators) {
                // Simple field reference
                const value = fields[expression]?.value;
                return value !== undefined && value !== null ? String(value) : '';
            }

            // Complex expression - evaluate with field context
            try {
                return replaceFieldReferences(expression);
            } catch (e) {
                console.error('Expression evaluation failed:', e, 'Expression:', expression);
                return '';
            }
        }

        /**
         * Replace field references in an expression with their actual values
         * Converts: incorporated ? 'yes' : 'no'
         * To: true ? 'yes' : 'no'
         * 
         * Strategy: We need to determine if a field reference is being used in a context
         * where it should be quoted (e.g., in a ternary or comparison) vs. in a string
         * concatenation context where the raw value is needed.
         * 
         * Since JavaScript handles both cases naturally, we'll use a simpler approach:
         * - Replace field names with variable references
         * - Create a context object with all field values
         * - Evaluate the expression in that context
         */
        function replaceFieldReferences(expression) {
            // Build a context object with all field values
            const context = {};
            for (const fieldName in fields) {
                const value = fields[fieldName]?.value;
                // Store actual values, not JSON-stringified versions
                if (value === null || value === undefined) {
                    context[fieldName] = '';
                } else if (typeof value === 'boolean') {
                    context[fieldName] = value;
                } else if (typeof value === 'number') {
                    context[fieldName] = value;
                } else {
                    context[fieldName] = String(value);
                }
            }

            // Create a function that has all field values in scope
            const params = Object.keys(context);
            const values = Object.values(context);

            // Add template functions to the context
            params.push('valueExists', 'lengthOf', 'hasText', 'pluralize', 'upperCase', 'lowerCase', 'titleCase', 'yearsSince');
            values.push(valueExists, lengthOf, contains, pluralize, upperCase, lowerCase, titleCase, yearsSince);

            try {
                const fn = new Function(...params, 'return ' + expression);
                const result = fn(...values);
                return result !== undefined && result !== null ? String(result) : '';
            } catch (e) {
                console.error('Expression evaluation error:', e, 'Expression:', expression);
                throw e;
            }
        }

        //=============== End Global Profile Selector Bar ===============

        //=============== End Test Profile Management ===============

        //=============== Author Mode UI Management ===============

        function updateAuthorModeUI(isAuthorMode) {
            // Update button labels and styling based on author mode
            const loadButton = document.getElementById('loadProfileButton');
            const saveButton = document.getElementById('saveProfileButton');

            if (loadButton) {
                if (isAuthorMode) {
                    loadButton.title = 'Click to load or create author profiles for template development.';
                    loadButton.style.borderLeft = '1px solid <?php echo $color_border_medium; ?>';
                } else {
                    loadButton.title = 'Click to load profile for association.';
                    loadButton.style.borderLeft = '';
                }
            }

            if (saveButton) {
                if (isAuthorMode) {
                    saveButton.title = 'Click to save current information as an author profile.';
                    saveButton.style.borderLeft = '1px solid <?php echo $color_border_medium; ?>';
                } else {
                    saveButton.title = 'Click to save information you have entered.';
                    saveButton.style.borderLeft = '';
                }
            }
        }

        function updateProfileContextIndicators() {
            const authorMode = isAuthorMode();
            const currentProfile = getCurrentTestProfile();

            // Update page title area with context indicator
            const titleElement = document.getElementById('profileFormTitle');
            if (titleElement) {
                // Remove existing indicators
                const existingIndicator = titleElement.querySelector('.profile-context-indicator');
                if (existingIndicator) {
                    existingIndicator.remove();
                }

                // Add appropriate indicator
                if (authorMode && currentProfile.isTestProfile) {
                    const indicator = document.createElement('span');
                    indicator.className = 'profile-context-indicator profile-context-test';
                    indicator.textContent = `AUTHOR: ${pathinfo(currentProfile.filename || 'New Profile', 'filename')}`;
                    indicator.style.marginLeft = '10px';
                    titleElement.appendChild(indicator);

                    // Don't overwrite the title text - let the mode-specific spans handle it

                } else if (!authorMode) {
                    const indicator = document.createElement('span');
                    indicator.className = 'profile-context-indicator profile-context-user';
                    indicator.textContent = 'LIVE';
                    indicator.style.marginLeft = '10px';
                    titleElement.appendChild(indicator);

                    // Don't overwrite the title text - let the mode-specific spans handle it
                }
            }

            // Update saved status indicators
            const savedSpan = document.getElementById('lastSavedSpan');
            if (savedSpan && authorMode && currentProfile.isTestProfile) {
                // No additional labeling needed for test profiles
                // The button labels already indicate when in Author Mode
            }
        }

        // Helper function similar to PHP's pathinfo
        function pathinfo(path, flag) {
            const parts = path.split('.');
            const filename = parts.slice(0, -1).join('.');
            const extension = parts[parts.length - 1];

            switch (flag) {
                case 'filename':
                    return filename;
                case 'extension':
                    return extension;
                default:
                    return path;
            }
        }

        //=============== End Author Mode UI Management ===============

        function fadeOut(element) { // Fade out element
            let opacity = 1;
            const fadeEffect = setInterval(() => {
                if (opacity <= 0) {
                    clearInterval(fadeEffect);
                    element.style.display = 'none';
                } else {
                    opacity -= 0.05;
                    element.style.opacity = opacity;
                }
            }, 100);
        }

        //=============== Show accordion tab; if 'show' not specified, will toggle
        function showAccordionTab(tabId, show) {
            let tab = document.getElementById(tabId);
            if (tab) {
                if (show !== undefined) { // If show specified
                    if (show) {
                        tab.classList.remove('hidden');
                    } else {
                        tab.classList.add('hidden');
                    }
                } else { // If not specified, toggle
                    if (tab.classList.contains('hidden')) {
                        tab.classList.remove('hidden');
                    } else {
                        tab.classList.add('hidden');
                    }
                }
            } else {
                console.error('Accordion tab not found:', tabId);
            }
        }

        //=============== Create printable report of Profile data
        function createReport() {
            // Use safe access for fields during initialization
            if (!fields || !fields.formal_name || !fields.assn_ID) {
                console.warn('createReport: Fields not ready during initialization');
                return;
            }
            let formal_name = fields.formal_name.value;
            let assn_ID = fields.assn_ID.value;
            // Create set of help messages evaluated with current field values
            for (sec of window.app.$refs["theSection"]) { // for each section
                for (row of sec.$refs["theRow"]) { // for each row in section
                    for (fld of row.$refs["theInput"]) { // for each field in row
                        let hlpMsg = fld.fld.hlpMsg ?? ""; // Get help message
                        if (hlpMsg !== "") {
                            hlpMsg = evalExpressionsSync(fld, false, "'hlpMsg' help message field text in the form configuration file 'formfields.json'", hlpMsg); // Evaluate any expressions in help message
                        }
                        Object.defineProperty(fields[fld.fldname], "evaluatedHlpMsg", { // Add evaluated help msg to section object
                            value: hlpMsg
                        })
                    }
                }
            }
            let printWindow = window.open('', '_blank');
            let htmlContent = `
                <html>
                <head>
                    <title>Profile Report</title>
                    <about></about>
                    <style>
                    body {
                        font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
                        -webkit-print-color-adjust: exact !important;      
                        }
                    contact {
                        display: inline-block;
                        float: right;
                        font-size: 6pt;
                    }
                    repTitle,
                    repSubtitle {
                        font-style: bold;
                    }
                    repTitle {
                        display: inline-block;
                        float: left;
                        font-size: 15pt;
                    }
                    repSubtitle {
                        display: inline-block;
                        float: left;
                        display: block;
                        clear: left;
                        font-size: 11pt;
                        padding: 10px 0px 8px 0px;
                    }
                    explanation {
                        display: inline-block;
                        min-width: 200px;
                        max-width: 430px;
                        float: right;
                        font-size: 8pt;
                        margin: 8px 0px 8px 8px;
                        padding: 4px 6px 6px 6px;
                        border: .5px solid #444;
                        background-color: #eee;
                    }
                    table,
                    thead,
                    tbody tr,
                    th,
                    td {
                        rules: none;
                        border-collapse: collapse;
                        font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
                    }
                    thead {
                        width: 100%;
                        border-bottom: 1px solid black;
                    }
                    table {
                        padding-top: 10px;
                        width: 100%;
                        table-layout: fixed; /* Ensure column widths are respected */
                    }
                    th,
                    td {
                        padding: 8px;
                        text-align: left;
                        font-size: 9.5pt;
                        border: none;
                        word-wrap: break-word; /* Ensure content wraps within the cell */
                    }
                    th {
                        font-style: bold;
                        border-bottom: 0.5px solid #aaa;
                    }

                    @page {
                        size: auto;
                        margin: 12mm;
                    }
                    @media print {
                        body {
                        margin: 0;
                        padding: 0;
                        }
                        .page-header {
                        position: fixed;
                        top: 0;
                        width: 100%;
                        text-align: center;
                        font-size: 10px;
                        }
                        .page-footer {
                        position: fixed;
                        bottom: 0;
                        width: 100%;
                        text-align: center;
                        font-size: 10px;
                        }
                        .page-footer::after {
                        content: "Page " counter(page) " of " counter(pages);
                        }
                    }
                    </style>
                </head>
                <body>
                    <repTitle>Profile for ${formal_name}, ${fields.city.value}, ${fields.state.value}</repTitle>
                    <contact>https://www.proaccess.com</contact><br>
                    <repSubtitle>Association ID: ${assn_ID}</repSubtitle>
                    <explanation>Information in this profile will never be sold or disclosed for any purpose other than generation of documents customized for this homeowners association.&nbsp;&nbsp;<span style="font-size: 6pt">proaccess.com</span></span></explanation>
                    <br><br><hr>
                    <table>
                        <thead>
                                <th style="width:15%">Field</th>
                                <th style="width:15%">Field Key</th>
                                <th style="width:15%">Current Value</th>
                                <th style="width:55%">Explanation</th>
                            
                        </thead>
                        <tbody>
            `;

            // Iterate over the fields object and add rows to the table
            for (section in formsdata) {
                if (section !== "setup") {
                    htmlContent += `
                                <tr style="text-transform: uppercase; font-size: 80%; border-top: 1px solid black; background-color: #eee; margin-top: 15px; padding-top: 15px">
                                    <th colspan="4">${formsdata[section]["section_descrip"]}</th>
                                </tr>
                            `;
                    for (fld in formsdata[section]) {
                        if (!(fld.startsWith("section") || fld.startsWith("setup") || fld.startsWith("heading") || fld.startsWith("_"))) { // Process only valid fields
                            let label = formsdata[section][fld].placeholder ?? formsdata[section][fld].label; // Get field label
                            let key = fld; // Get field name
                            value = ""; // Initialize value
                            if (fields[fld].type === "checkbox" && Object.entries(fields[fld].options).length > 1) { // If multiple checkboxes, accumulate values
                                key += "_ +";
                                for (opt in fields[fld].options) {
                                    key += "<br>&emsp;" + opt.replaceAll(" ", "_"); // Get subfield name(s)
                                    value += "<br>" + fields[fld].options[opt].toString(); // Get field value(s) as string
                                }
                                //}
                            } else {
                                value = fields[fld].value; // Get field value
                            }
                            // Assemble the table row
                            htmlContent += `
                                    <tr>
                                        <td>${label}</td>
                                        <td>${key}</td>
                                        <td>${value}</td>
                                        <td>${fields[fld].evaluatedHlpMsg}</td>
                                    </tr>
                                `;
                        }
                    }
                } // End of section
            } // End of sections

            // Close the table and HTML tags
            htmlContent += `
                        </tbody>
                    </table>
                </body>
                </html>
            `;

            // Write the HTML content to the new window
            printWindow.document.open();
            printWindow.document.write(htmlContent);
            printWindow.document.close();
            // Print the content of the new window
            printWindow.print();

        }
    </script>

    <script>
        // Function to show the modal dialog to input assn_ID, unique association identifier
        function showIDdialog(elem) {
            console.log('showIDdialog: Function called');
            console.log('showIDdialog: isAuthorMode function available:', typeof isAuthorMode);

            const authorMode = typeof isAuthorMode === 'function' ? isAuthorMode() : false;
            console.log('showIDdialog: Author mode detected:', authorMode);

            if (authorMode) {
                // Author mode: Show profile selection dialog with dropdown
                console.log('showIDdialog: Calling showTestProfileDialog');
                showTestProfileDialog();
            } else {
                console.log('showIDdialog: Showing normal association ID dialog');
                // Normal mode: Show association ID input dialog
                showDialog({
                    modal: true,
                    title: "Load Association\'s Profile",
                    dialogMsg: `<p>If you already have entered information for your association's profile and saved it using the <em>Save Profile</em> button, it should be loaded automatically whenever you revisit this page. That's because your association's ID code, created from information you enter, is saved into a <em>cookie</em> on your computer or mobile device to enable such automatic loading.</p>
                    <p>But if you open this page from another device (without the cookie) your profile cannot be loaded automatically. However, you may still load it by entering your association's ID number here. <span style="color: #888">(Note, if you haven't accessed this page in the past couple of years, it may be deleted and you'll have to enter profile information again.)</span></p>
                    <form id="profile-form">
                        <label for="assn-id">Enter Association ID:</label>
                        <input type="text" id="profileID" name="profileID"><br>
                        <label for="loadMsg"></label>
                        <text id="loadMsg_red" name="loadMsg_red" style="color:red"></text>
                    </form>
     `,
                    buttons: [{
                            class: "dialog-button",
                            text: "Cancel",
                            onClick: "closeDialog(event)"
                        },
                        {
                            class: "dialog-button button-default",
                            text: "Load Profile",
                            onClick: "loadProfile()"
                        }
                    ]
                })
            }
        }

        /* ============================================================
         * SHARED UTILITY FUNCTIONS
         * ============================================================
         * These functions are used across all included activity files
         * (generate.php, edit.php, publish.php) and exist in global scope.
         * ============================================================ */

        // Function to show the dialog
        function showDialog(params) {
            var btns = ""; // Initialize buttons string
            const {
                modal,
                title,
                dialogMsg,
                buttons,
                leftButtons,
                rightButtons,
                width,
                height,
                position,
                isNonModal
            } = params;

            // Support both old 'buttons' array and new 'leftButtons'/'rightButtons' arrays
            if (leftButtons || rightButtons) {
                // New approach with separate left and right button containers
                let leftBtns = "";
                let rightBtns = "";

                if (leftButtons && leftButtons.length > 0) {
                    leftBtns = '<div class="dialog-buttons-left">';
                    leftButtons.forEach(button => {
                        const btnClass = (button.class || 'btn btn-secondary') + ' dialog-button';
                        let b = `<button type="button" class="${btnClass}" onclick="${button.onclick || button.onClick}">${button.text}</button>`;
                        leftBtns = leftBtns + b;
                    });
                    leftBtns += '</div>';
                }

                if (rightButtons && rightButtons.length > 0) {
                    rightBtns = '<div class="dialog-buttons-right">';
                    rightButtons.forEach(button => {
                        const btnClass = (button.class || 'btn btn-secondary') + ' dialog-button';
                        let b = `<button type="button" class="${btnClass}" onclick="${button.onclick || button.onClick}">${button.text}</button>`;
                        rightBtns = rightBtns + b;
                    });
                    rightBtns += '</div>';
                }

                btns = leftBtns + rightBtns;
            } else if (buttons && buttons.length > 0) {
                // Legacy approach - all buttons in dialog-buttons-right container
                btns = '<div class="dialog-buttons-right">';
                buttons.forEach(button => {
                    const btnClass = (button.class || 'btn btn-secondary') + ' dialog-button';
                    let b = `<button type="button" class="${btnClass}" onclick="${button.onclick || button.onClick}">${button.text}</button>`;
                    btns = btns + b;
                });
                btns += '</div>';
            }
            dlg = document.createElement('div');
            const hasExplicitWidth = !!width;
            const configuredDialogWidth = '<?php echo $dlg_width_normal; ?>';
            const dialogWidth = width || `min(92vw, ${configuredDialogWidth})`;
            const dialogMaxWidth = width || configuredDialogWidth;
            if (!!modal) {
                dlg.id = 'modal_dialog';
                dlg.classList.add("modal");
                dlg.setAttribute('tabindex', '0'); // Changed from -1 to 0 to allow programmatic focus

                dlg.innerHTML = `
            <div class="modal-dialog" style="overflow: auto; width: ${dialogWidth}; max-width: ${dialogMaxWidth}; min-width: 320px;">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title">${title}</h4>
                        <button type="button" class="close" aria-label="Close" onclick="closeDialog(event)">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div id="modal_dlgText">${dialogMsg}</div>
                    </div>
                    <div class="modal-footer">
                        ${btns}
                    </div>
                </div>
            </div>
        `;
            } else {
                // Non-modal dialog with simplified structure - no nested containers
                dlg.id = 'nonModal_dialog';
                dlg.classList.add("non-modal-dialog");
                dlg.setAttribute('tabindex', '0'); // Changed from -1 to 0 to allow programmatic focus
                // Removed initial positioning to allow CSS centering

                dlg.innerHTML = `
                    <div id="nonModal_dialog_header" class="dialog-header">
                        <h4 class="dialog-title">${title}</h4>
                        <button type="button" class="dialog-close" aria-label="Close" onclick="closeDialog(event)">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="dialog-body">
                        <div id="modal_dlgText">${dialogMsg}</div>
                    </div>
                    <div class="dialog-footer">
                        ${btns}
                    </div>
                `;
            }

            document.body.appendChild(dlg);

            // Give the dialog focus so buttons are immediately responsive
            // Use setTimeout to ensure DOM is fully updated
            setTimeout(() => {
                dlg.focus();
            }, 0);

            // Apply proper modal behavior for modal dialogs
            if (!!modal) {
                dlg.classList.add('show');
                // Add Bootstrap modal classes and backdrop behavior
                dlg.style.display = 'block';
                dlg.style.backgroundColor = 'rgba(0, 0, 0, 0.5)'; // Semi-transparent backdrop
                dlg.style.position = 'fixed';
                dlg.style.top = '0';
                dlg.style.left = '0';
                dlg.style.width = '100%';
                dlg.style.height = '100%';
                dlg.style.zIndex = '3000';

                // Prevent body scrolling when modal is open
                document.body.style.overflow = 'hidden';

                // Center the modal dialog with larger dimensions
                const modalDialog = dlg.querySelector('.modal-dialog');
                if (modalDialog) {
                    modalDialog.style.margin = '4px auto';
                    if (!hasExplicitWidth) {
                        modalDialog.style.maxWidth = configuredDialogWidth;
                        modalDialog.style.width = `min(92vw, ${configuredDialogWidth})`;
                    }
                    modalDialog.style.maxHeight = '99vh';
                    modalDialog.style.position = 'relative';
                }
            } else {
                dlg.style.display = 'block';
            }

            // Apply custom width and height to modal dialog after appending to DOM
            if (!!modal && width) {
                const modalDialog = dlg.querySelector('.modal-dialog');
                if (modalDialog) {
                    modalDialog.style.setProperty('width', width, 'important');
                    modalDialog.style.setProperty('max-width', width, 'important');
                }
            }

            if (!!modal && height) {
                const modalDialog = dlg.querySelector('.modal-dialog');
                const modalContent = dlg.querySelector('.modal-content');
                const modalBody = dlg.querySelector('.modal-body');
                if (modalDialog) {
                    modalDialog.style.setProperty('height', height, 'important');
                    modalDialog.style.setProperty('max-height', height, 'important');
                    modalDialog.style.setProperty('margin', '4px auto', 'important');
                    modalDialog.style.setProperty('max-height', '99vh', 'important');
                }
                if (modalContent) {
                    modalContent.style.setProperty('height', '100%', 'important');
                    modalContent.style.setProperty('display', 'flex', 'important');
                    modalContent.style.setProperty('flex-direction', 'column', 'important');
                    modalContent.style.setProperty('max-height', '100%', 'important');
                }
                if (modalBody) {
                    modalBody.style.setProperty('flex', '1', 'important');
                    modalBody.style.setProperty('overflow-y', 'auto', 'important');
                    modalBody.style.setProperty('padding', '0', 'important');
                    // The body fills the fixed-height dialog; lift the general .modal-body height cap.
                    modalBody.style.setProperty('max-height', 'none', 'important');
                    modalBody.style.setProperty('min-height', '0', 'important');
                }
            }

            if (!modal) {
                dlg.style.setProperty('resize', 'both', 'important');
                dlg.style.setProperty('overflow', 'auto', 'important');
                dlg.style.setProperty('position', 'absolute', 'important');
                dlg.style.setProperty('min-width', '400px', 'important');
                dlg.style.setProperty('min-height', '300px', 'important');
                dlg.style.zIndex = '1050';

                // Remove the CSS transform to prevent conflicts with dragging
                dlg.style.setProperty('transform', 'none', 'important');

                // Calculate dimensions based on viewport and content
                const windowWidth = window.innerWidth;
                const windowHeight = window.innerHeight;
                // Use custom width if provided, otherwise use default calculation
                const dialogWidth = width || Math.min(800, windowWidth * 0.9);
                const maxDialogHeight = windowHeight * 0.95; // Increased from 85% to 95% for better content visibility

                // Set initial width and position off-screen to measure content
                dlg.style.setProperty('width', dialogWidth + 'px', 'important');
                dlg.style.setProperty('max-height', 'none', 'important'); // Remove max-height temporarily for measurement
                dlg.style.setProperty('height', 'auto', 'important'); // Let content determine height
                dlg.style.setProperty('visibility', 'hidden', 'important');
                dlg.style.setProperty('position', 'absolute', 'important');
                dlg.style.setProperty('top', '-9999px', 'important');
                dlg.style.setProperty('left', '-9999px', 'important');

                // Force a layout calculation
                dlg.offsetHeight;

                // Wait a moment for all content to render
                setTimeout(() => {
                    // Measure the total natural height of the entire dialog
                    const totalHeight = dlg.offsetHeight;
                    const dialogHeader = dlg.querySelector('.dialog-header');
                    const dialogBody = dlg.querySelector('.dialog-body');
                    const dialogFooter = dlg.querySelector('.dialog-footer');

                    console.log("Measuring dialog components:");
                    console.log("- Total dialog height:", totalHeight);
                    console.log("- Header height:", dialogHeader ? dialogHeader.offsetHeight : 0);
                    console.log("- Body height:", dialogBody ? dialogBody.offsetHeight : 0);
                    console.log("- Footer height:", dialogFooter ? dialogFooter.offsetHeight : 0);

                    // Add some padding for comfortable viewing and scrollbars
                    const paddedHeight = totalHeight + 60;

                    // Constrain to max height but ensure we can see all content
                    const dialogHeight = Math.min(paddedHeight, maxDialogHeight);

                    // If we had to constrain height, enable scrolling
                    if (paddedHeight > maxDialogHeight) {
                        dlg.style.setProperty('overflow-y', 'auto', 'important');
                        console.log("Content exceeds max height, enabling scroll");
                    }

                    // Calculate centered position
                    const dialogWidthNum = parseInt(dialogWidth); // Convert "800px" to 800
                    const newLeft = ((windowWidth - dialogWidthNum) / 2) + window.scrollX;
                    const newTop = Math.max(5, ((windowHeight - dialogHeight) / 2) + window.scrollY);

                    // Now set the final dimensions and position
                    dlg.style.setProperty('max-height', maxDialogHeight + 'px', 'important');
                    dlg.style.setProperty('height', dialogHeight + 'px', 'important');
                    dlg.style.setProperty('left', newLeft + 'px', 'important');
                    dlg.style.setProperty('top', newTop + 'px', 'important');
                    dlg.style.setProperty('visibility', 'visible', 'important');
                }, 10);

                console.log("Making dialog draggable:", dlg.id);
                dragElement(dlg);
            } else {
                modalOverlay.style.display = 'block';
            }

            // Add keyboard event listener for Enter key to close dialog
            const dialogKeyHandler = function(event) {
                if (event.key === 'Enter' || event.key === 'Return') {
                    // Check if the dialog still exists and is the current top dialog
                    const currentDialog = document.querySelector(`#${dlg.id}`);
                    if (currentDialog) {
                        event.preventDefault();
                        event.stopPropagation();

                        // Find the default button (button-default class) or the last button
                        const defaultButton = currentDialog.querySelector('.button-default');
                        const allButtons = currentDialog.querySelectorAll('button[onclick]');

                        if (defaultButton) {
                            // Click the default button
                            defaultButton.click();
                        } else if (allButtons.length > 0) {
                            // Click the last button (typically OK/Close)
                            allButtons[allButtons.length - 1].click();
                        } else {
                            // No buttons found, just close the dialog
                            closeDialog();
                        }

                        // Remove this event listener
                        document.removeEventListener('keydown', dialogKeyHandler);
                    }
                }
            };

            // Add the event listener
            document.addEventListener('keydown', dialogKeyHandler);

            // Store the handler on the dialog element so it can be removed when dialog is closed
            dlg._keyHandler = dialogKeyHandler;

            // Call onOpen callback if provided
            if (typeof params.onOpen === 'function') {
                params.onOpen();
            }
        }

        // Make an element draggable
        function dragElement(elmnt) {
            var pos1 = 0,
                pos2 = 0,
                pos3 = 0,
                pos4 = 0;

            console.log("dragElement called for:", elmnt.id);

            // Use the new dialog-header class for dragging
            const header = elmnt.querySelector('.dialog-header');
            if (header) {
                console.log("Found dialog header element:", header);
                header.onmousedown = dragMouseDown;
            } else {
                /* fallback to using entire element for drag:*/
                console.log("No dialog header found, using entire element for drag");
                elmnt.onmousedown = dragMouseDown;
            }

            function dragMouseDown(e) {
                e = e || window.event;
                console.log("dragMouseDown called, target:", e.target);

                // Don't drag if close button or its children are clicked
                if (e.target.className.includes('dialog-close') || e.target.closest('.dialog-close')) {
                    console.log("Close button clicked, not dragging");
                    return;
                } else {
                    console.log("Starting drag operation");
                    e.preventDefault();
                    // get the mouse cursor position at startup:
                    pos3 = e.clientX;
                    pos4 = e.clientY;
                    document.onmouseup = closeDragElement;
                    // call a function whenever the cursor moves:
                    document.onmousemove = elementDrag;
                    console.log("Event listeners attached");
                }

                function elementDrag(e) {
                    e = e || window.event;
                    e.preventDefault();
                    // calculate the new cursor position:
                    pos1 = pos3 - e.clientX;
                    pos2 = pos4 - e.clientY;
                    pos3 = e.clientX;
                    pos4 = e.clientY;
                    // set the element's new position with !important to override CSS:
                    const newTop = (elmnt.offsetTop - pos2) + "px";
                    const newLeft = (elmnt.offsetLeft - pos1) + "px";
                    elmnt.style.setProperty('top', newTop, 'important');
                    elmnt.style.setProperty('left', newLeft, 'important');
                }

                function closeDragElement() {
                    /* stop moving when mouse button is released:*/
                    console.log("closeDragElement called - drag ended");
                    document.onmouseup = null;
                    document.onmousemove = null;
                }
            }
        }

        // Initialize the application after all functions are defined
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOMContentLoaded - starting initialization');

            // 🔄 Check for saved document to restore
            const hasDocumentToRestore = checkForDocumentRestore();
            const initialActivity = hasDocumentToRestore ? "edit" : "profile";

            if (hasDocumentToRestore) {
                console.log('📄 Found document to restore - automatically switching to Edit tab');
            }

            if (typeof activateCollapsible === 'function') {
                console.log('About to call activateCollapsible');
                activateCollapsible(initialActivity); // Activate Edit tab if document to restore, otherwise Profile
                console.log('activateCollapsible completed');
            } else {
                console.log('activateCollapsible function not found');
            }

            // Initialize progress button states
            if (typeof updateButtonStates === 'function') {
                console.log('About to call updateButtonStates');
                updateButtonStates(initialActivity);
                console.log('updateButtonStates completed');
            } else {
                console.log('updateButtonStates function not found');
            }

            // Correct tab is now visible; remove the overlay that masked the initial flash
            const initialLoadOverlay = document.getElementById('initialLoadOverlay');
            if (initialLoadOverlay) {
                initialLoadOverlay.remove();
            }

            // Initialize Author Mode after a short delay to ensure DOM is fully ready
            setTimeout(async function() {
                try {
                    console.log('About to call initializeAuthorMode (after delay)');
                    await initializeAuthorMode();

                    // Initialize theme colors for global access
                    const isAuthorMode = localStorage.getItem('isAuthorMode') === 'true';
                    applyThemeColors(isAuthorMode);

                    console.log('initializeAuthorMode completed successfully');
                } catch (error) {
                    console.error('Error in initializeAuthorMode:', error);
                }
            }, 100);

            // Initialize Bootstrap tooltips for all included files (edit.php, generate.php, publish.php)
            // This runs after Vue.js app is mounted and all included files are loaded
            setTimeout(function() {
                try {
                    console.log('Initializing Bootstrap tooltips for included files');
                    // Initialize Bootstrap tooltips for elements outside Vue.js scope
                    $('[data-toggle="tooltip"]').tooltip({
                        trigger: 'hover',
                        html: true,
                        container: 'body', // Prevent tooltip from being clipped by parent containers
                        delay: {
                            "show": 1000,
                            "hide": 100
                        }, // Global delay configuration: 1000ms show, 100ms hide
                        template: '<div class="tooltip" role="tooltip"><div class="arrow"></div><div class="tooltip-inner" style="font-size: 0.85em;"></div></div>'
                    });
                    console.log('Bootstrap tooltips initialized successfully for included files');
                } catch (error) {
                    console.error('Error initializing Bootstrap tooltips:', error);
                }
            }, 200); // Slightly longer delay to ensure all DOM elements are ready

            console.log('DOMContentLoaded - initialization complete');

            // Initialize peek tab positions after DOM is ready and layout is settled
            setTimeout(function() {
                updatePeekTabPositions();
            }, 300);

            // Watch for changes to the edit page visibility to update positioning
            const pageEditElement = document.getElementById('page_edit');
            if (pageEditElement) {
                const observer = new MutationObserver(function(mutations) {
                    mutations.forEach(function(mutation) {
                        if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                            console.log('Edit page class changed:', pageEditElement.classList.toString());
                            if (pageEditElement.classList.contains('show')) {
                                // Edit page became visible, update positioning and visibility after layout settles
                                setTimeout(function() {
                                    console.log('Edit page became visible, updating tab positions and visibility');
                                    updateTemplatePeekTabVisibility();
                                    updatePeekTabPositions();
                                }, 100);
                            }
                        }
                    });
                });

                observer.observe(pageEditElement, {
                    attributes: true,
                    attributeFilter: ['class']
                });
                console.log('MutationObserver set up for edit page visibility changes');
            }

            // 🚀 SYMFONY PROCESSING TOGGLE INITIALIZATION
            initializeSymfonyToggle();
        });

        // 🚀 Initialize Symfony processing toggle
        function initializeSymfonyToggle() {
            // Show toggle only in author mode
            if (isCurrentlyInAuthorMode()) {
                const toggleContainer = document.getElementById('symfony-toggle-container');
                if (toggleContainer) {
                    toggleContainer.style.display = 'block';

                    // Set initial state from localStorage
                    const useSymfony = localStorage.getItem('useSymfonyProcessing') === 'true';
                    const checkbox = document.getElementById('symfonyProcessingToggle');
                    if (checkbox) {
                        checkbox.checked = useSymfony;
                    }
                }
            }
        }

        // 🚀 Toggle Symfony processing mode
        function toggleSymfonyProcessing(enabled) {
            localStorage.setItem('useSymfonyProcessing', enabled.toString());

            // Show notification
            const mode = enabled ? 'Symfony ExpressionLanguage' : 'JavaScript eval()';
            const icon = enabled ? '🚀' : '⚡';
            const color = enabled ? '#28a745' : '#17a2b8';

            // Create notification
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 50px;
                right: 20px;
                background: ${color};
                color: white;
                padding: 12px 20px;
                border-radius: 6px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                z-index: 10000;
                font-size: 14px;
                font-weight: 500;
                animation: slideInRight 0.3s ease-out;
            `;
            notification.innerHTML = `${icon} Expression Engine: ${mode}`;

            document.body.appendChild(notification);

            // Remove notification after 3 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.style.animation = 'slideOutRight 0.3s ease-in';
                    setTimeout(() => {
                        if (notification.parentNode) {
                            notification.parentNode.removeChild(notification);
                        }
                    }, 300);
                }
            }, 3000);

            Logger.debug(`🚀 Expression processing mode changed to: ${mode}`);
        }
    </script>

    <!-- ================================================================
         END OF PROFILER_FORM.PHP
         ================================================================
         
         This file provides the main application framework for the HOA
         Directors' Survival Kit, loading all activity files and providing
         shared utilities in global scope.
         
         Total sections: 6 major organizational sections
         Total functions: 25+ shared utility functions
         Included files: generate.php, edit.php, publish.php, nav_header.php
         
         All modifications preserve existing functionality while improving
         code organization and maintainability.
         ================================================================ -->
</body>

</html>