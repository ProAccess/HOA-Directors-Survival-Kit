/* EasyMDE Side-by-Side - Minimal Solution */
document.addEventListener('DOMContentLoaded', function () {
    // Wait for EasyMDE to initialize
    (function checkForEditor() {
        if (!document.querySelector('.CodeMirror')) {
            setTimeout(checkForEditor, 300);
            return;
        }

        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const codeMirror = document.querySelector('.CodeMirror');
        console.log("Waiting for editor...");
        setTimeout(initEditor, 300);
        return;
    }
        
        console.log("Editor found, initializing side-by-side functionality");
    setupToggleButton();
    setupInitialState();
}

    // Function to find the side-by-side toggle button
    function setupToggleButton() {
        // Find all toolbar buttons
        const buttons = document.querySelectorAll('.editor-toolbar button');
        let toggleButton = null;

        // Look for the side-by-side button by title or class
        for (let i = 0; i < buttons.length; i++) {
            const button = buttons[i];
            if (button.title === "Toggle Side by Side" ||
                button.classList.contains('fa-columns')) {
                toggleButton = button;
                console.log("Found side-by-side toggle button");
                break;
            }
        }

        if (!toggleButton) {
            console.error("Could not find side-by-side toggle button");
            return;
        }

        // Get references to the editor container, CodeMirror, and preview
        const container = document.querySelector('.EasyMDEContainer');
        const codeMirror = document.querySelector('.CodeMirror');
        const editor = document.querySelector('.CodeMirror-scroll');

        // Create our own toggle button to replace the original
        const newToggleButton = document.createElement('button');
        newToggleButton.type = 'button';
        newToggleButton.className = toggleButton.className;
        newToggleButton.title = toggleButton.title;
        newToggleButton.innerHTML = toggleButton.innerHTML;

        // Add an extra class so we can identify our button
        newToggleButton.classList.add('custom-side-by-side-toggle');

        // Replace the original button with our custom one
        toggleButton.parentNode.replaceChild(newToggleButton, toggleButton);

        // Add state variable to track toggle
        let previewActive = true;

        // Function to toggle side-by-side mode
        function toggleSideBySideMode() {
            console.log(`Toggle clicked, current state: ${previewActive ? "preview active" : "editor only"}`);

            // Get preview element (it might be recreated by EasyMDE)
            const preview = document.querySelector('.editor-preview-side');

            if (!preview) {
                console.error("Preview element not found");
                return;
            }

            // Toggle state
            previewActive = !previewActive;

            if (previewActive) {
                // Show preview and set up side-by-side
                console.log("Activating preview");
                preview.style.position = 'relative';
                preview.style.display = 'inline-block';
                preview.style.width = '50%';
                preview.style.top = '0';
                preview.style.left = 'auto';
                preview.style.height = 'calc(100vh - 190px)';

                // Adjust CodeMirror
                codeMirror.style.width = '50%';
                codeMirror.style.display = 'inline-block';

                // Make sure content is refreshed
                if (window.theEditor && window.theEditor.codemirror) {
                    const content = window.theEditor.codemirror.getValue();
                    if (typeof window.theEditor.markdown === 'function') {
                        preview.innerHTML = window.theEditor.markdown(content);
                    }
                }
            } else {
                // Hide preview
                console.log("Hiding preview");
                preview.style.display = 'none';

                // Expand CodeMirror
                codeMirror.style.width = '100%';
                codeMirror.style.display = 'block';
            }
        }

        // Add click handler to our button
        newToggleButton.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggleSideBySideMode();
            return false;
        });

        // Store reference to toggle function
        window.toggleSideBySideMode = toggleSideBySideMode;
    }

    // Function to set up the initial state (both panes visible)
    function setupInitialState() {
        console.log("Setting up initial side-by-side state");

        // Wait a bit for EasyMDE to fully initialize
        setTimeout(function () {
            // Elements we need
            const codeMirror = document.querySelector('.CodeMirror');
            let preview = document.querySelector('.editor-preview-side');

            if (!codeMirror) {
                console.error("CodeMirror element not found");
                return;
            }

            // If preview doesn't exist yet, we need to create it
            if (!preview) {
                console.log("Preview element not found, creating it");

                // First find the editor container
                const container = document.querySelector('.EasyMDEContainer');
                if (!container) {
                    console.error("Editor container not found");
                    return;
                }

                // Create preview element
                preview = document.createElement('div');
                preview.className = 'editor-preview-side editor-preview';
                container.appendChild(preview);

                // Make sure content is added
                if (window.theEditor && window.theEditor.codemirror) {
                    const content = window.theEditor.codemirror.getValue();
                    if (typeof window.theEditor.markdown === 'function') {
                        preview.innerHTML = window.theEditor.markdown(content);
                    }
                }
            }

            // Now style both elements
            console.log("Styling elements for side-by-side display");

            // Style preview
            preview.style.position = 'relative';
            preview.style.display = 'inline-block';
            preview.style.width = '50%';
            preview.style.top = '0';
            preview.style.left = 'auto';
            preview.style.height = 'calc(100vh - 190px)';
            preview.style.verticalAlign = 'top';
            preview.style.overflow = 'auto';
            preview.style.border = '1px solid #ddd';
            preview.style.borderLeft = 'none';
            preview.style.backgroundColor = 'white';

            // Style CodeMirror
            codeMirror.style.width = '50%';
            codeMirror.style.display = 'inline-block';
            codeMirror.style.verticalAlign = 'top';

        }, 500);
    }

    // Start initialization
    initEditor();
});