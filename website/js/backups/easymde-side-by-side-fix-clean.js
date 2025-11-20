/* EasyMDE Side-by-side Fix */
document.addEventListener('DOMContentLoaded', function () {
    // Single flag to prevent multiple operations on the toggle
    let isProcessingLayout = false;
    // Track current mode
    let isSideBySideMode = false;

    // Simple function to apply styling to side-by-side layout
    function applyLayout() {
        // Don't run multiple times simultaneously
        if (isProcessingLayout) return;
        isProcessingLayout = true;

        try {
            // Get necessary elements
            const container = document.querySelector('.EasyMDEContainer');
            const codeMirror = document.querySelector('.CodeMirror');
            const preview = document.querySelector('.editor-preview-side');

            if (!container || !codeMirror) {
                return;
            }

            // Check if we're in side-by-side mode
            if (preview && preview.style.display !== 'none') {
                isSideBySideMode = true;

                // Style the CodeMirror editor
                codeMirror.style.width = '50%';
                codeMirror.style.display = 'inline-block';
                codeMirror.style.height = 'calc(100vh - 190px)';
                codeMirror.style.position = 'relative';
                codeMirror.style.verticalAlign = 'top';

                // Style the preview pane
                preview.style.width = '50%';
                preview.style.display = 'inline-block';
                preview.style.height = 'calc(100vh - 190px)';
                preview.style.position = 'relative';
                preview.style.verticalAlign = 'top';
                preview.style.marginLeft = '-4px';
                preview.style.overflow = 'auto';
                preview.style.top = '0';
            } else {
                isSideBySideMode = false;

                // Reset CodeMirror styling for single-pane mode
                codeMirror.style.width = '';
                codeMirror.style.display = '';
                codeMirror.style.position = '';
                codeMirror.style.height = 'calc(100vh - 190px)';
            }
        } finally {
            // Always reset processing flag
            isProcessingLayout = false;
        }
    }

    // Function to wait for editor to initialize and then set up toggle handlers
    function setupEditor() {
        // Wait for EasyMDE to be available
        if (!window.theEditor || !document.querySelector('.editor-toolbar')) {
            setTimeout(setupEditor, 200);
            return;
        }

        // Find the side-by-side toggle button
        let toggleButton = document.querySelector('.editor-toolbar button.fa-columns');
        if (!toggleButton) {
            // Try to find it by title
            const allButtons = document.querySelectorAll('.editor-toolbar button');
            for (const button of allButtons) {
                if (button.title === "Toggle Side by Side") {
                    toggleButton = button;
                    break;
                }
            }
        }

        if (toggleButton) {
            // Clear existing handlers by cloning and replacing the button
            const parent = toggleButton.parentNode;
            const newToggleButton = toggleButton.cloneNode(true);
            parent.replaceChild(newToggleButton, toggleButton);

            // Add our handler to the clean button
            newToggleButton.addEventListener('click', function (e) {
                // Prevent default EasyMDE behavior
                e.stopPropagation();

                // Toggle our own implementation
                toggleSideBySideMode();

                return false;
            });

            // Store reference to button
            window.sideBySideToggleButton = newToggleButton;
        }

        // If sideBySide option is true, initialize in side-by-side mode
        if (window.theEditor.options && window.theEditor.options.sideBySide === true) {
            activateSideBySideMode();
        }
    }

    // Function to toggle side-by-side mode
    function toggleSideBySideMode() {
        if (isSideBySideMode) {
            deactivateSideBySideMode();
        } else {
            activateSideBySideMode();
        }
    }

    // Function to activate side-by-side mode
    function activateSideBySideMode() {
        const preview = document.querySelector('.editor-preview-side');
        if (!preview) {
            // Create preview if it doesn't exist
            if (window.theEditor && typeof window.theEditor.toggleSideBySide === 'function') {
                // Use EasyMDE's method to create the initial preview
                window.theEditor.toggleSideBySide();
            }
        } else {
            // Just show the preview if it exists
            preview.style.display = 'inline-block';
        }

        // Apply our custom styling
        setTimeout(applyLayout, 10);
    }

    // Function to deactivate side-by-side mode
    function deactivateSideBySideMode() {
        const preview = document.querySelector('.editor-preview-side');
        if (preview) {
            // Hide the preview
            preview.style.display = 'none';

            // Reset editor styling
            const codeMirror = document.querySelector('.CodeMirror');
            if (codeMirror) {
                codeMirror.style.width = '';
                codeMirror.style.display = '';
                codeMirror.style.position = '';
            }
        }

        isSideBySideMode = false;
    }

    // Start setup
    setupEditor();

    // Add global refresh method
    window.refreshEasyMDELayout = applyLayout;

    // Add global toggle method
    window.toggleEasyMDESideBySide = toggleSideBySideMode;
});