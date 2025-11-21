/* EasyMDE Side-by-Side Custom Implementation */
document.addEventListener('DOMContentLoaded', function () {
    console.log("[SbS-CUSTOM] Script loaded");

    // Wait for EasyMDE to initialize
    function waitForEditor() {
        if (!document.querySelector('.CodeMirror')) {
            console.log("[SbS-CUSTOM] Waiting for editor to initialize...");
            setTimeout(waitForEditor, 300);
            return;
        }

        console.log("[SbS-CUSTOM] Editor found, setting up side-by-side mode");
        setupEditor();
    }

    // Setup the editor
    function setupEditor() {
        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const codeMirror = document.querySelector('.CodeMirror');

        if (!container || !codeMirror) {
            console.error("[SbS-CUSTOM] Required elements not found");
            return;
        }

        // Store original editor style
        const editorOriginalStyles = {
            width: codeMirror.style.width || window.getComputedStyle(codeMirror).width,
            height: codeMirror.style.height || window.getComputedStyle(codeMirror).height,
            display: codeMirror.style.display || window.getComputedStyle(codeMirror).display
        };

        console.log("[SbS-CUSTOM] Original editor styles:", editorOriginalStyles);

        // Create preview pane if it doesn't exist
        let preview = document.querySelector('.editor-preview-side');
        if (!preview) {
            preview = document.createElement('div');
            preview.className = 'editor-preview-side editor-preview';
            container.appendChild(preview);

            // Style the preview pane
            preview.style.display = 'none'; // Start hidden
            preview.style.position = 'relative';
            preview.style.width = '50%';
            preview.style.border = '1px solid #ddd';
            preview.style.borderLeft = 'none';
            preview.style.backgroundColor = '#fff';
            preview.style.overflow = 'auto';
            preview.style.padding = '10px 20px';
        }

        // Set up toggle button click handler
        document.addEventListener('click', function (e) {
            // Find the toggle button by various means
            const isToggleButton =
                (e.target.classList && e.target.classList.contains('fa-columns')) ||
                (e.target.parentNode && e.target.parentNode.classList && e.target.parentNode.classList.contains('fa-columns'));

            if (isToggleButton) {
                console.log("[SbS-CUSTOM] Toggle button clicked");
                e.preventDefault();
                e.stopPropagation();

                toggleSideBySide();
                return false;
            }
        }, true); // Use capturing to get event first

        // Track state
        let isPreviewVisible = false;

        // Function to toggle side-by-side mode
        function toggleSideBySide() {
            isPreviewVisible = !isPreviewVisible;
            console.log("[SbS-CUSTOM] Toggling side-by-side mode:", isPreviewVisible ? "ON" : "OFF");

            if (isPreviewVisible) {
                // Switch to side-by-side mode
                console.log("[SbS-CUSTOM] Enabling side-by-side mode");

                // Set editor to 50% width
                codeMirror.style.width = '50%';
                codeMirror.style.display = 'inline-block';
                codeMirror.style.verticalAlign = 'top';

                // Get the computed height of the editor
                const computedHeight = window.getComputedStyle(codeMirror).height;
                console.log("[SbS-CUSTOM] Editor computed height:", computedHeight);

                // Set preview to match editor
                preview.style.display = 'inline-block';
                preview.style.verticalAlign = 'top';
                preview.style.height = computedHeight;

                // Update the preview content
                updatePreviewContent();

                // Make sure everything is visible
                window.setTimeout(function () {
                    if (window.theEditor && window.theEditor.codemirror) {
                        window.theEditor.codemirror.refresh();
                    }
                }, 10);
            } else {
                // Switch to editor-only mode
                console.log("[SbS-CUSTOM] Disabling side-by-side mode");

                // Hide preview pane
                preview.style.display = 'none';

                // Restore editor to full width
                codeMirror.style.width = '100%';
                codeMirror.style.display = 'block';

                // Refresh editor to ensure proper rendering
                if (window.theEditor && window.theEditor.codemirror) {
                    window.theEditor.codemirror.refresh();
                }
            }
        }

        // Function to update preview content
        function updatePreviewContent() {
            // If window.theEditor exists and has markdown method
            if (window.theEditor && typeof window.theEditor.markdown === 'function' && window.theEditor.codemirror) {
                const content = window.theEditor.codemirror.getValue();
                preview.innerHTML = window.theEditor.markdown(content);
                console.log("[SbS-CUSTOM] Preview content updated");
            } else {
                // Fallback if window.theEditor is not available or doesn't have markdown method
                preview.innerHTML = '<p>Preview not available</p>';
                console.error("[SbS-CUSTOM] Could not update preview - theEditor not available or missing markdown method");
            }
        }

        // Add change handler to update preview when editor content changes
        if (window.theEditor && window.theEditor.codemirror) {
            window.theEditor.codemirror.on('change', function () {
                if (isPreviewVisible) {
                    updatePreviewContent();
                }
            });
            console.log("[SbS-CUSTOM] Added change handler to update preview");
        }

        console.log("[SbS-CUSTOM] Setup complete");
    }

    // Start initialization
    waitForEditor();
});