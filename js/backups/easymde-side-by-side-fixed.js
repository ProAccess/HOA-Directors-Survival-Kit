/* EasyMDE Side-by-Side Fix - Fixed Version */
document.addEventListener('DOMContentLoaded', function () {
    console.log("[SbS] Script loaded");

    // Wait for EasyMDE to initialize
    function waitForEditor() {
        if (!window.theEditor || !document.querySelector('.CodeMirror')) {
            console.log("[SbS] Waiting for editor to initialize...");
            setTimeout(waitForEditor, 300);
            return;
        }

        console.log("[SbS] Editor found, setting up side-by-side mode");
        setupEditor();
    }

    // Setup the editor
    function setupEditor() {
        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const toolbar = document.querySelector('.editor-toolbar');
        const codeMirror = document.querySelector('.CodeMirror');

        if (!container || !codeMirror) {
            console.error("[SbS] Required elements not found");
            return;
        }

        console.log("[SbS] Found required elements");

        // Store the original editor dimensions
        const originalEditorStyle = {
            width: codeMirror.style.width || window.getComputedStyle(codeMirror).width,
            height: codeMirror.style.height || window.getComputedStyle(codeMirror).height,
            position: codeMirror.style.position || window.getComputedStyle(codeMirror).position,
            top: codeMirror.style.top || window.getComputedStyle(codeMirror).top,
            left: codeMirror.style.left || window.getComputedStyle(codeMirror).left,
            display: codeMirror.style.display || window.getComputedStyle(codeMirror).display
        };

        // Log the original style
        console.log("[SbS] Original editor style:", JSON.stringify(originalEditorStyle));

        // First create a side-by-side preview if it doesn't exist
        let preview = document.querySelector('.editor-preview-side');
        if (!preview) {
            console.log("[SbS] Creating preview element");
            preview = document.createElement('div');
            preview.className = 'editor-preview-side editor-preview';
            container.appendChild(preview);
        }

        // Find or create the side-by-side toggle button
        let toggleButton = findToggleButton();
        if (!toggleButton) {
            console.error("[SbS] Side-by-side toggle button not found");
            return;
        }

        // Replace the original button with our custom one
        const newToggleButton = document.createElement('button');
        newToggleButton.type = 'button';
        newToggleButton.className = toggleButton.className;
        newToggleButton.title = 'Toggle Side by Side';
        newToggleButton.innerHTML = toggleButton.innerHTML;

        // Replace the button
        toggleButton.parentNode.replaceChild(newToggleButton, toggleButton);
        toggleButton = newToggleButton;

        console.log("[SbS] Created custom toggle button");

        // Maintain toggle state
        let isPreviewVisible = false; // Start with editor only

        // Get editor content area height
        const editorArea = document.querySelector('.CodeMirror-scroll');
        const editorHeight = editorArea ?
            (editorArea.style.height || window.getComputedStyle(editorArea).height) :
            'auto';

        console.log("[SbS] Editor height:", editorHeight);

        // Initial state setup - editor only mode
        applyLayout(false);

        // Add click handler for our button
        toggleButton.addEventListener('click', function (e) {
            console.log("[SbS] Toggle button clicked");
            e.preventDefault();
            e.stopPropagation();

            // Toggle the state
            isPreviewVisible = !isPreviewVisible;
            console.log("[SbS] New state:", isPreviewVisible ? "preview visible" : "preview hidden");

            // Apply the layout
            applyLayout(isPreviewVisible);

            return false;
        });

        // Ensure the preview content is updated when the editor changes
        if (window.theEditor && window.theEditor.codemirror) {
            window.theEditor.codemirror.on('change', function () {
                if (isPreviewVisible) {
                    updatePreviewContent();
                }
            });
        }

        // Function to apply the layout based on state
        function applyLayout(showPreview) {
            if (showPreview) {
                console.log("[SbS] Showing preview");

                // Preserve editor's original dimensions
                codeMirror.style.width = '50%';
                codeMirror.style.display = 'inline-block';
                codeMirror.style.position = originalEditorStyle.position;
                codeMirror.style.top = originalEditorStyle.top;
                codeMirror.style.left = originalEditorStyle.left;

                // Set the editor and preview heights to match
                const computedEditorHeight = window.getComputedStyle(codeMirror).height;
                console.log("[SbS] Current editor height:", computedEditorHeight);

                // Find the closest parent container with height
                let container = codeMirror.parentElement;
                let containerHeight = window.getComputedStyle(container).height;
                while (containerHeight === 'auto' && container.parentElement) {
                    container = container.parentElement;
                    containerHeight = window.getComputedStyle(container).height;
                }

                // Use a reasonable default height if we can't find a valid container
                const baseHeight = containerHeight !== 'auto' ? containerHeight : '600px';
                console.log("[SbS] Using base height:", baseHeight);

                // Keep editor dimensions stable when showing preview
                codeMirror.style.height = computedEditorHeight;

                // Configure the preview pane
                preview.style.width = '50%';
                preview.style.display = 'inline-block';
                preview.style.position = 'relative';
                preview.style.top = '0';
                preview.style.left = '0';
                preview.style.height = computedEditorHeight;
                preview.style.verticalAlign = 'top';
                preview.style.overflow = 'auto';
                preview.style.backgroundColor = 'white';
                preview.style.border = '1px solid #ddd';
                preview.style.borderLeft = 'none';

                // Update preview content
                updatePreviewContent();

                // Log the layout state for debugging
                console.log("[SbS] Side-by-side layout applied:", {
                    editorWidth: codeMirror.style.width,
                    editorHeight: codeMirror.style.height,
                    previewWidth: preview.style.width,
                    previewHeight: preview.style.height
                });

            } else {
                console.log("[SbS] Hiding preview");

                // Hide preview
                preview.style.display = 'none';

                // Restore editor to full width but keep height stable
                codeMirror.style.width = '100%';
                codeMirror.style.display = 'block';

                // Ensure height doesn't change
                const currentHeight = window.getComputedStyle(codeMirror).height;
                codeMirror.style.height = currentHeight;

                // Log the layout state for debugging
                console.log("[SbS] Editor-only layout applied:", {
                    editorWidth: codeMirror.style.width,
                    editorHeight: codeMirror.style.height,
                    previewDisplay: preview.style.display
                });
            }

            // Force a redraw to ensure layout is applied
            window.theEditor.codemirror.refresh();
        }

        // Function to update the preview content
        function updatePreviewContent() {
            if (window.theEditor && typeof window.theEditor.markdown === 'function') {
                const content = window.theEditor.codemirror.getValue();
                preview.innerHTML = window.theEditor.markdown(content);
                console.log("[SbS] Preview content updated");
            }
        }
    }

    // Helper function to find the toggle button
    function findToggleButton() {
        console.log("[SbS] Looking for side-by-side toggle button");

        // Try to find by class first
        let button = document.querySelector('.editor-toolbar button.fa-columns');

        // If not found, try by title
        if (!button) {
            const buttons = document.querySelectorAll('.editor-toolbar button');
            for (let i = 0; i < buttons.length; i++) {
                if (buttons[i].title === "Toggle Side by Side") {
                    button = buttons[i];
                    break;
                }
            }
        }

        console.log("[SbS] Toggle button found:", !!button);
        return button;
    }

    // Start the initialization
    waitForEditor();
});