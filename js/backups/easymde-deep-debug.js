/* EasyMDE Side-by-Side Deep Debug */
console.log("[SbS-DEEP-DEBUG] SCRIPT LOADED");

// Function to log to console and ensure visibility
function debugLog(message, data) {
    const logMsg = "[SbS-DEEP-DEBUG] " + message;
    console.error(logMsg, data || '');

    // Also append to a visible debug div if possible
    try {
        const debugDiv = document.getElementById('easymde-debug-output');
        if (!debugDiv) {
            const newDebugDiv = document.createElement('div');
            newDebugDiv.id = 'easymde-debug-output';
            newDebugDiv.style.position = 'fixed';
            newDebugDiv.style.bottom = '10px';
            newDebugDiv.style.right = '10px';
            newDebugDiv.style.width = '300px';
            newDebugDiv.style.height = '200px';
            newDebugDiv.style.backgroundColor = 'rgba(255,255,255,0.9)';
            newDebugDiv.style.border = '1px solid black';
            newDebugDiv.style.padding = '10px';
            newDebugDiv.style.overflow = 'auto';
            newDebugDiv.style.zIndex = '9999';
            document.body.appendChild(newDebugDiv);
        }

        const logLine = document.createElement('div');
        logLine.textContent = new Date().toLocaleTimeString() + ': ' + message;
        document.getElementById('easymde-debug-output').appendChild(logLine);
    } catch (e) {
        console.error("Could not append to debug div:", e);
    }
}

// Let's first check if the script loads before DOM is ready
debugLog("Script loaded before DOMContentLoaded");

document.addEventListener('DOMContentLoaded', function () {
    debugLog("DOM Content Loaded");

    // Try different ways of finding the editor
    setTimeout(function () {
        debugLog("Starting delayed initialization");
        initializeDebugging();
    }, 1000);
});

function initializeDebugging() {
    // Check if we have theEditor in global scope
    debugLog("window.theEditor exists:", !!window.theEditor);

    // Find all possible editor elements
    const codeMirror = document.querySelector('.CodeMirror');
    debugLog("CodeMirror element found:", !!codeMirror);

    const editorContainer = document.querySelector('.EasyMDEContainer');
    debugLog("EasyMDEContainer found:", !!editorContainer);

    const toolbar = document.querySelector('.editor-toolbar');
    debugLog("Toolbar found:", !!toolbar);

    // Try multiple ways to find the toggle button
    const toggleByClass = document.querySelector('.editor-toolbar button.fa-columns');
    debugLog("Toggle button by class 'fa-columns':", !!toggleByClass);

    const toggleByTitle = Array.from(document.querySelectorAll('.editor-toolbar button'))
        .find(btn => btn.title === "Toggle Side by Side");
    debugLog("Toggle button by title 'Toggle Side by Side':", !!toggleByTitle);

    // List all toolbar buttons for debugging
    if (toolbar) {
        const allButtons = toolbar.querySelectorAll('button');
        debugLog(`Found ${allButtons.length} buttons in toolbar`);

        Array.from(allButtons).forEach((btn, index) => {
            debugLog(`Button ${index}:`, {
                title: btn.title,
                className: btn.className,
                innerHTML: btn.innerHTML
            });

            // Add click handler to EVERY toolbar button to see which ones work
            btn.addEventListener('click', function (e) {
                debugLog(`Button ${index} clicked! Title: ${btn.title}`);
            });

            // Try direct onclick assignment
            btn.onclick = function (e) {
                debugLog(`Button ${index} onclick fired! Title: ${btn.title}`);
            };
        });
    }

    // Set up a MutationObserver to watch for DOM changes
    const observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            if (mutation.addedNodes.length) {
                debugLog("DOM nodes added:", mutation.addedNodes.length);

                // Check if a preview pane was added
                const addedPreview = Array.from(mutation.addedNodes)
                    .find(node => node.classList && node.classList.contains('editor-preview-side'));

                if (addedPreview) {
                    debugLog("Preview pane was added to DOM");
                }
            }

            if (mutation.removedNodes.length) {
                debugLog("DOM nodes removed:", mutation.removedNodes.length);

                // Check if a preview pane was removed
                const removedPreview = Array.from(mutation.removedNodes)
                    .find(node => node.classList && node.classList.contains('editor-preview-side'));

                if (removedPreview) {
                    debugLog("Preview pane was removed from DOM");
                }
            }

            if (mutation.attributeName === 'class' || mutation.attributeName === 'style') {
                const target = mutation.target;
                if (target.classList &&
                    (target.classList.contains('CodeMirror') ||
                        target.classList.contains('editor-preview-side'))) {
                    debugLog(`${mutation.attributeName} changed on ${target.className}`);
                }
            }
        });
    });

    // Start observing the editor container for changes
    if (editorContainer) {
        observer.observe(editorContainer, {
            childList: true,
            attributes: true,
            subtree: true
        });
        debugLog("MutationObserver started watching editor container");
    }

    // Try direct DOM-0 style event handlers on potential toggle buttons
    if (toggleByClass) {
        toggleByClass.onclick = function (e) {
            debugLog("DIRECT ONCLICK: Toggle button by class clicked!");
        };
    }

    if (toggleByTitle) {
        toggleByTitle.onclick = function (e) {
            debugLog("DIRECT ONCLICK: Toggle button by title clicked!");
        };
    }

    // Add global click listener to catch all clicks
    document.addEventListener('click', function (e) {
        const target = e.target;

        // Check if the click was on a toolbar button
        if (target.tagName === 'BUTTON' &&
            target.closest('.editor-toolbar')) {
            debugLog("GLOBAL CLICK: Toolbar button clicked", {
                title: target.title,
                className: target.className,
                innerHTML: target.innerHTML
            });
        }

        // Check specifically for fa-columns
        if (target.classList && target.classList.contains('fa-columns')) {
            debugLog("GLOBAL CLICK: fa-columns element clicked");
        }

        // Check for parent button with fa-columns
        if (target.parentElement &&
            target.parentElement.tagName === 'BUTTON' &&
            target.parentElement.classList.contains('fa-columns')) {
            debugLog("GLOBAL CLICK: Child of fa-columns button clicked");
        }
    }, true); // Use capturing phase to ensure we get the event first

    debugLog("Debug initialization complete");

    // Override EasyMDE toggleSideBySide if it exists
    if (window.theEditor && window.theEditor.toggleSideBySide) {
        const originalToggle = window.theEditor.toggleSideBySide;
        window.theEditor.toggleSideBySide = function () {
            debugLog("EasyMDE toggleSideBySide called!");
            return originalToggle.apply(this, arguments);
        };
        debugLog("Patched EasyMDE toggleSideBySide method");
    } else {
        debugLog("Could not find EasyMDE toggleSideBySide method");
    }
}

// Backup plan - add another listener after a longer timeout
setTimeout(function () {
    debugLog("Late initialization - rechecking elements");

    // Specifically check for toggle button again
    const toggleButtons = document.querySelectorAll('.editor-toolbar button');
    toggleButtons.forEach((btn, index) => {
        if (btn.title === "Toggle Side by Side" ||
            btn.classList.contains('fa-columns')) {

            debugLog("Late found toggle button:", {
                index: index,
                title: btn.title,
                className: btn.className
            });

            // Try to capture clicks with both techniques
            btn.addEventListener('click', function (e) {
                debugLog("LATE BINDING: Toggle button clicked!");
            }, true); // Use capture to get event first

            btn.onclick = function (e) {
                debugLog("LATE BINDING: Toggle button onclick fired!");
            };
        }
    });
}, 2000);