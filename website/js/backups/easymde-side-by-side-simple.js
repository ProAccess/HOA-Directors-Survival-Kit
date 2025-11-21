/* EasyMDE Side-by-Side Fix 
 * A minimal solution that works with EasyMDE's native behavior
 */
document.addEventListener('DOMContentLoaded', function () {
    console.log("[Side-by-Side] Script loaded");

    // Wait for EasyMDE to initialize
    function waitForEditor() {
        if (!window.theEditor || !document.querySelector('.EasyMDEContainer')) {
            console.log("[Side-by-Side] Waiting for editor to initialize...");
            setTimeout(waitForEditor, 200);
            return;
        }

        console.log("[Side-by-Side] Editor found, setting up side-by-side mode");
        setupSideBySide();
    }

    // Set up the side-by-side functionality
    function setupSideBySide() {
        console.log("[Side-by-Side] Setting up side-by-side mode");

        // Get necessary elements
        const container = document.querySelector('.EasyMDEContainer');
        const codeMirror = document.querySelector('.CodeMirror');
        const preview = document.querySelector('.editor-preview-side');

        if (!container || !codeMirror || !preview) {
            console.error("[Side-by-Side] Required EasyMDE elements not found:", {
                container: !!container,
                codeMirror: !!codeMirror,
                preview: !!preview
            });
            return;
        }

        console.log("[Side-by-Side] Found all required elements");
        console.log("[Side-by-Side] Preview initial state:", {
            display: window.getComputedStyle(preview).display,
            position: window.getComputedStyle(preview).position,
            width: window.getComputedStyle(preview).width,
            height: window.getComputedStyle(preview).height
        });

        // Fix the preview styling - DON'T set display:none here, we'll control it with the toggle state
        preview.style.position = 'relative';
        preview.style.top = '0';
        preview.style.right = '0';
        preview.style.left = 'auto';
        preview.style.height = 'calc(100vh - 190px)';
        preview.style.width = '50%';
        preview.style.marginLeft = '-4px';

        // Add custom styling to container
        container.classList.add('easymde-container-fixed');

        // Style the CodeMirror element to take full width initially
        codeMirror.style.width = '100%';
        codeMirror.style.transition = 'width 0.2s ease-in-out';

        // Find the side-by-side toggle button
        const buttons = document.querySelectorAll('.editor-toolbar button');
        let sideBySideButton = null;

        for (const button of buttons) {
            if (button.title === "Toggle Side by Side") {
                sideBySideButton = button;
                break;
            }
        }

        if (sideBySideButton) {
            console.log("[Side-by-Side] Found side-by-side button:", sideBySideButton);

            // Create a variable to track toggle state
            let sideToggleState = true; // Start in side-by-side mode

            // Replace the default click handler completely
            sideBySideButton.addEventListener('click', function (e) {
                console.log("[Side-by-Side] Button clicked");

                // Log event details
                console.log("[Side-by-Side] Event details:", {
                    type: e.type,
                    target: e.target,
                    currentTarget: e.currentTarget,
                    defaultPrevented: e.defaultPrevented
                });

                // Prevent the default EasyMDE toggle behavior
                e.preventDefault();
                e.stopPropagation();

                console.log("[Side-by-Side] Default prevented:", e.defaultPrevented);

                // Toggle our state
                sideToggleState = !sideToggleState;
                console.log("[Side-by-Side] Toggle clicked, new state:", sideToggleState ? "side-by-side" : "editor-only");

                // Log preview state before changes
                console.log("[Side-by-Side] Preview before toggle:", {
                    display: window.getComputedStyle(preview).display,
                    width: window.getComputedStyle(preview).width
                });

                if (sideToggleState) {
                    console.log("[Side-by-Side] Activating side-by-side mode");
                    // Side-by-side mode
                    preview.style.display = 'inline-block';
                    codeMirror.style.width = '50%';
                    codeMirror.style.display = 'inline-block';
                    preview.style.verticalAlign = 'top';

                    // Apply styling that makes it stay below toolbar
                    codeMirror.style.position = 'relative';
                    preview.style.position = 'relative';
                } else {
                    console.log("[Side-by-Side] Activating editor-only mode");
                    // Editor-only mode
                    preview.style.display = 'none';
                    codeMirror.style.width = '100%';
                    codeMirror.style.display = 'block';
                }

                // Log preview state after changes
                setTimeout(() => {
                    console.log("[Side-by-Side] Preview after toggle:", {
                        display: window.getComputedStyle(preview).display,
                        width: window.getComputedStyle(preview).width
                    });
                }, 10);

                return false;
            }, true);

            // Always initialize in side-by-side mode since we specified sideBySide: true in options
            setTimeout(() => {
                console.log("[Side-by-Side] Initializing in side-by-side mode");

                // Check initial state
                console.log("[Side-by-Side] Initial state before changes:", {
                    previewDisplay: window.getComputedStyle(preview).display,
                    previewWidth: window.getComputedStyle(preview).width,
                    codeMirrorWidth: window.getComputedStyle(codeMirror).width
                });

                // Make the preview visible
                preview.style.display = 'inline-block';

                // Apply styling
                codeMirror.style.width = '50%';
                codeMirror.style.display = 'inline-block';
                preview.style.verticalAlign = 'top';
                codeMirror.style.position = 'relative';
                preview.style.position = 'relative';

                console.log("[Side-by-Side] Applied side-by-side styles");

                // Ensure preview content is updated
                if (window.theEditor && typeof window.theEditor.codemirror.getValue === 'function') {
                    const content = window.theEditor.codemirror.getValue();
                    if (typeof window.theEditor.markdown === 'function') {
                        console.log("[Side-by-Side] Updating preview content");
                        preview.innerHTML = window.theEditor.markdown(content);
                    } else {
                        console.log("[Side-by-Side] markdown function not available");
                    }
                } else {
                    console.log("[Side-by-Side] getValue function not available");
                }

                // Check state after changes
                setTimeout(() => {
                    console.log("[Side-by-Side] State after initialization:", {
                        previewDisplay: window.getComputedStyle(preview).display,
                        previewWidth: window.getComputedStyle(preview).width,
                        codeMirrorWidth: window.getComputedStyle(codeMirror).width,
                        previewContent: preview.innerHTML.length > 100 ?
                            preview.innerHTML.substring(0, 100) + "..." :
                            preview.innerHTML
                    });
                }, 50);
            }, 200);
        }
    }

    // Start the process
    waitForEditor();
});