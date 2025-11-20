/* EasyMDE Diagnostics */
document.addEventListener('DOMContentLoaded', function () {
    console.log("[DIAGNOSTIC] EasyMDE Diagnostics script loaded");

    // Function to examine the default side-by-side toggle implementation
    function examineEasyMDESource() {
        console.log("[DIAGNOSTIC] Examining EasyMDE source implementation");
        if (window.EasyMDE && window.EasyMDE.prototype) {
            console.log("[DIAGNOSTIC] EasyMDE prototype found, checking for side-by-side methods");

            if (typeof window.EasyMDE.prototype.toggleSideBySide === 'function') {
                console.log("[DIAGNOSTIC] EasyMDE.prototype.toggleSideBySide exists");

                // Check if certain properties exist
                console.log("[DIAGNOSTIC] Looking for key preview properties on EasyMDE");
                if (window.theEditor) {
                    console.log("[DIAGNOSTIC] CodeMirror property found:", !!window.theEditor.codemirror);
                    console.log("[DIAGNOSTIC] Is preview-side element present:", !!document.querySelector('.editor-preview-side'));
                }
            }
        }
    }

    // Function to observe changes to the preview element
    function observePreviewChanges() {
        console.log("[DIAGNOSTIC] Starting preview observation");

        // Check for preview element
        const previewElement = document.querySelector('.editor-preview-side');
        if (!previewElement) {
            console.log("[DIAGNOSTIC] Preview element not found yet, will check again soon");
            setTimeout(observePreviewChanges, 500);
            return;
        }

        console.log("[DIAGNOSTIC] Preview element found:", previewElement);
        console.log("[DIAGNOSTIC] Preview computed style:", {
            display: getComputedStyle(previewElement).display,
            visibility: getComputedStyle(previewElement).visibility,
            position: getComputedStyle(previewElement).position,
            width: getComputedStyle(previewElement).width,
            height: getComputedStyle(previewElement).height,
            right: getComputedStyle(previewElement).right,
            left: getComputedStyle(previewElement).left,
            top: getComputedStyle(previewElement).top
        });

        // Set up mutation observer to watch for changes
        const observer = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                console.log("[DIAGNOSTIC] Preview element mutation:", mutation.type, mutation.attributeName);

                if (mutation.type === 'attributes') {
                    console.log("[DIAGNOSTIC] Preview computed style after change:", {
                        display: getComputedStyle(previewElement).display,
                        visibility: getComputedStyle(previewElement).visibility,
                        position: getComputedStyle(previewElement).position,
                        width: getComputedStyle(previewElement).width,
                        height: getComputedStyle(previewElement).height,
                        right: getComputedStyle(previewElement).right,
                        left: getComputedStyle(previewElement).left,
                        top: getComputedStyle(previewElement).top
                    });
                }
            });
        });

        // Observe all attribute changes
        observer.observe(previewElement, {
            attributes: true,
            characterData: true,
            childList: true,
            subtree: true
        });

        console.log("[DIAGNOSTIC] Mutation observer set up for preview element");
    }

    // Function to find the side-by-side toggle button
    function findSideBySideButton() {
        console.log("[DIAGNOSTIC] Looking for side-by-side toggle button");

        // Try several selectors to find the button
        let button = document.querySelector('.editor-toolbar button.fa-columns');

        if (!button) {
            const allButtons = document.querySelectorAll('.editor-toolbar button');
            for (const btn of allButtons) {
                if (btn.title === "Toggle Side by Side") {
                    button = btn;
                    console.log("[DIAGNOSTIC] Found button by title");
                    break;
                }
            }
        } else {
            console.log("[DIAGNOSTIC] Found button by class");
        }

        if (button) {
            console.log("[DIAGNOSTIC] Button details:", {
                title: button.title,
                classList: Array.from(button.classList),
                innerHTML: button.innerHTML
            });

            // Add click tracking
            button.addEventListener('click', function () {
                console.log("[DIAGNOSTIC] Side-by-side button clicked");

                // Check preview state after button click
                setTimeout(function () {
                    const preview = document.querySelector('.editor-preview-side');
                    if (preview) {
                        console.log("[DIAGNOSTIC] Preview after click:", {
                            display: getComputedStyle(preview).display,
                            visibility: getComputedStyle(preview).visibility,
                            position: getComputedStyle(preview).position
                        });
                    } else {
                        console.log("[DIAGNOSTIC] No preview element after click");
                    }
                }, 50);
            }, true); // Use capture to run before other handlers
        } else {
            console.log("[DIAGNOSTIC] Side-by-side button not found");
        }

        return button;
    }

    // Function to check EasyMDE initialization
    function checkForEasyMDE() {
        if (window.theEditor) {
            console.log("[DIAGNOSTIC] EasyMDE editor found", window.theEditor);
            console.log("[DIAGNOSTIC] Editor options:", window.theEditor.options);

            // Check editor elements
            console.log("[DIAGNOSTIC] Editor elements:", {
                container: !!document.querySelector('.EasyMDEContainer'),
                toolbar: !!document.querySelector('.editor-toolbar'),
                codeMirror: !!document.querySelector('.CodeMirror'),
                preview: !!document.querySelector('.editor-preview-side')
            });

            // Find side-by-side button
            findSideBySideButton();

            // Examine EasyMDE source
            examineEasyMDESource();

            // Start observing changes
            observePreviewChanges();
        } else {
            console.log("[DIAGNOSTIC] EasyMDE not initialized yet, checking again soon");
            setTimeout(checkForEasyMDE, 500);
        }
    }

    // Start checking for EasyMDE
    checkForEasyMDE();
});