/* EasyMDE Side-by-Side Debug */
console.log("[SbS-DEBUG] SCRIPT LOADED - THIS SHOULD APPEAR IN CONSOLE");

// Force an alert to make sure script is executing
alert("EasyMDE Debug Script Loaded");

document.addEventListener('DOMContentLoaded', function () {
    console.log("[SbS-DEBUG] DOM CONTENT LOADED");
    alert("DOM Content Loaded");

    // Force console logs to appear by using error level
    console.error("[SbS-DEBUG] THIS IS A FORCED ERROR LOG TO ENSURE VISIBILITY");

    // Try to find the editor
    const codeMirror = document.querySelector('.CodeMirror');
    console.error("[SbS-DEBUG] CodeMirror found:", !!codeMirror);

    // Try to find the toggle button
    const toggleButton = document.querySelector('.editor-toolbar button.fa-columns');
    console.error("[SbS-DEBUG] Toggle button found:", !!toggleButton);

    if (toggleButton) {
        console.error("[SbS-DEBUG] Adding test click handler to toggle button");

        // Add a simple click handler
        toggleButton.addEventListener('click', function () {
            console.error("[SbS-DEBUG] TOGGLE BUTTON CLICKED!");
            alert("Toggle button clicked!");
        });
    }
});