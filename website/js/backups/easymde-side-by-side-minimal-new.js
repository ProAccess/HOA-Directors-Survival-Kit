/**
 * EasyMDE Side-by-Side - Production Version
 * 
 * This script adds side-by-side functionality to EasyMDE by:
 * 1. Detecting the toggle button in the toolbar
 * 2. Creating a custom preview pane if needed
 * 3. Implementing toggling between editor-only and side-by-side modes
 * 4. Maintaining proper styling and dimensions for both panes
 * 5. Keeping the preview content in sync with the editor
 *
 * ARCHITECTURE NOTES:
 * - Runs in shared JavaScript scope with profiler_form.php and included files
 * - Relies on window.theEditor global from EasyMDE initialization
 * - Uses native DOM manipulation for layout management
 */

// Function to log messages with timestamp
function logSideBySide(message, data) {
    const timestamp = new Date().toISOString().substring(11, 19);
    console.log(`[SbS ${timestamp}] ${message}`, data || '');
}

document.addEventListener('DOMContentLoaded', function () {
    logSideBySide('Script loaded');

    // Add compatibility methods to theEditor if they don't exist
    // This needs to happen BEFORE the editor checks start
    if (window.theEditor) {
        if (!window.theEditor.off) {
            logSideBySide('Adding missing off() method to theEditor');
            window.theEditor.off = function (event, handler) {
                if (window.theEditor.codemirror && event === "change") {
                    logSideBySide('Delegating off() call to codemirror');
                    window.theEditor.codemirror.off(event, handler);
                }
            };
        }
    }

    // Wait for EasyMDE to initialize
    (function checkForEditor() {
        if (!document.querySelector('.CodeMirror')) {
            logSideBySide('Waiting for editor to initialize...');
            setTimeout(checkForEditor, 300);
            return;
        }

        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const codeMirror = document.querySelector('.CodeMirror');

        if (!container || !codeMirror) {
            logSideBySide('Required elements not found', { container: !!container, codeMirror: !!codeMirror });
            return;
        }

        logSideBySide('Editor found, initializing side-by-side functionality');

        // Create or locate preview pane
        let preview = document.querySelector('.editor-preview-side') || (() => {
            logSideBySide('Creating new preview pane');
            const p = document.createElement('div');
            p.className = 'editor-preview-side editor-preview';
            p.style.display = 'none';
            p.style.position = 'relative';
            p.style.width = '50%';
            p.style.border = '1px solid #ddd';
            p.style.borderLeft = 'none';
            p.style.backgroundColor = '#fff';
            p.style.overflow = 'auto';
            p.style.padding = '10px 20px';
            container.appendChild(p);
            return p;
        })();

        // Store original editor dimensions for consistent toggling
        const originalEditorStyles = {
            width: window.getComputedStyle(codeMirror).width,
            display: window.getComputedStyle(codeMirror).display,
            height: window.getComputedStyle(codeMirror).height
        };
        logSideBySide('Original editor styles captured', originalEditorStyles);

        // Track toggle state - start in editor-only mode
        let isPreviewVisible = false;

        /**
         * Handle toggle button clicks
         * 
         * Uses global document click listener with event capturing to ensure
         * we intercept the click before EasyMDE's built-in handler.
         * 
         * This approach works even if the native toggleSideBySide method is missing
         * or if the button structure changes across EasyMDE versions.
         */
        document.addEventListener('click', function (e) {
            // Detect toggle button through multiple possible DOM structures
            const isToggleButton =
                (e.target.classList && e.target.classList.contains('fa-columns')) ||
                (e.target.parentNode && e.target.parentNode.classList &&
                    e.target.parentNode.classList.contains('fa-columns'));

            if (isToggleButton) {
                logSideBySide('Toggle button clicked');
                e.preventDefault();
                e.stopPropagation();

                // Toggle state
                isPreviewVisible = !isPreviewVisible;
                logSideBySide(`Toggling to ${isPreviewVisible ? 'side-by-side' : 'editor-only'} mode`);

                if (isPreviewVisible) {
                    // Show preview - SIDE BY SIDE MODE
                    logSideBySide('Applying side-by-side layout');

                    // Configure editor pane (left side)
                    codeMirror.style.width = '50%';
                    codeMirror.style.display = 'inline-block';
                    codeMirror.style.verticalAlign = 'top';

                    // Performance optimization: Get computed height once
                    const computedHeight = window.getComputedStyle(codeMirror).height;
                    logSideBySide('Current editor computed height', computedHeight);

                    // Configure preview pane (right side)
                    preview.style.display = 'inline-block';
                    preview.style.verticalAlign = 'top';
                    preview.style.height = computedHeight;

                    // Update preview content
                    updatePreviewContent();
                } else {
                    // Hide preview - EDITOR ONLY MODE
                    logSideBySide('Applying editor-only layout');

                    // Hide preview pane
                    preview.style.display = 'none';

                    // Restore editor to full width
                    codeMirror.style.width = '100%';
                    codeMirror.style.display = 'block';
                }

                // Force refresh to ensure proper rendering
                if (window.theEditor && window.theEditor.codemirror) {
                    logSideBySide('Refreshing CodeMirror instance');
                    window.theEditor.codemirror.refresh();
                }

                return false;
            }
        }, true); // Use capturing phase to intercept before EasyMDE handlers

        /**
         * Update preview content function
         * Extracts to separate function for reuse and cleaner code
         */
        function updatePreviewContent() {
            if (window.theEditor && window.theEditor.markdown && window.theEditor.codemirror) {
                const content = window.theEditor.codemirror.getValue();
                preview.innerHTML = window.theEditor.markdown(content);
                logSideBySide('Preview content updated');
            } else {
                logSideBySide('Could not update preview - missing required editor methods');
            }
        }

        // Add change handler to keep preview content in sync
        if (window.theEditor && window.theEditor.codemirror) {
            // Create our own change handler
            const sideBySideChangeHandler = function () {
                if (isPreviewVisible) {
                    updatePreviewContent();
                }
            };

            window.theEditor.codemirror.on('change', sideBySideChangeHandler);
            logSideBySide('Editor change handler registered');
        }

        logSideBySide('Side-by-side initialization complete');
    })();
});