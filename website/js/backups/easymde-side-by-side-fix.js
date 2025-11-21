/* EasyMDE Side-by-side Fix */
document.addEventListener('DOMContentLoaded', function () {
    // Track if side-by-side is active to prevent multiple toggles
    let isSideBySideActive = false;
    let isProcessingToggle = false;

    // Function to initialize side-by-side mode if it should be open by default
    function initSideBySideState() {
        console.log("Initializing side-by-side state");

        // Check if side-by-side mode is active on editor load
        // (This happens when the editor is configured with sideBySide: true)
        setTimeout(() => {
            const preview = document.querySelector('.editor-preview-side');
            if (preview) {
                console.log("Side-by-side mode is active on initialization");
                applyLayout();
            }
        }, 500);
    }

    // Function to apply side-by-side layout
    function applyLayout() {
        // Clear any existing toggle watchers
        if (window.sideBySideObserver) {
            window.sideBySideObserver.disconnect();
            window.sideBySideObserver = null;
        }

        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const toolbar = document.querySelector('.editor-toolbar');
        const codeMirror = document.querySelector('.CodeMirror');
        const preview = document.querySelector('.editor-preview-side');

        if (!container || !codeMirror || !toolbar) return;

        // Reset any inline styles that might interfere
        toolbar.style.position = '';
        toolbar.style.width = '';
        toolbar.style.zIndex = '10';

        // Check if we're in side-by-side mode
        if (preview) {
            console.log("Side-by-side mode detected");
            isSideBySideActive = true;

            // Apply styling using classes instead of inline styles
            container.classList.add('sided');

            // Fixed height for both panes - using viewport height minus header/toolbar space
            const paneHeight = 'calc(100vh - 190px)';

            // Style the CodeMirror editor
            codeMirror.style.width = '50%';
            codeMirror.style.display = 'inline-block';
            codeMirror.style.height = paneHeight;
            codeMirror.style.position = 'relative';
            codeMirror.style.verticalAlign = 'top';

            // Style the preview pane
            preview.style.width = '50%';
            preview.style.display = 'inline-block';
            preview.style.height = paneHeight;
            preview.style.position = 'relative';
            preview.style.verticalAlign = 'top';
            preview.style.marginLeft = '-4px';
            preview.style.overflow = 'auto';
            preview.style.top = '0';
            preview.style.left = '0';
        } else {
            console.log("Normal mode detected");
            isSideBySideActive = false;
            container.classList.remove('sided');

            // Reset CodeMirror styling
            codeMirror.style.width = '';
            codeMirror.style.display = '';
            codeMirror.style.position = '';
            codeMirror.style.height = 'calc(100vh - 190px)';
        }

        isProcessingToggle = false;
    }

    // Function to setup side-by-side behavior
    function setupSideBySideBehavior() {
        // Find the side-by-side button - trying multiple selector strategies
        let sideBySideButton = document.querySelector('.editor-toolbar button.fa-columns');

        // If not found by class, try by title or other attributes
        if (!sideBySideButton) {
            // Try alternative selectors
            const allToolbarButtons = document.querySelectorAll('.editor-toolbar button');
            for (let button of allToolbarButtons) {
                if (button.title === "Toggle Side by Side" ||
                    button.classList.contains('fa-columns') ||
                    button.innerHTML.includes('columns')) {
                    sideBySideButton = button;
                    console.log("Found side-by-side button via alternative selection");
                    break;
                }
            }
        }

        if (!sideBySideButton) {
            console.log("Side-by-side button not found using any selector");
            return;
        }

        console.log("Setting up side-by-side behavior");

        // Remove any existing event listeners
        sideBySideButton.removeEventListener('click', handleSideBySideClick);

        // Add our event handler
        sideBySideButton.addEventListener('click', handleSideBySideClick);

        // Initial check in case we're already in side-by-side mode
        setTimeout(applyLayout, 100);
    }

    // Click handler for the side-by-side button
    function handleSideBySideClick(e) {
        console.log("Side-by-side button clicked");

        // Prevent multiple rapid clicks
        if (isProcessingToggle) {
            console.log("Already processing toggle - ignoring click");
            return;
        }

        isProcessingToggle = true;

        // The default EasyMDE toggle needs time to take effect
        setTimeout(applyLayout, 50);
    }

    // Better way to detect when EasyMDE is fully initialized
    function waitForEasyMDE() {
        console.log("Waiting for EasyMDE to initialize...");

        // Check if theEditor is available and ready
        if (window.theEditor && document.querySelector('.editor-toolbar')) {
            console.log("EasyMDE found and initialized!");

            // First activate side-by-side mode programmatically if needed
            if (window.theEditor.options && window.theEditor.options.sideBySide === true) {
                console.log("Side-by-side mode should be activated by default");

                // Give a moment for everything to render, then click the button
                setTimeout(() => {
                    // Try multiple ways to find the side-by-side button
                    let sideBySideButton = document.querySelector('.editor-toolbar button.fa-columns');

                    // If not found by class, try by title or other attributes
                    if (!sideBySideButton) {
                        // Try alternative selectors
                        const allToolbarButtons = document.querySelectorAll('.editor-toolbar button');
                        for (let button of allToolbarButtons) {
                            if (button.title === "Toggle Side by Side" ||
                                button.classList.contains('fa-columns') ||
                                button.innerHTML.includes('columns')) {
                                sideBySideButton = button;
                                console.log("Found side-by-side button via alternative selection");
                                break;
                            }
                        }
                    }

                    if (sideBySideButton) {
                        console.log("Clicking side-by-side button programmatically");
                        sideBySideButton.click();

                        // Then apply our layout fixes
                        setTimeout(applyLayout, 100);
                    } else {
                        console.log("Side-by-side button not found after initialization");
                    }
                }, 300);
            }

            // Set up the behavior for manual toggles
            setupSideBySideBehavior();

        } else {
            // Not ready yet, check again in a moment
            setTimeout(waitForEasyMDE, 200);
        }
    }

    // Start monitoring for EasyMDE initialization
    waitForEasyMDE();

    // Handle editor initialization if it happens later
    if (typeof window.initializeEditor === 'function') {
        const originalInitFn = window.initializeEditor;
        window.initializeEditor = function () {
            const result = originalInitFn.apply(this, arguments);
            // Wait for editor to be fully initialized
            setTimeout(waitForEasyMDE, 500);
            return result;
        };
    }

    // Add a global method to force layout refresh
    window.refreshEasyMDELayout = function () {
        applyLayout();
    };
});