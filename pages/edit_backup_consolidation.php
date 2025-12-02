<?php
session_start();
include_once("../docs_factory/config.php"); // Include globals
include_once("../docs_factory/utilities/secure.php"); // Include security functions
include_once("../Connections/hoa_kit_db.php");

// Initialize variables from config if needed
if (!isset($untitledName)) {
    $untitledName = "untitled.md";
}

// Use mode-aware area segment from config.php helper function
$area_segment = getAreaSegment(); // Returns "documents/" or "templates/" based on current mode

// Legacy fallback for compatibility
if (!isset($documents_area_segment)) {
    $documents_area_segment = $area_segment;
}
if (!isset($imageFormats)) {
    $imageFormats = ["jpg", "jpeg", "gif", "png", "webp", "pdf", "svg", "bmp", "tiff", "ico"];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <title>Edit</title>
    <!-- EasyMDE Markdown Editor -->
    <link rel="stylesheet" href="/docs_factory/easymde/easymde.min.css" />

    <!-- FontAwesome compatibility fix: removed duplicate editormd.css that conflicts with FA6 -->
    <script src="https://cdn.jsdelivr.net/npm/file-saver@2.0.5/dist/FileSaver.min.js"></script>
    <style>
        /* EasyMDE Editor Styling - normal mode only */
        .editor-toolbar:not(.fullscreen) {
            border-top: 1px solid #bbb;
            border-left: 1px solid #bbb;
            border-right: 1px solid #bbb;
            border-bottom: none;
            z-index: 10;
            position: relative;
        }

        .CodeMirror {
            border: 1px solid #bbb;
            border-top: none;
            min-height: 400px;
        }

        /* Only apply fixed height when NOT in fullscreen mode */
        .EasyMDEContainer:not(.fullscreen) .CodeMirror:not(.CodeMirror-fullscreen) {
            height: calc(100vh - 190px) !important;
            position: relative !important;
            /* Ensure normal positioning when not in fullscreen */
        }

        /* Template braces icon styling */
        .template-braces-icon {
            font-size: 0.9em !important;
            font-weight: bold !important;
            font-family: monospace !important;
            position: relative !important;
            top: -2px !important;
        }

        /* EasyMDE toolbar button with custom icon */
        .editor-toolbar .template-braces-icon {
            color: #333;
            font-family: 'Courier New', monospace;
            font-weight: bold;
            font-size: 16px;
        }

        .editor-toolbar .template-braces-icon:hover {
            color: #2c3e50;
        }

        .editor-toolbar .template-braces-icon::before {
            content: "{}";
            font-family: 'Courier New', monospace;
            font-weight: bold;
            font-size: 1.1em;
        }

        .editor-preview,
        .editor-preview-side {
            background: white;
            border: 1px solid #ddd;
            height: calc(100vh - 190px) !important;
        }

        /* Simple CSS for side-by-side mode */
        .editor-preview-side {
            position: relative !important;
            top: 0 !important;
            right: auto !important;
            left: auto !important;
            height: calc(100vh - 190px) !important;
            border-left: 1px solid #ddd !important;
            vertical-align: top !important;
            overflow-y: auto !important;
            background-color: white !important;
        }

        /* Fix fullscreen mode */
        .EasyMDEContainer.fullscreen .editor-preview-side {
            height: calc(100% - 50px) !important;
        }

        /* Native EasyMDE fullscreen toolbar behavior - enhanced specificity */
        .editor-toolbar.fullscreen {
            width: 100% !important;
            height: 50px !important;
            padding-top: 10px !important;
            padding-bottom: 10px !important;
            box-sizing: border-box !important;
            background: #fff !important;
            border: 0 !important;
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            opacity: 1 !important;
            z-index: 1000 !important;
            /* Higher z-index to ensure it's above everything */
        }

        /* Ensure fullscreen toolbar has proper gradient background like native */
        .editor-toolbar.fullscreen::before {
            content: "";
            width: 20px;
            height: 50px;
            background: linear-gradient(to right, rgba(255, 255, 255, 1) 0%, rgba(255, 255, 255, 0) 100%);
            position: absolute;
            top: 0;
            right: 0;
            pointer-events: none;
        }

        /* Native EasyMDE fullscreen behavior */
        .EasyMDEContainer .CodeMirror-fullscreen {
            background: #fff;
            position: fixed !important;
            top: 50px;
            left: 0;
            right: 0;
            bottom: 0;
            height: auto;
            z-index: 8;
            border-right: none !important;
            border-bottom-right-radius: 0 !important;
        }

        /* Ensure EasyMDE native active states are visible (should already be in easymde.min.css) */
        .editor-toolbar button.active,
        .editor-toolbar button:hover {
            background: #fcfcfc !important;
            border-color: #95a5a6 !important;
        }

        /* Ensure editor container is positioned for side-by-side mode */
        #editContainer {
            position: relative !important;
            height: auto !important;
            /* Let content determine height */
        }

        /* Fix EasyMDE container */
        .EasyMDEContainer {
            position: relative !important;
        }

        /* Make sure the toolbar stays above the editor */
        .editor-toolbar {
            position: relative !important;
            z-index: 10 !important;
        }

        /* Side-by-side styling matches native EasyMDE behavior */

        /* Native EasyMDE preview modes - match source exactly */
        .editor-preview-full {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            z-index: 7;
            overflow: auto;
            display: none;
            box-sizing: border-box;
            background: #fafafa;
            padding: 10px;
        }

        .editor-preview-active {
            display: block !important;
        }

        .editor-preview-side {
            position: fixed;
            bottom: 0;
            width: 50%;
            top: 50px;
            right: 0;
            z-index: 9;
            overflow: auto;
            display: none;
            box-sizing: border-box;
            border: 1px solid #ddd;
            word-wrap: break-word;
            background: #fafafa;
            padding: 10px;
        }

        .editor-preview-active-side {
            display: block !important;
        }

        .EasyMDEContainer.sided--no-fullscreen {
            display: flex;
            flex-direction: row;
            flex-wrap: wrap;
        }

        .EasyMDEContainer.sided--no-fullscreen .editor-preview-active-side {
            flex: 1 1 auto;
            height: auto;
            position: static;
        }

        .EasyMDEContainer .CodeMirror-sided {
            width: 50% !important;
        }

        .EasyMDEContainer.sided--no-fullscreen .CodeMirror-sided {
            border-right: none !important;
            border-bottom-right-radius: 0;
            position: relative;
            flex: 1 1 auto;
        }

        /* FontAwesome 6 compatibility for EasyMDE toolbar */
        .editor-toolbar .fa:before {
            font-family: "Font Awesome 6 Free" !important;
            font-weight: 900 !important;
        }

        /* Search/Replace Dialog Styling */
        .CodeMirror-dialog {
            position: absolute;
            left: 0;
            right: 0;
            background: white;
            z-index: 15;
            padding: 8px 15px;
            border-bottom: 1px solid #eee;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        }

        .CodeMirror-dialog input {
            border: 1px solid #ccc;
            outline: none;
            padding: 4px 8px;
            margin: 0 4px;
            border-radius: 3px;
            font-size: 13px;
        }

        .CodeMirror-dialog input:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 2px rgba(0, 123, 255, 0.25);
        }

        .CodeMirror-dialog button {
            background: #f8f9fa;
            border: 1px solid #ccc;
            padding: 4px 12px;
            margin: 0 2px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }

        .CodeMirror-dialog button:hover {
            background: #e9ecef;
        }

        .CodeMirror-search-hint {
            color: #666;
            font-size: 12px;
            font-style: italic;
        }

        /* Search match highlighting with blue background for better visibility */
        /* Use specific selectors to override EasyMDE defaults and persist through updates */
        .EasyMDEContainer .CodeMirror .search-match,
        .EasyMDEContainer .CodeMirror-fullscreen .search-match {
            background-color: #cce7ff !important;
            /* Light blue background */
            border-radius: 2px !important;
            padding: 0 1px !important;
            box-shadow: 0 0 0 1px rgba(74, 158, 255, 0.3) !important;
        }

        .EasyMDEContainer .CodeMirror .search-match-current,
        .EasyMDEContainer .CodeMirror-fullscreen .search-match-current {
            background-color: #4a9eff !important;
            /* Darker blue for current match */
            color: white !important;
            border-radius: 2px !important;
            padding: 0 1px !important;
            box-shadow: 0 0 0 2px rgba(74, 158, 255, 0.5) !important;
        }

        /* Custom heading buttons with numbers (h4-h6) */
        .editor-toolbar button.heading-4:after {
            content: "4";
        }

        .editor-toolbar button.heading-5:after {
            content: "5";
        }

        .editor-toolbar button.heading-6:after {
            content: "6";
        }

        /* Author Mode Styling */
        .author-mode-checkbox:checked {
            background-color: <?php echo $color_dev; ?> !important;
            border-color: <?php echo $color_dev; ?> !important;
        }

        .dev-mode-element {
            color: <?php echo $color_dev; ?> !important;
            font-weight: bold !important;
        }

        /* Variable insertion button styling for EasyMDE */
        .variable-insert-button a {
            color: <?php echo $color_dev; ?> !important;
            display: block !important;
            padding: 8px 10px !important;
            text-decoration: none !important;
        }

        .variable-insert-button a:hover {
            background-color: rgba(204, 0, 255, 0.1) !important;
            border-radius: 3px !important;
        }



        /* Browser window styles */

        .browse-table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed !important;
        }

        .browse-table td,
        .browse-table th {
            /* Disable text selection for drag & drop, but only on text content */
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }

        /* Allow drag on table rows */
        .draggable-row {
            cursor: move !important;
        }

        .draggable-row:hover {
            cursor: move !important;
        }

        .directory-row {
            font-size: 1rem;
        }

        .directory-row:hover,
        .file-row:hover {
            background-color: #f0f0f0;
        }

        .directory-row:hover.inactive-file,
        .file-row:hover.inactive-file {
            background-color: transparent;
            /* Don't highlight inactive files on hover */
        }

        .inactive-file {
            /*opacity: 0.4;*/
            color: <?php echo $color_inactive; ?> !important;
            cursor: default !important;
        }

        .inactive-file td {
            color: <?php echo $color_inactive; ?> !important;
        }

        .selected-row {
            background-color: #d3d3d3 !important;
        }

        .browse-table td,
        .browse-table th {
            padding: 3px 8px;
            text-align: left;
            font-size: .95em;
            border: 1px solid #ddd;
            border-bottom: 1px solid #eee;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .browse-table th {
            background-color: #f8f8f8;
        }

        .file-browser-dialog {
            /*border-radius: 15px 15px 15px 15px;*/
            min-width: 600px;
            max-width: calc(100vw - 10px);
            width: auto;
        }

        /* Override Bootstrap modal dialog width when it contains file browser */
        .modal-dialog:has(.file-browser-dialog) {
            max-width: calc(100vw - 10px);
            width: auto;
            min-width: 600px;
        }

        /* Fallback for browsers that don't support :has() */
        .modal-dialog {
            max-width: calc(100vw - 10px);
            max-height: 90vh;
            /* Constrain overall dialog height */
        }

        .modal-content {
            width: 100%;
            max-height: 90vh;
            /* Ensure content doesn't exceed viewport */
            overflow-y: auto;
            /* Allow scrolling if content is too tall */
        }

        /* Ensure modal body doesn't constrain content but allows scrolling */
        .modal-body {
            overflow-x: auto;
            min-width: 0;
            max-height: calc(90vh - 120px);
            /* Account for header and footer */
            overflow-y: auto;
        }

        /* Ensure the file browser dialog takes full width of its container */
        .file-browser-dialog {
            width: 100%;
        }

        /* Non-modal file browser dialog sizing */
        .non-modal-dialog:has(.file-browser-dialog) {
            max-width: calc(100vw - 10px);
            width: auto;
            min-width: 600px;
            z-index: 1050;
            position: absolute !important;
            /* Both horizontal and vertical centering */
            left: 50% !important;
            top: 50% !important;
            transform: translate(-50%, -50%) !important;
        }

        /* Fallback for browsers that don't support :has() */
        .non-modal-dialog .file-browser-dialog {
            max-width: calc(100vw - 10px);
            width: auto;
            min-width: 600px;
        }

        /* Ensure non-modal dialogs can be positioned */
        .non-modal-dialog {
            position: absolute !important;
        }

        .file-table-cell-text {
            font-size: 0.9em;
            max-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .file-table-cell-text-small {
            font-size: 0.75em;
        }

        /* Drag & Drop Styles */
        .dragging {
            opacity: 0.5;
            cursor: grabbing !important;
        }

        .drag-ghost {
            position: absolute;
            background: rgba(0, 123, 255, 0.1);
            border: 2px solid #007bff;
            border-radius: 4px;
            padding: 4px 8px;
            font-size: 0.9em;
            pointer-events: none;
            z-index: 10000;
            white-space: nowrap;
        }

        .drop-target {
            background-color: rgba(0, 123, 255, 0.1) !important;
            border: 2px dashed #007bff !important;
        }

        .drop-target-invalid {
            background-color: rgba(220, 53, 69, 0.1) !important;
            border: 2px dashed #dc3545 !important;
        }

        .draggable-row {
            cursor: grab;
        }

        .draggable-row:hover {
            background-color: rgba(0, 123, 255, 0.05);
        }

        /* Ensure filename column can expand when needed */
        .browse-table td:nth-child(2) {
            max-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Show full filename on hover */
        .browse-table td:nth-child(2):hover {
            overflow: visible;
            white-space: normal;
            word-wrap: break-word;
        }

        /* Width for checkbox column */
        .browse-table td:nth-child(1),
        .browse-table th:nth-child(1) {
            width: 30px !important;
            min-width: 30px !important;
            max-width: 30px !important;
            text-align: center;
            padding: 3px 4px;
        }

        /* Name column should be flexible */
        .browse-table td:nth-child(2),
        .browse-table th:nth-child(2) {
            width: auto !important;
            min-width: 100px !important;
        }

        /* Size column constraints - file sizes are predictable */
        .browse-table td:nth-child(3),
        .browse-table th:nth-child(3) {
            width: 80px !important;
            min-width: 60px !important;
            max-width: 80px !important;
        }

        /* Date Modified column should have some flexibility */
        .browse-table td:nth-child(4),
        .browse-table th:nth-child(4) {
            width: 120px !important;
            min-width: 80px !important;
            max-width: 120px !important;
        }

        /* Action shortcuts column should not wrap */
        .browse-table td:nth-child(5) {
            white-space: nowrap !important;
            width: 188px !important;
            min-width: 188px !important;
            max-width: 188px !important;
            padding: 3px 3px 3px 3px !important;
            /* Reduced right padding from 8px to 4px */
        }

        /* Action shortcuts column header */
        .browse-table th:nth-child(5) {
            white-space: nowrap !important;
            width: 188px !important;
            min-width: 188px !important;
            max-width: 188px !important;
            padding: 3px 4px 3px 0px !important;
            /* Reduced right padding from 8px to 4px */
        }

        /* Size column constraints - files sizes are predictable */
        .browse-table td:nth-child(3),
        .browse-table th:nth-child(3) {
            min-width: 60px !important;
            max-width: 80px !important;
        }

        /* Action buttons in file table - ensure white background */
        .browse-table td button {
            background: white !important;
            background-color: white !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
        }

        /* Ensure action button hover states remain white */
        .browse-table td button:hover,
        .browse-table td button:focus,
        .browse-table td button:active {
            background: white !important;
            background-color: white !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
        }

        /* Super specific override for action buttons - nuclear option */
        .file-browser-dialog .browse-table tbody tr td:nth-child(5) button,
        .browse-table tbody tr td:nth-child(5) button {
            background: white !important;
            background-color: white !important;
            background-image: none !important;
            border: none !important;
            outline: none !important;
            box-shadow: none !important;
        }

        /* Override any selected row background on buttons specifically */
        .selected-row td button,
        .selected-row td:nth-child(5) button,
        tr.selected-row td button {
            background: white !important;
            background-color: white !important;
            background-image: none !important;
        }

        /* File dropdown menu styles */
        .file-dropdown {
            position: relative;
            display: inline-block;
            /*z-index: 1040;*/
            z-index: 99;
        }

        /* Hide File dropdown when EasyMDE is in fullscreen mode */
        .editor-toolbar.fullscreen~* .file-dropdown,
        body:has(.editor-toolbar.fullscreen) .file-dropdown,
        .CodeMirror-fullscreen-active .file-dropdown,
        .easymde-fullscreen .file-dropdown,
        body.easymde-fullscreen-active .file-dropdown {
            display: none !important;
        }

        .file-dropdown-content {
            display: none;
            position: absolute;
            /* Use absolute so it moves with dialog */
            top: 100%;
            left: 0;
            background-color: #ffffff;
            min-width: 200px;
            max-width: 300px;
            max-height: calc(100vh - 100px);
            /* Use most of viewport height with reasonable padding */
            /* Use most of viewport height with reasonable padding */
            overflow-y: auto;
            /* Show scrollbar only when needed */
            /* Enhanced shadow effect */
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15),
                0 4px 10px rgba(0, 0, 0, 0.1),
                0 0 0 1px rgba(0, 0, 0, 0.05);
            z-index: 10000 !important;
            /* Very high z-index to appear above everything */
            border: none;
            /* Remove border since shadow provides definition */
            border-radius: 8px;
            /* Slightly more rounded corners */
            /* Add subtle animation */
            opacity: 0;
            transform: translateY(-5px) scale(0.95);
            transition: opacity 0.15s ease-out, transform 0.15s ease-out;
            pointer-events: none;
        }

        .file-dropdown-content a {
            color: black;
            padding: 8px 12px;
            text-decoration: none;
            display: block;
            font-size: 15px;
            border-bottom: 1px solid #eee;
        }

        .file-dropdown-content a:last-child {
            border-bottom: none;
        }

        .file-dropdown-content a:hover {
            background-color: #f1f1f1;
        }

        .file-dropdown-content hr {
            margin: 0;
            border: none;
            border-top: 1px solid #ddd;
        }

        .file-dropdown.show .file-dropdown-content {
            display: block;
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }

        .file-dropdown-disabled {
            color: #888 !important;
            cursor: not-allowed !important;
        }

        /* Custom scrollbar styling for dropdown */
        .file-dropdown-content::-webkit-scrollbar {
            width: 14px !important;
            /* Wider scrollbar */
            background-color: #f5f5f5;
            border-radius: 0 8px 8px 0;
        }

        .file-dropdown-content::-webkit-scrollbar-track {
            background-color: #f5f5f5;
            border-radius: 0 8px 8px 0;
            border: 1px solid #e0e0e0;
        }

        .file-dropdown-content::-webkit-scrollbar-thumb {
            background-color: #bbb !important;
            border-radius: 6px;
            border: 2px solid #f5f5f5;
            min-height: 20px;
            /* Minimum thumb height */
        }

        .file-dropdown-content::-webkit-scrollbar-thumb:hover {
            background-color: #999 !important;
        }

        .file-dropdown-content::-webkit-scrollbar-thumb:active {
            background-color: #777 !important;
        }

        /* Force scrollbar to always show and be visible */
        .file-dropdown-content {
            scrollbar-width: thick !important;
            /* Firefox - thick scrollbar */
            scrollbar-color: #bbb #f5f5f5 !important;
            /* Firefox - thumb and track colors */
            -webkit-overflow-scrolling: touch;
            /* iOS smooth scrolling */
        }

        /* Allow dropdown to escape modal container constraints */
        .modal-body,
        .file-browser-dialog,
        .modal-content,
        .non-modal-dialog {
            overflow: visible !important;
        }

        /* Specific styling for dropdowns within modals to ensure scrollbar appears */
        .modal .file-dropdown-content,
        .non-modal-dialog .file-dropdown-content {
            max-height: calc(80vh - 150px) !important;
            /* Use most of available modal space */
            overflow-y: scroll !important;
            /* Always show scrollbar to indicate scrollable content */
            /* Force enhanced scrollbar styling in modals */
            scrollbar-width: thick !important;
            scrollbar-color: #bbb #f5f5f5 !important;
        }

        /* Enhanced scrollbar for modal dropdowns */
        .modal .file-dropdown-content::-webkit-scrollbar,
        .non-modal-dialog .file-dropdown-content::-webkit-scrollbar {
            width: 16px !important;
            /* Even wider for modal context */
            background-color: #f0f0f0 !important;
            border-radius: 0 8px 8px 0 !important;
        }

        .modal .file-dropdown-content::-webkit-scrollbar-track,
        .non-modal-dialog .file-dropdown-content::-webkit-scrollbar-track {
            background-color: #f0f0f0 !important;
            border-radius: 0 8px 8px 0 !important;
            border: 1px solid #ddd !important;
        }

        .modal .file-dropdown-content::-webkit-scrollbar-thumb,
        .non-modal-dialog .file-dropdown-content::-webkit-scrollbar-thumb {
            background-color: #999 !important;
            border-radius: 6px !important;
            border: 2px solid #f0f0f0 !important;
            min-height: 30px !important;
        }

        .modal .file-dropdown-content::-webkit-scrollbar-thumb:hover,
        .non-modal-dialog .file-dropdown-content::-webkit-scrollbar-thumb:hover {
            background-color: #777 !important;
        }

        /* Ensure dropdown appears above modal backdrop */
        .file-dropdown.show {
            z-index: 10001 !important;
        }

        /* Modal dialog width overrides for file browser */
        .modal-dialog {
            max-width: 95vw !important;
            min-width: 600px !important;
            width: auto !important;
        }

        .file-browser-dialog .modal-body {
            overflow-x: auto;
        }

        .file-browser-dialog .browse-table {
            min-width: 550px !important;
            /* Minimum width to prevent column shrinking */
        }

        /* Force table layout to be fixed to prevent column shrinking */
        .browse-table {
            table-layout: fixed !important;
            width: 100% !important;
        }

        /* Simplified non-modal dialog structure - eliminates overlapping layers */
        .non-modal-dialog {
            position: absolute !important;
            resize: none !important;
            overflow: auto !important;
            min-width: 400px !important;
            min-height: 400px !important;
            background: white !important;
            border: 1px solid #ccc !important;
            border-radius: 15px !important;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15) !important;
            z-index: 1050 !important;
            padding: 0 !important;
            display: flex !important;
            flex-direction: column !important;
            /* Horizontal centering */
            left: 50% !important;
            transform: translateX(-50%) !important;
            top: 5% !important;
            /* Small top margin for better visibility */
        }

        /* Dialog header - draggable area */
        .dialog-header {
            background: #f8f9fa !important;
            padding: 15px 20px !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-radius: 15px 15px 0 0 !important;
            cursor: move !important;
            user-select: none !important;
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
            flex-shrink: 0 !important;
        }

        .dialog-header:hover {
            background: #e9ecef !important;
        }

        .dialog-title {
            margin: 0 !important;
            font-size: 1.25rem !important;
            font-weight: 500 !important;
        }

        .dialog-close {
            background: none !important;
            border: none !important;
            font-size: 1.5rem !important;
            cursor: pointer !important;
            padding: 0 !important;
            width: 30px !important;
            height: 30px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .dialog-close:hover {
            background: rgba(0, 0, 0, 0.1) !important;
            border-radius: 50% !important;
        }

        /* Dialog body - scrollable content area */
        .dialog-body {
            flex: 1 !important;
            padding: 20px !important;
            overflow: auto !important;
            min-height: 0 !important;
        }

        /* Dialog footer - fixed at bottom */
        .dialog-footer {
            padding: 15px 20px !important;
            border-top: 1px solid #dee2e6 !important;
            border-radius: 0 0 15px 15px !important;
            background: #f8f9fa !important;
            flex-shrink: 0 !important;
        }

        /* Remove all the problematic modal-* CSS for non-modal dialogs */
        .non-modal-dialog .modal-content,
        .non-modal-dialog .modal-header,
        .non-modal-dialog .modal-body,
        .non-modal-dialog .modal-footer {
            /* Reset these to not interfere */
            all: unset !important;
        }

        /* Minimal resize handle styling for non-modal dialogs */
        .non-modal-dialog::-webkit-resizer {
            background-color: transparent !important;
            border: 1px solid #e9ecef !important;
            border-radius: 1px !important;
            opacity: 0.2 !important;
            width: 12px !important;
            height: 12px !important;
            cursor: nw-resize !important;
            background-image:
                linear-gradient(45deg, transparent 70%, #dee2e6 70%, #dee2e6 80%, transparent 80%),
                linear-gradient(-45deg, transparent 70%, #dee2e6 70%, #dee2e6 80%, transparent 80%) !important;
            background-size: 3px 3px !important;
            background-position: 0px 0px, 2px 2px !important;
            pointer-events: auto !important;
            display: block !important;
        }

        .non-modal-dialog:hover::-webkit-resizer {
            opacity: 0.5 !important;
            background-color: #f8f9fa !important;
            border-color: #adb5bd !important;
            width: 14px !important;
            height: 14px !important;
        }

        /* Sortable table header styles */
        .browse-table th[onclick] {
            position: relative;
            transition: background-color 0.2s ease;
        }

        .browse-table th[onclick]:hover {
            background-color: #f8f9fa !important;
        }

        .browse-table th[onclick]:active {
            background-color: #e9ecef !important;
        }

        /* Sort indicator styles */
        .browse-table th span[id$="-indicator"] {
            font-size: 0.8em;
            color: #007bff;
            margin-left: 4px;
            display: inline-block;
            min-width: 10px;
        }
    </style>
</head>

<body>
    <div style="background-color: #f0f0f0; padding-top: 10px; border-top: 1px solid #ccc ">
        <div class="dialog-buttons-left" style=" padding:8px 8px 0px 10px"> <!-- Group File menu with file name and when last saved -->
            <div class="file-menu" style="float:left; position: relative; z-index: 101;">
                <div class="file-dropdown" style="display: inline-block;">
                    <button class="file-menu file-menu-button dialog-button button-default" onclick="toggleMainFileDropdown()"
                        data-toggle="tooltip"
                        data-placement="top"
                        title="Access file operations: create new documents, open existing files, save, import, and export options">File ▼</button>
                    <div class="file-dropdown-content" id="mainFileDropdownContent">
                        <a href="#" onclick="event.preventDefault(); showFileManager(); return false;">File Manager</a>
                        <hr>
                        <a href="#" onclick="event.preventDefault(); handleNewPublicationFromMain(); return false;">New Publication</a>
                        <a href="#" onclick="event.preventDefault(); handleNewFileFromMain(); return false;">New Markdown Doc</a>
                        <hr>
                        <a href="#" onclick="event.preventDefault(); handleOpenFromMain(); return false;">Open</a>
                        <a href="#" onclick="event.preventDefault(); handleSaveFromMain(event); return false;" id="mainSaveMenuItem">Save</a>
                        <a href="#" onclick="event.preventDefault(); handleSaveAsFromMain(event); return false;">Save As...</a>
                        <a href="#" onclick="event.preventDefault(); handleCloseFromMain(); return false;">Close</a>
                        <hr>
                        <a href="#" onclick="event.preventDefault(); handleInsertImageFromMain(); return false;" id="mainInsertImageMenuItem">Insert Image</a>
                        <hr>
                        <a href="#" onclick="event.preventDefault(); openWordConverter(); return false;" id="wordConverterMenuItem" style="display: none;">Word Converter</a>
                        <a href="#" onclick="event.preventDefault(); generateVariableTestWindow(); return false;" id="generateTestWindowMenuItem" style="display: none;">Generate Variable Test</a>
                    </div>
                </div><br>
            </div>

            <div style="float:left; padding-right:10px"><button class="dialog-button button-default" onclick="handleAiEnhanceClick()"
                    data-toggle="tooltip"
                    data-placement="top"
                    title="After you have reviewed your document and made obvious changes, click to submit your document for analysis and optimization by an artificial intelligence agent. You may click now for more information without activating this feature."><span class="fa fa-mortar-board"></span>&nbsp;AI Enhance...</button>
            </div>
        </div>

        <div class="dialog-buttons-right" style="padding-top:8px">
            <!--             <div style="float:right; padding-right:10px"><button class="dialog-button" onclick="openWin('https://www.markdownguide.org/basic-syntax/')" title="Click to view a 'cheatsheet' for writing documents in Markdown, which allows conversion to Word, web and pdf."><i class="fa" style="font-size:1.0em; position: relative; top: 1px; ">&#xf036;&nbsp;</i>Markdown Cheatsheet</button>
            </div>
 -->
            <button class="dialog-button markdown-cheatsheet-btn"
                onclick="openWin('https://www.markdownguide.org/basic-syntax/')"
                data-toggle="tooltip"
                data-placement="top"
                title="Click to view a 'cheatsheet' for writing documents in Markdown, which allows conversion to Word, web and pdf.">
                <i class="fa" style="font-size:1.0em; position: relative; top: 1px;">&#xf036;&nbsp;</i>Markdown Cheatsheet
            </button>

            <div style="float:right; padding-right:10px"><button class="dialog-button" onclick="openWin('https://github.com/ProAccess/place-image/blob/main/readme.md')"
                    data-toggle="tooltip"
                    data-placement="top"
                    title="Click to view a 'cheatsheet' for controlling placement and captioning of images"><i class="fa" style="font-size:1.0em; position: relative; top: 1px; ">&#xf03e;</i>&nbsp;&nbsp;Image Cheatsheet</button>
            </div>

            <div style="float:right; padding-right:10px; display: flex; align-items: flex-start; gap: 0px;" id="previewButtonContainer">
                <button class="dialog-button" onclick="previewDocument()"
                    data-toggle="tooltip"
                    data-placement="top"
                    title="Click to view how your document should appear when published. This may be affected by some of the html Publication Properties you have set in the Publish section."><i class="fa" style="font-size:1.0em; position: relative; top: 1px;">&#xf1ea;&nbsp;</i>Preview</button>
            </div>

        </div>
        <div style="clear: both; font-size: 90%; padding-left: 10px; color: <?php echo $color_inactive; ?>; margin-left: 10px;"><span id='showCurrentFile'><?php echo $untitledName ?></span>&nbsp;&nbsp;
            <span id='showLastSaved'></span>
        </div>

        <div id="editContainer" style="width:100%; margin: 0px 10px; z-index: 100;">
            <textarea id="markdown-content" style="display:none;"></textarea>
        </div>
    </div>

    <!-- EasyMDE includes modern CodeMirror, ready for use -->

    <!-- Load EasyMDE -->
    <script src="/docs_factory/easymde/easymde.min.js"></script>
    <script src="/js/easymde-side-by-side-production.js?v=<?php echo time(); ?>"></script>

    <!-- EasyMDE includes modern CodeMirror, ready for use -->

    <script>
        // REMOVED: Duplicate HOA_CONFIG declaration - profiler_form.php is the single source of truth
        // The complete HOA_CONFIG object (including url_base and session) is created in profiler_form.php

        var resizeTimeout;
        var autoSaveTimerId = null; // To store the interval ID
        document.addEventListener('DOMContentLoaded', () => {
            const fileMenuContent = document.querySelector('.file-menu-content');
            if (fileMenuContent) {
                fileMenuContent.addEventListener('click', (event) => {
                    // Check if the clicked element is an anchor tag directly inside the menu content
                    if (event.target.tagName === 'A' && event.target.closest('.file-menu-content') === fileMenuContent) {
                        // Hide the menu by setting display to none
                        fileMenuContent.style.display = 'none';

                        // Optional: Reset the style after a short delay.
                        // This helps if the menu's visibility is controlled by CSS hover/focus,
                        // allowing it to reappear correctly on the next interaction.
                        setTimeout(() => {
                            fileMenuContent.style.display = ''; // Remove inline style
                        }, 400); // delay
                    }
                });
            }

            // Add event listener for file browser dropdown menu (using event delegation)
            document.addEventListener('click', (event) => {
                // Check if the clicked element is a link inside the file dropdown content
                if (event.target.tagName === 'A' && event.target.closest('#fileDropdownContent')) {
                    // Find the dropdown container and close it (look for modal-specific dropdown first)
                    const modalDropdown = document.querySelector('.modal .file-dropdown');
                    if (modalDropdown) {
                        modalDropdown.classList.remove('show');
                    } else {
                        // Fallback to main page dropdown if no modal dropdown found
                        const dropdown = document.querySelector('.file-dropdown');
                        if (dropdown) {
                            dropdown.classList.remove('show');
                        }
                    }
                }
            });

            window.addEventListener('resize', () => { // Add resize listener with debounce
                // Clear the previous timeout if it exists
                clearTimeout(resizeTimeout);
                // Set a new timeout to run after a short delay (e.g., 250ms)
                resizeTimeout = setTimeout(() => {
                    const editorContainer = document.getElementById('editContainer');
                    if (editorContainer && typeof theEditor !== 'undefined' && theEditor) {
                        const newHeight = window.innerHeight - 85;
                        const newWidth = window.innerWidth - 20; // Use the same offset as initialization
                        // Set the container's dimensions explicitly
                        editorContainer.style.height = newHeight + 'px';
                        editorContainer.style.width = newWidth + 'px'; // Set the container's width
                        theEditor.resize();
                    }
                }, 250); // Adjust delay as needed
            });
            window.addEventListener('beforeunload', (event) => {
                // Check if there are unsaved changes AND we're not in an internal file operation
                if (isDocumentChanged && !isInternalFileOperation) {
                    // Standard way to trigger the browser's confirmation dialog.
                    // The custom message might not be displayed by modern browsers,
                    // but returning a string is necessary.
                    const confirmationMessage = 'You have unsaved changes. Are you sure you want to leave?';
                    event.returnValue = confirmationMessage; // For older browsers
                    return confirmationMessage; // For modern browsers
                }
                // If no changes or internal operation, return undefined (or nothing) to allow navigation without prompt
            });
            startAutoSave(); // Start auto-save when the page loads

            // Initialize author mode UI based on global author mode state
            setTimeout(() => {
                // Check global author mode state from profiler_form.php
                if (typeof isAuthorMode === 'function' && isAuthorMode()) {
                    isAuthorModeActive = true;
                    updateUIForAuthorMode();
                }

                // Listen for author mode changes from profiler_form.php
                document.addEventListener('authorModeChanged', function(event) {
                    isAuthorModeActive = event.detail.isAuthorMode;
                    updateUIForAuthorMode();
                });

            }, 100); // Small delay to ensure all elements are loaded

            // Verify dropdown functions are available
            if (typeof toggleMainFileDropdown === 'undefined' || typeof navigateDirectory === 'undefined' || typeof generateDirectoryOptions === 'undefined') {
                console.error("Critical functions not available:", {
                    toggleMainFileDropdown: typeof toggleMainFileDropdown,
                    navigateDirectory: typeof navigateDirectory,
                    generateDirectoryOptions: typeof generateDirectoryOptions
                });
            }
        });

        // Global variables to track the current file state
        var currentFile = "<?php echo $untitledName ?>"; // Reset the opened document name
        var currentPath = ""; // Fallback path tracking when dialog context unavailable
        var currentPathFile = null; // Fallback file path when dialog context unavailable
        var isDocumentChanged = false; // Flag to track document changes
        var ignoreNextChange = false; // Flag to ignore the next editor change event
        var isTemplateTestInProgress = false; // Flag indicates new template testing in progress

        var bypassPublicationValidation = false; // Flag to bypass validation during publication creation
        var theEditor; // Declare theEditor variable
        var lastSavedTimestamp = null; // Track when the document was last saved
        var isInternalFileOperation = false; // Flag to prevent beforeunload warning during internal file operations
        var isAuthorModeActive = false; // Flag to track author mode state

        // Initialize display
        document.getElementById("showCurrentFile").innerHTML = currentFile; // Auto-save global variables
        var autoSaveInterval = 5 * 60 * 1000; // 5 minutes in milliseconds
        var autoSaveTimerId = null; // To store the interval ID

        // Global variable for selected file path in browser
        var selectedFilePathForOpen = null;

        // Multi-selection variables
        var selectedFiles = new Set(); // Set of selected file paths
        var lastSelectedRow = null; // For shift-click range selection

        let fileToMovePath = null;
        let fileToMoveAssnID = null;
        let originalModeBeforeMove = null;
        let originalPathBeforeMove = null; // To restore the view if move is cancelled

        // Global helper function to get assn_ID from parent form
        function getAssnID() {
            try {
                // Check if fields object exists and has assn_ID
                if (typeof fields !== 'undefined' && fields && fields.assn_ID && fields.assn_ID.value) {
                    const value = fields.assn_ID.value.trim();
                    if (value && value !== '') {
                        return value;
                    }
                }

                // Fallback: try to get from PHP variable directly
                const phpAssnId = '<?php echo $assn_ID; ?>';
                if (phpAssnId && phpAssnId !== '' && phpAssnId !== '<?php echo $assn_ID; ?>') {
                    return phpAssnId;
                }


                return '1';
            } catch (e) {
                console.error('Error in getAssnID():', e);
                return '1';
            }
        }

        // Dynamic path helper functions for Author Mode support
        function getCurrentAreaSegment() {
            // Check if we're currently in Author Mode using live state
            let isAuthor = false;

            // Method 1: Use global isAuthorMode function if available (from profiler_form.php)
            if (typeof window.isAuthorMode === 'function') {
                isAuthor = window.isAuthorMode();
            }
            // Method 2: Check localStorage directly as fallback
            else {
                isAuthor = localStorage.getItem('isAuthorMode') === 'true';
            }

            return isAuthor ? "templates/" : "documents/";
        }

        function getCurrentDocumentsSegment() {
            // For backward compatibility, this returns the current area segment
            return getCurrentAreaSegment();
        }

        // Global helper to check if we're in Author Mode
        function isCurrentlyInAuthorMode() {
            // Check if current area segment is templates/
            return getCurrentAreaSegment() === "templates/";
        }

        window.seePreview = true; // Flag to track preview state (for jQuery)
        window.showToolbar = false; // Flag to track toolbar state (for jQuery)

        // Store image formats from PHP config for JavaScript use
        const imageFormats = <?php echo json_encode($imageFormats); ?>;

        // Global flag to track if editor has been initialized
        var editorInitialized = false;
        var compatibilityMethodsAdded = false;

        // Add compatibility methods to the theEditor object after it's created
        function addEditorCompatibilityMethods() {
            if (compatibilityMethodsAdded || !window.theEditor) {
                return; // Already added or editor not ready
            }

            // Add off() method if missing
            if (!window.theEditor.off) {
                window.theEditor.off = function(event, handler) {
                    if (event === "change" && window.theEditor.codemirror) {
                        window.theEditor.codemirror.off(event, handler);
                    }
                };
            }

            // Add on() method if missing
            if (!window.theEditor.on) {
                window.theEditor.on = function(event, handler) {
                    if (event === "change" && window.theEditor.codemirror) {
                        window.theEditor.codemirror.on(event, handler);
                    }
                };
            }

            // Add resize() method if missing
            if (!window.theEditor.resize) {
                window.theEditor.resize = function() {
                    if (window.theEditor.codemirror && window.theEditor.codemirror.refresh) {
                        window.theEditor.codemirror.refresh();
                    }
                };
            }

            // Add focus() method if missing
            if (!window.theEditor.focus) {
                window.theEditor.focus = function() {
                    if (window.theEditor.codemirror && window.theEditor.codemirror.focus) {
                        window.theEditor.codemirror.focus();
                    }
                };
            }

            compatibilityMethodsAdded = true;
        }

        // Function to initialize the editor when the edit tab is first activated
        function initializeEditor() {
            if (editorInitialized) {
                // Editor already initialized, but may need to refresh/resize if it was hidden
                if (typeof theEditor !== 'undefined' && theEditor) {
                    // Ensure compatibility methods are available before calling resize
                    addEditorCompatibilityMethods();

                    setTimeout(() => {
                        if (theEditor.resize) {
                            theEditor.resize();
                        }
                        // Ensure the editor is focused and scrolled to top
                        if (theEditor.focus) {
                            theEditor.focus();
                        }
                        const codeMirror = theEditor.cm; // Correct Editor.md API
                        if (codeMirror) {
                            codeMirror.setCursor(0, 0);
                            codeMirror.scrollTo(0, 0);
                        }
                    }, 100);
                }
                return;
            }

            // Initialize EasyMDE - Modern CodeMirror-based Markdown Editor
            theEditor = new EasyMDE({
                element: document.getElementById('markdown-content'),
                initialValue: "# Your Markdown text here...\n\n## Modern Markdown Editor\n\nWhat you enter here as *Markdown* text will be processed when you save. This editor provides:\n\n- **Live preview** with the preview button\n- **Modern toolbar** with essential formatting tools\n- **Template expression support** for dynamic documents\n- **Auto-completion** for template functions and variables\n\nLearn about creating Markdown files by clicking the ***Markdown Cheatsheet*** button. Learn to control how images and captions display by clicking the ***Image Cheatsheet*** button.\n\n## Editing Documents\n\nClick *File* menu button above to open an existing document or create a new one.",
                autofocus: true,
                spellChecker: false,
                status: false,
                sideBySideFullscreen: false, // Allow side-by-side without forcing fullscreen mode
                // EasyMDE native side-by-side with custom image processing enhancement
                toolbar: [
                    'bold', 'italic', 'strikethrough', '|',
                    'heading-1', 'heading-2', 'heading-3',
                    {
                        name: "heading-4",
                        action: EasyMDE.toggleHeading4,
                        className: "fa fa-header fa-heading heading-4",
                        title: "Heading 4"
                    },
                    {
                        name: "heading-5",
                        action: EasyMDE.toggleHeading5,
                        className: "fa fa-header fa-heading heading-5",
                        title: "Heading 5"
                    },
                    {
                        name: "heading-6",
                        action: EasyMDE.toggleHeading6,
                        className: "fa fa-header fa-heading heading-6",
                        title: "Heading 6"
                    },
                    '|',
                    'unordered-list', 'ordered-list', '|',
                    'link',
                    {
                        name: "smart-image",
                        action: function(editor) {
                            // Use our smart image insertion function with proper placement
                            // This leverages the existing image dialog and smart placement
                            if (typeof handleCustomImageDialog === 'function') {
                                // Pass the CodeMirror instance and cursor/selection information
                                handleCustomImageDialog(
                                    editor.codemirror,
                                    editor.codemirror.getCursor(),
                                    editor.codemirror.getSelection()
                                );
                            } else {
                                // Fallback to standard image insertion
                                editor.drawImage();
                            }
                        },
                        className: "fa fa-picture-o",
                        title: "Insert Image (Smart Placement)"
                    },
                    '|',
                    'preview', 'side-by-side', 'fullscreen',
                    ...(isCurrentlyInAuthorMode() ? ['|', {
                        name: "template-var",
                        action: function(editor) {
                            // Toggle template variable panel with EasyMDE compatibility
                            if (typeof toggleTemplateVariablesPanel === 'function') {
                                toggleTemplateVariablesPanel();
                            } else if (typeof showTemplateVariablesPanel === 'function') {
                                showTemplateVariablesPanel();
                            } else {
                                alert("Template variable panel is not available");
                            }
                        },
                        className: "template-braces-icon",
                        title: "Toggle Customizing Template Expression/Variable Panel (Author Mode)"
                    }, '|'] : []),
                    'guide'
                ],
                insertTexts: {
                    image: ["![", "](path/to/image.jpg)"]
                },
                shortcuts: {
                    "toggleBold": "Cmd-B",
                    "insertTemplate": "Ctrl-T", // Add custom shortcut
                    "toggleItalic": "Cmd-I",
                    "toggleStrikethrough": "Cmd-Alt-S",
                    "toggleHeadingSmaller": "Cmd-H",
                    "toggleHeadingBigger": "Cmd-Shift-H",
                    "toggleCodeBlock": "Cmd-Alt-C",
                    "togglePreview": "Cmd-P",
                    "toggleSideBySide": "F9",
                    "toggleFullScreen": "F11"
                },
                previewRender: function(plainText) {
                    // Use custom markdown preview rendering if needed
                    return this.parent.markdown(plainText);
                }
            });

            // Store the CodeMirror instance for compatibility with existing code
            const codeMirror = theEditor.codemirror;
            theEditor.cm = codeMirror; // Create compatibility alias

            // Add custom shortcut action for Ctrl-T
            if (typeof codeMirror.options.extraKeys === 'undefined') {
                codeMirror.options.extraKeys = {};
            }
            codeMirror.options.extraKeys["Ctrl-T"] = function(cm) {
                // Template variable picker shortcut
                if (typeof showVariablePicker === 'function') {
                    showVariablePicker(theEditor);
                } else {
                    alert("Template variable picker not available");
                }
            };

            /* =================================================================
             * UPGRADE-SAFE SEARCH/REPLACE SYSTEM FOR EASYMDE EDITOR
             * =================================================================
             * 
             * PROBLEM: EasyMDE bundles CodeMirror internally, preventing external
             * addon integration and making upgrade compatibility challenging.
             * 
             * SOLUTION: This system uses:
             * 1. Global event listeners (not extraKeys modification)
             * 2. Native CodeMirror methods (getSearchCursor, etc.)
             * 3. Isolated function storage (window.editorSearchFunctions)
             * 4. Cleanup capabilities for safe upgrades
             * 
             * UPGRADE SAFETY:
             * - Uses document.addEventListener instead of modifying editor config
             * - Preserves EasyMDE's internal structure
             * - Provides cleanup function for safe reinstallation
             * - Won't conflict with future EasyMDE search implementations
             * 
             * KEYBOARD SHORTCUTS:
             * - Mac: Cmd+F (search), Cmd+Shift+F (replace), Cmd+G (next), Cmd+Shift+G (prev)
             * - Windows/Linux: Ctrl+F (search), Ctrl+H (replace), Ctrl+G (next), Ctrl+Shift+G (prev)
             * - Universal: F3 (next), Shift+F3 (prev)
             * 
             * MAINTENANCE: If EasyMDE is upgraded:
             * 1. Call window.hoaKitSearchShortcuts.cleanup() before upgrade
             * 2. Reinstall after upgrade (this code should work unchanged)
             * 3. Test all shortcuts on new version
             * ================================================================= */

            // Add search and replace shortcuts with custom implementation
            // Get CodeMirror constructor from the instance
            const CM = codeMirror.constructor;

            // Store references globally for keyboard shortcuts
            window.editorSearchFunctions = {
                // Elegant search function with proper dialog interface
                customFind: function(cm) {
                    window.editorSearchFunctions.showSearchDialog(cm, 'search');
                },

                // Elegant replace function with proper dialog interface  
                customReplace: function(cm) {
                    window.editorSearchFunctions.showSearchDialog(cm, 'replace');
                },

                // Create minimal custom search dialog
                showSearchDialog: function(cm, mode) {
                    // Close any existing search dialog
                    window.editorSearchFunctions.closeSearchDialog();

                    const isReplace = mode === 'replace';

                    // Create minimal custom dialog instead of using showDialog
                    const dialog = document.createElement('div');
                    dialog.id = 'hoaSearchDialog';
                    dialog.innerHTML = `
                        <div class="hoa-search-header">
                            <span>Find${isReplace ? ' & Replace' : ''}</span>
                            <button onclick="window.editorSearchFunctions.closeSearchDialog()" class="hoa-close">×</button>
                        </div>
                        <div class="hoa-search-body">
                            <div class="hoa-fields-wrapper">
                                <div class="hoa-row">
                                    <label class="hoa-label">Find:</label>
                                    <input type="text" id="searchInput" placeholder="Search text..." value="${window.lastSearchQuery || ''}">
                                    <button type="button" id="toggleReplace" title="Toggle Replace">⇅</button>
                                </div>
                                <div class="hoa-row" id="replaceSection" ${!isReplace ? 'style="display: none;"' : ''}>
                                    <label class="hoa-label">Replace:</label>
                                    <input type="text" id="replaceInput" placeholder="Replacement text..." value="${window.lastReplacement || ''}">
                                    <div class="hoa-spacer"></div>
                                </div>
                            </div>
                            <div class="hoa-options">
                                <label><input type="checkbox" id="caseSensitive"> Match Case</label>
                                <label><input type="checkbox" id="wholeWord"> Whole Word</label>
                                <span id="searchResults"></span>
                            </div>
                        </div>
                        <div class="hoa-search-footer">
                            <button onclick="window.editorSearchFunctions.dialogFindPrev()">↑</button>
                            <button onclick="window.editorSearchFunctions.dialogFindNext()">↓</button>
                            <button onclick="window.editorSearchFunctions.dialogReplace()" id="replaceBtn" ${!isReplace ? 'style="display: none;"' : ''}>Replace</button>
                            <button onclick="window.editorSearchFunctions.dialogReplaceAll()" id="replaceAllBtn" ${!isReplace ? 'style="display: none;"' : ''}>All</button>
                        </div>
                    `;

                    // Add CSS with dynamic theme color detection
                    const style = document.createElement('style');

                    // Detect current mode and get appropriate theme color
                    let currentThemeColor;
                    let isCurrentlyAuthorMode = false;

                    // Method 1: Check global isAuthorMode function if available (from profiler_form.php)
                    if (typeof window.isAuthorMode === 'function') {
                        isCurrentlyAuthorMode = window.isAuthorMode();
                    }
                    // Method 2: Check localStorage as fallback
                    else if (localStorage.getItem('isAuthorMode') === 'true') {
                        isCurrentlyAuthorMode = true;
                    }
                    // Method 3: Check session storage as additional fallback
                    else if (sessionStorage.getItem('isAuthorMode') === 'true') {
                        isCurrentlyAuthorMode = true;
                    }

                    // Apply appropriate theme color based on current mode
                    if (isCurrentlyAuthorMode) {
                        currentThemeColor = '#884f00'; // Author mode dark color (brown-orange)
                    } else {
                        currentThemeColor = '#1e3a5f'; // Normal mode dark color (blue)
                    }

                    style.textContent = `
                        #hoaSearchDialog {
                            position: fixed;
                            top: 10px;
                            right: 10px;
                            width: 340px;
                            background: white;
                            border: 1px solid #ccc;
                            border-radius: 4px;
                            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
                            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                            font-size: 11px;
                            z-index: 10000;
                        }
                        .hoa-search-header {
                            background: ${currentThemeColor};
                            color: white;
                            padding: 4px 8px;
                            display: flex;
                            justify-content: space-between;
                            align-items: center;
                            font-size: 12px;
                            font-weight: 600;
                        }
                        .hoa-close {
                            background: none;
                            border: none;
                            color: white;
                            font-size: 16px;
                            cursor: pointer;
                            padding: 0;
                            width: 20px;
                            height: 20px;
                        }
                        .hoa-search-body {
                            padding: 6px;
                        }
                        .hoa-fields-wrapper {
                            margin-bottom: 0px;
                        }
                        .hoa-row {
                            margin-bottom: 3px;
                            white-space: nowrap;
                        }
                        .hoa-label {
                            display: inline-block;
                            width: 50px;
                            font-size: 11px;
                            font-weight: 500;
                            text-align: right;
                            color: #555;
                            vertical-align: top;
                            margin-right: 4px;
                        }
                        .hoa-row input[type="text"] {
                            display: inline-block;
                            width: 214px;
                            border: 1px solid #ccc;
                            padding: 2px 4px;
                            font-size: 11px;
                            height: 20px;
                            box-sizing: border-box;
                            vertical-align: top;
                            margin-right: 4px;
                        }
                        .hoa-row button, .hoa-spacer {
                            display: inline-block;
                            width: 20px;
                            height: 20px;
                            vertical-align: top;
                        }
                        .hoa-row button {
                            border: 1px solid #ccc;
                            background: #f5f5f5;
                            cursor: pointer;
                            font-size: 10px;
                        }
                        .hoa-options {
                            display: flex;
                            gap: 8px;
                            align-items: center;
                            font-size: 10px;
                            margin-top: -2px;
                        }
                        .hoa-options label {
                            display: flex;
                            align-items: center;
                            gap: 2px;
                            cursor: pointer;
                        }
                        .hoa-options input[type="checkbox"] {
                            width: 10px;
                            height: 10px;
                        }
                        #searchResults {
                            margin-left: auto;
                            color: #666;
                            font-size: 9px;
                        }
                        .hoa-search-footer {
                            border-top: 1px solid #eee;
                            padding: 4px 6px;
                            display: flex;
                            gap: 2px;
                        }
                        .hoa-search-footer button {
                            border: 1px solid #ccc;
                            background: #f5f5f5;
                            padding: 2px 6px;
                            cursor: pointer;
                            font-size: 10px;
                        }
                        .search-match {
                            background-color: #ffeb3b;
                            color: #333;
                        }
                        .search-match-current {
                            background-color: #ff9800;
                            color: white;
                        }
                    `;

                    document.head.appendChild(style);
                    document.body.appendChild(dialog);

                    // Store references
                    window.searchDialogEditor = cm;
                    window.searchDialogMode = mode;

                    // Set up event handlers
                    setTimeout(() => {
                        const searchInput = document.getElementById('searchInput');
                        const replaceInput = document.getElementById('replaceInput');
                        const toggleBtn = document.getElementById('toggleReplace');
                        const replaceSection = document.getElementById('replaceSection');
                        const replaceBtn = document.getElementById('replaceBtn');
                        const replaceAllBtn = document.getElementById('replaceAllBtn');

                        if (searchInput) {
                            searchInput.focus();
                            searchInput.select();
                            searchInput.addEventListener('input', window.editorSearchFunctions.performLiveSearch);
                            searchInput.addEventListener('keydown', (e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (e.shiftKey) {
                                        window.editorSearchFunctions.dialogFindPrev();
                                    } else {
                                        window.editorSearchFunctions.dialogFindNext();
                                    }
                                }
                            });
                        }

                        if (replaceInput) {
                            replaceInput.addEventListener('keydown', (e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (e.ctrlKey || e.metaKey) {
                                        window.editorSearchFunctions.dialogReplaceAll();
                                    } else {
                                        window.editorSearchFunctions.dialogReplace();
                                    }
                                }
                            });
                        }

                        if (toggleBtn && replaceSection && replaceBtn && replaceAllBtn) {
                            toggleBtn.addEventListener('click', () => {
                                const isVisible = replaceSection.style.display !== 'none';
                                replaceSection.style.display = isVisible ? 'none' : 'block';
                                replaceBtn.style.display = isVisible ? 'none' : 'inline-block';
                                replaceAllBtn.style.display = isVisible ? 'none' : 'inline-block';
                                window.searchDialogMode = isVisible ? 'search' : 'replace';
                            });
                        }

                        // Trigger initial search if there's a query
                        if (searchInput && searchInput.value) {
                            window.editorSearchFunctions.performLiveSearch();
                        }
                    }, 50);

                    const buttons = [{
                            text: '↑',
                            class: 'btn-outline-secondary',
                            onclick: 'window.editorSearchFunctions.dialogFindPrev()'
                        },
                        {
                            text: '↓',
                            class: 'btn-outline-primary',
                            onclick: 'window.editorSearchFunctions.dialogFindNext()'
                        }
                    ];

                    if (isReplace) {
                        buttons.push({
                            text: 'Replace',
                            class: 'btn-outline-warning',
                            onclick: 'window.editorSearchFunctions.dialogReplace()'
                        }, {
                            text: 'All',
                            class: 'btn-outline-danger',
                            onclick: 'window.editorSearchFunctions.dialogReplaceAll()'
                        });
                    }

                    buttons.push({
                        text: '✕',
                        class: 'btn-outline-light',
                        onclick: 'window.editorSearchFunctions.closeSearchDialog()'
                    });

                    // Store current editor reference
                    window.searchDialogEditor = cm;
                    window.searchDialogMode = mode;

                    showDialog({
                        modal: false,
                        isNonModal: true,
                        title: title,
                        dialogMsg: dialogHTML,
                        buttons: buttons,
                        width: '350px',
                        height: 'auto',
                        position: {
                            top: '10px',
                            right: '10px'
                        }
                    });

                    // Focus the search input and set up event handlers
                    setTimeout(() => {
                        const searchInput = document.getElementById('searchInput');
                        const replaceSection = document.getElementById('replaceSection');
                        const toggleButton = document.getElementById('toggleReplace');

                        if (searchInput) {
                            searchInput.focus();
                            searchInput.select();

                            // Live search as user types
                            searchInput.addEventListener('input', window.editorSearchFunctions.performLiveSearch);

                            // Enter key finds next
                            searchInput.addEventListener('keydown', (e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (e.shiftKey) {
                                        window.editorSearchFunctions.dialogFindPrev();
                                    } else {
                                        window.editorSearchFunctions.dialogFindNext();
                                    }
                                }
                            });
                        }

                        // Toggle replace section
                        if (toggleButton && replaceSection) {
                            toggleButton.addEventListener('click', () => {
                                const isVisible = replaceSection.style.display !== 'none';
                                replaceSection.style.display = isVisible ? 'none' : 'block';

                                // Update dialog mode and buttons
                                const newMode = isVisible ? 'search' : 'replace';
                                window.searchDialogMode = newMode;

                                // Refresh buttons dynamically
                                window.editorSearchFunctions.updateDialogButtons();
                            });
                        }

                        const replaceInput = document.getElementById('replaceInput');
                        if (replaceInput) {
                            replaceInput.addEventListener('keydown', (e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    if (e.ctrlKey || e.metaKey) {
                                        window.editorSearchFunctions.dialogReplaceAll();
                                    } else {
                                        window.editorSearchFunctions.dialogReplace();
                                    }
                                }
                            });
                        }

                        // Trigger initial search if there's a query
                        if (searchInput && searchInput.value) {
                            window.editorSearchFunctions.performLiveSearch();
                        }
                    }, 100);
                },

                // Close search dialog and clear highlights
                closeSearchDialog: function() {
                    if (window.searchDialogEditor) {
                        window.editorSearchFunctions.clearSearchHighlights(window.searchDialogEditor);
                    }
                    window.searchDialogEditor = null;
                    window.searchDialogMode = null;
                    window.searchMatches = [];
                    window.currentMatchIndex = -1;

                    // Remove custom dialog
                    const dialog = document.getElementById('hoaSearchDialog');
                    if (dialog) {
                        dialog.remove();
                    }
                },

                // Update dialog buttons dynamically
                updateDialogButtons: function() {
                    const isReplace = window.searchDialogMode === 'replace';
                    const replaceSection = document.getElementById('replaceSection');
                    const isReplaceVisible = replaceSection && replaceSection.style.display !== 'none';

                    const buttons = [{
                            text: '↑',
                            class: 'btn-outline-secondary',
                            onclick: 'window.editorSearchFunctions.dialogFindPrev()'
                        },
                        {
                            text: '↓',
                            class: 'btn-outline-primary',
                            onclick: 'window.editorSearchFunctions.dialogFindNext()'
                        }
                    ];

                    if (isReplaceVisible) {
                        buttons.push({
                            text: 'Replace',
                            class: 'btn-outline-warning',
                            onclick: 'window.editorSearchFunctions.dialogReplace()'
                        }, {
                            text: 'All',
                            class: 'btn-outline-danger',
                            onclick: 'window.editorSearchFunctions.dialogReplaceAll()'
                        });
                    }

                    buttons.push({
                        text: '✕',
                        class: 'btn-outline-light',
                        onclick: 'window.editorSearchFunctions.closeSearchDialog()'
                    });

                    // Update footer buttons
                    const footer = document.querySelector('.modal-footer');
                    if (footer) {
                        let btns = '<div class="dialog-buttons-right">';
                        buttons.forEach(button => {
                            const btnClass = (button.class || 'btn btn-secondary') + ' dialog-button';
                            btns += `<button type="button" class="${btnClass}" onclick="${button.onclick}">${button.text}</button>`;
                        });
                        btns += '</div>';
                        footer.innerHTML = btns;
                    }
                },

                // Perform live search with highlighting
                performLiveSearch: function() {
                    const cm = window.searchDialogEditor;
                    if (!cm) return;

                    const searchInput = document.getElementById('searchInput');
                    const resultsSpan = document.getElementById('searchResults');

                    if (!searchInput || !resultsSpan) return;

                    const query = searchInput.value;
                    if (!query) {
                        window.editorSearchFunctions.clearSearchHighlights(cm);
                        resultsSpan.textContent = '';
                        return;
                    }

                    // Store search query
                    window.lastSearchQuery = query;

                    // Clear previous highlights
                    window.editorSearchFunctions.clearSearchHighlights(cm);

                    // Build search options
                    const caseSensitive = document.getElementById('caseSensitive')?.checked;
                    const wholeWord = document.getElementById('wholeWord')?.checked;

                    let searchRegex;
                    try {
                        // Always escape special regex characters for literal string search
                        let pattern = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

                        if (wholeWord) {
                            pattern = `\\b${pattern}\\b`;
                        }
                        searchRegex = new RegExp(pattern, caseSensitive ? 'g' : 'gi');
                    } catch (e) {
                        resultsSpan.textContent = 'Invalid search pattern';
                        resultsSpan.className = 'text-danger';
                        console.error('Search pattern error:', e);
                        return;
                    }

                    // Find all matches
                    const matches = [];
                    const cursor = cm.getSearchCursor(searchRegex);
                    while (cursor.findNext()) {
                        const matchText = cm.getRange(cursor.from(), cursor.to());
                        matches.push({
                            from: cursor.from(),
                            to: cursor.to(),
                            text: matchText
                        });
                    }

                    window.searchMatches = matches;

                    if (matches.length === 0) {
                        resultsSpan.textContent = 'No matches found';
                        resultsSpan.className = 'text-danger';
                        return;
                    }

                    // Highlight all matches
                    matches.forEach((match, index) => {
                        cm.markText(match.from, match.to, {
                            className: 'search-match',
                            clearOnEnter: true
                        });
                    });

                    // Find closest match to current cursor position
                    const cursorPos = cm.getCursor();
                    let closestIndex = 0;
                    let minDistance = Infinity;

                    matches.forEach((match, index) => {
                        const line = match.from.line;
                        const ch = match.from.ch;
                        const distance = Math.abs(line - cursorPos.line) * 1000 + Math.abs(ch - cursorPos.ch);
                        if (distance < minDistance) {
                            minDistance = distance;
                            closestIndex = index;
                        }
                    });

                    window.currentMatchIndex = closestIndex;
                    window.editorSearchFunctions.highlightCurrentMatch(cm);

                    resultsSpan.textContent = `${matches.length} matches (${closestIndex + 1} of ${matches.length})`;
                    resultsSpan.className = 'text-success';
                },

                // Clear all search highlights
                clearSearchHighlights: function(cm) {
                    const marks = cm.getAllMarks();
                    marks.forEach(mark => {
                        const className = mark.className;
                        if (className && (className.includes('search-match'))) {
                            mark.clear();
                        }
                    });
                },

                // Highlight current match
                highlightCurrentMatch: function(cm) {
                    if (!window.searchMatches || window.currentMatchIndex < 0) return;

                    // Clear previous current match highlighting
                    const marks = cm.getAllMarks();
                    marks.forEach(mark => {
                        if (mark.className && mark.className.includes('search-match-current')) {
                            mark.clear();
                        }
                    });

                    const match = window.searchMatches[window.currentMatchIndex];
                    if (match) {
                        // Highlight current match differently
                        cm.markText(match.from, match.to, {
                            className: 'search-match-current',
                            clearOnEnter: true
                        });

                        // Select and scroll to current match
                        cm.setSelection(match.from, match.to);
                        cm.scrollIntoView(match.from);

                        // Update results display
                        const resultsSpan = document.getElementById('searchResults');
                        if (resultsSpan && window.searchMatches) {
                            resultsSpan.textContent = `${window.searchMatches.length} matches (${window.currentMatchIndex + 1} of ${window.searchMatches.length})`;
                        }
                    }
                },

                // Dialog find next
                dialogFindNext: function() {
                    if (!window.searchMatches || window.searchMatches.length === 0) {
                        window.editorSearchFunctions.performLiveSearch();
                        return;
                    }

                    window.currentMatchIndex = (window.currentMatchIndex + 1) % window.searchMatches.length;
                    window.editorSearchFunctions.highlightCurrentMatch(window.searchDialogEditor);
                },

                // Dialog find previous
                dialogFindPrev: function() {
                    if (!window.searchMatches || window.searchMatches.length === 0) {
                        window.editorSearchFunctions.performLiveSearch();
                        return;
                    }

                    window.currentMatchIndex = window.currentMatchIndex <= 0 ?
                        window.searchMatches.length - 1 : window.currentMatchIndex - 1;
                    window.editorSearchFunctions.highlightCurrentMatch(window.searchDialogEditor);
                },

                // Dialog replace current match
                dialogReplace: function() {
                    const cm = window.searchDialogEditor;
                    const replaceInput = document.getElementById('replaceInput');

                    if (!cm || !replaceInput || !window.searchMatches || window.currentMatchIndex < 0) {
                        return;
                    }

                    const replacement = replaceInput.value;
                    window.lastReplacement = replacement;

                    const match = window.searchMatches[window.currentMatchIndex];
                    if (match) {
                        // Replace the text
                        cm.replaceRange(replacement, match.from, match.to);

                        // Refresh search to update positions
                        setTimeout(() => {
                            window.editorSearchFunctions.performLiveSearch();
                        }, 50);
                    }
                },

                // Dialog replace all matches
                dialogReplaceAll: function() {
                    const cm = window.searchDialogEditor;
                    const replaceInput = document.getElementById('replaceInput');

                    if (!cm || !replaceInput || !window.searchMatches || window.searchMatches.length === 0) {
                        return;
                    }

                    const replacement = replaceInput.value;
                    window.lastReplacement = replacement;

                    const count = window.searchMatches.length;

                    // Replace from end to beginning to maintain position accuracy
                    for (let i = window.searchMatches.length - 1; i >= 0; i--) {
                        const match = window.searchMatches[i];
                        cm.replaceRange(replacement, match.from, match.to);
                    }

                    // Update results
                    const resultsSpan = document.getElementById('searchResults');
                    if (resultsSpan) {
                        resultsSpan.textContent = `Replaced ${count} matches`;
                        resultsSpan.className = 'text-success';
                    }

                    // Clear highlights and refresh
                    window.editorSearchFunctions.clearSearchHighlights(cm);
                    window.searchMatches = [];
                    window.currentMatchIndex = -1;

                    // Auto-close after a moment
                    setTimeout(() => {
                        window.editorSearchFunctions.closeSearchDialog();
                    }, 1500);
                },

                // Find next function
                findNext: function(cm) {
                    if (!window.lastSearchQuery) {
                        this.customFind(cm);
                        return;
                    }

                    const startPos = window.lastSearchPosition || cm.getCursor();
                    const cursor = cm.getSearchCursor(window.lastSearchQuery, startPos);

                    if (cursor.findNext()) {
                        cm.setSelection(cursor.from(), cursor.to());
                        cm.scrollIntoView(cursor.from());
                        window.lastSearchPosition = cursor.to();
                    } else {
                        // Wrap around to beginning
                        const wraparoundCursor = cm.getSearchCursor(window.lastSearchQuery);
                        if (wraparoundCursor.findNext()) {
                            cm.setSelection(wraparoundCursor.from(), wraparoundCursor.to());
                            cm.scrollIntoView(wraparoundCursor.from());
                            window.lastSearchPosition = wraparoundCursor.to();
                            alert('Search wrapped to beginning');
                        } else {
                            alert('No more matches found');
                        }
                    }
                },

                // Find previous function
                findPrev: function(cm) {
                    if (!window.lastSearchQuery) {
                        this.customFind(cm);
                        return;
                    }

                    const startPos = window.lastSearchPosition || cm.getCursor();
                    const cursor = cm.getSearchCursor(window.lastSearchQuery, startPos);

                    if (cursor.findPrevious()) {
                        cm.setSelection(cursor.from(), cursor.to());
                        cm.scrollIntoView(cursor.from());
                        window.lastSearchPosition = cursor.from();
                    } else {
                        // Wrap around to end
                        const doc = cm.getDoc();
                        const lastLine = doc.lastLine();
                        const lastCh = doc.getLine(lastLine).length;
                        const wraparoundCursor = cm.getSearchCursor(window.lastSearchQuery, {
                            line: lastLine,
                            ch: lastCh
                        });

                        if (wraparoundCursor.findPrevious()) {
                            cm.setSelection(wraparoundCursor.from(), wraparoundCursor.to());
                            cm.scrollIntoView(wraparoundCursor.from());
                            window.lastSearchPosition = wraparoundCursor.from();
                            alert('Search wrapped to end');
                        } else {
                            alert('No more matches found');
                        }
                    }
                }
            };

            // UPGRADE-SAFE APPROACH: Use global event listeners instead of modifying extraKeys
            // This prevents conflicts with future EasyMDE/CodeMirror updates

            // Store reference for cleanup if needed
            window.hoaKitSearchShortcuts = {
                installed: false,
                handler: null
            };

            // Install upgrade-safe keyboard shortcuts
            window.hoaKitSearchShortcuts.handler = function(e) {
                // Only handle shortcuts when editor is focused
                if (!theEditor || !theEditor.codemirror || !theEditor.codemirror.hasFocus()) {
                    return;
                }

                const cm = theEditor.codemirror;
                const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
                const cmdKey = isMac ? e.metaKey : e.ctrlKey;

                // Handle search shortcuts (Cmd+F / Ctrl+F)
                if (cmdKey && !e.altKey && !e.shiftKey && e.key.toLowerCase() === 'f') {
                    e.preventDefault();
                    e.stopPropagation();
                    window.editorSearchFunctions.customFind(cm);
                    return;
                }

                // Handle replace shortcuts (Cmd+Shift+F on Mac, Ctrl+H on Windows/Linux)
                if ((isMac && e.metaKey && e.shiftKey && !e.altKey && e.key.toLowerCase() === 'f') ||
                    (!isMac && e.ctrlKey && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'h')) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.editorSearchFunctions.customReplace(cm);
                    return;
                }

                // Handle find next (Cmd+G / Ctrl+G / F3)
                if ((cmdKey && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'g') ||
                    (!e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey && e.key === 'F3')) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.editorSearchFunctions.findNext(cm);
                    return;
                }

                // Handle find previous (Cmd+Shift+G / Ctrl+Shift+G / Shift+F3)
                if ((cmdKey && e.shiftKey && !e.altKey && e.key.toLowerCase() === 'g') ||
                    (!e.ctrlKey && !e.metaKey && e.shiftKey && !e.altKey && e.key === 'F3')) {
                    e.preventDefault();
                    e.stopPropagation();
                    window.editorSearchFunctions.findPrev(cm);
                    return;
                }
            };

            // Install the event listener if not already installed
            if (!window.hoaKitSearchShortcuts.installed) {
                document.addEventListener('keydown', window.hoaKitSearchShortcuts.handler, true);
                window.hoaKitSearchShortcuts.installed = true;
                console.log('HOA Kit: Installed upgrade-safe search shortcuts');
            }

            // UPGRADE-SAFE CLEANUP FUNCTION
            // Call this before reinstalling EasyMDE if needed
            window.hoaKitSearchShortcuts.cleanup = function() {
                if (window.hoaKitSearchShortcuts.installed && window.hoaKitSearchShortcuts.handler) {
                    document.removeEventListener('keydown', window.hoaKitSearchShortcuts.handler, true);
                    window.hoaKitSearchShortcuts.installed = false;
                    console.log('HOA Kit: Removed search shortcuts for safe upgrade');
                }
            };

            // Set up custom image path handling (compatibility with existing system)
            theEditor.settings = theEditor.settings || {};
            theEditor.settings.imagePath = "";
            theEditor.settings.imageFormats = <?php echo json_encode($imageFormats); ?>;

            // Create getMarkdown method for compatibility
            theEditor.getMarkdown = function() {
                return this.value();
            };

            // Create setValue method for compatibility
            theEditor.setValue = function(content) {
                this.value(content);
            };

            // Store reference to original value method and create wrapper
            // This ensures theEditor.value() works both as getter and setter
            const originalValueMethod = theEditor.value;
            theEditor.value = function(content) {
                if (arguments.length === 0) {
                    // Getter - return current content
                    return originalValueMethod.call(this);
                } else {
                    // Setter - set content  
                    return originalValueMethod.call(this, content);
                }
            };

            // Create insertValue method for compatibility (for template variables)
            theEditor.insertValue = function(text) {
                const cm = this.codemirror;
                const cursor = cm.getCursor();
                cm.replaceRange(text, cursor);
                cm.focus();
            };

            // Create getHTML method for compatibility (convert markdown to HTML)
            theEditor.getHTML = function() {
                // Use a simple markdown-to-HTML conversion
                // In a production app, you might want to use the same markdown parser as your preview
                const markdown = this.value();
                return markdown.replace(/\n/g, '<br>'); // Basic conversion for now
            };

            // Create focus method for compatibility  
            theEditor.focus = function() {
                this.codemirror.focus();
            };

            // Create Editor.md preview/watch methods for compatibility (EasyMDE handles these differently)
            theEditor.watch = function() {
                console.log('Watch mode - EasyMDE handles preview differently');
                // EasyMDE doesn't have a separate watch mode
            };

            theEditor.unwatch = function() {
                console.log('Unwatch mode - EasyMDE handles preview differently');
                // EasyMDE doesn't have a separate watch mode
            };

            theEditor.previewing = function() {
                console.log('Preview mode - EasyMDE has built-in preview');
                // EasyMDE has built-in preview functionality
            };

            theEditor.fullscreen = function() {
                // Try to use EasyMDE's fullscreen if available
                if (this.toggleFullScreen) {
                    this.toggleFullScreen();
                } else {
                    console.log('Fullscreen mode not available');
                }
            };

            // Create show/hide methods for compatibility
            theEditor.show = function() {
                if (this.element && this.element.style) {
                    this.element.style.display = 'block';
                }
            };

            theEditor.hide = function() {
                if (this.element && this.element.style) {
                    this.element.style.display = 'none';
                }
            };

            // Create toolbar show/hide methods for compatibility
            theEditor.showToolbar = function() {
                const toolbar = this.element.parentNode.querySelector('.editor-toolbar');
                if (toolbar) {
                    toolbar.style.display = 'block';
                }
            };

            theEditor.hideToolbar = function() {
                const toolbar = this.element.parentNode.querySelector('.editor-toolbar');
                if (toolbar) {
                    toolbar.style.display = 'none';
                }
            };

            // Set up change listener
            editorChangeListener = function() {
                if (ignoreNextChange) {
                    ignoreNextChange = false;
                    return;
                }
                isDocumentChanged = true;
                updateMainDropdownMenuItems();
            };

            // Attach change listener to CodeMirror
            codeMirror.on("change", editorChangeListener);





            // Add fullscreen state monitoring to hide File dropdown
            function updateFileDropdownVisibility() {
                const fileDropdowns = document.querySelectorAll('.file-dropdown');
                const isFullscreen = typeof theEditor !== 'undefined' &&
                    typeof theEditor.isFullscreenActive === 'function' &&
                    theEditor.isFullscreenActive();

                fileDropdowns.forEach(dropdown => {
                    if (isFullscreen) {
                        dropdown.style.display = 'none';
                        document.body.classList.add('easymde-fullscreen-active');
                    } else {
                        dropdown.style.display = '';
                        document.body.classList.remove('easymde-fullscreen-active');
                    }
                });
            }

            // Monitor for fullscreen changes
            if (typeof theEditor !== 'undefined' && theEditor.codemirror) {
                // Use MutationObserver to watch for fullscreen class changes
                const fullscreenObserver = new MutationObserver(() => {
                    setTimeout(updateFileDropdownVisibility, 50);
                });

                // Watch the toolbar for fullscreen class changes
                const toolbar = document.querySelector('.editor-toolbar');
                if (toolbar) {
                    fullscreenObserver.observe(toolbar, {
                        attributes: true,
                        attributeFilter: ['class']
                    });
                }

                // Initial check
                setTimeout(updateFileDropdownVisibility, 100);
            }

            // Override the image toolbar button to use our custom handler
            setTimeout(() => {
                const imageButton = document.querySelector('.editor-toolbar .fa-picture-o');
                if (imageButton) {
                    const toolbarButton = imageButton.parentElement;
                    if (toolbarButton) {
                        // Remove existing click handlers
                        toolbarButton.removeAttribute('onclick');
                        toolbarButton.onclick = null;

                        // Add our custom click handler
                        toolbarButton.addEventListener('click', function(e) {
                            e.preventDefault();
                            e.stopPropagation();
                            handleInsertImageFromMenu();
                            return false;
                        });
                    }
                }
            }, 500);

            // Add variable insertion button if in author mode
            setTimeout(() => {
                addOrRemoveVariableButton();
            }, 600);

            // Add compatibility methods to the theEditor object
            addEditorCompatibilityMethods();

            // Restore file state from sessionStorage if available
            setTimeout(async () => {
                const restored = await restoreFileState();

                // 🆕 ENHANCED: Set up restoration state listeners after restoration completes
                setupRestorationStateListeners();

                updateMainDropdownMenuItems();

                // Ensure cursor is at the top of the document and editor is properly focused
                if (theEditor && theEditor.codemirror) {
                    const cm = theEditor.codemirror;
                    cm.setCursor(0, 0);
                    cm.scrollTo(0, 0);
                    setTimeout(() => {
                        cm.focus();
                    }, 50);
                }
            }, 100);

            // Our side-by-side-simple.js script handles the layout properly

            editorInitialized = true;

            // Automatically enable dual-screen mode (side-by-side preview) on startup
            setTimeout(() => {
                if (theEditor && theEditor.toggleSideBySide) {
                    theEditor.toggleSideBySide();

                }
            }, 200); // Small delay to ensure editor is fully ready
        }

        // Make initializeEditor function globally accessible
        window.initializeEditor = initializeEditor;

        // Symfony Expression Processing Toggle Functions ==================
        // Toggle between JavaScript eval() and Symfony ExpressionLanguage processing

        // Initialize Symfony toggle state on page load
        // Initialize editor when DOM is ready, but only if edit page is visible
        $(function() {
            // Check if the edit page is currently visible
            const editPage = document.getElementById('page_edit');
            if (editPage && !editPage.classList.contains('hidden')) {
                initializeEditor();
            }
        });

        // Author Mode Functions ===============================================
        // Note: Author mode is controlled globally via profiler_form.php
        // These functions manage UI changes for template development mode

        // Update UI elements when author mode changes
        function updateUIForAuthorMode() {
            // 🔧 ENHANCED: Update base path for image preview when mode changes
            if (currentPathFile && theEditor) {
                const directoryPath = getProjectFolderPath();
                if (directoryPath) {
                    setEditorBasePath(theEditor, directoryPath);
                }
            }

            // Update the preview button
            const previewButton = document.querySelector('button[onclick="previewDocument()"]');

            if (previewButton) {
                if (isAuthorModeActive) {
                    // Find the text node inside the button (after the icon)
                    const textNodes = Array.from(previewButton.childNodes).filter(node => node.nodeType === Node.TEXT_NODE);
                    if (textNodes.length > 0) {
                        textNodes[textNodes.length - 1].textContent = 'Test & Debug';
                    }
                    previewButton.title = 'This will scan your template and flag any errors in red for you to correct. Only when this test indicates success with a "Template test passed" message will it be ready for sharing.';
                    // Style the button with dev color (using existing theme color)
                    previewButton.style.color = '<?php echo $color_dev; ?>';
                    previewButton.style.fontWeight = 'bold';

                    // Add profile selector dropdown if not already present
                    addProfileSelectorDropdown(previewButton);
                } else {
                    // Find the text node inside the button (after the icon)
                    const textNodes = Array.from(previewButton.childNodes).filter(node => node.nodeType === Node.TEXT_NODE);
                    if (textNodes.length > 0) {
                        textNodes[textNodes.length - 1].textContent = 'Preview';
                    }
                    previewButton.title = 'Click to view how your document should appear when published. This may be affected by some of the html Publication Properties you have set in the Publish section.';

                    // Remove profile selector if present
                    removeProfileSelectorDropdown();
                }
            }

            // Show/hide Word Converter menu item based on author mode
            // Word Converter is restricted to Author Mode only
            const wordConverterMenuItem = document.getElementById('wordConverterMenuItem');
            if (wordConverterMenuItem) {
                wordConverterMenuItem.style.display = isAuthorModeActive ? 'block' : 'none';
            }

            // Show/hide Generate Variable Test menu item based on author mode
            const generateTestWindowMenuItem = document.getElementById('generateTestWindowMenuItem');
            if (generateTestWindowMenuItem) {
                generateTestWindowMenuItem.style.display = isAuthorModeActive ? 'block' : 'none';
            }

            // Add/remove variable insertion button in editor toolbar for author mode
            addOrRemoveVariableButton();

            // Update file paths for new mode and navigate to appropriate directory
            updatePathsForModeChange();
        }

        /**
         * Update file paths and navigation when Author Mode changes
         */
        function updatePathsForModeChange() {
            // Get the new area segment based on current mode
            const newAreaSegment = getCurrentAreaSegment();

            // 📂 CHECK FOR DOCUMENT RESTORATION DATA BEFORE CLEARING
            // If document restoration data exists, preserve it during mode changes
            const hasRestorationData = sessionStorage.getItem("currentFile") &&
                sessionStorage.getItem("currentPathFile") &&
                sessionStorage.getItem("currentPath");

            if (hasRestorationData) {
                // Don't clear sessionStorage if restoration data is present
                // The restoration system will handle updating these values after restoration completes
                return;
            }

            // Clear current session storage to force refresh with new paths
            sessionStorage.removeItem("currentPath");
            sessionStorage.removeItem("currentFile");
            sessionStorage.removeItem("currentPathFile");

            // Reset to the base directory for the new mode
            const baseDirectory = newAreaSegment;
            sessionStorage.setItem("currentPath", baseDirectory);

            // Clear editor content and file state
            if (typeof editor !== 'undefined' && editor) {
                editor.setValue("", -1); // Clear editor content
            }

            // Update file state to reflect new mode
            updateFileState(baseDirectory, "<?php echo $untitledName ?>", null);
        }

        // Function to add or remove the template variable button from EasyMDE toolbar
        function addOrRemoveEasyMDEVariableButton() {
            // Remove existing template variable buttons (both our dynamic one and the one from initialization)
            const existingButtons = document.querySelectorAll('.editor-toolbar .template-variable-button, .editor-toolbar [title*="Insert Template"]');
            existingButtons.forEach(button => {
                // Also remove adjacent separator if present
                const nextSibling = button.nextElementSibling;
                if (nextSibling && nextSibling.textContent.trim() === '|') {
                    nextSibling.remove();
                }
                button.remove();
            });

            if (isAuthorModeActive && theEditor) {
                // Add the template variable button to EasyMDE toolbar
                setTimeout(() => {
                    const toolbar = document.querySelector('.editor-toolbar');
                    if (!toolbar) {
                        return;
                    }

                    // Check if template variable button already exists (from initialization)
                    const existingTemplateButton = toolbar.querySelector('[title*="Insert Template"], .template-braces-icon');
                    if (existingTemplateButton) {
                        return;
                    }

                    // Find the guide button (last button) to insert our button before it
                    const guideButton = toolbar.querySelector('[title*="Guide"], [title*="guide"], .fa-question-circle');
                    const separatorBeforeGuide = guideButton ? guideButton.previousElementSibling : null;

                    // Create the template variable button
                    const templateButton = document.createElement('button');
                    templateButton.className = 'template-variable-button';
                    templateButton.type = 'button';
                    templateButton.tabIndex = '-1';
                    templateButton.title = 'Insert Template Variable/Expression (Author Mode)';
                    templateButton.innerHTML = '<span class="template-braces-icon" style="font-size: 0.9em; font-weight: bold; position: relative; top: -2px;">{}</span>';

                    // Add click handler
                    templateButton.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();

                        // Use the EasyMDE-compatible showVariablePicker
                        if (typeof showVariablePicker === 'function') {
                            // Create compatibility wrapper for EasyMDE
                            const editorWrapper = {
                                insertValue: function(text) {
                                    const cm = theEditor.codemirror;
                                    cm.replaceSelection(text);
                                    cm.focus();
                                }
                            };
                            showVariablePicker(editorWrapper);
                        } else {
                            alert("Template variable picker is not available");
                        }
                    });

                    // Insert before the separator and guide button, or append if not found
                    if (guideButton && separatorBeforeGuide && separatorBeforeGuide.textContent.trim() === '|') {
                        toolbar.insertBefore(templateButton, separatorBeforeGuide);

                        // Add separator after our button
                        const separator = document.createElement('i');
                        separator.className = 'separator';
                        separator.textContent = '|';
                        toolbar.insertBefore(separator, separatorBeforeGuide);
                    } else if (guideButton) {
                        toolbar.insertBefore(templateButton, guideButton);

                        // Add separator after our button
                        const separator = document.createElement('i');
                        separator.className = 'separator';
                        separator.textContent = '|';
                        toolbar.insertBefore(separator, guideButton);
                    } else {
                        // Fallback: append to end of toolbar
                        const separator = document.createElement('i');
                        separator.className = 'separator';
                        separator.textContent = '|';
                        toolbar.appendChild(separator);
                        toolbar.appendChild(templateButton);
                    }

                }, 100); // Short delay to ensure toolbar is ready
            }
        }

        // Function to add or remove the variable insertion button based on author mode
        function addOrRemoveVariableButton() {
            // Handle EasyMDE editor (modern CodeMirror-based editor)
            if (theEditor && theEditor.codemirror) {
                addOrRemoveEasyMDEVariableButton();
                return;
            }

            // Fallback: Handle legacy editor.md if still present
            // Remove existing button if present
            const existingButton = document.querySelector('.variable-insert-button');
            if (existingButton) {
                existingButton.remove();
            }

            if (isAuthorModeActive && theEditor) {
                // Find the Link button in the toolbar to insert our button before it
                setTimeout(() => {
                    const toolbar = document.querySelector('.editormd-toolbar .editormd-menu');
                    if (!toolbar) {
                        return;
                    }

                    // Find the Link button (it should have fa-link class or similar)
                    const linkButton = toolbar.querySelector('[title*="Link"], [title*="link"], .fa-link') ||
                        toolbar.querySelector('li:has([class*="link"])') ||
                        toolbar.querySelector('li a[title*="Link"]');

                    if (linkButton) {
                        // Create the variable insertion button
                        const variableButton = document.createElement('li');
                        variableButton.className = 'variable-insert-button';
                        variableButton.innerHTML = `
                            <a href="javascript:;" 
                                data-toggle="tooltip" 
                                data-placement="bottom" 
                                title="Insert Template Variable (Author Mode)" style="color: <?php echo getThemeColor('medium'); ?>;">
                                <span style="font-family: monospace; font-weight: bold; font-size: 1.4em; color: <?php echo getThemeColor('medium'); ?>;">{ }</span>
                            </a>
                        `;

                        // Add click handler
                        variableButton.addEventListener('click', function(e) {
                            e.preventDefault();
                            e.stopPropagation();

                            // Try different ways to access the function
                            if (typeof showVariablePicker === 'function') {
                                showVariablePicker(theEditor);
                            } else if (typeof window.showVariablePicker === 'function') {
                                window.showVariablePicker(theEditor);
                            } else if (typeof parent.showVariablePicker === 'function') {
                                parent.showVariablePicker(theEditor);
                            } else {
                                alert('Variable picker function not available. Please check if author mode is properly enabled.');
                            }
                        });

                        // Insert before the link button
                        const linkButtonParent = linkButton.closest('li') || linkButton;
                        linkButtonParent.parentNode.insertBefore(variableButton, linkButtonParent);

                    } else {

                        // Fallback: append to end of toolbar
                        const variableButton = document.createElement('li');
                        variableButton.className = 'variable-insert-button';
                        variableButton.innerHTML = `
                            <a href="javascript:;" 
                                data-toggle="tooltip" 
                                data-placement="bottom" 
                                title="Insert Template Variable (Author Mode)" style="color: <?php echo getThemeColor('medium'); ?>;">
                                <span style="font-family: monospace; font-weight: bold; font-size: 1.4em; color: <?php echo getThemeColor('medium'); ?>;">{ }</span>
                            </a>
                        `;

                        variableButton.addEventListener('click', function(e) {
                            e.preventDefault();
                            e.stopPropagation();

                            // Try different ways to access the function
                            if (typeof showVariablePicker === 'function') {
                                showVariablePicker(theEditor);
                            } else if (typeof window.showVariablePicker === 'function') {
                                window.showVariablePicker(theEditor);
                            } else if (typeof parent.showVariablePicker === 'function') {
                                parent.showVariablePicker(theEditor);
                            } else {
                                alert('Variable picker function not available. Please check if author mode is properly enabled.');
                            }
                        });

                        toolbar.appendChild(variableButton);
                    }
                }, 500); // Delay to ensure toolbar is fully rendered
            }
        }

        // Profile Selection Functions for Template Testing =====================

        // Global variable to store selected profile data
        var selectedTemplateProfile = null;

        // Add profile selector dropdown next to Test Template button
        function addProfileSelectorDropdown(previewButton) {
            // Check if dropdown already exists
            if (document.getElementById('templateProfileSelector')) {
                return;
            }

            // Find the parent container that holds all the right-aligned buttons
            const parentContainer = document.querySelector('.dialog-buttons-right');
            if (!parentContainer) {
                console.error('Parent button container not found');
                return;
            }

            // Create a separate div for the profile dropdown
            const profileContainer = document.createElement('div');
            profileContainer.id = 'templateProfileContainer';
            profileContainer.style.cssText = `
                float: right;
                padding-right: 10px;
                display: flex;
                flex-direction: column;
                align-items: flex-start;
                min-width: 150px;
                margin-top: -6px;
            `;

            const label = document.createElement('label');
            label.style.cssText = `
                font-size: 0.8em;
                color: <?php echo $color_dev; ?>;
                font-weight: bold;
                margin-bottom: 2px;
                white-space: nowrap;
            `;
            label.textContent = 'Test Profile:';

            const dropdown = document.createElement('select');
            dropdown.id = 'templateProfileSelector';
            dropdown.setAttribute('data-toggle', 'tooltip');
            dropdown.setAttribute('data-placement', 'top');
            dropdown.setAttribute('data-delay', '{"show":1000,"hide":100}');
            dropdown.setAttribute('title', 'Select a profile for your test. (You can place various HOA profiles into a folder named "Dev-profiles" within your documents folder so you can test your template to ensure it will work for Associations of various types and circumstances.)');
            dropdown.style.cssText = `
                padding: 4px 8px;
                border: 1px solid #ccc;
                border-radius: 4px;
                background: white;
                font-size: 0.9em;
                width: 100%;
                cursor: pointer;
                transition: border-color 0.2s;
            `;

            // Add hover and focus effects
            dropdown.addEventListener('mouseenter', () => {
                dropdown.style.borderColor = '#999';
            });
            dropdown.addEventListener('mouseleave', () => {
                dropdown.style.borderColor = '#ccc';
            });
            dropdown.addEventListener('focus', () => {
                dropdown.style.borderColor = '#007bff';
                dropdown.style.boxShadow = '0 0 0 2px rgba(0,123,255,0.25)';
            });
            dropdown.addEventListener('blur', () => {
                dropdown.style.borderColor = '#ccc';
                dropdown.style.boxShadow = 'none';
            });

            // Add change event listener
            dropdown.addEventListener('change', handleProfileSelection);

            profileContainer.appendChild(label);
            profileContainer.appendChild(dropdown);

            // Insert the profile container before the preview button container
            const previewButtonContainer = document.getElementById('previewButtonContainer');
            if (previewButtonContainer) {
                parentContainer.insertBefore(profileContainer, previewButtonContainer);
            } else {
                // Fallback: add at the end of the parent container
                parentContainer.appendChild(profileContainer);
            }

            // Check for saved profile first and restore immediately if available
            const savedProfile = sessionStorage.getItem("savedProfile");
            const savedProfileType = sessionStorage.getItem("savedProfileType");

            if (savedProfile && savedProfileType === "author_test") {
                console.log("🎯 Immediately restoring saved profile:", savedProfile);

                // Create placeholder option for immediate restoration
                const placeholderOption = document.createElement('option');
                placeholderOption.value = savedProfile;
                placeholderOption.textContent = savedProfile.replace(/\.(json|txt)$/i, '') + ' (restoring...)';
                dropdown.appendChild(placeholderOption);
                dropdown.value = savedProfile;

                // Load the profile data immediately
                if (typeof loadTestProfile === 'function') {
                    loadTestProfile(savedProfile);
                    console.log("✅ Immediately loaded saved profile");
                }

                // Update internal state
                if (typeof setCurrentTestProfile === 'function') {
                    setCurrentTestProfile(savedProfile, false);
                }

                // Update the placeholder text to show it's loaded
                placeholderOption.textContent = savedProfile.replace(/\.(json|txt)$/i, '') + ' (restored)';
            }

            // Load available profiles in background (don't wait for it)
            loadAvailableProfiles();
        }

        // Remove profile selector dropdown
        function removeProfileSelectorDropdown() {
            const container = document.getElementById('templateProfileContainer');
            if (container) {
                container.remove();
            }
            selectedTemplateProfile = null;
        }

        // Handle profile selection change
        function handleProfileSelection(event) {
            const selectedValue = event.target.value;

            if (selectedValue === '' || !selectedValue) {
                selectedTemplateProfile = null;
            } else {
                loadProfileData(selectedValue);
            }
        }

        // Load available profiles from user directory
        async function loadAvailableProfiles() {
            try {
                const assn_ID = fields.assn_ID.value;

                // Check Author Mode state using the same logic as getCurrentAreaSegment
                let isAuthor = false;
                if (typeof window.isAuthorMode === 'function') {
                    isAuthor = window.isAuthorMode();
                } else {
                    isAuthor = localStorage.getItem('isAuthorMode') === 'true';
                }

                const formData = new FormData();
                formData.append('action', 'getProfileList');
                formData.append('assn_ID', assn_ID);
                formData.append('isAuthorMode', isAuthor.toString());

                // Force Author Mode when checkbox is checked to ensure consistent folder targeting
                if (isAuthor) {
                    formData.append('forceAuthorMode', 'true');
                }

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    // Try to read the error response
                    const errorText = await response.text();
                    throw new Error(`Server error ${response.status}: ${errorText}`);
                }

                const result = await response.json();

                if (result.success && result.profiles) {
                    populateProfileDropdown(result.profiles);
                } else {
                    // Provide empty profile list to prevent UI hanging
                    populateProfileDropdown([]);
                }

            } catch (error) {
                // Provide empty profile list as fallback to prevent UI hanging
                populateProfileDropdown([]);

                // Still try to restore saved profile if we have one
                const savedProfile = sessionStorage.getItem("savedProfile");
                const savedProfileType = sessionStorage.getItem("savedProfileType");

                if (savedProfile && savedProfileType === "author_test") {
                    // Try to load the saved profile directly
                    if (typeof loadTestProfile === 'function') {
                        loadTestProfile(savedProfile);
                    }
                }
            }
        }

        // Populate profile dropdown with available profiles
        function populateProfileDropdown(profiles) {
            const dropdown = document.getElementById('templateProfileSelector');
            if (!dropdown) return;

            // Check if we already have a restored profile (from immediate restoration)
            const currentValue = dropdown.value;
            const savedProfile = sessionStorage.getItem("savedProfile");
            const savedProfileType = sessionStorage.getItem("savedProfileType");
            const hasRestoredProfile = currentValue && savedProfile && currentValue === savedProfile && savedProfileType === "author_test";

            if (hasRestoredProfile) {
                console.log("🎯 Profile already restored, updating dropdown with full profile list");
                // Keep the current restored profile but add other options
            }

            // Clear all existing options (except for restored profile case)
            if (!hasRestoredProfile) {
                dropdown.innerHTML = '';
            }

            if (profiles.length === 0) {
                if (!hasRestoredProfile) {
                    // No profiles available - show placeholder
                    const noProfilesOption = document.createElement('option');
                    noProfilesOption.value = '';
                    noProfilesOption.textContent = 'No profiles available';
                    noProfilesOption.disabled = true;
                    dropdown.appendChild(noProfilesOption);
                    selectedTemplateProfile = null;
                } else {
                    // Keep the restored profile as the only option
                    console.log("✅ Keeping restored profile as only option");
                }
            } else {
                // Clear and rebuild with full profile list
                dropdown.innerHTML = '';

                // Add profile options
                profiles.forEach(profile => {
                    const option = document.createElement('option');
                    option.value = profile.filename;
                    option.textContent = profile.displayName || profile.filename.replace(/\.(json|txt)$/i, '');
                    dropdown.appendChild(option);
                });

                // Check if we have a saved profile to restore from session restoration
                if (savedProfile && savedProfileType === "author_test") {
                    // Try to find and select the saved profile
                    const matchingProfile = profiles.find(p => p.filename === savedProfile);
                    if (matchingProfile) {
                        dropdown.value = savedProfile;
                        // Only load profile data if it wasn't already loaded during immediate restoration
                        if (!hasRestoredProfile) {
                            loadProfileData(savedProfile);
                            console.log("🎯 Restored saved profile during dropdown population:", savedProfile);

                            // Update internal state
                            if (typeof setCurrentTestProfile === 'function') {
                                setCurrentTestProfile(savedProfile, false);
                            }
                        } else {
                            console.log("✅ Profile already restored, just updated dropdown options");
                        }
                    } else {
                        console.log("⚠️ Saved profile not found in available profiles:", savedProfile);
                        // Fallback to first profile
                        dropdown.value = profiles[0].filename;
                        loadProfileData(profiles[0].filename);
                    }
                } else {
                    // Select the first profile by default if available
                    if (profiles.length > 0) {
                        dropdown.value = profiles[0].filename;
                        loadProfileData(profiles[0].filename);
                    }
                }
            }

            console.log(`Updated dropdown with ${profiles.length} profiles for template testing`);
        }

        // Load specific profile data
        async function loadProfileData(filename) {
            try {
                const assn_ID = fields.assn_ID.value;
                const formData = new FormData();
                formData.append('action', 'loadProfile');
                formData.append('assn_ID', assn_ID);
                formData.append('filename', filename);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`Failed to load profile: ${response.status}`);
                }

                const result = await response.json();

                if (result.success && result.profileData) {
                    selectedTemplateProfile = result.profileData;
                    console.log(`Loaded profile: ${filename}`, selectedTemplateProfile);

                    // 🆕 ENHANCED: Save restoration state after profile loads successfully
                    console.log('🔍 Profile loaded - calling saveRestorationState with filename:', filename);
                    if (typeof saveRestorationState === 'function') {
                        // Store the actual filename temporarily for saveRestorationState to access
                        window.currentlyLoadedProfileFilename = filename;
                        saveRestorationState();
                        console.log('💾 Restoration state saved after profile load');
                        // Clean up the temporary variable after a brief delay
                        setTimeout(() => {
                            delete window.currentlyLoadedProfileFilename;
                        }, 100);
                    } else {
                        console.warn('❌ saveRestorationState function not available');
                    }
                } else {
                    throw new Error(result.message || 'Failed to load profile data');
                }

            } catch (error) {
                console.error('Error loading profile data:', error);
                showAlert(`Failed to load profile "${filename}": ${error.message}`, 'Profile Load Error', 'error');

                // Reset to default
                const dropdown = document.getElementById('templateProfileSelector');
                if (dropdown) {
                    dropdown.value = '';
                }
                selectedTemplateProfile = null;
            }
        }

        // Ensure Dev-profiles directory exists and has at least one profile
        async function ensureDevProfilesExist() {
            try {
                // First, get the list of existing profiles
                const profiles = await getProfileList();

                if (profiles.length === 0) {
                    console.log('No profiles found in Dev-profiles directory, copying current user profile...');

                    // Get current user's profile data from profiler_form.php context
                    const currentProfile = getCurrentUserProfile();

                    if (currentProfile) {
                        // Copy the current profile to Dev-profiles directory
                        await copyProfileToDevDirectory(currentProfile);
                        console.log('Successfully copied current user profile to Dev-profiles directory');

                        // Refresh the profile dropdown
                        loadAvailableProfiles();
                    } else {
                        console.warn('No current user profile found to copy');
                    }
                } else {
                    console.log(`Found ${profiles.length} existing profiles in Dev-profiles directory`);
                }
            } catch (error) {
                console.error('Error ensuring dev profiles exist:', error);
            }
        }

        // Get current user profile from the main form context
        function getCurrentUserProfile() {
            try {
                // Since edit.php is loaded inside profiler_form.php, we can access the parent's fields object
                if (typeof window.parent !== 'undefined' && window.parent.fields) {
                    const fields = window.parent.fields;
                    const profile = {};

                    // Extract all field values from the fields object
                    // Each field in the fields object has a .value property
                    for (let fieldName in fields) {
                        if (fields.hasOwnProperty(fieldName) && fields[fieldName] && typeof fields[fieldName].value !== 'undefined') {
                            profile[fieldName] = fields[fieldName].value;
                        }
                    }

                    // Add app version if available
                    if (window.parent.app_version) {
                        profile.app_version = window.parent.app_version;
                    }

                    console.log('Extracted current user profile:', profile);
                    return profile;
                }

                // Fallback: If we can't access parent window, try to get fields from current window
                if (typeof fields !== 'undefined') {
                    const profile = {};
                    for (let fieldName in fields) {
                        if (fields.hasOwnProperty(fieldName) && fields[fieldName] && typeof fields[fieldName].value !== 'undefined') {
                            profile[fieldName] = fields[fieldName].value;
                        }
                    }
                    return profile;
                }

                console.warn('No accessible fields object found for current user profile');
                return null;
            } catch (error) {
                console.error('Error getting current user profile:', error);
                return null;
            }
        }

        // Copy current user profile to Dev-profiles directory
        async function copyProfileToDevDirectory(profileData) {
            try {
                // Create a filename based on association name or use default
                const assocName = profileData.assoc_name || profileData.association_name || 'UserProfile';
                const filename = `${assocName.replace(/[^a-zA-Z0-9]/g, '_')}.json`;

                const assn_ID = fields.assn_ID.value;
                const formData = new FormData();
                formData.append('action', 'saveProfile');
                formData.append('assn_ID', assn_ID);
                formData.append('filename', filename);
                formData.append('profileData', JSON.stringify(profileData));

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const data = await response.json();

                if (data.error) {
                    throw new Error(data.error);
                }

                return data;
            } catch (error) {
                console.error('Error copying profile to dev directory:', error);
                throw error;
            }
        }

        // Helper function to get profile list (used by ensureDevProfilesExist)
        async function getProfileList() {
            try {
                const assn_ID = fields.assn_ID.value;
                const formData = new FormData();
                formData.append('action', 'getProfileList');
                formData.append('assn_ID', assn_ID);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`Failed to load profiles: ${response.status}`);
                }

                const result = await response.json();

                if (result.success && result.profiles) {
                    return result.profiles;
                } else {
                    return [];
                }

            } catch (error) {
                console.error('Error getting profile list:', error);
                return [];
            }
        }

        // File functions =================================================

        // Helper function to check if current directory is a project folder (user's publication subdirectory)
        function isInProjectFolder() {
            try {
                const currentPath = sessionStorage.getItem("currentPath") || "";
                const currentPathFile = sessionStorage.getItem("currentPathFile") || "";
                const documentsSegment = getCurrentAreaSegment();

                // If we have a currentPathFile, extract the directory path from it
                let pathToCheck = currentPath;
                if (currentPathFile && currentPathFile.includes('/')) {
                    // Extract directory path from the file path
                    pathToCheck = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                }

                // If we're in the documents root or empty path, we're not in a publication
                if (!pathToCheck || pathToCheck === documentsSegment || pathToCheck === documentsSegment + '/') {
                    return false;
                }

                // 🔧 ENHANCED: Handle both absolute and relative paths for template-generated documents
                // Template-generated documents store relative paths like "123_Directors_Handbook/"
                // while regular documents store absolute paths like "documents/some_folder/"

                // Check if it's an absolute path (starts with documents segment)
                if (pathToCheck.startsWith(documentsSegment)) {
                    return pathToCheck !== documentsSegment && pathToCheck !== documentsSegment + '/';
                }

                // Check if it's a relative path within the documents area (template-generated docs)
                // Any non-empty relative path indicates we're in a subdirectory (publication)
                if (pathToCheck && pathToCheck !== '/' && !pathToCheck.startsWith('/')) {
                    return true;
                }

                return false;
            } catch (e) {
                console.error("Error checking project folder status:", e);
                return false;
            }
        }

        // Helper function to get project folder path from current directory  
        function getProjectFolderPath() {
            try {
                const currentPath = sessionStorage.getItem("currentPath") || "";
                const currentPathFile = sessionStorage.getItem("currentPathFile") || "";
                const documentsSegment = getCurrentAreaSegment();
                const isAuthorMode = documentsSegment === "templates/";

                // If we have a currentPathFile, extract the directory path from it
                let pathToCheck = currentPath;
                if (currentPathFile && currentPathFile.includes('/')) {
                    // Extract directory path from the file path
                    pathToCheck = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                }

                console.log("🔍 getProjectFolderPath debug:", {
                    currentPath,
                    currentPathFile,
                    documentsSegment,
                    pathToCheck,
                    isAuthorMode
                });

                if (!pathToCheck) {
                    console.log("❌ No pathToCheck - returning null");
                    return null;
                }

                // 🔧 ENHANCED: Mode-aware path handling for Author vs Normal mode
                if (isAuthorMode) {
                    // In Author mode, we need to handle legacy "documents/" prefixes from session storage
                    // and convert them to the proper template-relative paths

                    // Remove "documents/" prefix if present (legacy from mode switching)
                    if (pathToCheck.startsWith("documents/")) {
                        pathToCheck = pathToCheck.substring("documents/".length);
                    }

                    // If we're in images-md subdirectory, get parent directory
                    if (pathToCheck.endsWith('/images-md/') || pathToCheck.endsWith('/images-md')) {
                        const result = pathToCheck.replace(/\/images-md\/?$/, '/');
                        console.log("📁 Author mode images-md parent:", result);
                        return result;
                    }

                    // Return relative path for templates (e.g., "1_Directors_Handbook/")
                    const result = pathToCheck.endsWith('/') ? pathToCheck : pathToCheck + '/';
                    console.log("📁 Author mode project path:", result);
                    return result;
                } else {
                    // Normal mode - paths should start with documents segment
                    // But handle cases where session storage might not have proper prefix

                    // If path doesn't start with documents segment, add it
                    if (!pathToCheck.startsWith(documentsSegment)) {
                        // Handle relative paths by prepending documents segment
                        pathToCheck = documentsSegment + pathToCheck;
                        console.log("📁 Normal mode - added documents prefix:", pathToCheck);
                    }

                    // If we're in images-md subdirectory, get parent directory
                    if (pathToCheck.endsWith('/images-md/') || pathToCheck.endsWith('/images-md')) {
                        const result = pathToCheck.replace(/\/images-md\/?$/, '/');
                        console.log("📁 Normal mode images-md parent:", result);
                        return result;
                    }

                    // Otherwise return current path (should be publication root)
                    const result = pathToCheck.endsWith('/') ? pathToCheck : pathToCheck + '/';
                    console.log("📁 Normal mode project path:", result);
                    return result;
                }

                console.log("❌ Could not determine project path");
                return null;
            } catch (e) {
                console.error("Error getting publication path:", e);
                return null;
            }
        }

        // Helper function to validate publication for save operations
        async function validatePublicationForSave() {
            console.log("=== validatePublicationForSave CALLED ===");

            // Check bypass flag first
            if (bypassPublicationValidation) {
                console.log("Bypassing publication validation due to flag");
                return {
                    canProceed: true,
                    result: true
                };
            }

            // Check if this is content generated from a template - bypass validation
            if (typeof sel_pub_ID !== 'undefined' && sel_pub_ID && sel_pub_ID !== '' && sel_pub_ID !== 'test_template') {
                console.log("Bypassing publication validation - content generated from template:", sel_pub_ID);
                return {
                    canProceed: true,
                    result: true
                };
            }

            try {
                const documentsSegment = getCurrentAreaSegment();
                console.log("documentsSegment:", documentsSegment);

                // For Save As operations, check the target path from the dialog
                const dialogDiv = document.querySelector(".file-browser-dialog");
                let targetPath = null;

                if (dialogDiv) {
                    // We're in a Save As dialog - check the target directory
                    targetPath = dialogDiv.dataset.currentPath;
                    console.log("Save As dialog detected, targetPath:", targetPath);
                } else {
                    // We're doing a regular save - check current file location
                    targetPath = sessionStorage.getItem("currentPath") || currentPath;
                    console.log("Regular save, targetPath from session/current:", targetPath);

                    // If saving an untitled file, it needs to be saved somewhere first
                    if (!currentPathFile || currentFile === "<?php echo $untitledName ?>") {
                        targetPath = null; // Will need Save As dialog
                        console.log("Untitled file detected, targetPath set to null");
                    } else {
                        // Extract directory from current file path
                        targetPath = currentPathFile ? currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1) : targetPath;
                        console.log("Extracted targetPath from currentPathFile:", targetPath);
                    }
                }

                console.log("Final targetPath:", targetPath);

                // If we don't have a target path or it's the documents root, we need publication validation
                const currentAreaSegment = getCurrentAreaSegment();

                // Check if we're in the "undefined" directory (legacy artifact) - skip validation for this
                const isInUndefinedDir = targetPath && (
                    targetPath.includes('/undefined/') ||
                    targetPath.endsWith('/undefined') ||
                    targetPath === 'undefined' ||
                    targetPath === 'undefined/'
                );

                const isInRootDir = (!targetPath ||
                    targetPath === documentsSegment ||
                    targetPath === documentsSegment + '/' ||
                    targetPath === '' ||
                    targetPath === currentAreaSegment.replace('/', '') || // Handle case without trailing slash
                    targetPath === currentAreaSegment) && !isInUndefinedDir; // Skip validation for undefined directory

                console.log("isInRootDir check:", {
                    noTargetPath: !targetPath,
                    equalsDocumentsSegment: targetPath === documentsSegment,
                    equalsDocumentsSegmentWithSlash: targetPath === documentsSegment + '/',
                    isEmpty: targetPath === '',
                    equalsAreaSegmentNoSlash: targetPath === currentAreaSegment.replace('/', ''),
                    equalsAreaSegment: targetPath === currentAreaSegment,
                    isInUndefinedDir: isInUndefinedDir,
                    isInRootDir: isInRootDir
                });

                if (isInRootDir) {
                    console.log("VALIDATION TRIGGERED - showing publication validation dialog");
                    // Show publication validation dialog
                    return new Promise((resolve) => {
                        const uniqueId = Date.now() + Math.random().toString(36).substring(2);
                        const createPublicationFuncName = `_createPub_${uniqueId}`;
                        const browseExistingFuncName = `_browseExisting_${uniqueId}`;
                        const saveAnywayFuncName = `_saveAnyway_${uniqueId}`;
                        const cancelFuncName = `_cancelSave_${uniqueId}`;

                        // Define cleanup function
                        const cleanupGlobalFuncs = () => {
                            delete window[createPublicationFuncName];
                            delete window[browseExistingFuncName];
                            delete window[saveAnywayFuncName];
                            delete window[cancelFuncName];
                        };

                        // Define temporary functions in the global scope
                        window[createPublicationFuncName] = async () => {
                            try {
                                console.log("=== CREATE NEW PUBLICATION CLICKED ===");

                                // Close validation dialog first
                                closeDialog();

                                // Clean up validation dialog functions
                                cleanupGlobalFuncs();

                                // Close any underlying Save As dialog since we're starting a new workflow
                                const saveAsDialog = document.querySelector('.file-browser-dialog');
                                if (saveAsDialog) {
                                    console.log("Closing underlying Save As dialog");

                                    // Clean up any temporary dialog functions before removing the dialog
                                    cleanupAllTemporaryFunctions();

                                    saveAsDialog.remove();
                                }

                                console.log("Starting new publication creation from validation...");
                                // Trigger the new publication dialog and wait for completion
                                // Skip unsaved changes check since we already handled it in validation
                                console.log("About to call handleNewPublicationFromBrowser with skipUnsavedCheck=true");
                                await handleNewPublicationFromBrowser(null, true);
                                console.log("New publication creation completed");
                                resolve({
                                    canProceed: false,
                                    result: true
                                }); // Publication creation handles the file
                            } catch (error) {
                                console.error("Error creating publication:", error);
                                showAlert("Error creating publication: " + error.message, 'Publication Error', 'error');
                                resolve({
                                    canProceed: false,
                                    result: false
                                });
                            }
                        };

                        window[browseExistingFuncName] = async () => {
                            try {
                                console.log("Starting publication browse from validation...");

                                const currentAreaSegment = getCurrentAreaSegment();

                                // Check if there's already a file browser dialog open
                                const existingDialog = document.querySelector('.file-browser-dialog');
                                if (existingDialog) {
                                    console.log("Found existing Save As dialog, navigating to publication directory");

                                    // Get the directory dropdown and check if we have any publication directories
                                    const directorySelect = existingDialog.querySelector('#directoryPathSelect');
                                    if (directorySelect) {
                                        console.log("Found directory select dropdown, looking for publication directories");

                                        // Get current area segment for comparison
                                        const documentsSegment = getCurrentAreaSegment();

                                        // Look for the first publication directory (not root)
                                        let publicationOption = null;
                                        for (let option of directorySelect.options) {
                                            console.log("Checking option:", option.value, option.text);
                                            if (option.value !== documentsSegment &&
                                                option.value.startsWith(documentsSegment) &&
                                                option.text !== (isCurrentlyInAuthorMode() ? 'templates (root)' : 'documents (root)')) {
                                                publicationOption = option;
                                                console.log("Found publication directory:", option.value);
                                                break;
                                            }
                                        }

                                        if (publicationOption) {
                                            console.log("Navigating to existing publication:", publicationOption.value);
                                            // Simulate directory selection
                                            directorySelect.value = publicationOption.value;
                                            const event = {
                                                target: {
                                                    value: publicationOption.value
                                                }
                                            };

                                            // Close validation dialog first
                                            closeDialog();

                                            // Clean up validation dialog functions
                                            cleanupGlobalFuncs();

                                            // Navigate the Save As dialog
                                            await navigateDirectory(event, getAssnID(), 'save');
                                            resolve({
                                                canProceed: false,
                                                result: true
                                            });
                                            return;
                                        } else {
                                            console.log("No existing publications found, staying in documents root");
                                        }
                                    } else {
                                        console.log("Directory select dropdown not found");
                                    }
                                } else {
                                    console.log("No existing Save As dialog found");
                                }

                                // Close validation dialog and clean up
                                closeDialog();
                                cleanupGlobalFuncs();

                                // If no existing dialog or no publications found, just resolve and let user navigate manually
                                resolve({
                                    canProceed: false,
                                    result: true
                                });

                            } catch (error) {
                                console.error("Error in browse publications:", error);
                                closeDialog();
                                cleanupGlobalFuncs();
                                resolve({
                                    canProceed: false,
                                    result: false
                                });
                            }
                        };

                        window[saveAnywayFuncName] = () => {
                            try {
                                console.log("Save anyway selected - closing validation dialog");

                                // Close validation dialog first  
                                closeDialog();

                                // Clean up validation dialog functions
                                cleanupGlobalFuncs();

                                resolve({
                                    canProceed: true,
                                    result: true
                                }); // Allow save to proceed
                            } catch (error) {
                                console.error("Error in save anyway:", error);
                                resolve({
                                    canProceed: false,
                                    result: false
                                });
                            }
                        };

                        window[cancelFuncName] = () => {
                            try {
                                console.log("Validation dialog cancelled");

                                // Close validation dialog first
                                closeDialog();

                                // Clean up validation dialog functions
                                cleanupGlobalFuncs();

                                resolve({
                                    canProceed: false,
                                    result: false
                                }); // Cancel the save
                            } catch (error) {
                                console.error("Error canceling save:", error);
                                resolve({
                                    canProceed: false,
                                    result: false
                                });
                            }
                        };

                        // Show the validation dialog
                        showDialog({
                            modal: true,
                            title: "Save to Publication Directory",
                            dialogMsg: `
                                <div style="margin: 20px; text-align: left;">
                                    <p style="margin-bottom: 15px;">You are trying to save a document outside of a publication directory.</p>
                                    <p style="margin-bottom: 15px;">For the best document management experience, it's recommended to save documents within publication directories.</p>
                                    <p style="margin-bottom: 15px;"><strong>What would you like to do?</strong></p>
                                    <div style="margin-left: 15px;">
                                        <p style="margin: 5px 0;"><strong>Create New Publication:</strong> Create a new publication directory for this document</p>
                                        <p style="margin: 5px 0;"><strong>Browse Publications:</strong> Choose an existing publication directory</p>
                                        <p style="margin: 5px 0;"><strong>Save Here Anyway:</strong> Save in the current location (Documents root)</p>
                                    </div>
                                </div>
                            `,
                            rightButtons: [{
                                class: "dialog-button",
                                text: "Cancel",
                                onClick: `${cancelFuncName}()`
                            }, {
                                class: "dialog-button",
                                text: "Save Here Anyway",
                                onClick: `${saveAnywayFuncName}()`
                            }, {
                                class: "dialog-button",
                                text: "Browse Publications",
                                onClick: `${browseExistingFuncName}()`
                            }, {
                                class: "dialog-button button-default",
                                text: "Create New Publication",
                                onClick: `${createPublicationFuncName}()`
                            }]
                        });
                    });
                } else {
                    // Target path is already in a publication or subdirectory - allow save to proceed
                    console.log("VALIDATION NOT TRIGGERED - targetPath is in publication, allowing save to proceed");
                    return {
                        canProceed: true,
                        result: true
                    };
                }

            } catch (e) {
                console.error("Error validating publication for save:", e);
                // On error, allow save to proceed (don't block user)
                return {
                    canProceed: true,
                    result: true
                };
            }
        }

        // Helper function to check if current file is a markdown file
        function isEditingMarkdownFile() {
            try {
                // Get current file name from multiple sources (most reliable first)
                const currentFileName = currentFile ||
                    sessionStorage.getItem("currentFile") ||
                    document.getElementById("showCurrentFile")?.innerHTML || "";

                // Check if we have a valid filename (not empty, not default untitled)
                if (!currentFileName || currentFileName === "<?php echo $untitledName ?>") {
                    return false;
                }

                // Check if file has markdown extension
                if (!currentFileName.toLowerCase().endsWith('.md')) {
                    return false;
                }

                // Check if we're in a valid project folder (not just documents root)
                if (!isInProjectFolder()) {
                    return false;
                }

                // Verify we have a valid current path that matches the file
                const currentPathFromSession = sessionStorage.getItem("currentPath") || "";
                const documentsSegment = getCurrentAreaSegment();

                // 🔧 ENHANCED: Handle both absolute and relative paths for template-generated documents
                // Template-generated documents may store relative paths, so check accordingly
                if (currentPathFromSession.startsWith(documentsSegment)) {
                    // Absolute path - ensure it's within the documents area
                    if (!currentPathFromSession.startsWith(documentsSegment)) {
                        return false;
                    }
                } else {
                    // Relative path - this is normal for template-generated documents
                    // No additional validation needed as isInProjectFolder() already verified it's valid
                }

                // Additional validation: check if we have a valid currentPathFile
                if (!currentPathFile || currentPathFile === documentsSegment + "<?php echo $untitledName ?>") {
                    return false;
                }

                return true;

            } catch (e) {
                console.error("Error checking if editing markdown file:", e);
                return false;
            }
        }

        // Helper function to restore file state from sessionStorage on page load
        /**
         * 🆕 ENHANCED: Save current editing state for restoration
         * Includes mode, profile, and document information
         */
        function saveRestorationState() {
            try {
                const currentMode = <?php echo json_encode(isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode']); ?>;
                const isLoggedIn = <?php echo json_encode(isset($_SESSION['user_email'])); ?>;

                // Mode information is already saved by existing localStorage system
                // No need to duplicate - localStorage.setItem('isAuthorMode', ...) handles this

                // Save profile information by checking current application state
                console.log("🔍 Checking current profile state...");

                // Check if there's a loaded test profile (in Author mode)  
                if (currentMode && typeof selectedTemplateProfile !== 'undefined' && selectedTemplateProfile) {
                    // Use the actual filename if available, otherwise try to extract from profile data
                    const profileName = window.currentlyLoadedProfileFilename ||
                        selectedTemplateProfile.profileName ||
                        selectedTemplateProfile.name ||
                        'current_test_profile';
                    sessionStorage.setItem("savedProfile", profileName);
                    sessionStorage.setItem("savedProfileType", "author_test");
                    console.log("💾 Saved test profile:", profileName, window.currentlyLoadedProfileFilename ? "(using actual filename)" : "(using fallback)");
                }
                // Check for main association profile (Normal mode)
                else if (!currentMode && typeof fields !== 'undefined' && fields && fields.assn_name && fields.assn_name.value) {
                    // Use association name as profile identifier
                    const profileName = fields.assn_name.value;
                    sessionStorage.setItem("savedProfile", profileName);
                    sessionStorage.setItem("savedProfileType", "association");
                    console.log("💾 Saved association profile:", profileName);
                }
                // Fallback: try to find dropdowns (even though they may not exist)
                else {
                    const testProfileSelect = document.getElementById('testProfileSelect');
                    console.log("🎭 Test profile dropdown:", testProfileSelect ? `Found, value: "${testProfileSelect.value}"` : "Not found");

                    if (testProfileSelect && testProfileSelect.value) {
                        sessionStorage.setItem("savedProfile", testProfileSelect.value);
                        sessionStorage.setItem("savedProfileType", currentMode ? "author_test" : "association_test");
                        console.log("💾 Saved test profile from dropdown:", testProfileSelect.value);
                    }
                    // Otherwise check mode-specific selectors
                    else if (currentMode) {
                        // In Author mode - save author profile
                        const authorSelect = document.querySelector('select[name="author_id"]');
                        if (authorSelect && authorSelect.value) {
                            sessionStorage.setItem("savedProfile", authorSelect.value);
                            sessionStorage.setItem("savedProfileType", "author");
                            console.log("💾 Saved author profile:", authorSelect.value);
                        }
                    } else {
                        // In Normal mode - save association profile
                        const profileSelect = document.querySelector('select[name="selectedProfile"]');
                        if (profileSelect && profileSelect.value) {
                            sessionStorage.setItem("savedProfile", profileSelect.value);
                            sessionStorage.setItem("savedProfileType", "association");
                            console.log("💾 Saved association profile:", profileSelect.value);
                        }
                    }
                }

                console.log("💾 Restoration state saved:", {
                    mode: localStorage.getItem('isAuthorMode'), // From existing system
                    profile: sessionStorage.getItem("savedProfile"),
                    profileType: sessionStorage.getItem("savedProfileType"),
                    loggedIn: isLoggedIn
                });

            } catch (error) {
                console.error("❌ Error saving restoration state:", error);
            }
        }

        async function restoreFileState() {
            console.log("🔄 Enhanced document restoration check starting...");
            try {
                const savedPath = sessionStorage.getItem("currentPath");
                const savedFile = sessionStorage.getItem("currentFile");
                const savedPathFile = sessionStorage.getItem("currentPathFile");

                // 🆕 ENHANCED: Check for existing mode and profile restoration data
                const savedMode = localStorage.getItem('isAuthorMode'); // Use existing system
                const savedProfile = sessionStorage.getItem("savedProfile");
                const savedProfileType = sessionStorage.getItem("savedProfileType"); // 'author' or 'association'

                console.log("📋 Enhanced session storage contents:", {
                    savedPath: savedPath,
                    savedFile: savedFile,
                    savedPathFile: savedPathFile,
                    savedMode: savedMode, // From existing localStorage system
                    savedProfile: savedProfile,
                    savedProfileType: savedProfileType,
                    currentLoginStatus: <?php echo json_encode(isset($_SESSION['user_email'])); ?>,
                    currentAuthorMode: <?php echo json_encode(isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode']); ?>,
                    untitledName: "<?php echo $untitledName ?>"
                });

                if (savedPath && savedFile && savedPathFile && savedFile !== "<?php echo $untitledName ?>") {
                    console.log("✅ Found previous editing session - validating restoration conditions:", {
                        path: savedPath,
                        file: savedFile,
                        pathFile: savedPathFile,
                        savedMode: savedMode,
                        savedProfile: savedProfile
                    });

                    // 🆕 ENHANCED: Validate Author mode access before restoration
                    const isCurrentlyLoggedIn = <?php echo json_encode(isset($_SESSION['user_email'])); ?>;
                    const wasInAuthorMode = savedMode === 'true' || savedMode === true;
                    const hasAuthorAccess = <?php echo json_encode(isset($_SESSION['author_id']) && !empty($_SESSION['author_id'])); ?>;

                    // Check if Author mode restoration is valid
                    if (wasInAuthorMode && (!isCurrentlyLoggedIn || !hasAuthorAccess)) {
                        console.log("⚠️ Cannot restore Author mode - user not logged in or lacks author access");
                        console.log("🔄 Clearing Author mode restoration data and defaulting to Normal mode");

                        // Clear Author mode restoration data but preserve document if it's accessible in Normal mode
                        // Note: Don't clear localStorage.isAuthorMode - that's managed by the existing system
                        sessionStorage.removeItem("savedProfile");
                        sessionStorage.removeItem("savedProfileType");

                        // If document was in Author mode, it likely won't be accessible in Normal mode
                        if (savedPathFile.includes('/authorfiles/') || savedPathFile.includes('/templates/')) {
                            console.log("📝 Document was in Author workspace - clearing document restoration data");
                            sessionStorage.removeItem("currentPath");
                            sessionStorage.removeItem("currentFile");
                            sessionStorage.removeItem("currentPathFile");
                            console.log("✅ Restoration check completed - no valid restoration possible");
                            return;
                        }
                    }

                    // Check if the file still exists
                    const assn_ID = getAssnID();
                    try {
                        const formData = new FormData();
                        formData.append("action", "openFile");
                        formData.append("assn_ID", assn_ID);
                        formData.append("pathFile", savedPathFile);

                        const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                            method: "POST",
                            body: formData,
                        });

                        if (response.ok) {
                            const result = await response.json();
                            if (!result.error) {
                                // File exists and can be opened - restore the editing session
                                // Extract the correct directory path from the file path
                                const correctDirectoryPath = savedPathFile.substring(0, savedPathFile.lastIndexOf('/') + 1);
                                updateFileState(correctDirectoryPath, savedFile, savedPathFile);

                                // Load the file content into the editor
                                if (theEditor) {
                                    // Set up editor for the restored file - use the correct directory path
                                    const directoryPath = correctDirectoryPath;
                                    theEditor.settings.imagePath = directoryPath;
                                    sessionStorage.setItem("userArea", "docs_factory/userfiles/" + assn_ID + "/");

                                    // Apply base path for relative images
                                    setEditorBasePath(theEditor, directoryPath);

                                    // Load content without triggering change event
                                    if (editorChangeListener) {
                                        theEditor.off("change", editorChangeListener);
                                    }

                                    theEditor.setValue(result.content || "");

                                    // Re-attach change listener
                                    if (editorChangeListener) {
                                        theEditor.on("change", editorChangeListener);
                                    }

                                    // Reset change flag since we just loaded
                                    isDocumentChanged = false;

                                    console.log("🎉 Document successfully restored:", savedFile);

                                    // 🆕 ENHANCED: Restore Author mode and profile if valid
                                    if (wasInAuthorMode && isCurrentlyLoggedIn && hasAuthorAccess) {
                                        console.log("🔄 Restoring Author mode and profile...");

                                        // Activate Author mode if not already active
                                        if (!<?php echo json_encode(isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode']); ?>) {
                                            console.log("🔧 Activating Author mode...");
                                            // Trigger Author mode activation
                                            if (typeof window.activateAuthorMode === 'function') {
                                                window.activateAuthorMode();
                                            }
                                        }



                                        console.log("✅ Author mode restoration completed");
                                    }

                                    // Restore profile by actually loading the saved profile data
                                    if (savedProfile && savedProfileType) {
                                        console.log(`🎭 Restoring ${savedProfileType} profile:`, savedProfile);
                                        console.log('🔍 Current sessionStorage contents:', {
                                            savedProfile: sessionStorage.getItem("savedProfile"),
                                            savedProfileType: sessionStorage.getItem("savedProfileType"),
                                            currentPath: sessionStorage.getItem("currentPath"),
                                            currentFile: sessionStorage.getItem("currentFile")
                                        });

                                        setTimeout(() => {
                                            try {
                                                if (savedProfileType === 'author_test' || savedProfileType === 'association_test') {
                                                    // Actually load the test profile data
                                                    if (typeof loadTestProfile === 'function') {
                                                        console.log("🔄 Loading test profile:", savedProfile);
                                                        loadTestProfile(savedProfile);

                                                        // Profile restoration now happens automatically in populateProfileDropdown()
                                                        console.log("✅ Profile will be restored when dropdown is populated with available profiles");
                                                    } else {
                                                        console.warn("❌ loadTestProfile function not available");
                                                    }
                                                } else if (savedProfileType === 'association') {
                                                    // For association profiles, the data should already be loaded from normal restoration
                                                    console.log("🔄 Association profile data should be restored from normal document restoration");
                                                }
                                                console.log("✅ Profile restoration completed");
                                            } catch (e) {
                                                console.error("❌ Profile restoration error:", e);
                                            }
                                        }, 2000); // Allow time for document restoration to complete first
                                    }

                                    // Show a more prominent notification that the document was restored
                                    const showRestoreNotification = () => {
                                        const showCurrentFileElement = document.getElementById("showCurrentFile");
                                        if (showCurrentFileElement) {
                                            // Make the restoration notification more prominent
                                            const originalColor = showCurrentFileElement.style.color;
                                            const originalBackground = showCurrentFileElement.style.backgroundColor;
                                            const originalPadding = showCurrentFileElement.style.padding;

                                            // More prominent styling
                                            showCurrentFileElement.style.color = '#155724'; // Darker green for better contrast
                                            showCurrentFileElement.style.backgroundColor = '#d4edda'; // Light green background
                                            showCurrentFileElement.style.fontWeight = 'bold';
                                            showCurrentFileElement.style.padding = '2px 6px';
                                            showCurrentFileElement.style.borderRadius = '3px';
                                            showCurrentFileElement.style.transition = 'all 0.3s ease';

                                            // Add a "restored" indicator
                                            const originalText = showCurrentFileElement.innerHTML;
                                            showCurrentFileElement.innerHTML = '📄 ' + originalText + ' (restored)';

                                            setTimeout(() => {
                                                // Restore original styling
                                                showCurrentFileElement.style.color = originalColor;
                                                showCurrentFileElement.style.backgroundColor = originalBackground;
                                                showCurrentFileElement.style.fontWeight = 'normal';
                                                showCurrentFileElement.style.padding = originalPadding;
                                                showCurrentFileElement.style.borderRadius = '';
                                                showCurrentFileElement.innerHTML = originalText;
                                            }, 4000); // Show for 4 seconds

                                            console.log("✅ Restoration notification displayed for:", savedFile);
                                        } else {
                                            console.warn("⚠️ Could not display restoration notification - showCurrentFile element not found");
                                            // Fallback: Show a temporary toast notification
                                            const toast = document.createElement('div');
                                            toast.style.cssText = `
                                                position: fixed; 
                                                top: 20px; 
                                                right: 20px; 
                                                background: #d4edda; 
                                                color: #155724; 
                                                padding: 10px 15px; 
                                                border-radius: 5px; 
                                                box-shadow: 0 2px 10px rgba(0,0,0,0.3); 
                                                z-index: 10000; 
                                                font-weight: bold;
                                                transition: opacity 0.3s ease;
                                            `;
                                            toast.innerHTML = '📄 Document restored: ' + savedFile;
                                            document.body.appendChild(toast);

                                            setTimeout(() => {
                                                toast.style.opacity = '0';
                                                setTimeout(() => toast.remove(), 300);
                                            }, 4000);

                                            console.log("✅ Fallback restoration toast displayed for:", savedFile);
                                        }
                                    };

                                    // Wait a moment for DOM to be ready, then show notification
                                    setTimeout(showRestoreNotification, 100);

                                    // Activate edit page and refresh editor without dialog
                                    setTimeout(() => {
                                        // Refresh editor after restore
                                        refreshEditorAfterRestore();

                                        // Dispatch custom event to activate the edit page
                                        const activateEditEvent = new CustomEvent('activateEditPage', {
                                            detail: {
                                                source: 'documentRestore'
                                            }
                                        });
                                        document.dispatchEvent(activateEditEvent);
                                    }, 500); // Small delay to ensure editor is fully ready

                                    return true;
                                }
                            }
                        }
                    } catch (error) {
                        console.log("⚠️ File restoration failed - file may no longer exist:", error);
                    }

                    // File doesn't exist or couldn't be opened - clear the session
                    console.log("🧹 Clearing stale session storage...");
                    sessionStorage.removeItem("currentPath");
                    sessionStorage.removeItem("currentFile");
                    sessionStorage.removeItem("currentPathFile");

                    // Reset to documents directory
                    updateFileState(getCurrentAreaSegment(), "<?php echo $untitledName ?>", null);
                } else {
                    if (!savedPath && !savedFile && !savedPathFile) {
                        console.log("ℹ️ No previous editing session found - no documents were opened in this browser session");
                    } else if (!savedFile || savedFile === "<?php echo $untitledName ?>") {
                        console.log("ℹ️ Previous session was editing an untitled document - cannot restore unsaved content");
                    } else {
                        console.log("ℹ️ Incomplete session data found - cannot restore:", {
                            savedPath: !!savedPath,
                            savedFile: !!savedFile,
                            savedPathFile: !!savedPathFile
                        });
                    }
                }

                // 🆕 ENHANCED: Always attempt to restore profile selection (regardless of document restoration)
                // This ensures test profiles and other profile selections are restored even when no document was being edited
                if (savedProfile && savedProfileType) {
                    console.log(`🎭 Attempting standalone profile restoration - ${savedProfileType}:`, savedProfile);

                    // Use setTimeout to ensure DOM elements are available, with retry logic
                    const attemptProfileRestore = (attempt = 1, maxAttempts = 5) => {
                        setTimeout(() => {
                            try {
                                if (savedProfileType === 'author_test' || savedProfileType === 'association_test') {
                                    // Restore test profile selection (works in both modes)
                                    const testProfileSelect = document.getElementById('testProfileSelect');
                                    if (testProfileSelect) {
                                        // Check if dropdown has options loaded
                                        if (testProfileSelect.options.length > 1) {
                                            testProfileSelect.value = savedProfile;
                                            testProfileSelect.dispatchEvent(new Event('change'));
                                            console.log("🔄 Standalone test profile restored:", savedProfile);
                                        } else if (attempt < maxAttempts) {
                                            console.log(`⏳ Test profile dropdown not yet loaded (attempt ${attempt}), retrying...`);
                                            attemptProfileRestore(attempt + 1, maxAttempts);
                                            return;
                                        } else {
                                            console.warn("⚠️ Test profile dropdown options not loaded after all attempts");
                                        }
                                    } else if (attempt < maxAttempts) {
                                        console.log(`⏳ Test profile dropdown not found (attempt ${attempt}), retrying...`);
                                        attemptProfileRestore(attempt + 1, maxAttempts);
                                        return;
                                    } else {
                                        console.warn("⚠️ Test profile dropdown not found after all attempts");
                                    }
                                } else if (savedProfileType === 'author') {
                                    // Only restore author profile if in Author mode
                                    if (localStorage.getItem('isAuthorMode') === 'true') {
                                        const authorSelect = document.querySelector('select[name="author_id"]');
                                        if (authorSelect) {
                                            authorSelect.value = savedProfile;
                                            authorSelect.dispatchEvent(new Event('change'));
                                            console.log("🔄 Standalone author profile restored:", savedProfile);
                                        } else {
                                            console.warn("⚠️ Author profile dropdown not found for restoration");
                                        }
                                    }
                                } else if (savedProfileType === 'association') {
                                    // Only restore association profile if NOT in Author mode
                                    if (localStorage.getItem('isAuthorMode') !== 'true') {
                                        const profileSelect = document.querySelector('select[name="selectedProfile"]');
                                        if (profileSelect) {
                                            profileSelect.value = savedProfile;
                                            profileSelect.dispatchEvent(new Event('change'));
                                            console.log("🔄 Standalone association profile restored:", savedProfile);
                                        } else {
                                            console.warn("⚠️ Association profile dropdown not found for restoration");
                                        }
                                    }
                                }
                            } catch (e) {
                                console.warn("⚠️ Standalone profile restoration error:", e);
                            }
                        }, 500 * attempt); // Progressive delay based on attempt number
                    };

                    attemptProfileRestore();
                }

                return false;
            } catch (e) {
                console.error("❌ Error during document restoration:", e);
                // Clear potentially corrupted session storage
                console.log("🧹 Clearing potentially corrupted session storage...");
                sessionStorage.removeItem("currentPath");
                sessionStorage.removeItem("currentFile");
                sessionStorage.removeItem("currentPathFile");
                return false;
            } finally {
                console.log("✅ Document restoration check completed.");
            }
        }

        // Function to refresh editor after document restore dialog is closed
        function refreshEditorAfterRestore() {
            setTimeout(() => {
                if (theEditor) {
                    // Force a complete editor refresh and resize
                    if (typeof theEditor.refresh === 'function') {
                        theEditor.refresh();
                    }

                    // Trigger resize to force layout recalculation (like window resize does)
                    if (typeof theEditor.resize === 'function') {
                        theEditor.resize();
                    }

                    // If the editor has a CodeMirror instance, refresh that too
                    if (theEditor.cm && typeof theEditor.cm.refresh === 'function') {
                        theEditor.cm.refresh();
                    }
                }

                // Trigger a manual change event to update HTML preview
                if (editorChangeListener) {
                    editorChangeListener();
                }
            }, 100); // Short delay to ensure dialog is fully closed
        } // Helper function to update file state consistently across all storage locations
        function updateFileState(newPath, newFile, newPathFile) {
            console.log("📁 updateFileState called:", {
                newPath: newPath,
                newFile: newFile,
                newPathFile: newPathFile
            });

            try {
                // Update global variables
                currentPath = newPath || "";
                currentFile = newFile || "<?php echo $untitledName ?>";

                // Clean any problematic characters from the path file
                if (newPathFile) {
                    // Remove hash characters and anything after them
                    newPathFile = newPathFile.replace(/#.*$/, '');
                    // Remove any trailing whitespace
                    newPathFile = newPathFile.trim();
                    // Remove any trailing slashes if it's not a directory
                    if (newPathFile.endsWith('/') && newPathFile.includes('.')) {
                        newPathFile = newPathFile.replace(/\/+$/, '');
                    }
                }
                currentPathFile = newPathFile || null;

                // Update sessionStorage
                if (newPath) {
                    sessionStorage.setItem("currentPath", newPath);
                } else {
                    sessionStorage.removeItem("currentPath");
                }

                if (newFile && newFile !== "<?php echo $untitledName ?>") {
                    sessionStorage.setItem("currentFile", newFile);
                } else {
                    sessionStorage.removeItem("currentFile");
                }

                if (newPathFile) {
                    sessionStorage.setItem("currentPathFile", newPathFile);
                    console.log("💾 Session storage updated - document can now be restored on reload:", newFile);

                    // 🆕 ENHANCED: Save restoration state including profile
                    saveRestorationState();
                } else {
                    sessionStorage.removeItem("currentPathFile");
                    // Clear restoration state when no file is open
                    // Note: Don't clear localStorage.isAuthorMode - that's managed by the existing system
                    sessionStorage.removeItem("savedProfile");
                    sessionStorage.removeItem("savedProfileType");
                }

                // Update the displayed file name
                const showCurrentFileElement = document.getElementById("showCurrentFile");
                if (showCurrentFileElement) {
                    showCurrentFileElement.innerHTML = currentFile;
                }

                // Clear last saved timestamp when switching files (since we don't know when the loaded file was last saved)
                if (newFile && newFile !== "<?php echo $untitledName ?>") {
                    // For a real file, we don't have save timestamp info, so clear it
                    lastSavedTimestamp = null;
                } else {
                    // For untitled files, also clear it
                    lastSavedTimestamp = null;
                }
                updateLastSavedDisplay();

            } catch (e) {
                console.error("Error updating file state:", e);
            }
        }

        /**
         * 🆕 ENHANCED: Clear all restoration data (used on logout or user switch)
         */
        function clearRestorationState() {
            console.log("🧹 Clearing all restoration data");
            sessionStorage.removeItem("currentPath");
            sessionStorage.removeItem("currentFile");
            sessionStorage.removeItem("currentPathFile");
            // Note: Don't clear localStorage.isAuthorMode - that's managed by the existing system
            sessionStorage.removeItem("savedProfile");
            sessionStorage.removeItem("savedProfileType");
            console.log("✅ Restoration data cleared");
        }

        /**
         * 🆕 ENHANCED: Set up event listeners for restoration state updates
         */
        function setupRestorationStateListeners() {
            // Profile saving is now handled automatically by hooks in loadTestProfile() and assignFields()
            // No need to search for non-existent dropdown elements
            console.log("🎧 Restoration state listeners setup - relying on profile loading hooks");
        }

        // Custom image dialog handler for Editor.md toolbar
        function handleCustomImageDialog(cm, cursor, selection) {
            // Check if we're editing a markdown file
            if (!isEditingMarkdownFile()) {
                showAlert("You must be editing a saved markdown document to insert an image. Current file: " + (currentFile || "none"), 'Image Insertion Error', 'warning');
                imageDialogInProgress = false; // Reset flag
                return;
            }

            // Check if we're in a project folder
            if (!isInProjectFolder()) {
                alert("You must be editing a document within a project folder to insert an image. Current path: " + (currentPath || "none"));
                imageDialogInProgress = false; // Reset flag
                return;
            }

            // Store the CodeMirror instance and cursor position for later use
            if (cm && cursor && selection) {
                window.imageDialogCodeMirror = cm;
                window.imageDialogCursor = cursor;
                window.imageDialogSelection = selection;
            } else if (theEditor) {
                // Called from menu - get current editor state
                window.imageDialogCodeMirror = theEditor.cm;
                window.imageDialogCursor = theEditor.cm.getCursor();
                window.imageDialogSelection = theEditor.cm.getSelection();
            }

            // Show image selection dialog
            showImageSelectionDialog();
        }

        // Show the image selection dialog for project folders
        async function showImageSelectionDialog() {
            try {
                // Wait for HOA_CONFIG to be ready before proceeding
                if (!window.HOA_CONFIG_READY) {
                    console.log("⏳ Waiting for HOA_CONFIG to be ready...");
                    let attempts = 0;
                    while (!window.HOA_CONFIG_READY && attempts < 50) { // Wait up to 5 seconds
                        await new Promise(resolve => setTimeout(resolve, 100));
                        attempts++;
                    }
                    if (!window.HOA_CONFIG_READY) {
                        console.error("🚨 TIMEOUT: HOA_CONFIG never became ready");
                        throw new Error("HOA_CONFIG initialization timeout");
                    }
                    console.log("✅ HOA_CONFIG is now ready, proceeding with image dialog");
                }

                // 🚀 NEW: Use reliable server-side API for path determination
                const currentPath = sessionStorage.getItem("currentPath") || "";
                const currentPathFile = sessionStorage.getItem("currentPathFile") || "";

                // Determine current path for API call
                let pathForAPI = currentPath;
                if (currentPathFile && currentPathFile.includes('/')) {
                    pathForAPI = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                }

                // Call server-side API for reliable path determination
                if (!window.HOA_CONFIG?.url_base) {
                    console.error("🚨 CRITICAL: HOA_CONFIG.url_base is not available when image API is called");
                    throw new Error("HOA_CONFIG.url_base is not initialized - cannot determine API URL");
                }

                const assn_ID = getAssnID();
                const apiUrl = `${window.HOA_CONFIG.url_base}docs_factory/utilities/get_image_path.php?current_path=${encodeURIComponent(pathForAPI)}&assn_ID=${encodeURIComponent(assn_ID)}`;
                console.log("🔍 Calling image path API:", apiUrl);

                const response = await fetch(apiUrl, {
                    method: 'GET',
                    credentials: 'same-origin' // Include session cookies
                });

                if (!response.ok) {
                    throw new Error(`Server error: ${response.status} ${response.statusText}`);
                }

                const pathData = await response.json();
                console.log("📁 Server path response:", pathData);

                if (!pathData.success) {
                    throw new Error(pathData.error || "Failed to determine image path");
                }

                // assn_ID already declared above
                const imagesPath = pathData.images_path;

                console.log("✅ Using reliable server path:", imagesPath);

                // Try to get the file list for the images-md directory
                // If it doesn't exist, create it first
                let fileList;
                try {
                    fileList = await getFileList(assn_ID, imagesPath);
                } catch (error) {
                    console.log("images-md directory doesn't exist, creating it...");

                    // Create the images-md directory
                    // Extract project path from imagesPath for directory creation
                    const projectPath = imagesPath.replace(/images-md\/?$/, '');
                    try {
                        const createResult = await makeNewFolder(assn_ID, projectPath, 'images-md');
                        if (createResult && createResult.success) {
                            // Now try to get the file list again
                            fileList = await getFileList(assn_ID, imagesPath);
                        } else {
                            throw new Error("Failed to create 'images-md' directory: " + (createResult?.error || "Unknown error"));
                        }
                    } catch (createError) {
                        console.error("Error creating 'images-md' directory:", createError);
                        alert("Could not create 'images-md' directory: " + createError.message);
                        return;
                    }
                }

                // Filter to only show image files
                const imageFiles = fileList.files ? fileList.files.filter(file =>
                    !file.name.startsWith('.') && isImageFile(file.name)
                ) : [];

                // Build the dialog HTML
                let dialogHTML = `
                    <div style="margin: 20px;">
                        <div style="margin-bottom: 15px; font-style: italic; color: <?php echo $color_inactive; ?>;">
                            If desired image is not listed, click "Upload Image".
                        </div>
                `;

                if (imageFiles.length > 0) {
                    dialogHTML += `
                        <div style="border: 1px solid #ccc; border-radius: 4px; max-height: 300px; overflow-y: auto; padding: 10px;">
                            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px;">
                    `;

                    imageFiles.forEach((file, index) => {
                        const imagePath = imagesPath + file.name;
                        const relativePath = 'images-md/' + file.name;
                        // Construct the proper URL for file_functions.php to serve the image
                        const assn_ID = getAssnID(); // Get assn_ID dynamically
                        const imageUrl = `${window.HOA_CONFIG.url_path_file_utils}?action=getFile&assn_ID=${encodeURIComponent(assn_ID)}&path=${encodeURIComponent(imagePath)}`;

                        dialogHTML += `
                            <div style="text-align: center; cursor: pointer; padding: 8px; border: 2px solid transparent; border-radius: 4px; transition: border-color 0.2s;" 
                                 onclick="selectImageFile('${relativePath}', '${file.name}', this)" 
                                 class="image-selection-item">
                                <img src="${imageUrl}" 
                                     style="width: 100px; height: 60px; object-fit: contain; border-radius: 3px;" 
                                     onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"
                                     >
                                <div style="display: none; width: 100px; height: 60px; background: #f0f0f0; border-radius: 3px; 
                                           align-items: center; justify-content: center; font-size: 12px; color: <?php echo $color_inactive; ?>;">
                                    Image
                                </div>
                                <div style="font-size: 11px; margin-top: 4px; word-break: break-word;">${file.name}</div>
                            </div>
                        `;
                    });

                    dialogHTML += `
                            </div>
                        </div>
                    `;
                } else {
                    dialogHTML += `
                        <div style="text-align: center; padding: 40px; color: <?php echo $color_inactive; ?>; border: 1px solid #ddd; border-radius: 4px;">
                            No images found in images-md folder.<br>
                            Click "Upload Image" to add images.
                        </div>
                    `;
                }

                dialogHTML += `</div>`;

                // Show the dialog as non-modal to allow users to display more images
                showDialog({
                    modal: false,
                    title: "Select Image to Insert",
                    dialogMsg: dialogHTML,
                    rightButtons: [{
                        class: "dialog-button",
                        text: "Cancel",
                        onClick: "closeImageDialog(event)"
                    }, {
                        class: "dialog-button button-default",
                        text: "Upload Image",
                        onClick: "handleImageUploadFromSelection(event)"
                    }]
                });

            } catch (error) {
                console.error("Error showing image selection dialog:", error);
                alert("Error loading images: " + error.message);
                imageDialogInProgress = false; // Reset flag on error
            }
        }

        // Handle image file selection from the grid
        function selectImageFile(relativePath, fileName, element) {
            // Remove selection from other items
            document.querySelectorAll('.image-selection-item').forEach(item => {
                item.style.borderColor = 'transparent';
            });

            // Highlight selected item
            element.style.borderColor = '#007bff';
            element.style.backgroundColor = '#f8f9fa';

            // Store selected image path
            window.selectedImagePath = relativePath;
            window.selectedImageName = fileName;

            // Insert the image immediately
            insertSelectedImage();
        }

        // Insert the selected image into the editor
        function insertSelectedImage() {
            try {
                if (!window.selectedImagePath || !window.imageDialogCodeMirror) {
                    console.error("Missing image path or editor reference");
                    return;
                }

                // Close the image selection dialog before opening the configuration dialog
                closeDialog();

                // Show image configuration dialog
                showImageConfigDialog(window.selectedImagePath, window.selectedImageName)
                    .then(config => {
                        if (config) {
                            // User confirmed insertion with configuration
                            const imageMarkdown = buildImageMarkdown(config);
                            insertImageWithProperPlacement(window.imageDialogCodeMirror, imageMarkdown);

                            // Clean up global variables to prevent retriggering
                            window.selectedImagePath = null;
                            window.selectedImageName = null;
                            window.imageDialogCodeMirror = null;
                            window.imageDialogCursor = null;
                            window.imageDialogSelection = null;

                            // Reset the image dialog flag
                            imageDialogInProgress = false;

                            closeDialog();

                            // Restore focus to the editor after insertion
                            setTimeout(() => {
                                if (theEditor && theEditor.focus) {
                                    theEditor.focus();
                                }
                            }, 100);
                        } else {
                            // User cancelled - reset flag
                            imageDialogInProgress = false;
                        }
                    })
                    .catch(error => {
                        console.error("Error in image configuration:", error);
                        alert("Error configuring image: " + error.message);
                        // Reset flag on error
                        imageDialogInProgress = false;
                    });

            } catch (error) {
                console.error("Error inserting image:", error);
                alert("Error inserting image: " + error.message);
                // Reset flag on error
                imageDialogInProgress = false;
            }
        }

        // Smart image insertion with proper placement for Pandoc/Lua filter compatibility
        function insertImageWithProperPlacement(editor, imageMarkdown) {
            const doc = editor.getDoc();
            const cursor = doc.getCursor();
            const currentLine = cursor.line;
            const currentCol = cursor.ch;

            // Get the current line content
            const currentLineText = doc.getLine(currentLine);

            // Check if cursor is in the middle of a paragraph (non-empty line with content)
            const isInParagraph = currentLineText.trim().length > 0 && currentCol < currentLineText.length;
            const isAtLineEnd = currentCol >= currentLineText.length;
            const isAtLineStart = currentCol === 0;

            let insertionPoint = cursor;
            let prefix = '';
            let suffix = '';

            if (isInParagraph && !isAtLineEnd && !isAtLineStart) {
                // Cursor is in the middle of a paragraph - need to find best insertion point
                const totalLines = doc.lineCount();

                // Look backward to find the start of current paragraph
                let paragraphStart = currentLine;
                while (paragraphStart > 0) {
                    const prevLine = doc.getLine(paragraphStart - 1);
                    if (prevLine.trim() === '') {
                        break; // Found blank line, current paragraphStart is correct
                    }
                    paragraphStart--;
                }

                // Look forward to find the end of current paragraph
                let paragraphEnd = currentLine;
                while (paragraphEnd < totalLines - 1) {
                    const nextLine = doc.getLine(paragraphEnd + 1);
                    if (nextLine.trim() === '') {
                        break; // Found blank line, current paragraphEnd is correct
                    }
                    paragraphEnd++;
                }

                // Calculate distances to paragraph boundaries
                const distanceToStart = currentLine - paragraphStart;
                const distanceToEnd = paragraphEnd - currentLine;

                if (distanceToStart <= distanceToEnd) {
                    // Insert before paragraph
                    insertionPoint = {
                        line: paragraphStart,
                        ch: 0
                    };

                    // Check if we need a blank line before the image
                    const prevLineNum = paragraphStart - 1;
                    if (prevLineNum >= 0) {
                        const prevLine = doc.getLine(prevLineNum);
                        if (prevLine.trim() !== '') {
                            prefix = '\n'; // Add single blank line before image
                        }
                    }

                    // Image should be followed by its own newline, then the paragraph (no blank line)
                    suffix = '\n';
                } else {
                    // Insert after paragraph
                    insertionPoint = {
                        line: paragraphEnd,
                        ch: doc.getLine(paragraphEnd).length
                    };

                    // Image should be preceded by single blank line
                    prefix = '\n\n';

                    // Check if we need to manage spacing after the image
                    const nextLineNum = paragraphEnd + 1;
                    if (nextLineNum < totalLines) {
                        const nextLine = doc.getLine(nextLineNum);
                        if (nextLine.trim() !== '') {
                            // There's content after, ensure proper spacing
                            suffix = '\n';
                        } else {
                            // There's already a blank line or end of document
                            suffix = '\n';
                        }
                    } else {
                        // End of document
                        suffix = '\n';
                    }
                }
            } else {
                // Cursor is at line boundary or in empty line - use current position with spacing adjustments
                if (isAtLineStart && currentLineText.trim() === '') {
                    // Cursor is at the start of an empty line - good position for image
                    insertionPoint = cursor;
                } else if (isAtLineEnd) {
                    // Cursor is at the end of a line
                    insertionPoint = cursor;
                    prefix = '\n';
                } else {
                    // Cursor is at the start of a non-empty line
                    insertionPoint = cursor;
                }

                // Ensure proper spacing around the image
                const prevLineNum = currentLine - 1;
                const nextLineNum = currentLine + 1;
                const totalLines = doc.lineCount();

                // Check line before
                if (prevLineNum >= 0) {
                    const prevLine = doc.getLine(prevLineNum);
                    if (prevLine.trim() !== '' && !prefix.includes('\n')) {
                        prefix = '\n' + prefix; // Add blank line before image
                    }
                }

                // Check line after
                if (nextLineNum < totalLines) {
                    const nextLine = doc.getLine(nextLineNum);
                    if (nextLine.trim() !== '') {
                        suffix = '\n'; // Image gets its own line, immediately followed by content
                    } else {
                        suffix = '\n'; // Standard newline
                    }
                } else {
                    suffix = '\n'; // End of document
                }
            }

            // Perform the insertion
            doc.setCursor(insertionPoint);
            const finalMarkdown = prefix + imageMarkdown + suffix;
            doc.replaceSelection(finalMarkdown);

            // Position cursor after the inserted image
            const newCursor = doc.getCursor();
            doc.setCursor({
                line: newCursor.line,
                ch: newCursor.ch
            });
        }

        // Handle upload from image selection dialog
        async function handleImageUploadFromSelection(event) {
            event.preventDefault();
            closeDialog();

            // Wait for HOA_CONFIG to be ready before proceeding
            if (!window.HOA_CONFIG_READY) {
                console.log("⏳ Waiting for HOA_CONFIG to be ready (upload)...");
                let attempts = 0;
                while (!window.HOA_CONFIG_READY && attempts < 50) { // Wait up to 5 seconds
                    await new Promise(resolve => setTimeout(resolve, 100));
                    attempts++;
                }
                if (!window.HOA_CONFIG_READY) {
                    console.error("🚨 TIMEOUT: HOA_CONFIG never became ready (upload)");
                    throw new Error("HOA_CONFIG initialization timeout");
                }
                console.log("✅ HOA_CONFIG is now ready, proceeding with upload");
            }

            // Create file input for image upload
            const fileInput = document.createElement('input');
            fileInput.type = 'file';
            fileInput.accept = 'image/*';
            fileInput.multiple = false;

            fileInput.onchange = async function(e) {
                const file = e.target.files[0];
                if (file) {
                    try {
                        // Validate file type
                        if (!isImageFile(file.name)) {
                            alert("Please select a valid image file.");
                            return;
                        }

                        const assn_ID = getAssnID();

                        // 🚀 NEW: Use reliable server-side API for path determination
                        const currentPath = sessionStorage.getItem("currentPath") || "";
                        const currentPathFile = sessionStorage.getItem("currentPathFile") || "";

                        // Determine current path for API call
                        let pathForAPI = currentPath;
                        if (currentPathFile && currentPathFile.includes('/')) {
                            pathForAPI = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                        }

                        // Call server-side API for reliable path determination
                        if (!window.HOA_CONFIG?.url_base) {
                            console.error("🚨 CRITICAL: HOA_CONFIG.url_base is not available when upload image API is called");
                            throw new Error("HOA_CONFIG.url_base is not initialized - cannot determine API URL");
                        }

                        const assn_ID_upload = getAssnID();
                        const apiUrl = `${window.HOA_CONFIG.url_base}docs_factory/utilities/get_image_path.php?current_path=${encodeURIComponent(pathForAPI)}&assn_ID=${encodeURIComponent(assn_ID_upload)}`;
                        console.log("🔍 Calling image path API for upload:", apiUrl);

                        const response = await fetch(apiUrl, {
                            method: 'GET',
                            credentials: 'same-origin' // Include session cookies
                        });

                        if (!response.ok) {
                            throw new Error(`Server error: ${response.status} ${response.statusText}`);
                        }

                        const pathData = await response.json();
                        console.log("📁 Server path response for upload:", pathData);

                        if (!pathData.success) {
                            throw new Error(pathData.error || "Failed to determine image path");
                        }

                        // Extract project path from the reliable API response
                        const projectPath = pathData.images_path.replace(/images-md\/?$/, '');
                        console.log("✅ Using reliable server project path for upload:", projectPath);

                        // Ensure images-md directory exists and upload
                        const result = await uploadFileToImagesFolder(file, assn_ID, projectPath);

                        if (result.success) {
                            // Set the uploaded image as selected and insert it
                            window.selectedImagePath = 'images-md/' + file.name;
                            window.selectedImageName = file.name;
                            insertSelectedImage();
                        } else {
                            alert("Failed to upload image: " + (result.error || "Unknown error"));
                        }

                    } catch (error) {
                        console.error("Error uploading image:", error);
                        alert("Error uploading image: " + error.message);
                    }
                }
            };

            // Trigger file selection
            fileInput.click();
        }

        // Global flag to prevent multiple image dialogs
        var imageDialogInProgress = false;

        // Custom close function for image dialogs that resets the flag
        function closeImageDialog(event) {
            imageDialogInProgress = false;
            closeDialog(event);
        }

        // Handler for Insert Image from File menu
        function handleInsertImageFromMenu() {
            if (imageDialogInProgress) {
                return;
            }

            if (!theEditor) {
                console.error("Editor not available");
                showAlert("Editor is not ready. Please try again.", 'Editor Error', 'warning');
                return;
            }

            // Set flag to prevent multiple triggers
            imageDialogInProgress = true;

            // Use the same image selection logic as the toolbar button
            handleCustomImageDialog(theEditor.cm, theEditor.cm.getCursor(), theEditor.cm.getSelection());
        }

        // Function to update the last saved timestamp display
        function updateLastSavedDisplay() {
            const showLastSavedElement = document.getElementById("showLastSaved");
            if (showLastSavedElement) {
                if (lastSavedTimestamp) {
                    const now = new Date();
                    const saved = new Date(lastSavedTimestamp);
                    const diffMinutes = Math.floor((now - saved) / (1000 * 60));

                    let timeText;
                    if (diffMinutes < 1) {
                        timeText = "just now";
                    } else if (diffMinutes < 60) {
                        timeText = `${diffMinutes} minute${diffMinutes === 1 ? '' : 's'} ago`;
                    } else {
                        const diffHours = Math.floor(diffMinutes / 60);
                        if (diffHours < 24) {
                            timeText = `${diffHours} hour${diffHours === 1 ? '' : 's'} ago`;
                        } else {
                            // Show actual date/time for older saves
                            timeText = saved.toLocaleDateString() + ' ' + saved.toLocaleTimeString([], {
                                hour: '2-digit',
                                minute: '2-digit'
                            });
                        }
                    }

                    showLastSavedElement.innerHTML = `Last saved: ${timeText}`;
                } else {
                    showLastSavedElement.innerHTML = "";
                }
            }
        }

        function startAutoSave() {
            // Clear any existing timer first
            if (autoSaveTimerId) {
                clearInterval(autoSaveTimerId);
            }
            console.log(`Starting auto-save interval (${autoSaveInterval / 1000 / 60} minutes).`);
            autoSaveTimerId = setInterval(async () => {
                // Check conditions: changes exist AND file is not untitled/has a path
                if (isDocumentChanged && currentPathFile && currentFile !== "<?php echo $untitledName ?>") {
                    await saveFile(getAssnID()); // Use getAssnID() function to get the association ID
                    console.log("Auto-saved document with image preprocessing");
                } else {
                    console.log("Auto-save skipped - no changes or untitled document");
                }
            }, autoSaveInterval);

            // Also start a timer to update the "last saved" display every minute
            setInterval(() => {
                updateLastSavedDisplay();
            }, 60000); // Update every minute
        }

        // Open Word to Markdown Converter in a dialog
        function openWordConverter() {
            // Close the main file dropdown first
            const mainDropdown = document.querySelector('.file-menu .file-dropdown');
            if (mainDropdown) {
                mainDropdown.classList.remove('show');
            }

            // Close any existing dialogs to prevent duplicates
            closeDialog();

            // Create the Word converter dialog content
            const converterHTML = `
                <div style="padding: 20px;">
                    <!--<h4>Word Converter</h4>-->
                    <p>Import a .docx file and convert to Markdown. Handles most Word field code expressions</p>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Import .docx File:</label>
                        <input type="file" id="docxFileInput" accept=".docx" style="margin-bottom: 10px;">
                        <button onclick="importDocxFile()" class="dialog-button" style="margin-left: 10px;">Import DOCX</button>
                    </div>
                    
                    <!-- Collapsible Manual XML Section -->
                    <div style="margin-bottom: 15px;">
                        <button type="button" onclick="toggleManualXmlSection()" class="dialog-button" style="background: #f8f9fa; border: 1px solid #ddd; width: 100%; text-align: left; padding: 10px; margin-bottom: 10px;">
                            <span id="manualXmlToggleIcon">▶</span> Alternative - Paste Word XML (Manual Processing)
                        </button>
                        <div id="manualXmlSection" style="display: none; border: 1px solid #ddd; border-radius: 4px; padding: 15px; background: #f8f9fa;">
                            <textarea id="wordContent" style="width: 100%; height: 150px; padding: 10px; border: 1px solid #ccc; border-radius: 4px; margin-bottom: 10px;" placeholder="Paste Word document XML here for manual processing..."></textarea>
                            <button onclick="createMarkdownTemplate()" class="dialog-button" style="margin-right: 10px;">Create Markdown Template</button>
                        </div>
                    </div>
                    
                    <!-- Collapsible Intermediate Stage Section -->
                    <div style="margin-bottom: 15px;">
                        <button type="button" onclick="toggleIntermediateSection()" class="dialog-button" style="background: #f8f9fa; border: 1px solid #ddd; width: 100%; text-align: left; padding: 10px; margin-bottom: 10px;">
                            <span id="intermediateToggleIcon">▶</span> Intermediate Extraction Stage (Debug)
                        </button>
                        <div id="intermediateSection" style="display: none; border: 1px solid #ddd; border-radius: 4px; padding: 15px; background: #f8f9fa;">
                            <textarea id="convertedContent" style="width: 100%; height: 200px; padding: 10px; border: 1px solid #ccc; border-radius: 4px;" readonly placeholder="Field codes will appear here exactly as Word shows them with 'Show Field Codes' enabled..."></textarea>
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label for="javascriptContent" style="display: block; margin-bottom: 5px; font-weight: bold;">Markdown Template:</label>
                        <textarea id="javascriptContent" style="width: 100%; height: 200px; padding: 10px; border: 1px solid #ccc; border-radius: 4px;" readonly placeholder="Markdown template with JavaScript expressions will appear here..."></textarea>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <button onclick="copyToEditor()" class="dialog-button" style="margin-right: 10px;">Copy Template to Editor</button>
                        <button onclick="clearConverter()" class="dialog-button" style="margin-right: 10px;">Clear All</button>
                    </div>
                </div>
            `;

            // Show the converter dialog as non-modal
            showDialog({
                modal: false,
                title: 'Word Converter',
                dialogMsg: converterHTML,
                rightButtons: [{
                    class: 'dialog-button',
                    text: 'Close',
                    onClick: 'closeDialog()'
                }],
                width: '800px',
                maxHeight: '90vh'
            });

            // Add toggle functions for collapsible sections
            window.toggleManualXmlSection = function() {
                const section = document.getElementById('manualXmlSection');
                const icon = document.getElementById('manualXmlToggleIcon');
                if (section && icon) {
                    if (section.style.display === 'none') {
                        section.style.display = 'block';
                        icon.textContent = '▼';
                    } else {
                        section.style.display = 'none';
                        icon.textContent = '▶';
                    }
                }
            };

            window.toggleIntermediateSection = function() {
                const section = document.getElementById('intermediateSection');
                const icon = document.getElementById('intermediateToggleIcon');
                if (section && icon) {
                    if (section.style.display === 'none') {
                        section.style.display = 'block';
                        icon.textContent = '▼';
                    } else {
                        section.style.display = 'none';
                        icon.textContent = '▶';
                    }
                }
            };

            // Dialog creation complete
        }

        // Make Word Converter function globally accessible for Author Mode menu
        window.openWordConverter = openWordConverter;

        // Load the enhanced Word-to-Markdown converter
        let wordConverterClass = null;
        let fieldMappingData = null;

        // Load the WordToMarkdownConverter class and field mapping
        async function loadWordConverter() {
            if (wordConverterClass && fieldMappingData) {
                return {
                    converter: wordConverterClass,
                    fieldMapping: fieldMappingData
                };
            }

            try {
                // Load the converter script
                if (!window.WordToMarkdownConverter) {
                    const script = document.createElement('script');
                    script.src = '<?php echo $url_base . $docs_factory_segment; ?>utilities/word_to_markdown_converter.js';
                    document.head.appendChild(script);

                    // Wait for script to load
                    await new Promise((resolve, reject) => {
                        script.onload = resolve;
                        script.onerror = reject;
                        setTimeout(reject, 5000); // 5 second timeout
                    });
                }

                // Load field mapping CSV
                if (!fieldMappingData) {
                    const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : '<?php echo $_SESSION["author_id"] ?? "hoakit"; ?>';
                    const response = await fetch('<?php echo $url_base . $authorfiles_segment; ?>' + authorId + '/templates/dev_Directors Handbook/field_mapping.csv');
                    if (!response.ok) throw new Error('Failed to load field mapping');
                    fieldMappingData = await response.text();
                }

                // Create converter instance
                if (!wordConverterClass) {
                    wordConverterClass = new window.WordToMarkdownConverter(fieldMappingData);
                }

                console.log('✅ Enhanced Word converter loaded successfully');
                return {
                    converter: wordConverterClass,
                    fieldMapping: fieldMappingData
                };

            } catch (error) {
                console.error('❌ Failed to load enhanced Word converter:', error);
                throw error;
            }
        }

        // Word to Markdown converter functions
        function convertWordToMarkdown() {
            const wordContent = document.getElementById('wordContent');
            const convertedContent = document.getElementById('convertedContent');

            if (!wordContent || !convertedContent) {
                alert('Converter interface not found');
                return;
            }

            const input = wordContent.value;
            if (!input.trim()) {
                alert('Please paste some Word content or import a .docx file to extract field codes');
                return;
            }

            // Show unified progress bar for Step 1
            const progressResult = createUnifiedProgressBar();
            const progressContainer = progressResult.container;
            const progressFill = progressResult.fill;
            const progressText = progressResult.text;

            updateUnifiedProgress(10, 'Step 1: Extracting Word field codes...');

            // Check if input looks like Word XML - use server-side processing
            if (input.includes('<w:document') || input.includes('<' + '?xml')) {
                console.log('Processing Word XML via server-side processing...');

                // Create FormData for AJAX request
                const formData = new FormData();
                formData.append('action', 'convertWordXmlToFieldCodes');
                formData.append('xmlContent', input);

                // Make AJAX request to server-side processor
                fetch(window.HOA_CONFIG.url_path_file_utils, {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok: ' + response.status);
                        }
                        return response.json();
                    })
                    .then(data => {
                        updateUnifiedProgress(40, 'Step 1: Processing extracted field codes...');

                        console.log('Full server response:', data);
                        console.log('convertedContent element:', convertedContent);
                        console.log('convertedContent exists:', !!convertedContent);

                        if (data.success) {
                            updateUnifiedProgress(50, 'Step 1: Field codes extracted successfully!');

                            // Server returns 'content' field, not 'result'
                            const content = data.content || data.result || '';
                            console.log('Content to display:', content);
                            console.log('Content length:', content.length);

                            if (convertedContent) {
                                convertedContent.value = content;
                                console.log('Successfully set convertedContent.value');
                                console.log('convertedContent.value after setting:', convertedContent.value);
                            } else {
                                console.error('convertedContent element is null/undefined');
                                alert('UI Error: Cannot find output textarea element');
                            }

                            console.log('Server-side field codes extraction completed successfully');

                            // Log additional info if available
                            if (data.extractedFields && data.extractedFields.length > 0) {
                                console.log('Extracted fields:', data.extractedFields);
                            }
                            if (data.conversionLog && data.conversionLog.length > 0) {
                                console.log('Conversion log:', data.conversionLog);
                            }

                            updateUnifiedProgress(55, 'Preparing Step 2: JavaScript template conversion...');

                            // Automatically proceed to step 2: create Markdown template
                            setTimeout(() => {
                                console.log('Automatically proceeding to step 2: Creating Markdown template...');
                                createMarkdownTemplate();
                            }, 500);
                        } else {
                            console.error('Server error:', data.error);
                            alert('Error during field codes extraction: ' + (data.error || 'Unknown server error'));
                        }
                    })
                    .catch(error => {
                        updateUnifiedProgress(0, 'Error during field code extraction');
                        console.error('AJAX error:', error);
                        alert('Error during field codes extraction: ' + error.message);
                    });

            } else {
                // For non-XML content, use simplified client-side processing
                setTimeout(() => {
                    try {
                        console.log('Processing plain text with basic field extraction...');
                        let result = input;

                        // Look for common Word field patterns that might be in plain text
                        result = result.replace(/≪([^≫]+)≫/g, '{ MERGEFIELD $1 }');
                        result = result.replace(/«([^»]+)»/g, '{ MERGEFIELD $1 }');
                        result = result.replace(/\$\{([^}]+)\}/g, '{ MERGEFIELD $1 }');

                        hideUnifiedProgressBar();
                        convertedContent.value = result.trim();
                        console.log('Basic field codes extraction completed successfully');

                        // Automatically proceed to step 2: create Markdown template
                        setTimeout(() => {
                            console.log('Automatically proceeding to step 2: Creating Markdown template...');
                            createMarkdownTemplate();
                        }, 500);

                    } catch (error) {
                        hideUnifiedProgressBar();
                        console.error('Extraction error:', error);
                        alert('Error during field codes extraction: ' + error.message);
                    }
                }, 50);
            }
        }

        // Simple processing indicator functions using span element
        function showSimpleProcessingIndicator(message = 'Processing...') {
            // Remove any existing processing indicator
            hideSimpleProcessingIndicator();

            // Create simple span with processing gif
            const processingSpan = document.createElement('span');
            processingSpan.id = 'wordProcessingIndicator';
            processingSpan.style.cssText = `
                display: inline-block;
                padding: 10px 15px;
                background: #f8f9fa;
                border: 2px solid #007bff;
                border-radius: 6px;
                margin: 10px 0;
                font-weight: bold;
                color: #007bff;
            `;

            processingSpan.innerHTML = `
                <img src="<?php echo $url_path_kit_images ?>processing.gif" alt="Processing..." style="width: 20px; height: 20px; margin-right: 8px; vertical-align: middle;">
                ${message}
            `;

            // Insert the processing indicator above the converted content textarea
            const convertedContent = document.getElementById('convertedContent');
            if (convertedContent && convertedContent.parentNode) {
                convertedContent.parentNode.insertBefore(processingSpan, convertedContent);
            }

            console.log('Simple processing indicator shown');
        }

        function hideSimpleProcessingIndicator() {
            const existing = document.getElementById('wordProcessingIndicator');
            if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
                console.log('Simple processing indicator hidden');
            }
        }

        function processWordToMarkdown(input) {
            console.log('Starting Word field codes extraction...');
            console.log('Input length:', input.length);

            try {
                // Check if input looks like Word XML
                if (input.includes('<w:document') || input.includes('<' + '?xml')) {
                    console.log('Processing as Word XML document');
                    return extractTextFromDocumentXml(input);
                } else {
                    console.log('Processing as plain text - limited field extraction');
                    // Basic text processing for non-XML input
                    let result = input;

                    // Look for common Word field patterns that might be in plain text
                    // Replace basic merge field patterns with proper Word field codes
                    result = result.replace(/≪([^≫]+)≫/g, '{ MERGEFIELD $1 }');
                    result = result.replace(/«([^»]+)»/g, '{ MERGEFIELD $1 }');

                    // Clean up any remaining template expressions
                    result = result.replace(/\$\{([^}]+)\}/g, '{ MERGEFIELD $1 }');

                    return result.trim();
                }
            } catch (error) {
                console.error('Error in field codes extraction, using fallback:', error);
                return 'Error extracting field codes: ' + error.message + '\n\nOriginal content:\n' + input;
            }
        }

        function convertAdvancedConditionals(content) {
            let converted = content;

            // Fix double dollar signs from multiple processing
            converted = converted.replace(/\$\$\{([^}]+)\}/g, '${$1}');

            // IMPORTANT: We now preserve Word field instructions instead of converting to JavaScript
            // The field processing above has already extracted proper field instructions

            // PRESERVE Word field instructions in { ... } format - these are valid field instructions
            // Store them temporarily to protect during cleanup
            const fieldInstructions = [];
            const fieldMarker = '___FIELD_INSTRUCTION_';

            // Find and protect complex Word field instructions
            converted = converted.replace(/\{\s*(IF\s+[^}]+|MERGEFIELD\s+[^}]+|COMPARE\s+[^}]+|MOD\s*\([^}]+\))\s*\}/g, (match) => {
                const index = fieldInstructions.length;
                fieldInstructions.push(match);
                return fieldMarker + index + '___';
            });

            // Remove only JavaScript template expressions with ===, ?, : operators
            converted = converted.replace(/\$\{[^}]*===.*?\?.*?:.*?\}/g, '');
            converted = converted.replace(/\$\{.*?\?\s*"[^"]*"\s*:\s*"[^"]*"\s*\}/g, '');

            // PRESERVE simple field placeholders like ${field_name} - only remove complex expressions
            // Remove expressions with comparison operators but keep simple field names
            converted = converted.replace(/\$\{[^}]*[<>=!]==.*?\}/g, '');
            converted = converted.replace(/\$\{[^}]*\s+(AND|OR|NOT)\s+.*?\}/g, '');

            // Restore protected field instructions
            fieldInstructions.forEach((instruction, index) => {
                converted = converted.replace(fieldMarker + index + '___', instruction);
            });

            // Clean up remaining malformed split patterns 
            converted = converted.replace(/\}\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\{/g, '«$1»');

            console.log('convertAdvancedConditionals: Removed template expressions, preserving field instructions');

            return converted;
        }

        // New function to handle complex malformed expressions
        function fixComplexExpressions(content) {
            let fixed = content;

            // Instead of creating JavaScript expressions, we remove any malformed patterns
            // that might interfere with our properly extracted field instructions

            // Remove malformed complex expressions with $ syntax
            fixed = fixed.replace(/\$\{===\s*AND\(\s*COMPARE\s+([^}]+)\s*\}\s*===\s*1\s*\?\s*"([^"]*?)"\s*:\s*"([^"]*?)"\}/g, '');

            // Remove MOD expressions that became malformed
            fixed = fixed.replace(/\$\{===\s*MOD\(\s*([^}]+)\s*\}\s*===\s*([^}]+)\s*\?\s*"([^"]*?)"\s*:\s*"([^"]*?)"\}/g, '');

            // PRESERVE valid Word field instructions - only remove clearly malformed patterns
            // Remove expressions with malformed operators but keep valid { IF ... } instructions
            fixed = fixed.replace(/\$\{([^}]*?)\s*===\s*"([^"]*?)"\s*\?\s*"([^}]*?)\s*\}\s*([^}]*?)\s*\{([^}]*?)"\s*:/g, '');

            console.log('fixComplexExpressions: Removed malformed template expressions');

            return fixed;
        }

        // Function to fix specific problematic Word patterns identified in conversion
        function fixSpecificWordPatterns(content) {
            let fixed = content;

            // CONSERVATIVE APPROACH - Only remove malformed template patterns
            // Preserve field instructions and remove JavaScript expressions

            // Remove malformed template expressions that reference field names
            fixed = fixed.replace(/Our\s+\$Secretary\s+and\s+\$\{mg_reference\}\s+Association Manager keep sets of those records\.\$\{mg_has\}/g, '');

            // Remove fragmented patterns with incorrect template expressions
            fixed = fixed.replace(/area\$\s+such as the Executive Council[^$]*\$\s+Another invaluable[^>]*>\s*/g, '');

            // Remove single dollar signs that were malformed (but preserve actual field references)
            fixed = fixed.replace(/([^$])\$([a-zA-Z_][a-zA-Z0-9_]*)\s+(?![a-zA-Z0-9_])/g, '$1');

            console.log('fixSpecificWordPatterns: Cleaned malformed template patterns');

            return fixed;
        }

        function convertMergeFields(content) {
            let converted = content;

            // CRITICAL: Fix double dollar signs first
            converted = converted.replace(/\$\$\{([^}]+)\}/g, '${$1}');

            // Convert Unicode merge field markers - handle duplicates
            converted = converted.replace(/[≪«‹]([^≫»›]+)[≫»›][≪«‹]([^≫»›]+)[≫»›]/g, (match, fieldName1, fieldName2) => {
                // If duplicate fields, use only one
                const cleanField = fieldName1.trim().replace(/\s+/g, '_').toLowerCase();
                return '${' + cleanField + '}';
            });

            // Convert remaining single Unicode field markers
            converted = converted.replace(/[≪«‹]([^≫»›]+)[≫»›]/g, (match, fieldName) => {
                const cleanField = fieldName.trim().replace(/\s+/g, '_').toLowerCase();
                return '${' + cleanField + '}';
            });

            // Convert MERGEFIELD patterns
            converted = converted.replace(/\{\s*MERGEFIELD\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/gi, (match, fieldName) => {
                return '${' + fieldName.trim() + '}';
            });

            // Convert simple field references
            converted = converted.replace(/\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/gi, (match, fieldName) => {
                // Skip if it's already a template expression or looks like a complex field
                if (fieldName.includes('$') || fieldName.includes('=') || fieldName.includes('IF') ||
                    fieldName.includes('COMPARE') || fieldName.includes('PAGE')) {
                    return match;
                }
                return '${' + fieldName.trim() + '}';
            });

            // CRITICAL: Clean up any remaining double dollar signs
            converted = converted.replace(/\$\$\{([^}]+)\}/g, '${$1}');

            return converted;
        }

        function convertConditionExpression(condition) {
            let converted = condition.trim();

            // Handle simple field names
            converted = converted.replace(/\b([a-zA-Z_][a-zA-Z0-9_]*)\b/g, (match, fieldName) => {
                // Skip operators and keywords
                if (['true', 'false', 'AND', 'OR', 'IF', 'COMPARE'].includes(fieldName.toUpperCase())) {
                    return fieldName;
                }
                return fieldName;
            });

            // Convert operators
            converted = converted.replace(/\s*=\s*/g, ' === ');
            converted = converted.replace(/\s*<>\s*/g, ' !== ');

            // Handle boolean values
            converted = converted.replace(/\s*===\s*"true"/gi, ' === true');
            converted = converted.replace(/\s*===\s*"false"/gi, ' === false');

            return converted.trim();
        }

        function convertTextWithMergeFields(text) {
            if (!text) return '';

            let converted = text;

            // Handle nested MERGEFIELD patterns within text: "Secretary and { MERGEFIELD mg_reference } keep"
            converted = converted.replace(/\{\s*MERGEFIELD\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/gi, (match, fieldName) => {
                return `\${${fieldName.trim()}}`;
            });

            // Handle simple field references within text
            converted = converted.replace(/\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}/gi, (match, fieldName) => {
                return `\${${fieldName.trim()}}`;
            });

            // Clean up any remaining single dollar signs that shouldn't be template expressions
            converted = converted.replace(/([^$])\$([a-zA-Z_][a-zA-Z0-9_]*)\s/g, '$1${$2} ');
            converted = converted.replace(/^(\$)([a-zA-Z_][a-zA-Z0-9_]*)\s/gm, '${$2} ');

            return converted;
        }

        function convertOtherWordFields(content) {
            let converted = content;

            // Convert DATE fields
            converted = converted.replace(/\{\s*DATE\s*(\\\@\s*"[^"]*")?\s*\}/gi, () => {
                return `\${new Date().toLocaleDateString()}`;
            });

            // Convert TIME fields
            converted = converted.replace(/\{\s*TIME\s*(\\\@\s*"[^"]*")?\s*\}/gi, () => {
                return `\${new Date().toLocaleTimeString()}`;
            });

            // Convert INCLUDETEXT fields
            converted = converted.replace(/\{\s*INCLUDETEXT\s+"([^"]+)"\s*\}/gi, (match, filename) => {
                return `\${include("${filename}")}`;
            });

            return converted;
        }

        function cleanupConvertedContent(content) {
            let cleaned = content;

            // CRITICAL: Fix double dollar signs throughout the document (PRIORITY 1)
            cleaned = cleaned.replace(/\$\$\{([^}]+)\}/g, '${$1}');

            // CRITICAL: Fix duplicate field patterns (PRIORITY 2) - CONSERVATIVE
            cleaned = cleaned.replace(/(\$\{[^}]+\})\$\$\{([^}]+)\}/g, (match, first, second) => {
                // Only merge if they're the same field
                const firstField = first.match(/\$\{([^}]+)\}/);
                const secondField = second.match(/([^}]+)/);
                if (firstField && secondField && firstField[1] === secondField[0]) {
                    return first; // Keep only the first one
                }
                return match; // Keep as is if different fields
            });

            // CONSERVATIVE: Only fix clear duplicate consecutive fields
            cleaned = cleaned.replace(/(\$\{[^}]+\})\s*\1+/g, '$1');

            // NEW: Fix concatenated variables without spacing - MORE AGGRESSIVE
            // Add space between consecutive template variables (but preserve field expressions)
            cleaned = cleaned.replace(/(\$\{[a-zA-Z_][a-zA-Z0-9_]*\})(\$\{[a-zA-Z_][a-zA-Z0-9_]*\})/g, '$1 $2');

            // NEW: Fix concatenated variables at end of sentences
            cleaned = cleaned.replace(/(\$\{[a-zA-Z_][a-zA-Z0-9_]*\})([A-Z][a-z]{2,})/g, '$1 $2');

            // NEW: Remove incomplete field expressions - MORE TARGETED
            // Remove malformed MOD expressions that are incomplete
            cleaned = cleaned.replace(/\{\s*IF\s+MOD\(\s*PAGE\s*\\\s*\*\s*arabic\s*\}/g, '');

            // NEW: Remove incomplete IF expressions with just "document" 
            cleaned = cleaned.replace(/\{\s*IF\s+document\s*\}/g, '');

            // NEW: Fix missing words - Add back common missing words 
            cleaned = cleaned.replace(/\bOur\s+keep\s+sets\s+of\s+those\s+records/g, 'Our Secretary keep sets of those records');

            // Fix malformed expressions with empty conditions - CONSERVATIVE
            cleaned = cleaned.replace(/\$\{\s*\}\s*\{/g, '');
            cleaned = cleaned.replace(/\$\{\}\{[^}]*\}/g, '');

            // Clean up broken bracket patterns from split field codes - CONSERVATIVE
            cleaned = cleaned.replace(/\}\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\{/g, '${$1}');

            // CONSERVATIVE: Only fix clearly single dollar signs that should be template expressions
            cleaned = cleaned.replace(/([^$])\$([a-zA-Z_][a-zA-Z0-9_]*)\s+(?![a-zA-Z0-9_])/g, '$1${$2} ');

            // Fix spacing around template expressions - CONSERVATIVE
            cleaned = cleaned.replace(/([.!?])(\$\{[^}]+\})/g, '$1 $2');
            cleaned = cleaned.replace(/(\$\{[^}]+\})([A-Z][a-z]{3,})/g, '$1 $2');

            // FINAL: One more conservative double dollar cleanup pass
            cleaned = cleaned.replace(/\$\$\{([^}]+)\}/g, '${$1}');

            // Conservative whitespace cleanup
            cleaned = cleaned.replace(/\s{3,}/g, ' ');
            cleaned = cleaned.replace(/\n{4,}/g, '\n\n');

            console.log('cleanupConvertedContent: Fixed spacing, incomplete expressions, and missing words');

            return cleaned;
        }

        function processWordToMarkdownConservative(input) {
            console.log('Starting conservative Word to Markdown conversion...');
            console.log('Input length:', input.length);

            // Start with the original input - ultra-minimal modifications approach
            let result = input;

            // Step 1: Convert merge fields only (most important transformation)
            // Handle different quote styles: ≪field≫, «field», ‹field›
            result = result.replace(/[≪«‹]([^≫»›]+)[≫»›]/g, (match, fieldName) => {
                const cleanField = fieldName.trim().replace(/\s+/g, '_').toLowerCase();
                return '${' + cleanField + '}';
            });

            // Step 2: Handle MERGEFIELD patterns from Word (conservative pattern)
            result = result.replace(/MERGEFIELD\s+([a-zA-Z_][a-zA-Z0-9_]*)/gi, (match, fieldName) => {
                const cleanField = fieldName.trim().replace(/\s+/g, '_').toLowerCase();
                return '${' + cleanField + '}';
            });

            // Step 3: Preserve complex IF statements as comments (don't auto-convert)
            result = result.replace(/\{\s*IF\s+([^}]+)\s*\}/gi, (match, content) => {
                return '${/* IF: ' + content.trim() + ' */}';
            });

            // Step 4: ONLY very specific punctuation fixes to avoid text loss
            // Add space after sentence punctuation ONLY if followed immediately by variable with no space
            result = result.replace(/([.!?])(\$\{[^}]+\})/g, '$1 $2');

            // Add space between consecutive variables (fix concatenation issues)
            result = result.replace(/(\$\{[^}]+\})(\$\{[^}]+\})/g, '$1 $2');

            // Add space between variable and immediately following text (conservative)
            result = result.replace(/(\$\{[^}]+\})([A-Z][a-z]{3,})/g, '$1 $2');

            // Step 5: Normalize line endings only
            result = result.replace(/\r\n/g, '\n').replace(/\r/g, '\n');

            // Step 6: Very conservative whitespace cleanup
            // Only fix truly excessive spaces (10+ spaces to 1) to avoid touching normal text
            result = result.replace(/[ \t]{10,}/g, ' ');

            // Only fix truly excessive line breaks (8+ line breaks to 3)
            result = result.replace(/\n{8,}/g, '\n\n\n');

            // Step 7: Remove duplicate merge fields more comprehensively
            // Remove exact consecutive duplicates
            result = result.replace(/(\$\{[^}]+\})\s*\1+/g, '$1');

            // Remove duplicates within same line (more aggressive)
            result = result.replace(/(\$\{[^}]+\})([^$]*?)(\1)/g, '$1$2');

            // Clean up any remaining spacing issues around variables
            result = result.replace(/\$\{([^}]+)\}\s*\$\{(\1)\}/g, '${$1}');

            console.log('Conservative conversion completed');
            console.log('Input length:', input.length, 'Output length:', result.length);
            console.log('Length change:', result.length - input.length);

            // If we lost more than 5% of content, issue a strong warning
            if (result.length < input.length * 0.95) {
                console.warn('CONTENT LOSS DETECTED! Input:', input.length, 'Output:', result.length);
                console.warn('Content reduction:', ((input.length - result.length) / input.length * 100).toFixed(1) + '%');
            }

            return result.trim();
        }

        // DOCX file import functionality
        async function importDocxFile() {
            const fileInput = document.getElementById('docxFileInput');
            const wordContent = document.getElementById('wordContent');
            const convertedContent = document.getElementById('convertedContent');

            if (!fileInput.files || fileInput.files.length === 0) {
                alert('Please select a .docx file first');
                return;
            }

            const file = fileInput.files[0];
            if (!file.name.toLowerCase().endsWith('.docx')) {
                alert('Please select a valid .docx file');
                return;
            }

            // Start unified progress or show simple indicator if not in unified flow
            if (document.getElementById('unifiedProgressContainer')) {
                updateUnifiedProgress(60, `Importing "${file.name}"...`);
            } else {
                createUnifiedProgressBar();
                updateUnifiedProgress(10, `Importing "${file.name}"...`);
            }

            try {
                console.log('Processing DOCX file:', file.name);

                // Load the JSZip library if not already loaded
                if (typeof JSZip === 'undefined') {
                    await loadJSZip();
                }

                const arrayBuffer = await file.arrayBuffer();
                const zip = new JSZip();
                const zipContent = await zip.loadAsync(arrayBuffer);

                // Extract the main document content
                const documentXml = await zipContent.file('word/document.xml').async('text');
                console.log('Extracted document.xml');

                // Parse the XML using server-side processing for accurate field code extraction
                console.log('Using server-side XML processing for accurate field codes...');

                // Create FormData for AJAX request to server-side processor
                const formData = new FormData();
                formData.append('action', 'convertWordXmlToFieldCodes');
                formData.append('xmlContent', documentXml);

                try {
                    // Make AJAX request to server-side processor
                    const response = await fetch(window.HOA_CONFIG.url_path_file_utils, {
                        method: 'POST',
                        body: formData
                    });

                    if (!response.ok) {
                        throw new Error('Server response was not ok: ' + response.status);
                    }

                    const data = await response.json();

                    console.log('DOCX Import - Full server response:', data);

                    if (data.success) {
                        // Server returns 'content' field, not 'result'  
                        const extractedText = data.content || data.result || '';
                        console.log('Server-side XML processing successful');
                        console.log('Extracted content length:', extractedText.length);
                        console.log('Extracted content preview:', extractedText.substring(0, 200));

                        // Set the extracted content in the textarea
                        wordContent.value = extractedText;

                        // The server has already done the field code extraction, so we just display it
                        const converted = extractedText; // No additional processing needed

                        // Update progress for Step 1 completion (don't hide the progress bar)
                        if (document.getElementById('unifiedProgressContainer')) {
                            updateUnifiedProgress(50, 'Step 1 completed! Preparing Step 2...');
                        }

                        // Update the converted content area with results
                        if (convertedContent.tagName === 'TEXTAREA') {
                            convertedContent.value = converted;
                            console.log('DOCX Import - Successfully set convertedContent.value');
                            console.log('DOCX Import - convertedContent.value length:', convertedContent.value.length);
                            console.log('DOCX Import - convertedContent.value preview:', convertedContent.value.substring(0, 200));
                        } else {
                            convertedContent.innerHTML = `
                                <div style="margin-bottom: 10px; padding: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 6px; color: #155724; border-left: 4px solid #28a745;">
                                    <strong>✓ DOCX import with server-side field code extraction completed!</strong><br>
                                    <small>File: ${file.name} | Extracted ${extractedText.length} characters | Field codes preserved exactly as Word shows them</small>
                                </div>
                        <textarea rows="15" style="width: 100%; font-family: monospace; border: 1px solid #ddd; padding: 8px; font-size: 13px; resize: vertical;">${converted}</textarea>
                    `;
                            console.log('DOCX Import - Set innerHTML fallback');
                        }
                        console.log('DOCX import with server-side field code extraction completed successfully');

                        // Automatically proceed to step 2: create Markdown template
                        setTimeout(() => {
                            console.log('Automatically proceeding to step 2: Creating Markdown template...');
                            console.log('createMarkdownTemplate function exists:', typeof createMarkdownTemplate);
                            if (typeof createMarkdownTemplate === 'function') {
                                createMarkdownTemplate();
                            } else {
                                console.error('createMarkdownTemplate function not found!');
                            }
                        }, 500);

                    } else {
                        // Server-side processing failed, fall back to client-side
                        console.warn('Server-side processing failed:', data.error);
                        console.log('Falling back to client-side processing...');

                        const extractedText = extractTextFromDocumentXml(documentXml);
                        wordContent.value = extractedText;
                        const converted = processWordToMarkdown(extractedText);

                        // Update progress for Step 1 completion (fallback)
                        if (document.getElementById('unifiedProgressContainer')) {
                            updateUnifiedProgress(50, 'Step 1 completed (fallback)! Preparing Step 2...');
                        }

                        // Update the converted content area with fallback results
                        if (convertedContent.tagName === 'TEXTAREA') {
                            convertedContent.value = converted;
                        } else {
                            convertedContent.innerHTML = `
                                <div style="margin-bottom: 10px; padding: 15px; background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 6px; color: #856404; border-left: 4px solid #ffc107;">
                                    <strong>⚠️ DOCX imported with client-side processing (fallback)</strong><br>
                                    <small>File: ${file.name} | Server-side processing failed, using basic field extraction</small>
                                </div>
                        <textarea rows="15" style="width: 100%; font-family: monospace; border: 1px solid #ddd; padding: 8px; font-size: 13px; resize: vertical;">${converted}</textarea>
                    `;
                        }

                        // Automatically proceed to step 2: create Markdown template
                        setTimeout(() => {
                            console.log('Automatically proceeding to step 2: Creating Markdown template...');
                            createMarkdownTemplate();
                        }, 500);
                    }

                } catch (serverError) {
                    // AJAX or server error, fall back to client-side processing
                    console.warn('Server request failed:', serverError);
                    console.log('Falling back to client-side processing...');

                    const extractedText = extractTextFromDocumentXml(documentXml);
                    wordContent.value = extractedText;
                    const converted = processWordToMarkdown(extractedText);

                    // Update progress for Step 1 completion (server error fallback)  
                    if (document.getElementById('unifiedProgressContainer')) {
                        updateUnifiedProgress(50, 'Step 1 completed (fallback)! Preparing Step 2...');
                    }

                    // Update the converted content area with fallback results
                    if (convertedContent.tagName === 'TEXTAREA') {
                        convertedContent.value = converted;
                    } else {
                        convertedContent.innerHTML = `
                            <div style="margin-bottom: 10px; padding: 15px; background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 6px; color: #856404; border-left: 4px solid #ffc107;">
                                <strong>⚠️ DOCX imported with client-side processing (fallback)</strong><br>
                                <small>File: ${file.name} | Server connection failed, using basic field extraction</small>
                            </div>
                    <textarea rows="15" style="width: 100%; font-family: monospace; border: 1px solid #ddd; padding: 8px; font-size: 13px; resize: vertical;">${converted}</textarea>
                `;
                    }

                    // Automatically proceed to step 2: create Markdown template
                    setTimeout(() => {
                        console.log('Automatically proceeding to step 2: Creating Markdown template...');
                        createMarkdownTemplate();
                    }, 500);
                }

                console.log('DOCX file imported and converted successfully');

            } catch (error) {
                console.error('Error importing DOCX file:', error);

                // Update progress if we're in a unified progress flow
                if (document.getElementById('unifiedProgressContainer')) {
                    updateUnifiedProgress(0, 'Error processing DOCX file');
                    setTimeout(() => hideUnifiedProgressBar(), 3000);
                }

                // Show error message instead of processing indicator
                if (convertedContent.tagName === 'TEXTAREA') {
                    convertedContent.value = 'Error: ' + error.message;
                } else {
                    convertedContent.innerHTML = `
                        <div style="color: #721c24; padding: 20px; border: 1px solid #f5c6cb; background: #f8d7da; border-radius: 6px; border-left: 4px solid #dc3545;">
                            <strong>❌ Error processing DOCX file:</strong><br>
                            <div style="margin: 10px 0; font-family: monospace; background: rgba(0,0,0,0.1); padding: 8px; border-radius: 3px;">
                                ${error.message}
                            </div>
                            <small style="color: #6c757d; margin-top: 8px; display: block;">
                                Please try copying and pasting the content instead, or check if the file is corrupted.
                            </small>
                        </div>
                    `;
                }
            }
        }

        // Function to load JSZip library dynamically
        function loadJSZip() {
            return new Promise((resolve, reject) => {
                if (typeof JSZip !== 'undefined') {
                    resolve();
                    return;
                }

                const script = document.createElement('script');
                script.src = 'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js';
                script.onload = resolve;
                script.onerror = () => reject(new Error('Failed to load JSZip library'));
                document.head.appendChild(script);
            });
        }

        // Function to extract text from Word document.xml while preserving merge fields
        function extractTextFromDocumentXml(documentXml) {
            try {
                // Parse the XML
                const parser = new DOMParser();
                const xmlDoc = parser.parseFromString(documentXml, 'text/xml');

                // Check for parsing errors
                const parseError = xmlDoc.querySelector('parsererror');
                if (parseError) {
                    throw new Error('XML parsing error: ' + parseError.textContent);
                }

                let markdownContent = '';

                // Process each paragraph (w:p) in the document
                const paragraphs = xmlDoc.querySelectorAll('w\\:p, p');
                console.log('Found paragraphs:', paragraphs.length);

                paragraphs.forEach((paragraph, index) => {
                    console.log(`\n=== Processing Paragraph ${index + 1} ===`);

                    // NEW APPROACH: Build paragraph incrementally, preserving document flow
                    const result = buildParagraphWithInlineFields(paragraph);

                    console.log(`Paragraph ${index + 1} result text: "${result.text}"`);

                    if (result.text.trim()) {
                        if (markdownContent.length > 0) {
                            markdownContent += '\n\n';
                        }

                        // Apply heading formatting if detected
                        if (result.headingLevel > 0 && result.headingLevel <= 6) {
                            const hashMarks = '#'.repeat(result.headingLevel);
                            markdownContent += hashMarks + ' ' + result.text.trim();
                        } else {
                            markdownContent += result.text.trim();
                        }

                        console.log(`Paragraph ${index + 1} added to output: "${result.text.substring(0, 100)}${result.text.length > 100 ? '...' : ''}"`);
                    }
                });

                // Final cleanup
                markdownContent = markdownContent.replace(/\n{3,}/g, '\n\n').trim();

                console.log('Final content length:', markdownContent.length);
                console.log('Final content preview (first 200 chars):', markdownContent.substring(0, 200) + '...');

                return markdownContent;

            } catch (error) {
                console.error('Error parsing document XML:', error);
                throw new Error('Failed to parse Word document structure: ' + error.message);
            }
        }

        // NEW CORE FUNCTION: Build paragraph preserving original document flow
        function buildParagraphWithInlineFields(paragraph) {
            let paragraphText = '';
            let headingLevel = 0;

            // Check for heading style
            const pPr = paragraph.querySelector('w\\:pPr, pPr');
            if (pPr) {
                const pStyle = pPr.querySelector('w\\:pStyle, pStyle');
                if (pStyle) {
                    const styleId = pStyle.getAttribute('w:val') || pStyle.getAttribute('val');
                    if (styleId) {
                        const headingMatch = styleId.match(/[Hh]eading(\d+)/);
                        if (headingMatch) {
                            headingLevel = parseInt(headingMatch[1]);
                        }
                    }
                }
            }

            // STEP 1: Process all runs in document order, building text with embedded fields
            const runs = paragraph.querySelectorAll('w\\:r, r');
            console.log(`Processing ${runs.length} runs in document order`);

            let runIndex = 0;
            while (runIndex < runs.length) {
                const run = runs[runIndex];

                // Check if this run starts a complex field
                const fieldBegin = run.querySelector('w\\:fldChar[w\\:fldCharType="begin"], fldChar[fldCharType="begin"]');

                if (fieldBegin) {
                    console.log(`Found field begin at run ${runIndex}`);

                    // Process the complete field starting from this run
                    const fieldResult = processComplexField(runs, runIndex);
                    paragraphText += fieldResult.fieldCode;
                    runIndex = fieldResult.nextRunIndex;

                } else {
                    // Check for simple fields in this run
                    const simpleFields = run.querySelectorAll('w\\:fldSimple, fldSimple');

                    if (simpleFields.length > 0) {
                        console.log(`Found ${simpleFields.length} simple field(s) at run ${runIndex}`);

                        // Process simple fields
                        simpleFields.forEach(field => {
                            const instr = field.getAttribute('w:instr') || field.getAttribute('instr');
                            if (instr && instr.includes('MERGEFIELD')) {
                                const mergeMatch = instr.match(/MERGEFIELD\s+([^\s\\\\]+)/);
                                if (mergeMatch) {
                                    const fieldName = mergeMatch[1];
                                    paragraphText += `{ MERGEFIELD ${fieldName} }`;
                                    console.log(`Added simple MERGEFIELD: ${fieldName}`);
                                }
                            }
                        });

                    } else {
                        // Regular text run - extract text content
                        const textNodes = run.querySelectorAll('w\\:t, t');
                        textNodes.forEach(textNode => {
                            const text = textNode.textContent;
                            if (text) {
                                paragraphText += text;
                                console.log(`Added text: "${text}"`);
                            }
                        });
                    }

                    runIndex++;
                }
            }

            return {
                text: paragraphText,
                headingLevel: headingLevel
            };
        }

        // Process a complex field (with begin/separate/end markers) and return complete field code
        function processComplexField(runs, startRunIndex) {
            console.log(`\n=== PROCESSING COMPLEX FIELD starting at run ${startRunIndex} ===`);

            // Find the boundaries of this field (CRITICAL: Only use instruction area before separate)
            let separateIndex = null;
            let endIndex = null;

            for (let i = startRunIndex + 1; i < runs.length; i++) {
                const run = runs[i];
                const fieldChars = run.querySelectorAll('w\\:fldChar, fldChar');

                for (let char of fieldChars) {
                    const charType = char.getAttribute('w:fldCharType') || char.getAttribute('fldCharType');

                    if (charType === 'separate' && separateIndex === null) {
                        separateIndex = i;
                        console.log(`Found separate marker at run ${i} - STOP INSTRUCTION EXTRACTION HERE`);
                    } else if (charType === 'end') {
                        endIndex = i;
                        console.log(`Found end marker at run ${i}`);
                        break;
                    }
                }

                if (endIndex !== null) break;
            }

            if (endIndex === null) {
                console.log('Warning: Field end not found, using remaining runs');
                endIndex = runs.length - 1;
            }

            // CRITICAL FIX: Extract ONLY instruction area (begin to separate), COMPLETELY IGNORE result area
            const instructionEnd = separateIndex !== null ? separateIndex : endIndex;
            console.log(`INSTRUCTION EXTRACTION BOUNDARY: runs ${startRunIndex + 1} to ${instructionEnd - 1} (excluding begin/separate runs)`);

            // Build field instruction by analyzing ONLY the instruction runs
            let fieldInstruction = '';

            for (let i = startRunIndex + 1; i < instructionEnd; i++) {
                const run = runs[i];
                console.log(`\n--- Processing instruction run ${i} ---`);

                // STEP 1: Extract instruction text from w:instrText elements - IMPROVED NAMESPACE HANDLING
                const instrTexts = run.getElementsByTagName('instrText');
                // Also try with w: prefix for namespaced documents
                const wInstrTexts = run.querySelectorAll('*[*|instrText], [*|instrText]');

                // Process regular instrText elements
                for (let instrText of instrTexts) {
                    const instrContent = instrText.textContent.trim();
                    if (instrContent) {
                        fieldInstruction += ' ' + instrContent;
                        console.log(`Added instruction text: "${instrContent}"`);
                    }
                }

                // Process namespaced instrText elements if needed
                if (instrTexts.length === 0) {
                    // Try alternative approaches for namespaced XML
                    const allElements = run.querySelectorAll('*');
                    for (let element of allElements) {
                        if (element.localName === 'instrText' || element.tagName.endsWith(':instrText')) {
                            const instrContent = element.textContent.trim();
                            if (instrContent) {
                                fieldInstruction += ' ' + instrContent;
                                console.log(`Added namespaced instruction text: "${instrContent}"`);
                            }
                        }
                    }
                }

                // STEP 2: Extract embedded MERGEFIELD instructions from w:fldSimple w:instr attributes
                const simpleFields = run.querySelectorAll('*');
                for (let field of simpleFields) {
                    if (field.localName === 'fldSimple' || field.tagName.endsWith(':fldSimple')) {
                        const instr = field.getAttribute('instr') || field.getAttribute('w:instr');
                        console.log(`Found fldSimple with instr: "${instr}"`);

                        if (instr && instr.includes('MERGEFIELD')) {
                            const mergeMatch = instr.match(/MERGEFIELD\s+([^\s\\\\]+)/);
                            if (mergeMatch) {
                                const fieldName = mergeMatch[1];
                                fieldInstruction += ` { MERGEFIELD ${fieldName} }`;
                                console.log(`Added MERGEFIELD from instruction: ${fieldName}`);
                            }
                        }

                        // Show what we're NOT using (result content)
                        const resultTexts = field.querySelectorAll('*');
                        for (let resultText of resultTexts) {
                            if (resultText.localName === 't' || resultText.tagName.endsWith(':t')) {
                                // This is evaluated output, not instruction - ignore it
                            }
                        }
                    }
                }
            }

            // STEP 3: Build the complete field instruction
            fieldInstruction = fieldInstruction.trim();
            console.log(`Raw field instruction collected: "${fieldInstruction}"`);

            // Handle different field types
            let finalFieldCode = '';

            if (fieldInstruction.includes('IF')) {
                // Process IF field with proper nested structure
                finalFieldCode = processIFFieldInstruction(fieldInstruction);
                console.log(`Built IF field code: "${finalFieldCode}"`);
            } else if (fieldInstruction.includes('MERGEFIELD')) {
                // Simple MERGEFIELD
                const mergeMatch = fieldInstruction.match(/MERGEFIELD\s+([^\s\\\\]+)/);
                if (mergeMatch) {
                    finalFieldCode = `{ MERGEFIELD ${mergeMatch[1]} }`;
                    console.log(`Built simple MERGEFIELD: "${finalFieldCode}"`);
                }
            } else {
                // Other field types
                finalFieldCode = `{ ${fieldInstruction} }`;
                console.log(`Built generic field: "${finalFieldCode}"`);
            }

            return {
                fieldCode: finalFieldCode,
                nextRunIndex: endIndex + 1
            };
        }

        // Process IF field instruction text and build proper nested field code
        function processIFFieldInstruction(instructionText) {
            console.log(`Processing IF instruction: "${instructionText}"`);

            // The instruction text contains fragments like:
            // "IF { MERGEFIELD mg_has } = "true" "Secretary and { MERGEFIELD mg_reference } keep" "Secretary keeps""

            let processedInstruction = instructionText.trim();

            // Remove MERGEFORMAT codes (critical fix from testing)
            processedInstruction = processedInstruction.replace(/\s*\\\\\*\s*MERGEFORMAT\s*/g, ' ');

            // Normalize spacing
            processedInstruction = processedInstruction.replace(/\s+/g, ' ');

            // Ensure proper spacing around operators
            processedInstruction = processedInstruction.replace(/\s*=\s*/g, ' = ');

            // CRITICAL: Ensure MERGEFIELD references are properly formatted
            // Replace any standalone field names with proper MERGEFIELD syntax
            if (processedInstruction.includes('IF') && !processedInstruction.match(/IF\s+\{\s*MERGEFIELD/)) {
                // Pattern: "IF fieldname =" should become "IF { MERGEFIELD fieldname } ="
                processedInstruction = processedInstruction.replace(
                    /IF\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*=/,
                    'IF { MERGEFIELD $1 } ='
                );
            }

            // Ensure any embedded MERGEFIELD references are properly formatted
            processedInstruction = processedInstruction.replace(
                /MERGEFIELD\s+([a-zA-Z_][a-zA-Z0-9_]*)/g,
                '{ MERGEFIELD $1 }'
            );

            // Fix double nesting if it occurred
            processedInstruction = processedInstruction.replace(
                /\{\s*\{\s*MERGEFIELD\s+([^}]+)\s*\}\s*\}/g,
                '{ MERGEFIELD $1 }'
            );

            console.log(`Processed IF instruction: "${processedInstruction}"`);

            return `{ ${processedInstruction} }`;
        }

        function copyToEditor() {
            const javascriptContent = document.getElementById('javascriptContent');

            if (!javascriptContent || !javascriptContent.value.trim()) {
                alert('No template to copy. Please import a DOCX file or create a template first.');
                return;
            }

            if (!theEditor) {
                alert('Editor not available');
                return;
            }

            try {
                // Get the JavaScript template
                const template = javascriptContent.value;

                // Insert into the editor
                theEditor.value(template);

                // Mark document as changed
                isDocumentChanged = true;
                updateMainDropdownMenuItems();

                // Close the dialog
                closeDialog();

                // Focus the editor
                setTimeout(() => {
                    if (theEditor && theEditor.focus) {
                        theEditor.focus();
                    }
                }, 100);

                showAlert('Template copied to editor successfully!', 'Success', 'success');

            } catch (error) {
                console.error('Error copying to editor:', error);
                alert('Error copying to editor: ' + error.message);
            }
        }

        function clearConverter() {
            const wordContent = document.getElementById('wordContent');
            const convertedContent = document.getElementById('convertedContent');
            const javascriptContent = document.getElementById('javascriptContent');
            const fileInput = document.getElementById('docxFileInput');

            if (wordContent) wordContent.value = '';
            if (convertedContent) convertedContent.value = '';
            if (javascriptContent) javascriptContent.value = '';
            if (fileInput) fileInput.value = '';
        }

        // Two-step Word document conversion with unified progress tracking
        async function createMarkdownTemplate() {
            console.log('🔄 Starting enhanced client-side Word document conversion...');

            // Get converted content from textarea
            const convertedContent = document.getElementById('convertedContent');
            if (!convertedContent || !convertedContent.value.trim()) {
                alert('Please convert a Word document first using the conversion dialog.');
                return;
            }

            // Check if unified progress is already running (from Step 1)
            let progressContainer = document.getElementById('unifiedProgressContainer');
            let progressFill = document.getElementById('unifiedProgressFill');
            let progressText = document.getElementById('unifiedProgressText');
            let markdownTemplateTextarea = document.getElementById('javascriptContent');

            // If no existing progress bar, create one (manual Step 2 only)
            if (!progressContainer) {
                const result = createUnifiedProgressBar();
                progressContainer = result.container;
                progressFill = result.fill;
                progressText = result.text;
            }

            function updateProgress(percent, message) {
                progressFill.style.width = percent + '%';
                progressText.textContent = message;
                console.log(`Progress update: ${percent}% - ${message}`);
            }

            try {
                updateProgress(60, 'Loading enhanced Word converter...');

                // Load the enhanced Word-to-Markdown converter
                const {
                    converter
                } = await loadWordConverter();

                updateProgress(70, 'Processing field codes with enhanced parser...');

                // Add a small delay to ensure progress bar is visible
                await new Promise(resolve => setTimeout(resolve, 300));

                // Use the enhanced client-side converter
                const inputContent = convertedContent.value;
                console.log('🔍 Input content for enhanced conversion:', inputContent.substring(0, 200) + '...');

                updateProgress(80, 'Converting complex expressions...');

                // Convert using the enhanced converter with full document processing
                const convertedResult = converter.convertDocument(inputContent);

                updateProgress(90, 'Finalizing JavaScript template...');

                // Update the Markdown Template textarea with the converted result
                markdownTemplateTextarea.value = convertedResult;

                updateProgress(95, 'Template ready!');

                // Show success information
                console.log('✅ Enhanced client-side conversion completed successfully!');
                console.log('📊 Conversion result:');
                console.log('  - Input length:', inputContent.length);
                console.log('  - Output length:', convertedResult.length);
                console.log('  - Conversion successful:', convertedResult !== inputContent);

                if (convertedResult !== inputContent) {
                    console.log('� Conversion applied - complex expressions detected and converted');
                } else {
                    console.log('ℹ️ No complex expressions found - content passed through unchanged');
                }

                updateProgress(100, 'Enhanced JavaScript template created successfully!');

                // Auto-hide progress after success
                setTimeout(() => {
                    hideUnifiedProgressBar();
                }, 2000);

            } catch (error) {
                console.error('❌ Enhanced conversion failed:', error);

                // Show error state
                progressFill.style.background = '#f44336';
                progressText.textContent = `Error: ${error.message}`;
                progressText.style.color = '#f44336';

                // Auto-hide progress after error
                setTimeout(() => {
                    hideUnifiedProgressBar();
                    alert(`Step 2 conversion failed: ${error.message}`);
                }, 3000);
            }
        }

        // Unified progress bar functions for both Step 1 and Step 2
        function createUnifiedProgressBar() {
            // Check if progress bar already exists
            let existingContainer = document.getElementById('unifiedProgressContainer');
            if (existingContainer) {
                console.log('Unified progress bar already exists, returning existing elements');
                return {
                    container: existingContainer,
                    fill: document.getElementById('unifiedProgressFill'),
                    text: document.getElementById('unifiedProgressText')
                };
            }

            const progressContainer = document.createElement('div');
            progressContainer.id = 'unifiedProgressContainer';
            progressContainer.style.cssText = `
                position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
                background: white; padding: 20px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.3);
                z-index: 9999; width: 520px; text-align: center; border: 2px solid #007bff;
            `;

            const progressBar = document.createElement('div');
            progressBar.style.cssText = `
                width: 100%; height: 20px; background: #f0f0f0; border-radius: 10px; 
                margin: 10px 0; overflow: hidden;
            `;

            const progressFill = document.createElement('div');
            progressFill.id = 'unifiedProgressFill';
            progressFill.style.cssText = `
                height: 100%; background: linear-gradient(90deg, #4CAF50, #45a049);
                width: 0%; transition: width 0.3s ease-in-out; border-radius: 10px;
            `;
            progressBar.appendChild(progressFill);

            const progressText = document.createElement('div');
            progressText.id = 'unifiedProgressText';
            progressText.textContent = 'Starting Word document conversion...';
            progressText.style.cssText = 'margin: 10px 0; font-weight: bold; color: #333;';

            const stepInfo = document.createElement('div');
            stepInfo.style.cssText = 'font-size: 0.9em; color: #666; margin-top: 5px;';
            stepInfo.textContent = 'Step 1: Word XML → Field Codes | Step 2: Field Codes → JavaScript Template';

            progressContainer.appendChild(progressText);
            progressContainer.appendChild(progressBar);
            progressContainer.appendChild(stepInfo);
            document.body.appendChild(progressContainer);

            console.log('Unified progress bar created and added to DOM');

            return {
                container: progressContainer,
                fill: progressFill,
                text: progressText
            };
        }

        function updateUnifiedProgress(percent, message) {
            const progressFill = document.getElementById('unifiedProgressFill');
            const progressText = document.getElementById('unifiedProgressText');

            if (progressFill && progressText) {
                progressFill.style.width = percent + '%';
                progressText.textContent = message;
                console.log(`Unified progress: ${percent}% - ${message}`);
            }
        }

        function hideUnifiedProgressBar() {
            const progressContainer = document.getElementById('unifiedProgressContainer');
            if (progressContainer && document.body.contains(progressContainer)) {
                document.body.removeChild(progressContainer);
                console.log('Unified progress bar removed');
            }
        }

        // TEST FUNCTION for debugging XML parsing
        function testXMLParsing() {
            console.log('=== TESTING FIELD INSTRUCTION EXTRACTION (NOT RESULT TEXT) ===');

            // Test XML from user's example - the problematic complex nested field
            const testXML = `<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> IF </w:instrText></w:r><w:fldSimple w:instr=" MERGEFIELD mg_has "><w:r w:rsidRPr="00432322"><w:rPr><w:noProof/></w:rPr><w:instrText>true</w:instrText></w:r></w:fldSimple><w:r><w:instrText xml:space="preserve">= "true" "Secretary and </w:instrText></w:r><w:fldSimple w:instr=" MERGEFIELD mg_reference "><w:r w:rsidRPr="00432322"><w:rPr><w:noProof/></w:rPr><w:instrText>Association Manager</w:instrText></w:r></w:fldSimple><w:r><w:instrText xml:space="preserve"> keep" "Secretary keeps" </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:t xml:space="preserve">Secretary and </w:t></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:instrText xml:space="preserve"> MERGEFIELD mg_reference </w:instrText></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="separate"/></w:r><w:r w:rsidRPr="00432322"><w:rPr><w:noProof/></w:rPr><w:t>Association Manager</w:t></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="end"/></w:r><w:r><w:rPr><w:noProof/></w:rPr><w:t xml:space="preserve"> keep</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r><w:r><w:t xml:space="preserve"> sets of those records.</w:t></w:r></w:p>`;

            // Full test document XML
            const xmlDeclaration = '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?' + '>';
            const fullTestXML = xmlDeclaration + `
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
    <w:body>
        <w:p>
            <w:r><w:t>Our </w:t></w:r>${testXML}
        </w:p>
    </w:body>
</w:document>`;

            console.log('XML STRUCTURE ANALYSIS:');
            console.log('- INSTRUCTION CONTENT (what we want): w:instrText elements');
            console.log('- RESULT CONTENT (what we ignore): w:t elements between separate and end');
            console.log('- EMBEDDED FIELDS: w:fldSimple within instruction area');

            // Expected outputs for comparison
            const currentProblematic = 'Our Secretary and Association Manager keep sets of those records.';
            const expectedFieldCodes = 'Our { IF { MERGEFIELD mg_has } = "true" "Secretary and { MERGEFIELD mg_reference } keep" "Secretary keeps" } sets of those records.';

            console.log('\n=== COMPARISON ===');
            console.log('WRONG (current result - field evaluation):', currentProblematic);
            console.log('CORRECT (target - field instruction):', expectedFieldCodes);

            try {
                // Test our new instruction-focused algorithm
                const result = extractTextFromDocumentXml(fullTestXML);
                console.log('\nNEW ALGORITHM RESULT:', result);

                // Analysis - check for field instruction vs field result
                const isFieldInstruction = result.includes('{ IF') && result.includes('MERGEFIELD');
                const isFieldResult = result === currentProblematic;
                const hasProperStructure = result.includes('{ IF { MERGEFIELD mg_has }');
                const hasEmbeddedField = result.includes('{ MERGEFIELD mg_reference }');
                const hasBothClauses = result.includes('"Secretary and') && result.includes('"Secretary keeps"');

                console.log('\n=== INSTRUCTION vs RESULT ANALYSIS ===');
                console.log('✓ Shows field instruction (not result):', isFieldInstruction);
                console.log('✗ Shows field result (wrong):', isFieldResult);
                console.log('✓ Has proper nested MERGEFIELD in condition:', hasProperStructure);
                console.log('✓ Has embedded MERGEFIELD in true clause:', hasEmbeddedField);
                console.log('✓ Has both true/false clauses:', hasBothClauses);

                if (isFieldResult) {
                    console.log('🚨 CRITICAL: Algorithm is still extracting FIELD RESULTS instead of FIELD INSTRUCTIONS');
                    console.log('   The algorithm needs to focus on w:instrText content, not w:t content');
                } else if (isFieldInstruction) {
                    console.log('🎉 SUCCESS: Algorithm is now extracting FIELD INSTRUCTIONS correctly');
                } else {
                    console.log('🔧 PARTIAL: Algorithm changed behavior but not yet correct');
                }

                return result;

            } catch (error) {
                console.error('Test failed:', error);
                return 'Test failed: ' + error.message;
            }
        }



        // FOCUSED TEST for the problematic sentence - can be run independently
        function testProblematicSentence() {
            console.log('\n=== FOCUSED TEST: Problematic Sentence ===');

            // The exact XML that's causing the problem - just the sentence with the complex IF field
            const problematicXML = `
                <w:p>
                    <w:r><w:t>Our </w:t></w:r>
                    <w:r><w:fldChar w:fldCharType="begin"/></w:r>
                    <w:r><w:instrText xml:space="preserve"> IF </w:instrText></w:r>
                    <w:fldSimple w:instr=" MERGEFIELD mg_has ">
                        <w:r w:rsidRPr="00432322">
                            <w:rPr><w:noProof/></w:rPr>
                            <w:instrText>true</w:instrText>
                        </w:r>
                    </w:fldSimple>
                    <w:r><w:instrText xml:space="preserve">= "true" "Secretary and </w:instrText></w:r>
                    <w:fldSimple w:instr=" MERGEFIELD mg_reference ">
                        <w:r w:rsidRPr="00432322">
                            <w:rPr><w:noProof/></w:rPr>
                            <w:instrText>Association Manager</w:instrText>
                        </w:r>
                    </w:fldSimple>
                    <w:r><w:instrText xml:space="preserve"> keep" "Secretary keeps" </w:instrText></w:r>
                    <w:r><w:fldChar w:fldCharType="separate"/></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:t xml:space="preserve">Secretary and </w:t></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:instrText xml:space="preserve"> MERGEFIELD mg_reference </w:instrText></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="separate"/></w:r>
                    <w:r w:rsidRPr="00432322"><w:rPr><w:noProof/></w:rPr><w:t>Association Manager</w:t></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:fldChar w:fldCharType="end"/></w:r>
                    <w:r><w:rPr><w:noProof/></w:rPr><w:t xml:space="preserve"> keep</w:t></w:r>
                    <w:r><w:fldChar w:fldCharType="end"/></w:r>
                    <w:r><w:t xml:space="preserve"> sets of those records.</w:t></w:r>
                </w:p>
            `;

            // Expected target result
            const expectedResult = 'Our { IF { MERGEFIELD mg_has } = "true" "Secretary and { MERGEFIELD mg_reference } keep" "Secretary keeps" } sets of those records.';
            const wrongResult = 'Our Secretary and Association Manager keep sets of those records.';

            console.log('EXPECTED RESULT:', expectedResult);
            console.log('WRONG RESULT (what we\'re getting):', wrongResult);

            try {
                // Parse the XML
                const parser = new DOMParser();
                const doc = parser.parseFromString(problematicXML, 'text/xml');
                const paragraph = doc.querySelector('p');

                if (!paragraph) {
                    console.error('Failed to parse test XML');
                    return;
                }

                // Test our algorithm
                console.log('\n--- Testing buildParagraphWithInlineFields ---');
                const result = buildParagraphWithInlineFields(paragraph);
                const actualOutput = result.text;

                console.log('ACTUAL OUTPUT:', actualOutput);

                // Analysis
                const isCorrect = actualOutput === expectedResult;
                const isWrong = actualOutput === wrongResult;

                console.log('\n--- ANALYSIS ---');
                console.log('✓ Correct field instruction format:', isCorrect);
                console.log('✗ Wrong (resolved text):', isWrong);

                if (isCorrect) {
                    console.log('🎉 SUCCESS! Algorithm is now working correctly!');
                } else if (isWrong) {
                    console.log('🚨 STILL BROKEN: Algorithm is extracting resolved text instead of field instructions');
                    console.log('   The algorithm is processing the result area (after separate marker) instead of instruction area');
                } else {
                    console.log('🔧 PARTIAL: Algorithm changed behavior but not yet correct');
                }

                return {
                    expected: expectedResult,
                    actual: actualOutput,
                    isCorrect: isCorrect,
                    isWrong: isWrong
                };

            } catch (error) {
                console.error('Error in focused test:', error);
                return null;
            }
        }



        async function showFileManager() {
            // Close the main file dropdown first
            const mainDropdown = document.querySelector('.file-menu .file-dropdown');
            if (mainDropdown) {
                mainDropdown.classList.remove('show');
            }

            // Set flag to prevent beforeunload warning during file operations
            isInternalFileOperation = true;

            const assn_ID = fields.assn_ID.value;
            // Use our helper to get the current directory, with fallback to current file's directory
            let initialPath = getCurrentDirectoryPath();
            if (currentPathFile && currentPathFile.includes('/')) {
                // If we have a current file, prefer its directory over stored path
                const fileDirectory = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                if (fileDirectory.startsWith(getCurrentAreaSegment())) {
                    initialPath = fileDirectory;
                }
            }
            if (!initialPath.endsWith('/')) initialPath += '/';

            console.log("Showing File Manager at path:", initialPath);
            // Open the browser in 'browse' mode (or a new default mode)
            // We'll add the action buttons inside openFileBrowser
            await openFileBrowser(assn_ID, initialPath, null, 'browse'); // 'browse' indicates general purpose view
        }

        // Function to handle the "New" action ======================================
        async function handleNewFile() { // Make async
            let result = 'proceed'; // Assume proceed if no changes

            if (isDocumentChanged) {
                console.log("Unsaved changes detected for New action, showing dialog...");
                result = await resolveOpenAction(); // Wait for user decision
                console.log("New action dialog resolved with:", result);
            }
            // Proceed only if saved, not saved, or no changes initially. Stop if cancelled or Save As was initiated.
            if (result === 'saved' || result === 'notsaved' || result === 'proceed') {
                currentPathFile = null; // Reset path tracking for a new file
                currentFile = "<?php echo $untitledName ?>"; // Reset the opened document name
                document.getElementById("showCurrentFile").innerHTML = currentFile; // Update the displayed file name
                clearEditor(); // Clear the editor content and reset change flag
                console.log("Editor cleared for new file.");
            } else if (result === 'saveas_initiated') {
                console.log("New file action paused. User initiated Save As.");
                // Do nothing further, user is interacting with Save As dialog
            } else { // result === 'cancelled' or save failed within dialog
                console.log("New file action cancelled or save failed.");
            }
        }

        // Function to clear the editor for a new document
        function clearEditor() {
            if (theEditor) {
                ignoreNextChange = true; // Set flag to ignore the change caused by setValue
                theEditor.setValue(''); // Use setValue to clear content reliably

                // Reset state using consistent state management
                updateFileState("", "<?php echo $untitledName ?>", null);

                isDocumentChanged = false; // Reset the change tracker
                updateMainDropdownMenuItems(); // Update main dropdown state

                // Refresh the editor to ensure cursor visibility and proper display
                setTimeout(() => {
                    if (theEditor) {
                        // Force a complete editor refresh and resize
                        if (typeof theEditor.refresh === 'function') {
                            theEditor.refresh();
                        }

                        // Trigger resize to force layout recalculation
                        if (typeof theEditor.resize === 'function') {
                            theEditor.resize();
                        }

                        // If the editor has a CodeMirror instance, refresh that too
                        if (theEditor.cm && typeof theEditor.cm.refresh === 'function') {
                            theEditor.cm.refresh();
                        }

                        // Focus the editor to ensure cursor is visible
                        if (theEditor.cm && typeof theEditor.cm.focus === 'function') {
                            theEditor.cm.focus();
                        }
                    }
                }, 100); // Short delay to ensure clearing is complete
            }

            // Clean up the base tag that was set by setEditorBasePath
            const baseTag = document.getElementById('editor-base-tag');
            if (baseTag) {
                baseTag.remove();
            }
        }

        // Function that CALLS openFileBrowser for Save As (Still needed)
        function handleSaveAsAction(onSaveCompleteCallback = null) {
            const assn_ID = fields.assn_ID.value;
            // Use our helper to get the current directory, with fallback to current file's directory
            let initialPath = getCurrentDirectoryPath();
            if (currentPathFile && currentPathFile.includes('/')) {
                // If we have a current file, prefer its directory over stored path
                const fileDirectory = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                if (fileDirectory.startsWith(getCurrentAreaSegment())) {
                    initialPath = fileDirectory;
                }
            }
            if (!initialPath.endsWith('/')) initialPath += '/';
            let initialFileNameForSaveAs = currentFile ?? "<?php echo $untitledName ?>";

            openFileBrowser(assn_ID, initialPath, initialFileNameForSaveAs, 'save', onSaveCompleteCallback);
        }


        function resolveOpenAction() {
            return new Promise((resolve) => { // Keep the Promise structure

                // Generate unique function names
                const uniqueId = Date.now() + Math.random().toString(36).substring(2);
                const cancelFuncName = `_resolveCancel_${uniqueId}`;
                const dontSaveFuncName = `_resolveDontSave_${uniqueId}`;
                const saveFuncName = `_resolveSave_${uniqueId}`;

                let savedOrInitiated = false; // Define flag within the promise scope

                // Define cleanup function
                const cleanupGlobalFuncs = () => {
                    delete window[cancelFuncName];
                    delete window[dontSaveFuncName];
                    delete window[saveFuncName];
                    console.log("Cleaned up temporary resolve functions");
                };

                // Define temporary functions in the global scope (window)
                window[cancelFuncName] = (event) => {
                    try {
                        closeDialog(event);
                        resolve('cancelled');
                    } finally {
                        cleanupGlobalFuncs(); // Ensure cleanup
                    }
                };

                window[dontSaveFuncName] = (event) => {
                    try {
                        isDocumentChanged = false;
                        closeDialog(event);
                        resolve('notsaved');
                    } finally {
                        cleanupGlobalFuncs(); // Ensure cleanup
                    }
                };

                window[saveFuncName] = async (event) => { // Save needs to be async
                    // Reset flag for this attempt
                    savedOrInitiated = false;
                    try {
                        // Check if file is untitled or has no valid path yet
                        if (!currentPathFile || currentFile === "<?php echo $untitledName ?>") {
                            console.log("Unsaved changes on untitled file. Triggering Save As...");
                            closeDialog(event); // Close this dialog first
                            // Define the callback for after Save As completes
                            const afterSaveAsCallback = (success) => {
                                if (success) {
                                    console.log("Save As successful, resolving original action as 'saved'.");
                                    resolve('saved'); // Resolve the original promise
                                    savedOrInitiated = true;
                                } else {
                                    // Save As failed or was cancelled by user closing browser
                                    console.log("Save As failed or was cancelled. Resolving as cancelled.");
                                    resolve('cancelled'); // Resolve as cancelled
                                    savedOrInitiated = true;
                                }
                                // Ensure cleanup happens after callback logic
                                if (savedOrInitiated) {
                                    cleanupGlobalFuncs();
                                }
                            };

                            // Pass the callback to handleSaveAsAction
                            handleSaveAsAction(afterSaveAsCallback);
                            // Don't resolve immediately, wait for the callback
                        } else {
                            // File exists, perform a regular save
                            console.log("Unsaved changes on existing file. Performing regular save...");
                            const saveSuccess = await saveFile(fields.assn_ID.value);
                            if (saveSuccess) {
                                closeDialog(event);
                                resolve('saved'); // Resolve as saved
                                savedOrInitiated = true;
                            } else {
                                console.log("Save failed, keeping dialog open.");
                                // Don't resolve, don't clean up yet
                            }
                        }
                    } catch (error) {
                        console.error("Error during save attempt in dialog:", error);
                        // Keep dialog open on error during save
                    } finally {
                        // Only cleanup if the promise was resolved via direct save ('saved')
                        // Cleanup for Save As path is handled within the callback
                        if (savedOrInitiated && !window[cancelFuncName]) { // Check if cleanup already happened
                        }
                        // Cleanup for direct save path
                        if (savedOrInitiated && currentPathFile && currentFile !== "<?php echo $untitledName ?>") {
                            cleanupGlobalFuncs();
                        }
                    }
                };

                // Call showDialog with STRING onClick handlers calling the temporary functions
                showDialog({
                    modal: true,
                    title: "Unsaved Changes",
                    dialogMsg: "You have unsaved changes. Do you want to save them first?",
                    rightButtons: [{
                        class: "dialog-button",
                        text: "Cancel",
                        onClick: `${cancelFuncName}(event)`
                    }, {
                        class: "dialog-button",
                        text: "Don't Save",
                        onClick: `${dontSaveFuncName}(event)`
                    }, {
                        class: "dialog-button button-default",
                        text: "Save",
                        onClick: `${saveFuncName}(event)`
                    }]
                });
            });
        }

        // Function to handle the File Browser (Unified Manager)
        async function openFileBrowser(assn_ID, currentPath, activeFileName, mode, onSaveCompleteCallback = null) {
            let dialogTitle = "File Manager";
            let moveMessageHTML = "";
            if (mode === 'open') {
                dialogTitle = "Double-click a file to open";
            } else if (mode === 'save') {
                dialogTitle = "Save file";
            } else if (mode === 'move_target_selection' && activeFileName) {
                dialogTitle = "Select Target Directory";
                moveMessageHTML = `<div style="padding: 5px 0 10px 0; text-align: center; font-weight: bold;">Moving file: <strong>${activeFileName}</strong></div>`;
            } else if (mode === 'multi_move_target_selection' && activeFileName) {
                dialogTitle = "Select Target Directory";
                moveMessageHTML = `<div style="padding: 5px 0 10px 0; text-align: center; font-weight: bold;">Moving: <strong>${activeFileName}</strong></div>`;
            } else if (mode === 'upload_target_selection' && activeFileName) {
                dialogTitle = "Select Target Directory";
                moveMessageHTML = `<div style="padding: 5px 0 10px 0; text-align: center; font-weight: bold;">Select directory for: <strong>${activeFileName}</strong></div>`;
            }
            const existingDialog = document.querySelector(".file-browser-dialog");
            if (existingDialog) {
                const modalContainer = existingDialog.closest('.modal, .non-modal-dialog');
                if (modalContainer) {
                    modalContainer.remove();
                    // Ensure overlay is hidden if no other dialogs remain
                    if (document.querySelectorAll('.modal, .non-modal-dialog').length === 0) {
                        const modalOverlay = document.getElementById('modalOverlay');
                        if (modalOverlay) modalOverlay.style.display = 'none';
                    }
                    console.log("Removed existing file browser dialog.");
                }
            }

            if (mode === 'save' && (!activeFileName || activeFileName === "<?php echo $untitledName ?>")) {
                activeFileName = "<?php echo $untitledName ?>";
            }

            // --- Fetch file list, generate options/table ---
            const fileList = await getFileList(assn_ID, currentPath);
            const directoryOptions = generateDirectoryOptions(currentPath);

            // Determine file type filter based on mode
            let fileTypeFilter = null;
            if (mode === 'browse') {
                fileTypeFilter = 'editable'; // Only show editable files for editing
            } else if (mode === 'open') {
                fileTypeFilter = 'editable'; // Also filter editable files for open mode
            } else if (mode === 'image_browse') {
                fileTypeFilter = 'image'; // Only show image files for image selection
            }

            // Store globally for sorting
            currentFileTypeFilter = fileTypeFilter;

            const fileTableHTML = generateFileTable(fileList.files || [], assn_ID, currentPath, mode, fileTypeFilter);

            // --- Generate UI based on mode ---

            // Determine initial disabled states
            const saveDisabled = !isDocumentChanged || !currentPathFile || currentFile === "<?php echo $untitledName ?>";
            const insertImageDisabled = !currentFile || currentFile === "<?php echo $untitledName ?>" || !currentFile.toLowerCase().endsWith('.md');
            let topActionButtonsContainerHTML = '';
            if (mode !== 'move_target_selection' && mode !== 'multi_move_target_selection' && mode !== 'upload_target_selection' && mode !== 'open' && mode !== 'save') {
                topActionButtonsContainerHTML = `
                <div class="file-browser-actions" style="padding-bottom: 8px; border-bottom: 1px solid #ccc; margin-bottom: 10px; text-align: left; display: flex; align-items: flex-start; gap: 10px;">
                    <div class="file-dropdown dialog-buttons-left" style="flex-shrink: 0; padding-bottom: 6px;">
                        <button class="dialog-button" onclick="toggleFileDropdown()" style="padding: 4px 8px;">File...&nbsp;&nbsp; ▼</button>
                        <div class="file-dropdown-content" id="fileDropdownContent">
                            <a href="#" onclick="handleNewPublicationFromBrowser(event)">New Publication</a>
                            <a href="#" onclick="handleNewFileFromBrowser(event)">New Markdown Doc</a>
                            <hr>
                            <a href="#" onclick="event.preventDefault(); handleOpenFromBrowser('${assn_ID}'); return false;">Open</a>
                            <a href="#" onclick="handleSaveFromBrowser('${assn_ID}', event)" ${saveDisabled ? 'class="file-dropdown-disabled"' : ''}>Save</a>
                            <a href="#" onclick="handleSaveAsActionFromBrowser('${assn_ID}', event)">Save As...</a>
                            <a href="#" onclick="handleCloseEditorFromBrowser(event)">Close</a>
                            <hr>
                            <a href="#" onclick="event.preventDefault(); handleInsertImageFromMenu(); return false;" ${insertImageDisabled ? 'class="file-dropdown-disabled"' : ''}>Insert Image</a>
                            <hr>
                            <a href="#" onclick="handleDuplicateFile('${assn_ID}', event)">Duplicate</a>
                            <a href="#" onclick="handleRenameSelectedFile('${assn_ID}', event)">Rename</a>
                            <a href="#" onclick="handleMoveSelectedFile('${assn_ID}', event)">Move</a>
                            <a href="#" onclick="handleDeleteSelectedFile('${assn_ID}', event)">Delete</a>
                            <hr>
                            <a href="#" onclick="handleUploadClick('${assn_ID}', event)">Upload</a>
                            <a href="#" onclick="handleDownloadSelectedFile('${assn_ID}', event)">Download</a>
                        </div>
                    </div>
                    <div style="font-style: italic; color: <?php echo $color_inactive; ?>; font-size: 0.9em; flex: 1; min-width: 0;">
                        Tip: Double-click a markdown (.md) file to open it or a directory to navigate. Single-click to select. Use the <i class="fas fa-eye" style="font-size: 0.9em;"></i> icon in Action Shortcuts or press Space to preview text files.
                    </div>
                </div>`;
            }

            // Add specific tip for upload target selection mode
            let uploadTipHTML = '';
            if (mode === 'upload_target_selection') {
                uploadTipHTML = `
                <div style="padding: 10px 0; border-bottom: 1px solid #ccc; margin-bottom: 10px;">
                    <div style="padding: 5px 0; font-style: italic; color: <?php echo $color_inactive; ?>; font-size: 0.9em; text-align: center;">
                        Navigate to the directory where you want to upload the file, then click "Upload Here".
                    </div>
                </div>`;
            }

            let saveAsFieldHTML = '';
            if (mode === 'save') {
                saveAsFieldHTML = `
                <div style="margin: auto; width: fit-content; padding-bottom: 5px;">
                    <label for="saveAsFileName" style="margin-right: 5px;">Save As:</label>
                    <input type="text" id="saveAsFileName" name="saveAsFileName" value="${activeFileName}">
                </div>`;
            }

            // --- Main structure of the file browser dialog content ---
            let fileBrowserHTML = `
            ${uploadTipHTML}
            <div style="margin: 0 auto; z-index: 20;" class="file-browser-dialog" data-mode="${mode}" data-current-path="${currentPath}">
                ${moveMessageHTML}
                ${saveAsFieldHTML}
                <div style="margin: auto; text-align: center; padding-bottom: 10px;">
                    <label style="margin-right: 5px;">Directory:</label>
                    
                    <!-- Breadcrumb-style navigation instead of problematic select -->
                    <div id="directoryBreadcrumb" style="display: inline-block; background: #f8f9fa; border: 1px solid #ddd; border-radius: 4px; padding: 4px 8px; font-size: 1.1em;">
                        <!-- Will be populated by JavaScript -->
                    </div>
                </div>
                ${topActionButtonsContainerHTML}
                <div id="browser-table" style="max-height: 500px; overflow-y: auto; border: 1px solid #ccc; width: 100%;">
                    ${fileTableHTML}
                </div>
            </div>
            <br>
`;

            // --- Determine Dialog Buttons (Bottom) ---
            let leftButtons = [];
            let rightButtons = [];

            if (mode === 'open') {
                rightButtons = [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: "closeDialog(event)"
                }, {
                    id: "filebrowser-open-button",
                    class: "dialog-button button-default",
                    text: "Open",
                    onClick: "handleOpenSelectedFile()",
                    disabled: true // Initially disabled until a file is selected
                }];
            } else if (mode === 'move_target_selection') {
                rightButtons = [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: `handleMoveCancel(event)`
                }, {
                    id: "filebrowser-primary-move-button",
                    class: "dialog-button button-default",
                    text: "Move Here",
                    onClick: `handleMoveConfirm()` // New function to confirm and execute move
                }];
            } else if (mode === 'multi_move_target_selection') {
                rightButtons = [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: `handleMultiMoveCancel(event)`
                }, {
                    id: "filebrowser-primary-multi-move-button",
                    class: "dialog-button button-default",
                    text: "Move Files Here",
                    onClick: `handleMultiMoveConfirm()` // New function to confirm and execute multi-file move
                }];
            } else if (mode === 'upload_target_selection') {
                rightButtons = [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: `handleUploadCancel(event)`
                }, {
                    id: "filebrowser-primary-upload-button",
                    class: "dialog-button button-default",
                    text: "Upload Here",
                    onClick: `handleUploadConfirm()` // New function to confirm and execute upload
                }];
            } else if (mode === 'save') {
                // ... existing 'save' mode button logic ...
                const uniqueSaveAsId = Date.now() + Math.random().toString(36).substring(2);
                const saveAsFuncName = `_doSaveAs_${uniqueSaveAsId}`;
                const cancelFuncName = `_cancelSaveAs_${uniqueSaveAsId}`;

                console.log("Creating Save As function:", saveAsFuncName);
                window[saveAsFuncName] = async () => {
                    const fileNameInput = document.getElementById("saveAsFileName");
                    if (!fileNameInput || !fileNameInput.value.trim() || fileNameInput.value.trim() === "<?php echo $untitledName ?>") {
                        alert("Please enter a valid file name.");
                        fileNameInput?.focus();
                        return;
                    }
                    const success = await saveAsFile(assn_ID);
                    console.log("Cleaning up Save As function:", saveAsFuncName);
                    delete window[saveAsFuncName];
                    delete window[cancelFuncName];
                    if (onSaveCompleteCallback) {
                        onSaveCompleteCallback(success);
                    }
                    if (success) {
                        closeDialog(); // Close dialog on successful save as
                    };
                }

                window[cancelFuncName] = () => {
                    console.log("Save As dialog cancelled, cleaning up functions");
                    delete window[saveAsFuncName];
                    delete window[cancelFuncName];
                    closeDialog();
                }

                rightButtons = [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: `${cancelFuncName}()`
                }, {
                    id: "filebrowser-primary-save-button",
                    class: "dialog-button button-default",
                    text: "Save",
                    onClick: `${saveAsFuncName}()`
                }];
            } else { // Default for 'browse' mode or other modes
                rightButtons = [{
                    class: "dialog-button",
                    text: "Close",
                    onClick: "closeDialog(event)"
                }];
            }

            // --- HTML for the "New Folder" button
            let newFolderBtnContainerHTML = '';
            if (mode !== 'move_target_selection' && mode !== 'multi_move_target_selection' && mode !== 'upload_target_selection') { // Don't show "New Folder" when selecting target
                newFolderBtnContainerHTML = `<div class="dialog-buttons-left"><button class="dialog-button" onclick="newFolderDialog('${assn_ID}', getCurrentDirectoryPath(), '${mode}')"><span">&#10133;</span> New Folder</button></div>`;
            }

            // --- Show the dialog ---
            showDialog({
                modal: false, // Non-modal for better UX
                title: dialogTitle,
                dialogMsg: fileBrowserHTML,
                leftButtons: leftButtons,
                rightButtons: rightButtons,
                onOpen: () => {
                    // Target only the file browser modal specifically
                    const fileBrowserModal = document.querySelector('.modal .file-browser-dialog, .non-modal-dialog .file-browser-dialog');
                    if (!fileBrowserModal) return;

                    // Find footer in both modal and non-modal contexts
                    const dialog = fileBrowserModal.closest('.modal, .non-modal-dialog');
                    const footer = dialog?.querySelector('.modal-footer, .dialog-footer');

                    // Add keyboard event listener for spacebar preview
                    const handleFilePreviewKeyPress = (event) => {
                        console.log('Key pressed:', event.key, event.keyCode);
                        // Only handle spacebar when no input elements are focused
                        if (event.keyCode === 32 || event.key === ' ') {
                            const activeElement = document.activeElement;
                            const isInputFocused = activeElement && (
                                activeElement.tagName === 'INPUT' ||
                                activeElement.tagName === 'TEXTAREA' ||
                                activeElement.contentEditable === 'true'
                            );

                            if (!isInputFocused) {
                                // Prevent default scrolling behavior first
                                event.preventDefault();
                                event.stopPropagation();

                                // Find the currently selected row (with selected-row class)
                                const selectedRow = document.querySelector('.file-browser-dialog .selected-row');
                                if (selectedRow && selectedRow.dataset.filePath && selectedRow.dataset.isDirectory === 'false') {
                                    const filePath = selectedRow.dataset.filePath;
                                    const fileName = filePath.split('/').pop();
                                    if (isPreviewableFile(fileName)) {
                                        previewFileContent(filePath, fileName, assn_ID);
                                    }
                                }
                            }
                        }
                    };

                    // Add the event listener to both the dialog and document with capture
                    dialog.addEventListener('keydown', handleFilePreviewKeyPress, true);
                    document.addEventListener('keydown', handleFilePreviewKeyPress, true);

                    // Store the listeners for cleanup using the standard pattern
                    dialog._keyHandler = handleFilePreviewKeyPress;
                    dialog._documentKeyListener = handleFilePreviewKeyPress;

                    // Add custom cleanup for the document listener
                    const originalRemove = dialog.remove;
                    dialog.remove = function() {
                        if (dialog._documentKeyListener) {
                            document.removeEventListener('keydown', dialog._documentKeyListener, true);
                            dialog._documentKeyListener = null;
                        }
                        originalRemove.call(this);
                    };

                    // Create breadcrumb navigation with actual current path
                    const breadcrumbDiv = document.getElementById('directoryBreadcrumb');
                    if (breadcrumbDiv) {
                        // Use the actual currentPath variable from JavaScript scope
                        const path = currentPath;
                        const segments = path.replace(/\/$/, '').split('/');
                        let breadcrumbHTML = '';
                        let builtPath = '';

                        for (let i = 0; i < segments.length; i++) {
                            if (!segments[i]) continue;

                            builtPath += segments[i] + '/';
                            const isLast = i === segments.length - 1;
                            const displayName = segments[i] === 'documents' ? 'Documents' : segments[i];

                            if (isLast) {
                                // Current directory - not clickable
                                breadcrumbHTML += '<span style="color: #333;">' + displayName + '</span>';
                            } else {
                                // Parent directory - clickable
                                breadcrumbHTML += '<a href="#" onclick="navigateDirectory({target: {value: \'' + builtPath + '\'}}, \'' + assn_ID + '\', \'' + mode + '\'); return false;" style="color: #007bff; text-decoration: none;">' + displayName + '</a>';
                                breadcrumbHTML += ' <span style="color: #6c757d; margin: 0 4px;">›</span> ';
                            }
                        }

                        breadcrumbDiv.innerHTML = breadcrumbHTML;
                        console.log("Breadcrumb navigation created for path:", path);
                    }

                    // Insert the New Folder button (Keep) - but prevent duplicates
                    if (footer && newFolderBtnContainerHTML) {
                        // Remove any existing New Folder buttons first
                        const existingNewFolderContainers = footer.querySelectorAll('.dialog-buttons-left');
                        existingNewFolderContainers.forEach(container => {
                            if (container.querySelector('button[onclick*="newFolderDialog"]')) {
                                container.remove();
                            }
                        });

                        // Now add the new one
                        if (!footer.querySelector('.dialog-buttons-left')) {
                            footer.insertAdjacentHTML("afterbegin", newFolderBtnContainerHTML);
                        }
                    }

                    // With CSS updates, most styling is handled automatically
                    // Just ensure space-between when we have left content
                    if (footer) {
                        const hasLeftContent = footer.querySelector('.dialog-buttons-left');
                        if (hasLeftContent) {
                            footer.style.justifyContent = 'space-between';
                        }
                    }

                    // Focus filename input in 'save' mode (Keep)
                    if (mode === 'save') {
                        document.getElementById('saveAsFileName')?.focus();
                        document.getElementById('saveAsFileName')?.select();
                    }
                    // Only reset selectedFilePathForOpen in save mode or when initially opening
                    // Don't reset it in browse mode as user might have already selected a file
                    if (mode === 'save' || mode === 'upload_target_selection' || mode === 'move_target_selection' || mode === 'multi_move_target_selection') {
                        selectedFilePathForOpen = null; // Ensure no file is pre-selected visually or logically
                    } else if (mode === 'open') {
                        selectedFilePathForOpen = null; // Reset for open mode
                    }

                    // Update Open button state if in open mode
                    if (mode === 'open') {
                        updateOpenButton();
                    }
                }
            });
        }

        // --- Function to update existing browser view ---
        async function updateBrowserView(assn_ID, newPath, mode) {
            console.log("updateBrowserView called with:", {
                assn_ID: assn_ID,
                newPath: newPath,
                mode: mode
            });

            // Find the existing dialog and its components
            const dialogDiv = document.querySelector(".file-browser-dialog");
            const tableDiv = document.getElementById("browser-table");

            if (!dialogDiv || !tableDiv) {
                console.error("Cannot update browser view: Dialog components not found.", {
                    dialogDiv: !!dialogDiv,
                    tableDiv: !!tableDiv
                });
                // Fall back to full refresh
                await openFileBrowser(assn_ID, newPath, null, mode);
                return;
            }

            // Show some loading indicator (optional)
            const colspanValue = mode === 'upload_target_selection' ? '5' : '5'; // All modes use 5 columns
            tableDiv.innerHTML = `<tr><td colspan="${colspanValue}" style="text-align: center; padding: 20px;"><img src="<?php echo $url_path_kit_images ?>processing.gif" width="20px"> Loading...</td></tr>`;

            try {
                // Fetch new data
                console.log("Fetching file list for:", newPath);
                const newFileList = await getFileList(assn_ID, newPath);

                // Check if getFileList returned an error
                if (newFileList.error) {
                    throw new Error(newFileList.error);
                }

                // Determine file type filter based on mode
                let fileTypeFilter = null;
                if (mode === 'browse') {
                    fileTypeFilter = 'editable'; // Only show editable files for editing
                } else if (mode === 'image_browse') {
                    fileTypeFilter = 'image'; // Only show image files for image selection
                }

                // Store globally for sorting
                currentFileTypeFilter = fileTypeFilter;

                const newTableHTML = generateFileTable(newFileList.files || [], assn_ID, newPath, mode, fileTypeFilter);

                // Update the DOM
                console.log("Updating DOM with new content");
                tableDiv.innerHTML = newTableHTML;

                // Update breadcrumb navigation
                const breadcrumbDiv = document.getElementById('directoryBreadcrumb');
                if (breadcrumbDiv) {
                    const segments = newPath.replace(/\/$/, '').split('/');
                    let breadcrumbHTML = '';
                    let builtPath = '';

                    for (let i = 0; i < segments.length; i++) {
                        if (!segments[i]) continue;

                        builtPath += segments[i] + '/';
                        const isLast = i === segments.length - 1;
                        const displayName = segments[i] === 'documents' ? 'Documents' : segments[i];

                        if (isLast) {
                            // Current directory - not clickable
                            breadcrumbHTML += '<span style="color: #333;">' + displayName + '</span>';
                        } else {
                            // Parent directory - clickable
                            breadcrumbHTML += '<a href="#" onclick="navigateDirectory({target: {value: \'' + builtPath + '\'}}, \'' + assn_ID + '\', \'' + mode + '\'); return false;" style="color: #007bff; text-decoration: none;">' + displayName + '</a>';
                            breadcrumbHTML += ' <span style="color: #6c757d; margin: 0 4px;">›</span> ';
                        }
                    }

                    breadcrumbDiv.innerHTML = breadcrumbHTML;
                    console.log("Updated breadcrumb for path:", newPath);
                }

                // Update the stored path on the dialog
                dialogDiv.dataset.currentPath = newPath;

                // Also update sessionStorage for use by other dialogs
                sessionStorage.setItem("currentPath", newPath);

                // Reset selection state
                selectedFilePathForOpen = null;
                clearFileSelection();

            } catch (error) {
                console.error("Error updating browser view:", error);
                tableDiv.innerHTML = `<tr><td colspan="${colspanValue}" style="text-align: center; padding: 10px; color: red;">Error loading directory: ${error.message}</td></tr>`;
            }
        }

        // Function to generate directory options for the dropdown (Parent Hierarchy)
        function generateDirectoryOptions(optionsPath) {
            const currentAreaSegment = getCurrentAreaSegment();

            // Ensure we have a valid path that starts with current area segment
            if (!optionsPath || optionsPath === "") {
                optionsPath = currentAreaSegment;
            }

            // If path doesn't start with current area segment, prepend it properly
            if (!optionsPath.startsWith(currentAreaSegment)) {
                // Handle case where optionsPath might be a relative path within current area
                if (optionsPath.startsWith('/')) {
                    optionsPath = optionsPath.substring(1); // Remove leading slash
                }
                optionsPath = currentAreaSegment + optionsPath;
            }

            // Ensure path ends with /
            if (!optionsPath.endsWith('/')) {
                optionsPath += '/';
            }

            // Split path into segments, removing trailing slash first
            const pathSegments = optionsPath.substring(0, optionsPath.length - 1).split('/');
            let builtPath = "";
            let optionsHTML = "";

            // Build options from root up to the current path's segments
            for (let i = 0; i < pathSegments.length; i++) {
                // Skip empty segments that might result from multiple slashes
                if (!pathSegments[i]) continue;

                builtPath += pathSegments[i] + '/';
                const isSelected = (builtPath === optionsPath);

                // Display name is the segment name, but show "documents" for the root
                let displayName = pathSegments[i];
                if (i === 0 && pathSegments[i] === "documents") {
                    displayName = "documents (root)";
                }

                optionsHTML += `<option value="${builtPath}" ${isSelected ? "selected" : ""}>${displayName}</option>`;
            }

            // If optionsHTML is empty (e.g., invalid path), default to documents/
            if (!optionsHTML) {
                optionsHTML = `<option value="${documentsSegment}" selected>documents (root)</option>`;
            }

            return optionsHTML;
        }

        // File table sorting state
        let currentSortColumn = 'name';
        let currentSortDirection = 'asc'; // 'asc' or 'desc'
        let currentFileList = []; // Store current file list for re-sorting
        let currentFileTypeFilter = null; // Store current file type filter for re-sorting

        // Function to sort the file table
        function sortFileTable(column) {
            try {
                console.log('sortFileTable called with column:', column);
                console.log('currentFileList length:', currentFileList.length);

                if (currentFileList.length === 0) {
                    console.warn('No files to sort - currentFileList is empty');
                    return;
                }

                // Toggle direction if clicking the same column, otherwise default to ascending
                if (currentSortColumn === column) {
                    currentSortDirection = currentSortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    currentSortColumn = column;
                    currentSortDirection = 'asc';
                }

                console.log('Sort settings:', currentSortColumn, currentSortDirection);

                // Update visual indicators
                updateSortIndicators();

                // Re-sort and regenerate the table
                const fileTableContainer = document.querySelector('#file-table-container tbody');
                console.log('File table container found:', !!fileTableContainer);

                if (fileTableContainer) {
                    console.log('Proceeding with sort and update');
                    const sortedFiles = sortFiles([...currentFileList], currentSortColumn, currentSortDirection);
                    console.log('Sorted files:', sortedFiles.length, 'items');
                    updateFileTableRows(sortedFiles);
                } else {
                    console.error('File table container not found');
                }
            } catch (error) {
                console.error('Error sorting file table:', error);
            }
        }

        // Function to sort files while keeping directories first
        function sortFiles(fileList, column, direction) {
            return fileList.sort((a, b) => {
                // Always keep directories first
                if (a.type === 'directory' && b.type !== 'directory') return -1;
                if (a.type !== 'directory' && b.type === 'directory') return 1;

                // Both are same type, sort by specified column
                let comparison = 0;

                switch (column) {
                    case 'name':
                        comparison = a.name.localeCompare(b.name, undefined, {
                            numeric: true,
                            sensitivity: 'base'
                        });
                        break;
                    case 'size':
                        // Handle null/undefined sizes and directory sizes
                        const sizeA = (a.size !== null && a.size !== undefined) ? a.size : 0;
                        const sizeB = (b.size !== null && b.size !== undefined) ? b.size : 0;
                        comparison = sizeA - sizeB;
                        break;
                    case 'modified':
                        // Handle various date formats - convert to timestamps for comparison
                        let dateA, dateB;

                        if (a.modified) {
                            // Check if it's already a timestamp (number) or needs parsing
                            dateA = typeof a.modified === 'number' ? a.modified : new Date(a.modified).getTime();
                        } else {
                            dateA = 0;
                        }

                        if (b.modified) {
                            dateB = typeof b.modified === 'number' ? b.modified : new Date(b.modified).getTime();
                        } else {
                            dateB = 0;
                        }

                        // Handle invalid dates
                        if (isNaN(dateA)) dateA = 0;
                        if (isNaN(dateB)) dateB = 0;

                        comparison = dateA - dateB;
                        break;
                    default:
                        comparison = a.name.localeCompare(b.name);
                }

                return direction === 'asc' ? comparison : -comparison;
            });
        }

        // Function to update sort indicators in headers
        function updateSortIndicators() {
            // Clear all indicators
            const indicators = ['sort-name-indicator', 'sort-size-indicator', 'sort-modified-indicator'];
            indicators.forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    element.textContent = '';
                }
            });

            // Set indicator for current sort column
            const currentIndicator = document.getElementById(`sort-${currentSortColumn}-indicator`);
            if (currentIndicator) {
                currentIndicator.textContent = currentSortDirection === 'asc' ? '▲' : '▼';
            }
        }

        // Function to update file table rows with sorted data
        function updateFileTableRows(sortedFiles) {
            console.log('updateFileTableRows called with', sortedFiles.length, 'files');

            const fileTableContainer = document.querySelector('#file-table-container tbody');
            if (!fileTableContainer) {
                console.error('File table container tbody not found');
                return;
            }

            console.log('Container found, getting context...');

            // Get current context for regenerating rows
            const assn_ID = getAssnID();
            const currentPath = getCurrentBrowserPath();
            const mode = getBrowserMode();

            console.log('Context:', {
                assn_ID,
                currentPath,
                mode,
                filter: currentFileTypeFilter
            });

            // Check if generateFileTableRows function exists
            if (typeof generateFileTableRows !== 'function') {
                console.error('generateFileTableRows function not found');
                return;
            }

            // Regenerate table body HTML with sorted files
            const tableBodyHTML = generateFileTableRows(sortedFiles, assn_ID, currentPath, mode, currentFileTypeFilter);

            fileTableContainer.innerHTML = tableBodyHTML;
        }

        // Helper function to get current browser path
        function getCurrentBrowserPath() {
            // Try to get from dialog context, session storage, or global variable
            const dialogDiv = document.querySelector('.file-browser-dialog');
            if (dialogDiv && dialogDiv.dataset.currentPath) {
                return dialogDiv.dataset.currentPath;
            }
            return sessionStorage.getItem("currentPath") || window.currentPath || '';
        }

        // Helper function to get current browser mode
        function getBrowserMode() {
            // Try to get from dialog context or default to browse
            const dialogDiv = document.querySelector('.file-browser-dialog');
            if (dialogDiv && dialogDiv.dataset.mode) {
                return dialogDiv.dataset.mode;
            }
            return 'browse';
        }

        // Helper function to determine if Actions column should be shown
        function shouldShowActionsColumn(mode) {
            // Hide Actions column for modes that only show placeholder text
            const modesWithoutActions = [
                'open',
                'save',
                'move_target_selection',
                'multi_move_target_selection',
                'upload_target_selection'
            ];
            return !modesWithoutActions.includes(mode);
        }

        // NOTE: getAssnID() function is defined earlier in this file with enhanced error handling

        // Function to generate file table rows HTML from sorted file list
        function generateFileTableRows(fileList, assn_ID, currentPath, mode, fileTypeFilter = null) {
            return fileList.map(file => {
                // Construct full path for navigation/selection
                const fullPathToItem = currentPath + file.name + (file.type === "directory" ? "/" : "");
                const isDirectory = file.type === "directory";
                const isFile = !isDirectory;

                // Check if file is active based on file type filtering
                let isFileActive = true;
                if (isFile && fileTypeFilter) {
                    if (fileTypeFilter === 'editable') {
                        isFileActive = isEditableFile(file.name);
                    } else if (fileTypeFilter === 'image') {
                        isFileActive = isImageFile(file.name);
                    }
                }

                // Define icon based on type
                const icon_folder_file = isDirectory ? '&#128193;' : '&#128196;'; // Folder and File icons
                const icon_folderfile_size = isDirectory ? '.9em' : '0.8em'; // Folder and File icons

                let modifiedDateStr = '';
                if (file.modified) { // Check if modified timestamp exists
                    try {
                        // Convert PHP timestamp (seconds) to JS timestamp (milliseconds)
                        const date = new Date(file.modified * 1000); // Format date/time
                        modifiedDateStr = date.toLocaleString(undefined, {
                            year: 'numeric',
                            month: 'numeric',
                            day: 'numeric',
                            hour: 'numeric',
                            minute: '2-digit'
                        });
                    } catch (e) {
                        console.error("Error formatting date:", e, "Timestamp:", file.modified);
                        modifiedDateStr = 'Invalid Date';
                    }
                }

                let rowClass = isDirectory ? "directory-row" : "file-row";
                let rowOnClick = '';
                let actionsHTML = ''; // Initialize actions for this row

                // Apply special styling for markdown files
                let markdownFileStyle = '';
                if (isFile && file.name.toLowerCase().endsWith('.md')) {
                    markdownFileStyle = 'color: #2560AC !important; font-weight: 500 !important;';
                }

                // Set cursor style based on type and mode - all files are now active for operations
                let rowStyle = 'cursor: ' + (isDirectory ? "pointer" :
                    (mode === 'browse' || mode === 'open' ? "pointer" : "default")) + ';';

                // Escape path components for use in HTML attributes/JS strings
                const escapedPath = fullPathToItem.replace(/'/g, "\\'");
                const escapedMode = mode.replace(/'/g, "\\'");
                const escapedCurrentPath = currentPath.replace(/'/g, "\\'");
                const escapedFileName = file.name.replace(/'/g, "\\'");

                if (isDirectory) {
                    // Directory click handling is now managed by handleRowClick function
                    if (mode === 'move_target_selection') {
                        actionsHTML = '<em>(target selection)</em>'; // No actions for directories in this mode
                        rowStyle = 'cursor: pointer'; // Still navigable
                    } else if (mode === 'multi_move_target_selection') {
                        actionsHTML = '<em>(multi-directory move target selection)</em>'; // No actions for directories in this mode
                        rowStyle = 'cursor: pointer'; // Still navigable
                    } else if (mode === 'upload_target_selection') {
                        actionsHTML = '<em>(upload target selection)</em>'; // No actions for directories in this mode
                        rowStyle = 'cursor: pointer'; // Still navigable
                    } else {
                        // Show action buttons for directories - CSS will hide column when needed
                        // Fixed width containers for consistent column alignment - directories don't have eye icon
                        actionsHTML = `<div style="display: flex; align-items: center; justify-content: flex-start; white-space: nowrap;">
                            <div style="width: 20px; display: flex; justify-content: center;"></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Duplicate Directory" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="event.stopPropagation(); selectFileForOpening(this.closest('tr'), '${escapedPath}'); handleDuplicateDirectory('${assn_ID}')"><i class="material-icons" style="font-size: 1.05em;">content_copy</i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Rename Directory" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleRenameClick(this, '${escapedPath}', '${assn_ID}', '${escapedMode}')"><i class="fas fa-pen" style="font-size: 1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Delete Directory" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; color: red; vertical-align: middle;" onclick="handleDeleteClick(this, '${escapedPath}', '${assn_ID}', '${escapedMode}')"><i class="fas fa-trash" style="font-size: 1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Download Directory as ZIP" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleDownloadDirectory(event, '${assn_ID}', '${escapedPath}')"><i class="fas fa-download" style="font-size:1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Move Directory" style="margin: 0; padding: 1px 1px; font-size: .8em; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleMoveInit(event, '${assn_ID}', '${escapedPath}', '${escapedMode}', '${escapedCurrentPath}')"><i class="fas fa-arrows-alt" style="font-size:16px"></i></button></div>
                        </div>
                    `;
                    }

                    // Set click handlers for directories in all interactive modes
                    if (mode === 'browse' || mode === 'open' || mode === 'save' || mode === 'move_target_selection' || mode === 'multi_move_target_selection' || mode === 'upload_target_selection') {
                        rowOnClick = `onclick="handleRowClick(event, this, '${escapedPath}')" ondblclick="handleDoubleClick(event, this, '${escapedPath}', '${assn_ID}')"`;
                    }
                } else { // isFile
                    if (mode === 'move_target_selection') {
                        actionsHTML = '<em>(target selection)</em>'; // No actions for files in this mode
                        rowOnClick = ''; // Files are not selectable/actionable
                        rowStyle = 'cursor: default; color: #777;';
                    } else if (mode === 'multi_move_target_selection') {
                        actionsHTML = '<em>(multi-file move target selection)</em>'; // No actions for files in this mode
                        rowOnClick = ''; // Files are not selectable/actionable
                        rowStyle = 'cursor: default; color: #777;';
                    } else if (mode === 'upload_target_selection') {
                        actionsHTML = '<em>(upload target selection)</em>'; // No actions for files in this mode
                        rowOnClick = ''; // Files are not selectable/actionable
                        rowStyle = 'cursor: default; color: #777;';
                    } else {
                        // Show action buttons for all files - CSS will hide column when needed
                        // Generate eye icon for previewable files, or dummy placeholder for alignment
                        const eyeIconHTML = isPreviewableFile(file.name) ?
                            `<button class="dialog-button preview-btn" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Preview File Content" 
                                style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; font-size: 1.0em; vertical-align: middle;" 
                                onclick="event.stopPropagation(); previewFileContent('${escapedPath}', '${escapedFileName}', '${assn_ID}')"><i class="fas fa-eye" style="font-size: 1.0em;"></i></button>` :
                            `<span style="margin: 0; padding: 1px 1px; font-size: 1.0em; color: transparent; user-select: none; display: inline-block; vertical-align: middle; width: 16px;"><i class="fas fa-eye" style="font-size: 1.0em;"></i></span>`;

                        // Fixed width containers for consistent column alignment
                        actionsHTML = `<div style="display: flex; align-items: center; justify-content: flex-start; white-space: nowrap;">
                            <div style="width: 20px; display: flex; justify-content: center;">${eyeIconHTML}</div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Duplicate File" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="event.stopPropagation(); selectFileForOpening(this.closest('tr'), '${escapedPath}'); handleDuplicateFile('${assn_ID}')"><i class="material-icons" style="font-size: 1.05em;">content_copy</i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Rename File" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleRenameClick(this, '${escapedCurrentPath}${escapedFileName}', '${assn_ID}', '${escapedMode}')"><i class="fas fa-pen" style="font-size: 1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Delete File" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; color: red; vertical-align: middle;" onclick="handleDeleteClick(this, '${escapedCurrentPath}${escapedFileName}', '${assn_ID}', '${escapedMode}')"><i class="fas fa-trash" style="font-size: 1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Download File" style="margin: 0; padding: 1px 1px; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleDownloadClick(event, '${assn_ID}', '${escapedCurrentPath}${escapedFileName}')"><i class="fas fa-download" style="font-size:1.0em;"></i></button></div><span style="width: 6px;"></span>
                            <div style="width: 20px; display: flex; justify-content: center;"><button class="dialog-button" 
                                data-toggle="tooltip" 
                                data-placement="top" 
                                title="Move File" style="margin: 0; padding: 1px 1px; font-size: .8em; background: none; border: none; cursor: pointer; vertical-align: middle;" onclick="handleMoveInit(event, '${assn_ID}', '${escapedCurrentPath}${escapedFileName}', '${escapedMode}', '${escapedCurrentPath}')"><i class="fas fa-arrows-alt" style="font-size:16px"></i></button></div>
                        </div>`;

                        // Row is selectable in 'browse', 'open', and 'save' modes for all files
                        if (mode === 'browse' || mode === 'open' || mode === 'save') {
                            rowOnClick = `onclick="handleRowClick(event, this, '${escapedPath}')" ondblclick="handleDoubleClick(event, this, '${escapedPath}', '${assn_ID}')"`;
                        } else { // Other modes
                            rowOnClick = ''; // Not selectable in other modes
                        }
                    }
                }

                // Generate checkbox for files (not directories) 
                let checkboxHTML = '';
                if (isFile && (mode === 'browse')) {
                    checkboxHTML = `<input type="checkbox" class="file-checkbox" value="${escapedPath}" onchange="handleFileCheckboxChange(event, '${escapedPath}')" onclick="event.stopPropagation()">`;
                }

                // Build tooltip for markdown files to highlight their special status
                let tooltipAttr = '';
                if (isFile && file.name.toLowerCase().endsWith('.md')) {
                    tooltipAttr = `title="Markdown file - editable in the document editor"`;
                }

                // Build the table row HTML with drag & drop support
                return `
                    <tr class="${rowClass} draggable-row" style="${rowStyle}" ${rowOnClick} ${tooltipAttr}
                        data-file-path="${fullPathToItem}" data-is-directory="${isDirectory}"
                        draggable="true" 
                        ondragstart="handleDragStart(event, '${escapedPath}', ${isDirectory})"
                        ondragover="handleDragOver(event)"
                        ondrop="handleDrop(event, '${escapedPath}', ${isDirectory})"
                        ondragenter="handleDragEnter(event)"
                        ondragleave="handleDragLeave(event)"
                        onselectstart="return false;">
                        <td class="checkbox-cell" style="text-align: center;">${checkboxHTML}</td>
                        <td><span style="font-size: ${icon_folderfile_size} ">${icon_folder_file} </span><span class="file-table-cell-text" style="${markdownFileStyle}">${file.name}</span></td>
                        <td><span class="file-table-cell-text-small">${file.size !== null ? formatFileSize(file.size) : ''}</span></td>
                       <td style="white-space: nowrap;"><span class="file-table-cell-text-small">${modifiedDateStr}</span></td>
                        <td class="actions-cell" style="white-space: nowrap; width: 145px !important; min-width: 145px !important; max-width: 145px !important;">${actionsHTML}</td>
                    </tr>`;
            }).join(''); // Join all generated row strings together
        }

        // Function to generate the file table
        function generateFileTable(fileList, assn_ID, currentPath, mode, fileTypeFilter = null) {
            // Ensure currentPath ends with a slash for consistent concatenation
            if (currentPath && !currentPath.endsWith('/')) {
                currentPath += '/';
            }

            let tableBodyHTML = ''; // Initialize body HTML
            let filteredFiles = [];

            if (fileList && fileList.length > 0) {
                filteredFiles = fileList.filter(file => {
                    // For upload target selection, only show directories
                    if (mode === 'upload_target_selection') {
                        return (file.type === 'directory' /* && file.name.search("temp") === -1 */ ); // Commented out temp filter
                    }

                    // Filter out invisible files:
                    // 1. Files starting with a dot (.)
                    // 2. Files starting with an underscore (_)
                    // 3. Files with names containing "INVISIBLE" (case-insensitive)
                    // 4. Keep all directories visible regardless of name (temp filter commented out)
                    return (file.type === 'directory' /* && file.name.search("temp") === -1 */ ) || // Commented out temp filter for directories
                        (!file.name.startsWith(".") &&
                            !file.name.startsWith("_") &&
                            !file.name.startsWith("~") &&
                            /* file.name.search("temp") === -1 && */ // Commented out temp filter for files
                            !file.name.toUpperCase().includes("INVISIBLE"));
                });

                // Store current file list for sorting
                currentFileList = [...filteredFiles];
                currentFileTypeFilter = fileTypeFilter;

                // Sort files using the current sort settings
                const sortedFiles = sortFiles(filteredFiles, currentSortColumn, currentSortDirection);

                tableBodyHTML = generateFileTableRows(sortedFiles, assn_ID, currentPath, mode, fileTypeFilter);
            } else {
                // Display message if directory is empty
                if (mode === 'upload_target_selection') {
                    tableBodyHTML = `<tr><td colspan="5" style="text-align: center; padding: 20px; font-style: italic; background-color: #f9f9f9; border: 1px solid #ddd;">No subdirectories found in this location</td></tr>`;
                } else {
                    tableBodyHTML = `<tr><td colspan="5" style="text-align: center; padding: 10px; font-style: italic;">Empty directory</td></tr>`;
                }
            }

            // Determine table header based on mode and whether there are directories to display
            let tableHeaderHTML = '';
            if (mode === 'upload_target_selection') {
                // Show only directories in upload target selection mode
                const directoriesExist = filteredFiles.some(file => file.type === 'directory');
                if (directoriesExist) {
                    tableHeaderHTML = `
                        <thead>
                            <tr style="font-size: .8em; font-weight: bold;">
                                <th style="width: 30px; min-width: 30px; max-width: 30px;"></th>
                                <th>Directory Name</th>
                                <th style="width: 80px; min-width: 60px; max-width: 80px;"></th>
                                <th style="width: 55px; min-width: 55px; max-width: 55px;"></th>
                                <th style="width: 188px; min-width: 188px; max-width: 188px;"></th>
                            </tr>
                        </thead>`;
                } else {
                    tableHeaderHTML = `
                        <thead>
                            <tr style="font-size: .8em; font-weight: bold;">
                                <th style="width: 30px; min-width: 30px; max-width: 30px;"></th>
                                <th>Directory Name</th>
                                <th style="width: 80px; min-width: 60px; max-width: 80px;"></th>
                                <th style="width: 55px; min-width: 55px; max-width: 55px;"></th>
                            </tr>
                        </thead>`;
                }
            } else {
                // Full table header for other modes
                tableHeaderHTML = `
                    <thead>
                        <tr style="font-size: .8em; font-weight: bold;">
                            <th class="checkbox-column" style="width: 30px; min-width: 30px; max-width: 30px;"><input type="checkbox" id="selectAll" onchange="toggleSelectAll()" 
                                data-toggle="tooltip" 
                                data-placement="bottom" 
                                title="Select/Deselect All Files"></th>
                            <th style="cursor: pointer; user-select: none;" onclick="sortFileTable('name')" id="sort-name">
                                Name <span id="sort-name-indicator">▲</span>
                            </th>
                            <th style="width: 80px; min-width: 60px; max-width: 80px; cursor: pointer; user-select: none;" onclick="sortFileTable('size')" id="sort-size">
                                Size <span id="sort-size-indicator"></span>
                            </th>
                            <th style="width: 55px; min-width: 55px; max-width: 55px; cursor: pointer; user-select: none;" onclick="sortFileTable('modified')" id="sort-modified">
                                Date Modified <span id="sort-modified-indicator"></span>
                            </th>
                            <th class="actions-column" style="width: 145px !important; min-width: 145px !important; max-width: 145px !important; text-align:center">Action Shortcuts</th>
                        </tr>
                    </thead>`;
            }

            // Determine if actions column should be hidden
            const hideActionsColumn = (mode === 'open' || mode === 'save' || mode === 'move_target_selection' || mode === 'multi_move_target_selection' || mode === 'upload_target_selection');
            const tableClass = hideActionsColumn ? 'browse-table hide-actions-column' : 'browse-table';

            const tableHTML = `
                <style>
                    .hide-actions-column .actions-column { display: none; }
                    .hide-actions-column .actions-cell { display: none; }
                    .hide-actions-column .checkbox-column { display: none; }
                    .hide-actions-column .checkbox-cell { display: none; }
                </style>
                <div id="file-table-container">
                    <table class="${tableClass}" border="0" style="border-collapse: collapse; width: 100%; table-layout: fixed;">
                        ${tableHeaderHTML}
                        <tbody>
                            ${tableBodyHTML}
                        </tbody>
                    </table>
                </div>`;

            // Set up sort indicators after table is created
            setTimeout(() => {
                updateSortIndicators();
            }, 10);

            return tableHTML;
        }

        // Helper function to determine if a file can be previewed
        function isPreviewableFile(fileName) {
            const extension = fileName.toLowerCase().split('.').pop();
            const previewableExtensions = [
                'md', 'txt', 'html', 'htm', 'rmd', 'r', 'js', 'css', 'json', 'xml',
                'yml', 'yaml', 'csv', 'log', 'sql', 'php', 'py', 'rb', 'java', 'c',
                'cpp', 'h', 'sh', 'bat', 'ini', 'conf', 'tex', 'rtf'
            ];
            return previewableExtensions.includes(extension);
        }

        // Function to preview file content
        async function previewFileContent(filePath, fileName, assnID) {
            try {
                const formData = new FormData();
                formData.append("action", "openFile");
                formData.append("assn_ID", assnID);
                formData.append("pathFile", filePath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: formData,
                });

                if (response.ok) {
                    const result = await response.json();
                    if (result.error) {
                        showDialog({
                            title: 'Error',
                            dialogMsg: 'Error loading file: ' + result.error,
                            rightButtons: [{
                                label: 'Close',
                                action: 'closeDialog()',
                                isPrimary: false
                            }]
                        });
                        return;
                    }

                    // Limit content size for preview (first 10,000 characters)
                    let content = result.content || '';
                    let truncated = false;
                    if (content.length > 10000) {
                        content = content.substring(0, 10000);
                        truncated = true;
                    }

                    // Create preview dialog with file content
                    const truncationNote = truncated ?
                        '<div style="background-color: #fff3cd; border: 1px solid #ffeaa7; border-radius: 4px; padding: 8px; margin-bottom: 10px; font-size: 0.9em;"><strong>Note:</strong> Content truncated to first 10,000 characters for preview.</div>' : '';

                    const dialogContent = `
                        <div style="margin-bottom: 15px;">
                            <strong>File:</strong> ${fileName}<br>
                            <strong>Path:</strong> ${filePath}<br>
                            <strong>Size:</strong> ${result.content ? result.content.length.toLocaleString() : 'Unknown'} characters
                        </div>
                        ${truncationNote}
                        <div style="border: 1px solid #ddd; border-radius: 4px; padding: 10px; background-color: #f8f9fa; max-height: 400px; overflow-y: auto;">
                            <pre style="margin: 0; white-space: pre-wrap; font-family: 'Courier New', monospace; font-size: 14px;">${content.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</pre>
                        </div>
                    `;

                    // Create a unique dialog ID for preview to avoid conflict with file manager
                    const previewDialogId = 'preview_dialog_' + Date.now();

                    // Use a temporary custom showDialog approach for preview
                    const previewDialog = document.createElement('div');
                    previewDialog.id = previewDialogId;
                    previewDialog.classList.add("non-modal-dialog");
                    previewDialog.style.zIndex = '2000'; // Higher than file manager dialog

                    previewDialog.innerHTML = `
                        <div class="dialog-header">
                            <h4 class="dialog-title">File Preview</h4>
                            <button type="button" class="dialog-close" aria-label="Close" onclick="document.getElementById('${previewDialogId}').remove()">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="dialog-body">
                            ${dialogContent}
                        </div>
                        <div class="dialog-footer">
                            <div class="dialog-buttons-right">
                                <button type="button" class="btn btn-secondary dialog-button" onclick="document.getElementById('${previewDialogId}').remove()">Close</button>
                            </div>
                        </div>
                    `;

                    // Apply dialog styling
                    previewDialog.style.display = 'block';
                    previewDialog.style.setProperty('resize', 'both', 'important');
                    previewDialog.style.setProperty('overflow', 'auto', 'important');
                    previewDialog.style.setProperty('position', 'absolute', 'important');
                    previewDialog.style.setProperty('min-width', '400px', 'important');
                    previewDialog.style.setProperty('min-height', '300px', 'important');
                    previewDialog.style.setProperty('transform', 'none', 'important');
                    previewDialog.style.setProperty('width', '800px', 'important');
                    previewDialog.style.setProperty('max-height', '80vh', 'important');
                    previewDialog.style.setProperty('visibility', 'visible', 'important');

                    // Position dialog in center-right area to avoid overlap with file manager
                    const windowWidth = window.innerWidth;
                    const windowHeight = window.innerHeight;
                    const dialogWidth = 800;
                    const dialogHeight = Math.min(600, windowHeight * 0.8);

                    const left = windowWidth - dialogWidth - 50; // Position towards right side
                    const top = (windowHeight - dialogHeight) / 2;

                    previewDialog.style.setProperty('top', Math.max(50, top) + 'px', 'important');
                    previewDialog.style.setProperty('left', Math.max(50, left) + 'px', 'important');
                    previewDialog.style.setProperty('height', dialogHeight + 'px', 'important');

                    document.body.appendChild(previewDialog);

                } else {
                    showDialog({
                        title: 'Error',
                        dialogMsg: 'Failed to load file: ' + response.statusText,
                        rightButtons: [{
                            label: 'Close',
                            action: 'closeDialog()',
                            isPrimary: false
                        }]
                    });
                }

            } catch (error) {
                showDialog({
                    title: 'Error',
                    dialogMsg: 'Error loading file: ' + error.message,
                    rightButtons: [{
                        label: 'Close',
                        action: 'closeDialog()',
                        isPrimary: false
                    }]
                });
            }
        }

        async function handleNewPublicationFromBrowser(event, skipUnsavedCheck = false) {
            console.log("=== handleNewPublicationFromBrowser CALLED ===");
            if (event) {
                event.preventDefault();
            }

            // Check for unsaved changes first (same pattern as handleNewFile)
            let result = 'proceed'; // Assume proceed if no changes
            if (isDocumentChanged && !skipUnsavedCheck) {
                console.log("Unsaved changes detected for New Publication action, showing dialog...");
                // Set bypass flag to prevent validation loop during save
                bypassPublicationValidation = true;
                try {
                    result = await resolveOpenAction(); // Wait for user decision
                    console.log("New Publication action dialog resolved with:", result);
                } finally {
                    // Always reset the bypass flag
                    bypassPublicationValidation = false;
                }
            } else if (skipUnsavedCheck) {
                console.log("Skipping unsaved changes check as requested");
            }

            // Only proceed if saved, not saved, or no changes initially
            if (result !== 'saved' && result !== 'notsaved' && result !== 'proceed') {
                console.log("New Publication action cancelled or save failed.");
                return; // Exit if cancelled or save failed
            }

            console.log("About to show New Publication dialog...");
            const assn_ID = getAssnID(); // Use the safer helper function instead of direct access
            console.log("Got assn_ID:", assn_ID);

            console.log("Calling showDialog for New Publication...");
            showDialog({
                modal: true,
                title: 'New Publication',
                dialogMsg: `
                    <div style="margin-bottom: 15px;">
                        <label for="publicationTitle" style="display: block; margin-bottom: 5px; font-weight: bold;">Document Title:</label>
                        <input type="text" id="publicationTitle" placeholder="Enter document title" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label for="publicationSubtitle" style="display: block; margin-bottom: 5px; font-weight: bold;">Subtitle (optional):</label>
                        <input type="text" id="publicationSubtitle" placeholder="Enter subtitle if desired" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label for="publicationFileName" style="display: block; margin-bottom: 5px; font-weight: bold;">Publication File Name:</label>
                        <input type="text" id="publicationFileName" placeholder="Enter publication file name (e.g., My Publication.md)" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label for="publicationAuthor" style="display: block; margin-bottom: 5px; font-weight: bold;">Author:</label>
                        <input type="text" id="publicationAuthor" placeholder="Enter author name" 
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    

                `,
                rightButtons: [{
                    class: "dialog-button",
                    text: 'Cancel',
                    onClick: 'closeDialog()'
                }, {
                    class: "dialog-button button-default",
                    text: 'Create',
                    onClick: 'handleCreatePublicationFolder()'
                }]
            });

            // Focus the first input field and set up Enter key handling
            setTimeout(() => {
                const titleInput = document.getElementById('publicationTitle');
                const subtitleInput = document.getElementById('publicationSubtitle');
                const fileNameInput = document.getElementById('publicationFileName');
                const authorInput = document.getElementById('publicationAuthor');

                if (titleInput) {
                    titleInput.focus();

                    // Set up Enter key handling for all inputs
                    [titleInput, subtitleInput, fileNameInput, authorInput].forEach(input => {
                        if (input) {
                            input.addEventListener('keypress', function(e) {
                                if (e.key === 'Enter') {
                                    handleCreatePublicationFolder();
                                }
                            });
                        }
                    });

                    // Auto-populate file name from title and subtitle when user tabs out of subtitle field
                    const autoPopulateFileName = () => {
                        if (!fileNameInput.value.trim()) {
                            let fileName = titleInput.value.trim();
                            if (subtitleInput.value.trim()) {
                                fileName += ' - ' + subtitleInput.value.trim();
                            }
                            if (fileName) {
                                fileNameInput.value = fileName;
                            }
                        }
                    };

                    titleInput.addEventListener('blur', autoPopulateFileName);
                    subtitleInput.addEventListener('blur', autoPopulateFileName);
                }
            }, 100);
        }

        async function handleCreatePublicationFolder() {
            const assn_ID = getAssnID(); // Use the safer helper function instead of direct access
            const publicationFileName = document.getElementById('publicationFileName')?.value.trim();
            const publicationTitle = document.getElementById('publicationTitle')?.value.trim();
            const publicationSubtitle = document.getElementById('publicationSubtitle')?.value.trim();
            const publicationAuthor = document.getElementById('publicationAuthor')?.value.trim();

            if (!publicationFileName) {
                alert('Please enter a publication file name.');
                return;
            }

            if (!publicationTitle) {
                alert('Please enter a document title.');
                return;
            }

            // Basic validation for file name (prevent slashes, etc.)
            if (/[\\/<>:"|?*]/.test(publicationFileName)) {
                alert("Publication file name contains invalid characters.");
                return;
            }

            // Ensure .md extension for the file
            let markdownFileName = publicationFileName;
            if (!markdownFileName.toLowerCase().endsWith('.md')) {
                markdownFileName += '.md';
            }

            // Create folder name from the base file name (without .md extension)
            let folderName = publicationFileName;
            if (folderName.toLowerCase().endsWith('.md')) {
                folderName = folderName.slice(0, -3);
            }

            try {
                // Create the main publication folder
                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams({
                        action: 'createFolder',
                        assn_ID: assn_ID,
                        parentDirectory: '',
                        folderName: folderName
                    })
                });

                const result = await response.json();

                if (result.success) {
                    // Create the images-md subfolder
                    const imagesResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: new URLSearchParams({
                            action: 'createFolder',
                            assn_ID: assn_ID,
                            parentDirectory: folderName + '/',
                            folderName: 'images-md'
                        })
                    });

                    const imagesResult = await imagesResponse.json();

                    if (imagesResult.success) {
                        // Create the YAML file using the template
                        const yamlResult = await createPublicationYamlFile(
                            assn_ID,
                            folderName,
                            publicationTitle,
                            publicationSubtitle,
                            publicationAuthor
                        );

                        if (yamlResult.success) {
                            // Create the main markdown document
                            const markdownResult = await createPublicationMarkdownFile(
                                assn_ID,
                                folderName,
                                markdownFileName,
                                publicationTitle,
                                publicationSubtitle,
                                publicationAuthor
                            );

                            if (markdownResult.success) {
                                closeDialog();

                                // Set the new publication folder as the globally accessible default folder
                                const newPublicationPath = folderName + '/';
                                const fullPublicationPath = getCurrentAreaSegment() + newPublicationPath;

                                // Update session storage to remember this as the current path
                                sessionStorage.setItem("currentPath", fullPublicationPath);
                                sessionStorage.setItem("currentPathFile", fullPublicationPath + markdownFileName);

                                // Update global currentPath variable
                                currentPath = fullPublicationPath;
                                currentPathFile = fullPublicationPath + markdownFileName;
                                currentFile = markdownFileName;

                                // Update the displayed file name
                                document.getElementById("showCurrentFile").innerHTML = currentFile;

                                showAlert(`Publication "${folderName}" created successfully!`, 'Success', 'success');

                                // Load the new markdown file into the editor
                                await loadFileIntoEditor(assn_ID, fullPublicationPath + markdownFileName);
                            } else {
                                alert('Publication folder, images-md, and properties created, but failed to create markdown document: ' + (markdownResult.error || 'Unknown error'));
                            }
                        } else {
                            alert('Publication folder and images-md created, but failed to create publication properties: ' + (yamlResult.error || 'Unknown error'));
                        }
                    } else {
                        alert('Publication folder created, but failed to create images-md subfolder: ' + (imagesResult.error || 'Unknown error'));
                    }
                } else {
                    alert('Failed to create publication folder: ' + (result.error || 'Unknown error'));
                }
            } catch (error) {
                console.error('Error creating publication:', error);
                alert('Error creating publication folder. Please try again.');
            }
        }

        // Create YAML file for new publication using R_header.yaml template
        async function createPublicationYamlFile(assnID, publicationName, title, subtitle, author) {
            try {
                console.log('Creating YAML file with parameters:', {
                    assnID,
                    publicationName,
                    title,
                    subtitle,
                    author
                });

                // Create the YAML file path - ensure proper path format
                const yamlFileName = `${publicationName}_YAML.txt`;
                const yamlFilePath = `documents/${publicationName}/${yamlFileName}`;

                console.log('YAML file path:', yamlFilePath);

                // Use the existing getYamlData action which handles template loading and processing
                const formData = new FormData();
                formData.append('action', 'getYamlData');
                formData.append('assn_ID', assnID);
                formData.append('yamlFileRelativePath', yamlFilePath);
                formData.append('publicationTitle', title);
                formData.append('publicationSubtitle', subtitle || '');
                formData.append('publicationAuthor', author || '');

                console.log('Calling getYamlData action...');

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    console.error('getYamlData response not OK:', response.status, response.statusText);
                    throw new Error(`Server error: ${response.status} ${response.statusText}`);
                }

                const result = await response.json();
                console.log('getYamlData result:', result);

                if (result.success) {
                    console.log(`YAML file created successfully: ${yamlFilePath}`);
                    return {
                        success: true
                    };
                } else {
                    console.error('getYamlData failed:', result.message);
                    return {
                        success: false,
                        error: result.message || 'Unknown error from getYamlData'
                    };
                }

            } catch (error) {
                console.error('Error creating YAML file:', error);
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // Create markdown file for new publication 
        async function createPublicationMarkdownFile(assnID, folderName, markdownFileName, title, subtitle, author) {
            try {
                console.log('Creating markdown file:', {
                    assnID,
                    folderName,
                    markdownFileName,
                    title,
                    subtitle,
                    author
                });

                // Create basic markdown content with metadata
                let markdownContent = `# ${title}\n\n`;

                if (subtitle) {
                    markdownContent += `*${subtitle}*\n\n`;
                }

                if (author) {
                    markdownContent += `**Author:** ${author}\n\n`;
                }

                markdownContent += `---\n\n`;
                markdownContent += `## Introduction\n\n`;
                markdownContent += `Your content goes here...\n\n`;

                const markdownFilePath = `documents/${folderName}/${markdownFileName}`;

                console.log('Creating markdown file at:', markdownFilePath);

                // Save the markdown content
                const formData = new FormData();
                formData.append('action', 'saveAs');
                formData.append('assn_ID', assnID);
                formData.append('pathFile', markdownFilePath);
                formData.append('content', markdownContent);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    console.error('Markdown file creation response not OK:', response.status, response.statusText);
                    throw new Error(`Server error: ${response.status} ${response.statusText}`);
                }

                const result = await response.json();
                console.log('Markdown file creation result:', result);

                if (result.success) {
                    console.log(`Markdown file created successfully: ${markdownFilePath}`);
                    return {
                        success: true
                    };
                } else {
                    console.error('Markdown file creation failed:', result.error);
                    return {
                        success: false,
                        error: result.error || 'Unknown save error'
                    };
                }

            } catch (error) {
                console.error('Error creating markdown file:', error);
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // Load file into editor (similar to how files are opened from file browser)
        async function loadFileIntoEditor(assnID, pathFile) {
            try {
                console.log('Loading file into editor:', pathFile);

                const formData = new FormData();
                formData.append("action", "openFile");
                formData.append("assn_ID", assnID);
                formData.append("pathFile", pathFile);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: formData,
                });

                if (!response.ok) {
                    throw new Error(`Failed to load file: ${response.status} ${response.statusText}`);
                }

                const result = await response.json();

                if (result.error) {
                    throw new Error(result.error);
                }

                // Extract directory path for editor settings
                const directoryPath = pathFile.substring(0, pathFile.lastIndexOf('/') + 1);
                const fileName = pathFile.substring(pathFile.lastIndexOf('/') + 1);

                // Update file state
                updateFileState(directoryPath, fileName, pathFile);

                if (theEditor) {
                    // Configure editor paths
                    theEditor.settings.imagePath = directoryPath;
                    sessionStorage.setItem("userArea", "docs_factory/userfiles/" + assnID + "/");

                    // Apply base path for relative images
                    setEditorBasePath(theEditor, directoryPath);

                    // Load content without triggering change event
                    if (editorChangeListener) {
                        theEditor.off("change", editorChangeListener);
                    }

                    theEditor.setValue(result.content || "");

                    // Re-attach change listener
                    if (editorChangeListener) {
                        theEditor.on("change", editorChangeListener);
                    }

                    // Reset change flag since we just loaded
                    isDocumentChanged = false;
                    updateMainDropdownMenuItems();
                }

                return {
                    success: true
                };

            } catch (error) {
                console.error('Error loading file into editor:', error);
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        async function showNewDocumentDialog() {
            // Check for unsaved changes first
            if (isDocumentChanged) {
                const result = await resolveOpenAction();
                if (result === 'cancelled' || result === 'saveas_initiated') {
                    console.log("New document action cancelled or deferred by Save As.");
                    return; // Stop if user cancelled or needs to finish Save As
                }
                // If saved or notsaved, proceed
            }

            // Determine current directory for saving the new document
            let currentDirectory = getProjectFolderPath() || sessionStorage.getItem("currentPath") || getCurrentAreaSegment();

            // Ensure it starts with current area segment and ends with /
            if (!currentDirectory.startsWith(getCurrentAreaSegment())) {
                currentDirectory = getCurrentAreaSegment();
            }
            if (!currentDirectory.endsWith('/')) {
                currentDirectory += '/';
            }

            // Display directory in user-friendly format
            const displayDirectory = currentDirectory === getCurrentAreaSegment() ?
                (isCurrentlyInAuthorMode() ? "Templates (root)" : "Documents (root)") :
                currentDirectory.replace(getCurrentAreaSegment(), "").replace(/\/$/, "");

            showDialog({
                modal: true,
                title: 'Create New Document',
                dialogMsg: `
                <div style="padding: 10px;">
                    <label for="newDocumentName" style="margin-right: 5px;">Document Name:</label>
                    <input type="text" id="newDocumentName" name="newDocumentName" placeholder="Enter document name" autofocus style="width: 300px;">
                     <div style="font-size: 0.8em; color: <?php echo $color_inactive; ?>; margin-top: 5px;">Will be created in: ${displayDirectory}</div>
                     <div style="font-size: 0.8em; color: <?php echo $color_inactive; ?>; margin-top: 3px;">Markdown file extension '.md' will be added automatically</div>
                </div>
                `,
                rightButtons: [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: "closeDialog(event)"
                }, {
                    class: "dialog-button button-default",
                    text: "Create",
                    onClick: `createNewDocument('${currentDirectory}')`
                }],
                onOpen: () => {
                    // Focus the input field when dialog opens
                    document.getElementById('newDocumentName')?.focus();
                }
            });
        }

        async function createNewDocument(targetDirectory) {
            const documentName = document.getElementById('newDocumentName')?.value.trim();
            if (!documentName) {
                alert("Please enter a document name.");
                return;
            }

            // Basic validation for document name (prevent slashes, etc.)
            if (/[\\/<>:"|?*]/.test(documentName)) {
                alert("Document name contains invalid characters.");
                return;
            }

            // Ensure .md extension
            let fileName = documentName;
            if (!fileName.toLowerCase().endsWith('.md')) {
                fileName += '.md';
            }

            const assn_ID = getAssnID();
            const fullPath = targetDirectory + fileName;

            try {
                // Create new document with empty content
                const formData = new FormData();
                formData.append("action", "saveAs");
                formData.append("assn_ID", assn_ID);
                formData.append("pathFile", fullPath);
                formData.append("content", ""); // Start with empty content

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: formData,
                });

                const result = await response.json();

                if (result.success) {
                    closeDialog(); // Close the new document dialog

                    // Clear the editor and set up for the new document
                    clearEditor();

                    // Update tracking variables
                    currentFile = fileName;
                    currentPathFile = fullPath;

                    // Update session storage
                    sessionStorage.setItem("currentPath", targetDirectory);
                    sessionStorage.setItem("currentPathFile", fullPath);

                    // Update the displayed file name
                    document.getElementById("showCurrentFile").innerHTML = currentFile;

                    // Update dropdown menu states
                    updateMainDropdownMenuItems();

                    console.log(`New document "${fileName}" created successfully at: ${fullPath}`);
                } else {
                    alert("Failed to create document: " + (result.error || "Unknown error"));
                }
            } catch (error) {
                console.error("Error creating new document:", error);
                alert("Failed to create document. Please try again.");
            }
        }

        async function handleNewFileFromBrowser(event) {
            if (event) {
                event.preventDefault();
            }
            // Close the file browser dialog if it's open
            closeDialog();
            showNewDocumentDialog();
        }
        async function handleOpenFromBrowser(assn_ID) {
            // For dropdown "Open", we need to determine which item to open
            // Priority: 1) selectedFilePathForOpen (most recently single-clicked)
            //          2) Most recently selected file from multi-selection
            let itemToOpen = null;

            if (selectedFilePathForOpen) {
                itemToOpen = selectedFilePathForOpen;
            } else if (selectedFiles.size > 0) {
                // Find the most recently selected file by looking for the last selected row
                const selectedRows = document.querySelectorAll('.file-row.selected-row, .directory-row.selected-row');
                if (selectedRows.length > 0) {
                    const lastSelectedRow = selectedRows[selectedRows.length - 1];
                    const checkbox = lastSelectedRow.querySelector('.file-checkbox');
                    if (checkbox && checkbox.checked) {
                        itemToOpen = checkbox.value;
                        // Set selectedFilePathForOpen for consistency
                        selectedFilePathForOpen = itemToOpen;
                    } else if (lastSelectedRow.dataset.filePath) {
                        // For directories that don't have checkboxes
                        itemToOpen = lastSelectedRow.dataset.filePath;
                        selectedFilePathForOpen = itemToOpen;
                    }
                }

                // Fallback to first file if we couldn't determine the most recent
                if (!itemToOpen) {
                    itemToOpen = Array.from(selectedFiles)[0];
                    selectedFilePathForOpen = itemToOpen;
                }
            }

            if (!itemToOpen) {
                alert("Please select a file or directory from the list to open.");
                return;
            }

            // Check if it's a directory or file
            const selectedRow = document.querySelector(`[data-file-path="${itemToOpen}"]`);
            const isDirectory = selectedRow?.dataset.isDirectory === 'true';

            if (isDirectory) {
                // For directories, navigate to them
                const mode = document.querySelector('.file-browser-dialog').dataset.mode || 'browse';
                navigateToSubdirectory(assn_ID, itemToOpen, mode);
            } else {
                // For files, close dialog and open file
                closeDialog();
                await openSelectedFile(assn_ID);
            }
        }

        async function handleSaveFromBrowser(assn_ID, event) {
            if (event) {
                event.preventDefault(); // Prevent default link navigation
            }
            const success = await saveFile(assn_ID); // Call existing save function
            if (success) {
                isDocumentChanged = false; // Reset change tracker after successful save
                updateMainDropdownMenuItems(); // Update main dropdown state
            }
            closeDialog(); // Assuming closeDialog finds the topmost dialog
        }

        function handleSaveAsActionFromBrowser(assn_ID, event) {
            if (event) {
                event.preventDefault(); // Prevent default link navigation
            }
            const dialogDiv = document.querySelector(".file-browser-dialog"); // Find the dialog
            if (!dialogDiv) {
                console.error("Save As: Could not find file browser dialog.");
                return;
            }
            const currentBrowserPath = dialogDiv.dataset.currentPath; // Get path from data attribute
            const currentEditorFileName = currentFile ?? "<?php echo $untitledName ?>";
            // Close the current 'browse' dialog before opening the 'save' one
            closeDialog();
            // Call openFileBrowser in 'save' mode
            openFileBrowser(assn_ID, currentBrowserPath, currentEditorFileName, 'save');
        }

        async function handleCloseEditorFromBrowser(event) {
            if (event) {
                event.preventDefault();
            }
            let closeFileManager = false;
            if (isDocumentChanged) {
                const result = await resolveOpenAction();
                // 'saved': changes saved, can close.
                // 'notsaved': user chose not to save, can close.
                if (result === 'saved' || result === 'notsaved') {
                    closeFileManager = true;
                } else if (result === 'cancelled' || result === 'saveas_initiated') {
                    // User cancelled or Save As is in progress. Don't close.
                    console.log("File Manager close action cancelled or deferred by Save As/Cancel.");
                    return;
                }
            } else {
                // No unsaved changes
                closeFileManager = true;
            }
            if (closeFileManager) {
                closeDialog(); // Close the file manager dialog
                clearEditor(); // Clear the editor
            }
        }

        function handleUploadClick(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            const dialogDiv = document.querySelector(".file-browser-dialog"); // Find the dialog
            if (!dialogDiv) {
                console.error("Upload: Could not find file browser dialog.");
                return;
            }
            currentBrowserPath = dialogDiv.dataset.currentPath; // Get path from data attribute
            window.originalPathBeforeUpload = currentBrowserPath; // Store original path for cancel/completion

            let fileInput = document.getElementById('hiddenFileInput');
            if (!fileInput) {
                fileInput = document.createElement('input');
                fileInput.type = 'file';
                fileInput.id = 'hiddenFileInput';
                fileInput.style.display = 'none';
                fileInput.multiple = true; // Allow multiple file selection
                fileInput.accept = ".md, .rmd, .txt, .jpg, .jpeg, .png, .webp, .gif, .svg, .bmp, .tif, .pdf"; // Acceptable file types
                document.body.appendChild(fileInput);

                // Add change listener for when a file is chosen
                fileInput.onchange = async (event) => { // Use onchange assignment
                    const files = event.target.files; // This will be a FileList object
                    if (!files.length) return;

                    console.log(`Selected ${files.length} file(s) for upload`);

                    // Process files - separate images from other files
                    const imageFiles = [];
                    const otherFiles = [];

                    for (let i = 0; i < files.length; i++) {
                        const file = files[i];
                        if (isImageOrPdfFile(file.name)) {
                            imageFiles.push(file);
                        } else {
                            otherFiles.push(file);
                        }
                    }

                    // If there are both image and other files, combine them for directory selection
                    if (imageFiles.length > 0 && otherFiles.length > 0) {
                        // Mixed file types - use directory selection for all files
                        const allFiles = [...imageFiles, ...otherFiles];
                        window.filesToUpload = allFiles;
                        window.fileToUpload = allFiles[0]; // For compatibility with existing dialog
                        window.fileToUploadAssnID = assn_ID;
                        window.originalPathBeforeUpload = currentBrowserPath; // Store original path for cancel/completion

                        const dialogTitle = `${allFiles.length} files (${imageFiles.length} image${imageFiles.length !== 1 ? 's' : ''}, ${otherFiles.length} other${otherFiles.length !== 1 ? 's' : ''})`;
                        await openFileBrowser(assn_ID, currentBrowserPath, dialogTitle, 'upload_target_selection');
                    } else if (imageFiles.length > 0) {
                        // Only image files - show image placement dialog
                        const choice = await showImagePlacementDialog(imageFiles);

                        if (choice === 'cancel') {
                            console.log(`Upload cancelled for ${imageFiles.length} image file(s)`);
                        } else if (choice === 'images-md') {
                            // Upload all images to images-md folder
                            for (const file of imageFiles) {
                                await uploadFileToImagesFolder(file, assn_ID, currentBrowserPath);
                            }
                        } else if (choice === 'select-directory') {
                            // For multiple images, use first one for directory selection dialog
                            // but store all files for upload
                            window.filesToUpload = imageFiles;
                            window.fileToUpload = imageFiles[0]; // For compatibility with existing dialog
                            window.fileToUploadAssnID = assn_ID;
                            window.originalPathBeforeUpload = currentBrowserPath; // Store original path for cancel/completion

                            // Open file browser in directory selection mode
                            const dialogTitle = imageFiles.length === 1 ? imageFiles[0].name : `${imageFiles.length} image files`;
                            await openFileBrowser(assn_ID, currentBrowserPath, dialogTitle, 'upload_target_selection');
                        }
                    } else if (otherFiles.length > 0) {
                        // Only other files - use directory selection dialog
                        window.filesToUpload = otherFiles;
                        window.fileToUpload = otherFiles[0]; // For compatibility with existing dialog
                        window.fileToUploadAssnID = assn_ID;
                        window.originalPathBeforeUpload = currentBrowserPath; // Store original path for cancel/completion

                        // Open file browser in directory selection mode
                        const dialogTitle = otherFiles.length === 1 ? otherFiles[0].name : `${otherFiles.length} files`;
                        await openFileBrowser(assn_ID, currentBrowserPath, dialogTitle, 'upload_target_selection');
                    }

                    // Reset input
                    fileInput.value = '';
                };
            }

            // Reset the file input before triggering click to ensure onchange fires
            fileInput.value = '';

            // Trigger the click event on the hidden input
            fileInput.click();
        }

        // Function to check if a file is an image or PDF
        function isImageOrPdfFile(fileName) {
            const extension = fileName.toLowerCase().split('.').pop();
            return imageFormats.includes(extension);
        }

        // Function to process each file for upload
        // Function to show the image placement dialog
        function showImagePlacementDialog(imageFiles) {
            return new Promise((resolve) => {
                // Generate unique function names
                const uniqueId = Date.now() + Math.random().toString(36).substring(2);
                const okayFuncName = `_imageOkay_${uniqueId}`;
                const noFuncName = `_imageNo_${uniqueId}`;
                const cancelFuncName = `_imageCancel_${uniqueId}`;

                // Define cleanup function
                const cleanupGlobalFuncs = () => {
                    delete window[okayFuncName];
                    delete window[noFuncName];
                    delete window[cancelFuncName];
                };

                // Define temporary functions in the global scope
                window[okayFuncName] = (event) => {
                    try {
                        closeDialog(event);
                        resolve('images-md');
                    } finally {
                        cleanupGlobalFuncs();
                    }
                };

                window[noFuncName] = (event) => {
                    try {
                        closeDialog(event);
                        resolve('select-directory');
                    } finally {
                        cleanupGlobalFuncs();
                    }
                };

                window[cancelFuncName] = (event) => {
                    try {
                        closeDialog(event);
                        resolve('cancel');
                    } finally {
                        cleanupGlobalFuncs();
                    }
                };

                // Create dialog content based on number of files
                const isMultiple = imageFiles.length > 1;
                const title = isMultiple ? "Multiple Image Files Upload" : "Image File Upload";

                let fileListHtml = '';
                if (isMultiple) {
                    fileListHtml = '<ul style="text-align: left; margin: 10px 0;">';
                    imageFiles.forEach(file => {
                        fileListHtml += `<li><strong>${file.name}</strong></li>`;
                    });
                    fileListHtml += '</ul>';
                } else {
                    fileListHtml = `<p><strong>${imageFiles[0].name}</strong></p>`;
                }

                const message = isMultiple ?
                    "These image files should be placed into the \"images-md\" folder. Okay?" :
                    "Images for this document should be placed into the \"images-md\" folder. Okay?";

                showDialog({
                    modal: true,
                    title: title,
                    dialogMsg: `<div style="padding: 20px; text-align: center;">
                        ${fileListHtml}
                        <p>${message}</p>
                    </div>`,
                    rightButtons: [{
                        class: "dialog-button",
                        text: "Cancel",
                        onClick: `${cancelFuncName}(event)`
                    }, {
                        class: "dialog-button",
                        text: "No, Select Directory",
                        onClick: `${noFuncName}(event)`
                    }, {
                        class: "dialog-button button-default",
                        text: "Okay",
                        onClick: `${okayFuncName}(event)`
                    }]
                });
            });
        }

        // Image configuration dialog
        function showImageConfigDialog(imagePath, imageName) {
            return new Promise((resolve) => {
                // Generate unique function names (simplified for debugging)
                const uniqueId = Date.now();
                const insertFuncName = `imageInsert${uniqueId}`;
                const cancelFuncName = `imageCancel${uniqueId}`;

                // Define cleanup function
                const cleanupGlobalFuncs = () => {
                    delete window[insertFuncName];
                    delete window[cancelFuncName];
                    // Note: Body scroll restoration is now handled by closeDialog() function
                };

                // Define temporary functions in the global scope
                window[insertFuncName] = () => {
                    try {
                        // Collect form data
                        const config = collectImageConfigData(imagePath, imageName);

                        closeDialog();
                        resolve(config);
                    } catch (error) {
                        console.error("Error in image insert function:", error);
                        alert("Error processing image configuration: " + error.message);
                        resolve(null);
                    } finally {
                        cleanupGlobalFuncs();
                    }
                };

                window[cancelFuncName] = () => {
                    try {
                        closeDialog();
                        resolve(null);
                    } finally {
                        cleanupGlobalFuncs();
                    }
                };

                // Create form HTML
                const formHTML = createImageConfigForm(imagePath, imageName);

                showDialog({
                    modal: true,
                    title: "Optional Image and Caption Settings",
                    dialogMsg: formHTML,
                    rightButtons: [{
                        class: "dialog-button",
                        text: "Cancel",
                        onClick: `${cancelFuncName}()`
                    }, {
                        class: "dialog-button button-default",
                        text: "Insert",
                        onClick: `${insertFuncName}()`
                    }],
                    onOpen: () => {
                        // Initialize form after dialog opens
                        initializeImageConfigForm();

                        // Apply specific containment solution for image config dialog
                        const modal = document.querySelector('.modal:last-of-type');
                        if (modal) {
                            const modalDialog = modal.querySelector('.modal-dialog');
                            const modalBody = modal.querySelector('.modal-body');
                            const modalContent = modal.querySelector('.modal-content');

                            if (modalDialog && modalBody && modalContent) {
                                // Set up flexbox layout for proper containment
                                modalDialog.style.maxHeight = '90vh';
                                modalDialog.style.height = 'auto';
                                modalDialog.style.display = 'flex';
                                modalDialog.style.flexDirection = 'column';

                                modalContent.style.display = 'flex';
                                modalContent.style.flexDirection = 'column';
                                modalContent.style.maxHeight = '90vh';
                                modalContent.style.minHeight = '0'; // Allow flex shrinking

                                // Aggressively override all CSS constraints on modal-body
                                modalBody.style.setProperty('flex', '1 1 auto', 'important');
                                modalBody.style.setProperty('min-height', '0', 'important');
                                modalBody.style.setProperty('max-height', 'none', 'important');
                                modalBody.style.setProperty('height', 'auto', 'important');
                                modalBody.style.setProperty('overflow-y', 'auto', 'important');
                                modalBody.style.setProperty('padding', '15px', 'important');

                                // Also ensure the modal-content doesn't have constraining CSS
                                modalContent.style.setProperty('height', '100%', 'important');
                                modalContent.style.setProperty('max-height', '95vh', 'important');
                                modalContent.style.setProperty('display', 'flex', 'important');
                                modalContent.style.setProperty('flex-direction', 'column', 'important');

                                // Force the modal dialog to use full available height
                                modalDialog.style.setProperty('height', '95vh', 'important');
                                modalDialog.style.setProperty('max-height', '95vh', 'important');

                                // Prevent the form content from breaking out
                                const modalDlgText = modal.querySelector('#modal_dlgText');
                                if (modalDlgText) {
                                    modalDlgText.style.maxWidth = '100%';
                                    modalDlgText.style.overflow = 'hidden';
                                }
                            }
                        }
                    }
                });
            });
        }

        // Create the image configuration form HTML
        function createImageConfigForm(imagePath, imageName) {
            // Construct the proper URL for the image preview
            const projectPath = getProjectFolderPath();
            const fullImagePath = projectPath + imagePath; // e.g., "documents/1_Directors_Handbook/images-md/filename.jpg"
            const assn_ID = getAssnID();
            const imageUrl = `${window.HOA_CONFIG.url_path_file_utils}?action=getFile&assn_ID=${encodeURIComponent(assn_ID)}&path=${encodeURIComponent(fullImagePath)}`;

            return `
                <div style="max-width: 600px; margin: 0 auto; padding: 20px; position: relative; overflow: hidden;">
                    <div style="margin-bottom: 20px; text-align: center; padding: 10px; background: #f8f9fa; border-radius: 5px;">
                        <div style="margin-bottom: 10px;">
                            <img src="${imageUrl}" alt="${imageName}" 
                                 style="max-width: 150px; max-height: 150px; border: 1px solid #ddd; border-radius: 3px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);"
                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                            <div style="display: none; width: 100px; height: 60px; line-height: 60px; background: #f0f0f0; border: 1px solid #ddd; border-radius: 3px; color: #666; font-size: 12px; margin: 0 auto;">
                                Preview unavailable
                            </div>
                        </div>
                        <strong>Image:</strong> ${imageName}
                    </div>
                    <div><p style="font-size:0.9em; color:#666"><em>Note, you likely won't see these specifications reflected in the editor display window, though you will in the pubished version. To see the effects, click the editor Proof button.</em></p></div>
                    
                    <div style="text-align: center; margin-bottom: 15px; padding: 8px; background: #e3f2fd; border-radius: 3px; color: #1565c0;">
                        <small><strong>Tip:</strong> Scroll up/down in the form below to see all available options</small>
                    </div>
                    
                    <table style="width: 100%; border: 1px solid #ddd; border-radius: 5px; background: #fafafa; margin-bottom: 15px; border-collapse: separate; border-spacing: 0;">
                        <tr>
                            <td style="width: 50%; padding: 15px; vertical-align: top; border-right: 1px solid #ddd;">
                                <h4 style="color: #004095; margin-bottom: 15px;">Image Properties</h4>
                            
                            <!-- Width -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Width:</label>
                                <input type="text" id="img_width" placeholder="e.g., 40%, 300px, 3in" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Image width (e.g., 40%, 300px, 3in)">
                            </div>
                            
                            <!-- Position -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Position:</label>
                                <select id="img_position" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Horizontal position on page">
                                    <option value="">Default</option>
                                    <option value="left">Left</option>
                                    <option value="center">Center</option>
                                    <option value="right">Right</option>
                                    <option value="float-left">Float Left (text-wrapped)</option>
                                    <option value="float-right">Float Right (text-wrapped)</option>
                                </select>
                            </div>
                            
                            <!-- Padding -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Horizontal Padding:</label>
                                <input type="text" id="img_h_padding" placeholder="e.g., 15px" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Horizontal padding between image and surrounding text">
                            </div>
                            
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Vertical Padding:</label>
                                <input type="text" id="img_v_padding" placeholder="e.g., 15px" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Vertical padding between image and surrounding text">
                            </div>
                            
                            <!-- PDF/LaTeX specific -->
                            <h4 style="color: #004095; margin: 20px 0 15px 0;">PDF/LaTeX Only</h4>
                            
                            <div style="margin-bottom: 12px;">
                                <input type="checkbox" id="img_close_frame" style="margin-right: 6px;">
                                <label for="img_close_frame" 
                                    data-toggle="tooltip" 
                                    data-placement="right" 
                                    title="Fixes occasional failure by LaTeX to close wrapping frame">Close Frame</label>
                            </div>
                            
                            <div style="margin-bottom: 12px;">
                                <input type="checkbox" id="img_pdf_anchor_strict" style="margin-right: 6px;">
                                <label for="img_pdf_anchor_strict" 
                                    data-toggle="tooltip" 
                                    data-placement="right" 
                                    title="Prevents PDF/LaTeX from automatically moving image">Strict Anchor</label>
                            </div>
                            
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Frame Height Adjust:</label>
                                <input type="text" id="img_adjust_frame_ht" placeholder="e.g., 8" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Compensates for inaccurate wraps in PDF/LaTeX (numeric value)">
                            </div>
                        </td>
                        
                        <!-- Right Column -->
                        <td style="width: 50%; vertical-align: top; padding-left: 15px; border-left: 1px solid #eee;">
                            <h4 style="color: #004095; margin-bottom: 15px;">Caption Properties</h4>
                            
                            <!-- Caption Text -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption:</label>
                                <textarea id="img_caption" placeholder="Optional caption text" rows="3"
                                          style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px; resize: vertical;"
                                          data-toggle="tooltip" 
                                          data-placement="right" 
                                          title="Optional caption text"></textarea>
                            </div>
                            
                            <!-- Caption Width -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption Width:</label>
                                <input type="text" id="img_cap_width" placeholder="e.g., 95%" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Width of caption text (% relative to image width)">
                            </div>
                            
                            <!-- Caption Position -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption Position:</label>
                                <select id="img_cap_position" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Vertical position relative to image">
                                    <option value="above">Above</option>
                                    <option value="below">Below</option>
                                </select>
                            </div>
                            
                            <!-- Caption Horizontal Position -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption H-Position:</label>
                                <select id="img_cap_h_position" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Horizontal position of caption relative to image">
                                    <option value="center">Center</option>
                                    <option value="left">Left</option>
                                    <option value="right">Right</option>
                                </select>
                            </div>
                            
                            <!-- Caption Space -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption Space:</label>
                                <input type="text" id="img_cap_space" placeholder="e.g., 10px" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Space between caption and image">
                            </div>
                            
                            <!-- Caption Text Alignment -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Text Alignment:</label>
                                <select id="img_cap_text_align" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Text alignment within caption">
                                    <option value="">Default</option>
                                    <option value="left">Left</option>
                                    <option value="center">Center</option>
                                    <option value="right">Right</option>
                                </select>
                            </div>
                            
                            <!-- Caption Text Size -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Text Size:</label>
                                <select id="img_cap_text_size" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Caption text size">
                                    <option value="normal">Normal</option>
                                    <option value="small">Small</option>
                                    <option value="large">Large</option>
                                </select>
                            </div>
                            
                            <!-- Caption Text Style -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Text Style:</label>
                                <select id="img_cap_text_style" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Caption text style">
                                    <option value="plain">Plain</option>
                                    <option value="italic">Italic</option>
                                    <option value="bold">Bold</option>
                                    <option value="bold-italic">Bold Italic</option>
                                    <option value="bold-oblique">Bold Oblique</option>
                                </select>
                            </div>
                            
                            <!-- Caption Label -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Caption Label:</label>
                                <input type="text" id="img_cap_label" placeholder="e.g., Figure, Photo" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Label for caption (e.g., 'Figure', 'Photo')">
                            </div>
                            
                            <!-- Caption Label Style -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Label Style:</label>
                                <select id="img_cap_label_style" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                        data-toggle="tooltip" 
                                        data-placement="right" 
                                        title="Caption label style">
                                    <option value="plain">Plain</option>
                                    <option value="italic">Italic</option>
                                    <option value="bold">Bold</option>
                                    <option value="bold-italic">Bold Italic</option>
                                    <option value="bold-oblique">Bold Oblique</option>
                                </select>
                            </div>
                            
                            <!-- Caption Label Separator -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Label Separator:</label>
                                <input type="text" id="img_cap_label_sep" placeholder="e.g., :_ (use _ for space)" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Separator between label number and caption (use _ for space)">
                            </div>
                            
                            <!-- Caption Font -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">Text Font:</label>
                                <input type="text" id="img_cap_text_font" placeholder="e.g., Arial, Times" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Font family (font must be installed in system)">
                            </div>
                            
                            <!-- Markdown specific -->
                            <div style="margin-bottom: 12px;">
                                <label class="yaml-label">MD Caption Height Adj:</label>
                                <input type="text" id="img_md_cap_ht_adj" placeholder="e.g., 4" 
                                       style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;"
                                       data-toggle="tooltip" 
                                       data-placement="right" 
                                       title="Markdown only: Tweaks caption container height (numeric value) if not displaying correctly">
                            </div>
                        </td>
                    </tr>
                </table>
            `;
        }

        // Initialize the image configuration form
        function initializeImageConfigForm() {
            // Set default values
            document.getElementById('img_cap_position').value = 'above';
            document.getElementById('img_cap_h_position').value = 'center';
            document.getElementById('img_cap_text_size').value = 'normal';
            document.getElementById('img_cap_text_style').value = 'plain';
            document.getElementById('img_cap_label_style').value = 'plain';
        }

        // Collect image configuration data from form
        function collectImageConfigData(imagePath, imageName) {
            try {
                console.log("Starting image config data collection for:", imagePath, imageName);

                const config = {
                    imagePath: imagePath,
                    imageName: imageName,
                    caption: ''
                };

                // Get caption value with error handling
                const captionElement = document.getElementById('img_caption');
                if (captionElement) {
                    config.caption = captionElement.value.trim();
                } else {
                    console.warn("Caption element not found");
                }

                // Collect all non-empty values
                const fields = {
                    width: 'img_width',
                    position: 'img_position',
                    h_padding: 'img_h_padding',
                    v_padding: 'img_v_padding',
                    cap_width: 'img_cap_width',
                    cap_space: 'img_cap_space',
                    cap_position: 'img_cap_position',
                    cap_h_position: 'img_cap_h_position',
                    cap_text_align: 'img_cap_text_align',
                    cap_text_size: 'img_cap_text_size',
                    cap_text_font: 'img_cap_text_font',
                    cap_text_style: 'img_cap_text_style',
                    cap_label: 'img_cap_label',
                    cap_label_style: 'img_cap_label_style',
                    cap_label_sep: 'img_cap_label_sep',
                    md_cap_ht_adj: 'img_md_cap_ht_adj',
                    adjust_frame_ht: 'img_adjust_frame_ht'
                };

                Object.keys(fields).forEach(key => {
                    try {
                        const element = document.getElementById(fields[key]);
                        if (element && element.value.trim()) {
                            config[key] = element.value.trim();
                        }
                    } catch (error) {
                        console.warn(`Error processing field ${key}:`, error);
                    }
                });

                // Handle checkboxes with error handling
                const checkboxFields = {
                    close_frame: 'img_close_frame',
                    pdf_anchor_strict: 'img_pdf_anchor_strict'
                };

                Object.keys(checkboxFields).forEach(key => {
                    try {
                        const element = document.getElementById(checkboxFields[key]);
                        if (element && element.checked) {
                            config[key] = 'true';
                        }
                    } catch (error) {
                        console.warn(`Error processing checkbox ${key}:`, error);
                    }
                });

                console.log("Final collected config:", config);
                return config;
            } catch (error) {
                console.error("Error in collectImageConfigData:", error);
                throw error;
            }
        }

        // Build markdown with image configuration
        function buildImageMarkdown(config) {
            let markdown = `![${config.caption || ''}](${config.imagePath})`;

            // Build attributes if any are specified
            const attributes = [];

            // Add all non-caption, non-path attributes
            Object.keys(config).forEach(key => {
                if (key !== 'imagePath' && key !== 'imageName' && key !== 'caption' && config[key]) {
                    attributes.push(`${key}=${config[key]}`);
                }
            });

            // Add attributes if any exist
            if (attributes.length > 0) {
                markdown += `{${attributes.join(' ')}}`;
            }

            return markdown;
        }

        // Core upload function - handles the actual file upload
        async function uploadFile(file, assn_ID, targetPath, options = {}) {
            const {
                createDirectory = false,
                    directoryName = null,
                    refreshBrowser = true,
                    showSuccessLog = true
            } = options;

            try {
                let finalTargetPath = targetPath;

                // Create directory if requested and adjust target path
                if (createDirectory && directoryName) {
                    await createDirectoryIfNeeded(assn_ID, targetPath, directoryName);
                    // Ensure the final target path includes the created directory
                    finalTargetPath = targetPath.endsWith('/') ? targetPath + directoryName + '/' : targetPath + '/' + directoryName + '/';
                }

                // Upload the file
                const formData = new FormData();
                formData.append('action', 'uploadFile');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', finalTargetPath);
                formData.append('fileToUpload', file);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();

                if (response.ok && result.success) {
                    if (showSuccessLog) {
                        console.log(`File "${file.name}" uploaded successfully to ${finalTargetPath}`);
                    }

                    // Refresh the browser view if requested and we have a browser path context
                    if (refreshBrowser && typeof currentBrowserPath !== 'undefined' && currentBrowserPath) {
                        if (finalTargetPath === currentBrowserPath || finalTargetPath.startsWith(currentBrowserPath)) {
                            await updateBrowserView(assn_ID, currentBrowserPath, 'browse');
                        }
                    }

                    return {
                        success: true,
                        relativePath: finalTargetPath + file.name,
                        targetPath: finalTargetPath
                    };
                } else {
                    throw new Error(result.error || 'Unknown error');
                }
            } catch (error) {
                console.error("Upload error for " + file.name + ":", error);
                throw error; // Re-throw to let caller handle
            }
        }

        // Helper function to create directory if needed
        async function createDirectoryIfNeeded(assn_ID, parentPath, folderName) {
            const formData = new FormData();
            formData.append('action', 'createFolder');
            formData.append('assn_ID', assn_ID);
            formData.append('parentDirectory', parentPath);
            formData.append('folderName', folderName);

            try {
                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    console.log(`${folderName} folder may already exist, proceeding with upload`);
                }
            } catch (error) {
                console.log(`Could not create ${folderName} folder, it may already exist:`, error);
                // Continue anyway - the folder might already exist
            }
        }

        // Function to upload file to images-md folder (simplified wrapper)
        async function uploadFileToImagesFolder(file, assn_ID, basePath = null) {
            try {
                // Determine base path - use parameter, sessionStorage, or default
                const currentPath = basePath ||
                    sessionStorage.getItem("currentPath") ||
                    getCurrentAreaSegment();

                // Ensure path ends with slash
                const normalizedPath = currentPath.endsWith('/') ? currentPath : currentPath + '/';

                // Validate that we're not trying to upload to the root directory
                const currentAreaSegment = getCurrentAreaSegment();
                if (normalizedPath === currentAreaSegment || normalizedPath === currentAreaSegment + '/') {
                    const rootName = isCurrentlyInAuthorMode() ? "templates" : "documents";
                    throw new Error(`Cannot upload to ${rootName} root directory. Please select a specific folder.`);
                }

                // The target path will be the current path + images-md/ after directory creation
                const imagesPath = normalizedPath + 'images-md/';

                console.log(`Uploading ${file.name} to images-md folder at: ${imagesPath}`);

                // Pass the parent directory (normalizedPath) and let uploadFile create the images-md subdirectory
                const result = await uploadFile(file, assn_ID, normalizedPath, {
                    createDirectory: true,
                    directoryName: 'images-md',
                    refreshBrowser: true,
                    showSuccessLog: true
                });

                return result;

            } catch (error) {
                const errorMsg = `Failed to upload ${file.name} to images-md folder: ${error.message}`;
                console.error(errorMsg);
                alert(errorMsg + "  You must be in a valid document directory to upload image files.");
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // Function to upload file to a specific directory (simplified wrapper)
        async function uploadFileToDirectory(file, assn_ID, targetPath) {
            try {
                const result = await uploadFile(file, assn_ID, targetPath, {
                    createDirectory: false,
                    refreshBrowser: true,
                    showSuccessLog: true
                });

                return result;

            } catch (error) {
                const errorMsg = `Failed to upload ${file.name}: ${error.message}`;
                console.error(errorMsg);
                alert(errorMsg + "  You must be in a valid document directory to upload image files.");
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // --- DROPDOWN MENU FUNCTIONS ---

        function toggleFileDropdown() {
            // Target the specific dropdown in the modal or non-modal dialog using a more specific selector
            const dropdown = document.querySelector('.modal .file-dropdown, .non-modal-dialog .file-dropdown');

            if (!dropdown) {
                // Try to find any file dropdown as fallback
                const fallbackDropdown = document.querySelector('.file-dropdown');
                if (fallbackDropdown) {
                    toggleDropdownWithPositioning(fallbackDropdown);
                }
                return;
            }

            toggleDropdownWithPositioning(dropdown);
        }

        function toggleDropdownWithPositioning(dropdown) {
            const isShowing = dropdown.classList.contains('show');

            if (isShowing) {
                // Hide dropdown
                dropdown.classList.remove('show');
            } else {
                // Show dropdown - positioning is now handled by CSS (absolute positioning)
                dropdown.classList.add('show');

                // Update menu items based on current state
                updateDropdownMenuItems();

                // Close dropdown when clicking outside
                document.addEventListener('click', function closeDropdown(event) {
                    if (!dropdown.contains(event.target)) {
                        dropdown.classList.remove('show');
                        document.removeEventListener('click', closeDropdown);
                    }
                });
            }
        }

        function updateDropdownMenuItems() {
            const hasSelectedFile = !!selectedFilePathForOpen;
            const saveDisabled = !isDocumentChanged || !currentPathFile || currentFile === "<?php echo $untitledName ?>";

            console.log("updateDropdownMenuItems called:", {
                selectedFilePathForOpen,
                hasSelectedFile,
                saveDisabled,
                type: typeof selectedFilePathForOpen
            });

            // Get all dropdown menu items
            const menuItems = document.querySelectorAll('#fileDropdownContent a');

            menuItems.forEach(item => {
                const onclick = item.getAttribute('onclick');

                // Handle Save button
                if (onclick && onclick.includes('handleSaveFromBrowser')) {
                    if (saveDisabled) {
                        item.classList.add('file-dropdown-disabled');
                        item.style.pointerEvents = 'none';
                    } else {
                        item.classList.remove('file-dropdown-disabled');
                        item.style.pointerEvents = '';
                    }
                }

                // Note: File action items (Duplicate, Rename, Move, Download, Delete) 
                // are handled by updateMultiActionButtons() to support multi-file selection
            });

            // Always call updateMultiActionButtons to ensure proper multi-file support
            updateMultiActionButtons();
        }

        // --- MAIN FILE DROPDOWN FUNCTIONS ---

        function toggleMainFileDropdown() {
            console.log("toggleMainFileDropdown called - EDIT.PHP VERSION");
            const dropdown = document.querySelector('.file-menu .file-dropdown');
            if (!dropdown) {
                console.error("Main dropdown element not found!");
                return;
            }
            dropdown.classList.toggle('show');

            // Update menu items based on current state
            updateMainDropdownMenuItems();

            // Close dropdown when clicking outside
            document.addEventListener('click', function closeDropdown(event) {
                if (!dropdown.contains(event.target)) {
                    dropdown.classList.remove('show');
                    document.removeEventListener('click', closeDropdown);
                }
            });
        }

        function updateMainDropdownMenuItems() {
            const saveDisabled = !isDocumentChanged || !currentPathFile || currentFile === "<?php echo $untitledName ?>";
            const insertImageDisabled = !theEditor || currentFile === "<?php echo $untitledName ?>";

            // Get menu items
            const saveMenuItem = document.getElementById('mainSaveMenuItem');
            const insertImageMenuItem = document.getElementById('mainInsertImageMenuItem');

            // Handle Save button
            if (saveMenuItem) {
                if (saveDisabled) {
                    saveMenuItem.classList.add('file-dropdown-disabled');
                    saveMenuItem.style.pointerEvents = 'none';
                } else {
                    saveMenuItem.classList.remove('file-dropdown-disabled');
                    saveMenuItem.style.pointerEvents = '';
                }
            }

            // Handle Insert Image button
            if (insertImageMenuItem) {
                if (insertImageDisabled) {
                    insertImageMenuItem.classList.add('file-dropdown-disabled');
                    insertImageMenuItem.style.pointerEvents = 'none';
                } else {
                    insertImageMenuItem.classList.remove('file-dropdown-disabled');
                    insertImageMenuItem.style.pointerEvents = '';
                }
            }
        }

        // --- MAIN FILE DROPDOWN HANDLER FUNCTIONS ---

        async function handleNewPublicationFromMain() {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');

            // Check for unsaved changes first
            let result = 'proceed'; // Assume proceed if no changes

            if (isDocumentChanged) {
                console.log("Unsaved changes detected for New Publication action, showing dialog...");
                result = await resolveOpenAction(); // Wait for user decision
                console.log("New Publication action dialog resolved with:", result);
            }

            // Proceed only if saved, not saved, or no changes initially. Stop if cancelled or Save As was initiated.
            if (result === 'saved' || result === 'notsaved' || result === 'proceed') {
                // Close the current file before showing New Publication dialog
                clearEditor();
                console.log("Current file closed for New Publication action.");

                // Show New Publication dialog
                handleNewPublicationFromBrowser();
            } else if (result === 'saveas_initiated') {
                console.log("New Publication action paused. User initiated Save As.");
                // Do nothing further, user is interacting with Save As dialog
            } else { // result === 'cancelled' or save failed within dialog
                console.log("New Publication action cancelled or save failed.");
            }
        }

        async function handleNewFileFromMain() {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');
            showNewDocumentDialog();
        }

        async function handleOpenFromMain() {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');

            const assn_ID = getAssnID();

            // Use our helper to get the current directory, with fallback to current file's directory
            let initialPath = getCurrentDirectoryPath();
            if (currentPathFile && currentPathFile.includes('/')) {
                // If we have a current file, prefer its directory over stored path
                const fileDirectory = currentPathFile.substring(0, currentPathFile.lastIndexOf('/') + 1);
                if (fileDirectory.startsWith(getCurrentAreaSegment())) {
                    initialPath = fileDirectory;
                }
            }
            if (!initialPath.endsWith('/')) initialPath += '/';

            console.log("Opening File > Open dialog in 'open' mode at path:", initialPath);

            // Use 'open' mode instead of calling showFileManager which uses 'browse'
            await openFileBrowser(assn_ID, initialPath, null, 'open');
        }

        async function handleSaveFromMain(event) {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');
            const assn_ID = getAssnID();
            await saveFile(assn_ID);
        }

        async function handleSaveAsFromMain(event) {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');
            handleSaveAsAction();
        }

        async function handleCloseFromMain() {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');
            handleCloseEditorFromBrowser();
        }

        async function handleInsertImageFromMain() {
            // Close the dropdown
            document.querySelector('.file-menu .file-dropdown').classList.remove('show');
            handleInsertImageFromMenu();
        }

        // --- HANDLERS for table icons ---

        async function handleDeleteClick(buttonElement, pathToFile, assn_ID, currentMode, forceDelete = false) {
            if (typeof event !== 'undefined' && event) {
                event.stopPropagation(); // Prevent row selection
            }
            const isDirectory = pathToFile.endsWith('/');
            // For directories, remove the trailing slash before extracting the name
            const cleanPath = isDirectory ? pathToFile.slice(0, -1) : pathToFile;
            const fileName = cleanPath.substring(cleanPath.lastIndexOf('/') + 1);

            // Skip the initial simple dialog and go directly to deleteFileWithEnhancedHandling
            // which will show the appropriate dialog (simple for files/empty dirs, enhanced for non-empty dirs)

            buttonElement.disabled = true;
            // Optional: Change icon or add text
            // buttonElement.innerHTML = '...';

            try {
                // Use the enhanced delete handling function which will show appropriate dialogs
                // (simple for files/empty dirs, enhanced for non-empty dirs)
                const result = await deleteFileWithEnhancedHandling(assn_ID, pathToFile, forceDelete);

                if (result.success) {
                    // Refresh view after successful deletion
                    let currentDirectory;

                    if (isDirectory) {
                        // For directories, we need to get the parent directory
                        // Remove trailing slash first, then find the parent
                        const pathWithoutTrailingSlash = pathToFile.slice(0, -1);
                        const lastSlashIndex = pathWithoutTrailingSlash.lastIndexOf('/');
                        currentDirectory = pathWithoutTrailingSlash.substring(0, lastSlashIndex + 1);
                    } else {
                        // For files, get the directory containing the file
                        currentDirectory = pathToFile.substring(0, pathToFile.lastIndexOf('/') + 1);
                    }

                    console.log(`Refreshing browser view after delete: ${pathToFile} -> ${currentDirectory}`);
                    await updateBrowserView(assn_ID, currentDirectory, currentMode);
                } else if (result.error && !result.forceDeleteConfirmed) {
                    // Show error only if it's not a user cancellation
                    if (result.error !== 'Deletion cancelled by user') {
                        showAlert(result.error, 'Delete Error', 'error');
                    }
                }
            } catch (error) {
                console.error("Delete error:", error);
                showAlert('An error occurred during deletion: ' + error.message, 'Delete Error', 'error');
            } finally {
                buttonElement.disabled = false;
            }
        }

        async function handleDownloadClick(event, assn_ID, pathToFile) {
            if (event) {
                event.stopPropagation(); // Prevent row selection
            }
            const fileName = pathToFile.substring(pathToFile.lastIndexOf('/') + 1);
            console.log(`Attempting to download: ${pathToFile}`);

            // Store original button state outside try block for proper cleanup
            let originalText = null;
            let targetButton = null;

            // Clean the path to remove any leading slash (if present)
            let cleanedPathToFile = pathToFile;
            if (cleanedPathToFile.startsWith('/')) {
                cleanedPathToFile = cleanedPathToFile.substring(1);
            }

            try {
                // Show processing message
                if (event?.target) {
                    targetButton = event.target;
                    originalText = targetButton.innerHTML;
                    targetButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    targetButton.disabled = true;
                }

                // Check if this is a binary file
                const isBinaryFile = isImageOrPdfFile(fileName);

                if (isBinaryFile) {
                    // For binary files, use the downloadFile action
                    const formData = new FormData();
                    formData.append("action", "downloadFile");
                    formData.append("assn_ID", assn_ID);
                    formData.append("pathFile", cleanedPathToFile);

                    const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: "POST",
                        body: formData,
                    });

                    if (!response.ok) {
                        // Try to get the error message from the response
                        let errorMsg = `HTTP error! status: ${response.status}`;
                        try {
                            const errorText = await response.text();
                            if (errorText) {
                                errorMsg += ` - ${errorText}`;
                            }
                        } catch (e) {
                            // If we can't read the response, just use the status
                        }
                        throw new Error(errorMsg);
                    }

                    // Convert response to blob and trigger download
                    const blob = await response.blob();
                    saveAs(blob, fileName);
                } else {
                    // For text files, use the existing content-based approach
                    const formData = new FormData();
                    formData.append("action", "openFile");
                    formData.append("assn_ID", assn_ID);
                    formData.append("pathFile", cleanedPathToFile);

                    const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: "POST",
                        body: formData,
                    });

                    if (!response.ok) {
                        let errorMsg = `HTTP error! status: ${response.status}`;
                        try {
                            const errorData = await response.json();
                            errorMsg = errorData.error || errorMsg;
                        } catch (e) {}
                        throw new Error(errorMsg);
                    }
                    const result = await response.json();
                    if (result.error) {
                        throw new Error(result.error);
                    }

                    // Use FileSaver.js to trigger download
                    const blob = new Blob([result.content], {
                        type: "text/markdown;charset=utf-8"
                    });
                    saveAs(blob, fileName);
                }

            } catch (error) {
                console.error("Download error:", error);
                alert("Failed to download file: " + error.message);
            } finally {
                // Restore button state using properly scoped variables
                if (targetButton && originalText !== null) {
                    targetButton.innerHTML = originalText;
                    targetButton.disabled = false;
                }
            }
        }

        // --- DRAG & DROP FUNCTIONS ---

        let draggedItems = new Set(); // Track items being dragged
        let dragGhost = null; // Reference to the drag ghost element

        function handleDragStart(event, filePath, isDirectory) {
            console.log('=== DRAG START CALLED ===');
            console.log('Event:', event);
            console.log('FilePath:', filePath);
            console.log('IsDirectory:', isDirectory);
            console.log('Event target:', event.target);
            console.log('Draggable attribute:', event.target.closest('tr').getAttribute('draggable'));

            // Stop event from bubbling to prevent interference with other drag handlers
            event.stopPropagation();

            // Clear any text selection to prevent visual artifacts
            setTimeout(() => {
                if (window.getSelection) {
                    window.getSelection().removeAllRanges();
                } else if (document.selection) {
                    document.selection.empty();
                }
            }, 0);

            // Check if this item is part of a multi-selection
            if (selectedFiles.has(filePath)) {
                // Multi-file drag - use all selected files
                draggedItems = new Set(selectedFiles);
                console.log('Multi-file drag, items:', Array.from(draggedItems));
            } else {
                // Single item drag
                draggedItems = new Set([filePath]);
                console.log('Single file drag:', filePath);
            }

            // Add dragging class to all dragged rows
            draggedItems.forEach(path => {
                const row = document.querySelector(`tr[data-file-path="${path}"]`);
                if (row) {
                    row.classList.add('dragging');
                    console.log('Added dragging class to row for:', path);
                } else {
                    console.warn('Could not find row for path:', path);
                }
            });

            // Create drag ghost element (temporarily disabled for testing)
            console.log('Skipping custom drag ghost creation for', draggedItems.size, 'items');
            // try {
            //     createDragGhost(event, draggedItems.size);
            //     console.log('Drag ghost created successfully');
            // } catch (error) {
            //     console.error('Error creating drag ghost:', error);
            // }

            // Add dragend event listener to clean up dragging state
            const handleDragEnd = () => {
                // Remove dragging class from all rows
                document.querySelectorAll('.dragging').forEach(row => {
                    row.classList.remove('dragging');
                });
                draggedItems.clear();
                // Remove this event listener to prevent memory leaks
                document.removeEventListener('dragend', handleDragEnd);
                console.log('Drag ended - cleaned up dragging classes');
            };
            document.addEventListener('dragend', handleDragEnd);

            // Set drag data
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', Array.from(draggedItems).join('\n'));
            console.log('Drag data set, effectAllowed: move');

            // Set proper drag image using the current row
            try {
                const currentRow = event.target.closest('tr');
                if (currentRow) {
                    // Clone the row for drag image to avoid issues with existing styles
                    const dragImageRow = currentRow.cloneNode(true);

                    // Style the cloned row for better drag appearance
                    dragImageRow.style.position = 'absolute';
                    dragImageRow.style.top = '-1000px';
                    dragImageRow.style.left = '-1000px';
                    dragImageRow.style.width = currentRow.offsetWidth + 'px';
                    dragImageRow.style.backgroundColor = 'rgba(0, 123, 255, 0.1)';
                    dragImageRow.style.border = '2px solid #007bff';
                    dragImageRow.style.opacity = '0.8';

                    // Temporarily add to body for drag image
                    document.body.appendChild(dragImageRow);

                    // Set the cloned row as drag image
                    event.dataTransfer.setDragImage(dragImageRow, event.offsetX, event.offsetY);

                    // Remove the temporary element after a short delay
                    setTimeout(() => {
                        if (document.body.contains(dragImageRow)) {
                            document.body.removeChild(dragImageRow);
                        }
                    }, 0);

                    console.log('Set drag image to cloned current row');
                } else {
                    console.warn('Could not find current row for drag image');
                }
            } catch (error) {
                console.warn('Could not set drag image:', error);
            }

            // Let browser use default drag image for better visual feedback
            console.log('=== DRAG START COMPLETED ===');
        }

        function createDragGhost(event, itemCount) {
            dragGhost = document.createElement('div');
            dragGhost.className = 'drag-ghost';

            if (itemCount === 1) {
                const singlePath = Array.from(draggedItems)[0];
                const fileName = singlePath.split('/').pop();
                dragGhost.textContent = fileName;
            } else {
                dragGhost.textContent = `${itemCount} items`;
            }

            document.body.appendChild(dragGhost);
            updateDragGhost(event);

            // Update ghost position on mouse move
            document.addEventListener('dragend', () => {
                if (dragGhost) {
                    document.body.removeChild(dragGhost);
                    dragGhost = null;
                }
                // Remove dragging class from all rows
                document.querySelectorAll('.dragging').forEach(row => {
                    row.classList.remove('dragging');
                });
                draggedItems.clear();
            });
        }

        function updateDragGhost(event) {
            if (dragGhost) {
                dragGhost.style.left = (event.clientX + 10) + 'px';
                dragGhost.style.top = (event.clientY - 10) + 'px';
            }
        }

        function handleDragOver(event) {
            event.preventDefault(); // Allow drop
            // updateDragGhost(event); // Disabled for testing

            const targetRow = event.currentTarget;
            const isTargetDirectory = targetRow.dataset.isDirectory === 'true';
            const targetPath = targetRow.dataset.filePath;

            // Check if this is a valid drop target
            if (isValidDropTarget(targetPath, isTargetDirectory)) {
                event.dataTransfer.dropEffect = 'move';
            } else {
                event.dataTransfer.dropEffect = 'none';
            }
        }

        function handleDragEnter(event) {
            event.preventDefault();

            const targetRow = event.currentTarget;
            const isTargetDirectory = targetRow.dataset.isDirectory === 'true';
            const targetPath = targetRow.dataset.filePath;

            // Only highlight directories as drop targets
            if (isValidDropTarget(targetPath, isTargetDirectory)) {
                targetRow.classList.add('drop-target');
            } else {
                targetRow.classList.add('drop-target-invalid');
            }
        }

        function handleDragLeave(event) {
            const targetRow = event.currentTarget;
            targetRow.classList.remove('drop-target', 'drop-target-invalid');
        }

        function handleDrop(event, targetPath, isTargetDirectory) {
            console.log('=== HANDLE DROP CALLED ===', {
                targetPath: targetPath,
                isTargetDirectory: isTargetDirectory,
                draggedItems: Array.from(draggedItems)
            });

            event.preventDefault();

            const targetRow = event.currentTarget;
            targetRow.classList.remove('drop-target', 'drop-target-invalid');

            // Validate drop target
            const isValid = isValidDropTarget(targetPath, isTargetDirectory);
            console.log('Drop validation result:', isValid);

            if (!isValid) {
                console.log('Invalid drop target - PREVENTING DROP');
                return;
            }

            console.log('Valid drop target - PROCEEDING WITH MOVE');
            // Perform the move operation
            performDragDropMove(targetPath);
        }

        function isValidDropTarget(targetPath, isTargetDirectory) {
            console.log('=== isValidDropTarget called ===', {
                targetPath: targetPath,
                isTargetDirectory: isTargetDirectory,
                draggedItems: Array.from(draggedItems)
            });

            // Only directories are valid drop targets
            if (!isTargetDirectory) {
                console.log('Invalid: Not a directory');
                return false;
            }

            // Can't drop on self
            if (draggedItems.has(targetPath)) {
                console.log('Invalid: Dropping on self');
                return false;
            }

            // Can't drop on child directories (prevent moving parent into child)
            for (const draggedPath of draggedItems) {
                if (targetPath.startsWith(draggedPath + '/')) {
                    console.log('Invalid: Target is child of dragged item');
                    return false;
                }
            }

            // Check if any file would be moving to the same directory it's already in
            for (const draggedPath of draggedItems) {
                const sourceDirectory = draggedPath.substring(0, draggedPath.lastIndexOf('/') + 1);
                console.log('Checking same directory:', {
                    draggedPath: draggedPath,
                    sourceDirectory: sourceDirectory,
                    targetPath: targetPath,
                    isSame: sourceDirectory === targetPath
                });
                if (sourceDirectory === targetPath) {
                    console.log('Invalid drop: File already in target directory', {
                        draggedPath: draggedPath,
                        sourceDirectory: sourceDirectory,
                        targetPath: targetPath
                    });
                    return false; // File is already in the target directory
                }
            }

            console.log('Valid drop target');
            return true;
        }

        async function performDragDropMove(targetDirectoryPath) {
            console.log('Performing drag & drop move to:', targetDirectoryPath);
            console.log('Moving items:', Array.from(draggedItems));

            // Get current browser path from dialog
            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentAreaSegment();
            console.log('Current browser path for refresh:', currentBrowserPath);

            // Use existing multi-move functionality
            if (draggedItems.size === 1) {
                // Single file move - use existing handleMoveInit logic but skip dialog
                const filePath = Array.from(draggedItems)[0];
                const fileName = filePath.split('/').pop();

                try {
                    const assnID = getAssnID();
                    const fileName = filePath.split('/').pop();
                    const targetPathFile = targetDirectoryPath + fileName; // Full target path including filename

                    const formData = new FormData();
                    formData.append('action', 'moveFile');
                    formData.append('assn_ID', assnID);
                    formData.append('pathFile', filePath);
                    formData.append('targetPathFile', targetPathFile); // Use correct parameter name

                    console.log('FormData values:', {
                        action: 'moveFile',
                        assn_ID: assnID,
                        pathFile: filePath,
                        targetPathFile: targetPathFile // Updated parameter name
                    });

                    const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (response.ok && result.success) {
                        console.log(`File "${fileName}" moved successfully to ${targetDirectoryPath}`);
                        // Refresh the browser view
                        await updateBrowserView(getAssnID(), currentBrowserPath, 'browse');
                    } else {
                        throw new Error(result.error || 'Unknown error');
                    }
                } catch (error) {
                    console.error("Drag & drop move error:", error);
                    alert(`Failed to move ${fileName}: ${error.message}`);
                }
            } else {
                // Multi-file move - use existing multi-move logic
                const filesToMove = Array.from(draggedItems);
                try {
                    await handleMultiMoveToTarget(getAssnID(), filesToMove, targetDirectoryPath);
                    console.log('Multi-file drag & drop move completed');
                } catch (error) {
                    console.error("Multi-file drag & drop move error:", error);
                    alert(`Failed to move files: ${error.message}`);
                }
            }
        }

        // Helper function for multi-file drag & drop moves
        async function handleMultiMoveToTarget(assn_ID, filesToMove, targetPath) {
            const formData = new FormData();
            formData.append('action', 'multiMoveFiles');
            formData.append('assn_ID', assn_ID);
            formData.append('filesToMove', JSON.stringify(filesToMove));
            formData.append('targetPath', targetPath);

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (response.ok && result.success) {
                // Refresh the browser view
                await updateBrowserView(assn_ID, currentBrowserPath, 'browse');
                return result;
            } else {
                throw new Error(result.error || 'Multi-move operation failed');
            }
        }

        // --- DIRECTORY DROPDOWN DRAG & DROP FUNCTIONS ---

        function handleDirectoryDropdownDragOver(event) {
            event.preventDefault(); // Allow drop
            updateDragGhost(event);
            event.dataTransfer.dropEffect = 'move';
        }

        function handleDirectoryDropdownDragEnter(event) {
            event.preventDefault();
            const dropdown = event.currentTarget;
            dropdown.style.backgroundColor = 'rgba(0, 123, 255, 0.1)';
            dropdown.style.border = '2px solid #007bff';
        }

        function handleDirectoryDropdownDragLeave(event) {
            const dropdown = event.currentTarget;
            dropdown.style.backgroundColor = '';
            dropdown.style.border = '';
        }

        function handleDirectoryDropdownDrop(event) {
            console.log('=== DIRECTORY DROPDOWN DROP CALLED ===');
            event.preventDefault();

            const dropdown = event.currentTarget;
            dropdown.style.backgroundColor = '';
            dropdown.style.border = '';

            // Get the selected directory from the dropdown
            const targetPath = dropdown.value;
            console.log('Dropdown drop target:', targetPath);

            // Validate the drop using the same logic as table rows
            const isValid = isValidDropTarget(targetPath, true); // Directory dropdown is always a directory target
            console.log('Dropdown drop validation result:', isValid);

            if (!isValid) {
                console.log('Invalid dropdown drop target - PREVENTING DROP');
                // Optionally show user feedback
                return;
            }

            console.log('Valid dropdown drop target - PROCEEDING WITH MOVE');
            // Perform the move operation
            performDragDropMove(targetPath);
        }

        async function handleMoveInit(event, assn_ID, pathToFile, currentMode, currentBrowserPath) {
            if (event) {
                event.stopPropagation(); // Prevent row selection
            }

            fileToMoveAssnID = assn_ID;
            fileToMovePath = pathToFile;
            originalModeBeforeMove = currentMode; // This is the mode of the browser where move was initiated
            originalPathBeforeMove = currentBrowserPath; // The path of the browser where move was initiated

            // Check if this is a directory (ends with '/')
            const isDirectory = pathToFile.endsWith('/');
            let fileName, sourceDirectory;

            if (isDirectory) {
                // For directories, remove trailing slash to get directory name
                const pathWithoutSlash = pathToFile.slice(0, -1);
                fileName = pathWithoutSlash.substring(pathWithoutSlash.lastIndexOf('/') + 1);
                sourceDirectory = pathWithoutSlash.substring(0, pathWithoutSlash.lastIndexOf('/') + 1);
            } else {
                // For files, extract filename normally
                fileName = pathToFile.substring(pathToFile.lastIndexOf('/') + 1);
                sourceDirectory = pathToFile.substring(0, pathToFile.lastIndexOf('/') + 1);
            }

            console.log(`Initiating move for: ${fileName} ${isDirectory ? '(directory)' : '(file)'} from ${sourceDirectory}. Original mode: ${originalModeBeforeMove}`);

            // Close current dialog before opening the move target selection dialog
            closeDialog(); // Close the existing file browser

            // Open a new file browser in 'move_target_selection' mode
            // The 'activeFileName' here is the name of the file/directory being moved, for display purposes
            // The 'currentPath' is where the move target browser will initially open (e.g., source directory)
            await openFileBrowser(assn_ID, sourceDirectory, fileName, 'move_target_selection');
        }

        async function handleMoveConfirm() {
            if (!fileToMovePath || !fileToMoveAssnID) {
                alert("Error: File to move not specified.");
                return;
            }
            const targetDirectory = getCurrentDirectoryPath();

            // Check if this is a directory (ends with '/')
            const isDirectory = fileToMovePath.endsWith('/');
            let sourceFileName, targetPathFile;

            if (isDirectory) {
                // For directories, remove trailing slash to get directory name
                const pathWithoutSlash = fileToMovePath.slice(0, -1);
                sourceFileName = pathWithoutSlash.substring(pathWithoutSlash.lastIndexOf('/') + 1);
                targetPathFile = targetDirectory + sourceFileName + '/'; // Add trailing slash for directory
            } else {
                // For files, extract filename normally
                sourceFileName = fileToMovePath.substring(fileToMovePath.lastIndexOf('/') + 1);
                targetPathFile = targetDirectory + sourceFileName; // Full target path including filename
            }

            if (fileToMovePath === targetPathFile) {
                alert("Source and target paths are the same. No move performed.");
                return;
            }

            // Check if target directory is the same as source directory
            const sourceDirectory = isDirectory ?
                fileToMovePath.slice(0, -1).substring(0, fileToMovePath.slice(0, -1).lastIndexOf('/') + 1) :
                fileToMovePath.substring(0, fileToMovePath.lastIndexOf('/') + 1);

            if (sourceDirectory === targetDirectory) {
                alert(`The ${isDirectory ? 'directory' : 'file'} is already in the target directory.`);
                return;
            }

            if (!confirm(`Move "${sourceFileName}" ${isDirectory ? 'directory' : 'file'} from "${sourceDirectory}" to "${targetDirectory}"?`)) {
                return;
            }

            const formData = new FormData();
            // Use moveFile for both files and directories
            formData.append("action", "moveFile");
            formData.append("assn_ID", fileToMoveAssnID);
            formData.append("pathFile", fileToMovePath);
            formData.append("targetPathFile", targetPathFile);

            try {
                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: formData,
                });
                const result = await response.json();

                if (response.ok && result.success) {
                    // Item moved successfully - no alert needed
                    console.log(`${isDirectory ? 'Directory' : 'File'} "${sourceFileName}" moved successfully to "${targetDirectory}".`);
                    closeDialog(); // Close the move target dialog

                    // Reopen the File Manager dialog where the move was initiated
                    await openFileBrowser(fileToMoveAssnID, originalPathBeforeMove || sourceDirectory, null, originalModeBeforeMove || 'browse');

                } else {
                    alert("Move failed: " + (result.error || "Unknown error."));
                }
            } catch (error) {
                console.error("Move file error:", error);
                alert("An error occurred while moving the file.");
            } finally {
                // Clear global move variables
                fileToMovePath = null;
                fileToMoveAssnID = null;
                originalModeBeforeMove = null;
                originalPathBeforeMove = null;
            }
        }

        function handleMoveCancel(event) { // 'event' will be the click event
            closeDialog(event); // Pass the event to closeDialog          

            // Reopen the File Manager dialog where the move was initiated
            if (fileToMoveAssnID && originalPathBeforeMove) {
                openFileBrowser(fileToMoveAssnID, originalPathBeforeMove, null, originalModeBeforeMove || 'browse');
            }

            fileToMovePath = null; // Clear global move variables
            fileToMoveAssnID = null;
            originalModeBeforeMove = null;
            originalPathBeforeMove = null;
            console.log("Move operation cancelled, global variables cleared.");
        }

        // --- MULTI-FILE MOVE HANDLERS ---

        async function handleMultiMoveInit(assn_ID, filesToMove, currentBrowserPath) {
            // Store multi-file move data globally
            window.filesToMoveMulti = filesToMove;
            window.filesToMoveAssnID = assn_ID;
            window.originalModeBeforeMultiMove = 'browse';
            window.originalPathBeforeMultiMove = currentBrowserPath;

            const fileCount = filesToMove.length;
            console.log(`Initiating multi-file move for ${fileCount} files from ${currentBrowserPath}`);

            // Get source directory from first file (they should all be in the same directory)
            const sourceDirectory = filesToMove[0].substring(0, filesToMove[0].lastIndexOf('/') + 1);

            // Close current dialog before opening the move target selection dialog
            closeDialog();

            // Open a new file browser in 'multi_move_target_selection' mode
            await openFileBrowser(assn_ID, sourceDirectory, `${fileCount} files`, 'multi_move_target_selection');
        }

        async function handleMultiMoveConfirm() {
            if (!window.filesToMoveMulti || !window.filesToMoveAssnID) {
                alert("Error: Files to move not specified.");
                return;
            }

            const targetDirectory = getCurrentDirectoryPath();
            const filesToMove = window.filesToMoveMulti;
            const fileCount = filesToMove.length;

            // Check if any files would conflict with the target directory
            // Get source directory from first item, handling directories properly
            const firstItem = filesToMove[0];
            const sourceDirectory = firstItem.endsWith('/') ?
                firstItem.slice(0, -1).substring(0, firstItem.slice(0, -1).lastIndexOf('/') + 1) :
                firstItem.substring(0, firstItem.lastIndexOf('/') + 1);

            if (sourceDirectory === targetDirectory) {
                alert("The items are already in the target directory.");
                return;
            }

            // Create list of item names for confirmation, detecting files vs directories
            const itemNames = filesToMove.map(path => {
                const isDirectory = path.endsWith('/');
                if (isDirectory) {
                    const pathWithoutSlash = path.slice(0, -1);
                    return pathWithoutSlash.substring(pathWithoutSlash.lastIndexOf('/') + 1) + '/';
                } else {
                    return path.substring(path.lastIndexOf('/') + 1);
                }
            });

            const confirmMessage = fileCount <= 5 ?
                `Move these ${fileCount} items to "${targetDirectory}"?\n\n${itemNames.join('\n')}` :
                `Move these ${fileCount} items to "${targetDirectory}"?\n\n${itemNames.slice(0, 3).join('\n')}\n... and ${fileCount - 3} more items`;

            if (!confirm(confirmMessage)) {
                return;
            }

            try {
                let successCount = 0;
                let errorCount = 0;
                const errors = [];

                // Move each item (file or directory)
                for (const itemPath of filesToMove) {
                    try {
                        // Check if this is a directory (ends with '/')
                        const isDirectory = itemPath.endsWith('/');
                        let itemName, targetItemPath;

                        if (isDirectory) {
                            // For directories, remove trailing slash to get directory name
                            const pathWithoutSlash = itemPath.slice(0, -1);
                            itemName = pathWithoutSlash.substring(pathWithoutSlash.lastIndexOf('/') + 1);
                            targetItemPath = targetDirectory + itemName + '/'; // Add trailing slash for directory
                        } else {
                            // For files, extract filename normally
                            itemName = itemPath.substring(itemPath.lastIndexOf('/') + 1);
                            targetItemPath = targetDirectory + itemName;
                        }

                        const formData = new FormData();
                        // Use moveFile for both files and directories
                        formData.append("action", "moveFile");
                        formData.append("assn_ID", window.filesToMoveAssnID);
                        formData.append("pathFile", itemPath);
                        formData.append("targetPathFile", targetItemPath);

                        const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                            method: "POST",
                            body: formData,
                        });
                        const result = await response.json();

                        if (response.ok && result.success) {
                            successCount++;
                        } else {
                            errorCount++;
                            errors.push(`${itemName}: ${result.error || 'Unknown error'}`);
                        }
                    } catch (error) {
                        errorCount++;
                        const isDirectory = itemPath.endsWith('/');
                        const itemName = isDirectory ?
                            itemPath.slice(0, -1).substring(itemPath.slice(0, -1).lastIndexOf('/') + 1) :
                            itemPath.substring(itemPath.lastIndexOf('/') + 1);
                        errors.push(`${itemName}: ${error.message}`);
                    }
                }

                closeDialog(); // Close the move target dialog

                // Show results
                if (errorCount === 0) {
                    // All items moved successfully - no alert needed
                    console.log(`Successfully moved ${successCount} items to "${targetDirectory}".`);
                } else if (successCount === 0) {
                    alert(`Failed to move all items:\n${errors.join('\n')}`);
                } else {
                    alert(`Moved ${successCount} items successfully, ${errorCount} failed:\n${errors.join('\n')}`);
                }

                // Reopen the File Manager dialog where the move was initiated
                await openFileBrowser(window.filesToMoveAssnID, window.originalPathBeforeMultiMove || sourceDirectory, null, window.originalModeBeforeMultiMove || 'browse');

            } catch (error) {
                console.error("Multi-file move error:", error);
                alert("An error occurred while moving the files.");
            } finally {
                // Clear global move variables
                window.filesToMoveMulti = null;
                window.filesToMoveAssnID = null;
                window.originalModeBeforeMultiMove = null;
                window.originalPathBeforeMultiMove = null;
            }
        }

        function handleMultiMoveCancel(event) {
            closeDialog(event);

            // Reopen the File Manager dialog where the move was initiated
            if (window.filesToMoveAssnID && window.originalPathBeforeMultiMove) {
                openFileBrowser(window.filesToMoveAssnID, window.originalPathBeforeMultiMove, null, window.originalModeBeforeMultiMove || 'browse');
            }

            // Clear global move variables
            window.filesToMoveMulti = null;
            window.filesToMoveAssnID = null;
            window.originalModeBeforeMultiMove = null;
            window.originalPathBeforeMultiMove = null;

            console.log("Multi-file move operation cancelled, global variables cleared.");
        }

        // --- UPLOAD TARGET SELECTION HANDLERS ---

        async function handleUploadConfirm() {
            // Check for single file or multiple files
            const filesToUpload = window.filesToUpload || (window.fileToUpload ? [window.fileToUpload] : null);

            if (!filesToUpload || filesToUpload.length === 0 || !window.fileToUploadAssnID) {
                console.error("No file selected for upload or missing assn_ID");
                alert("No file selected for upload.");
                return;
            }

            const targetDirectory = getCurrentDirectoryPath();
            const isMultiple = filesToUpload.length > 1;

            console.log(`Confirming upload of ${isMultiple ? filesToUpload.length + ' files' : '"' + filesToUpload[0].name + '"'} to "${targetDirectory}"`);

            try {
                closeDialog(); // Close the directory selection dialog first

                // Upload all files to the selected directory
                let successCount = 0;
                let errorCount = 0;
                const errors = [];

                for (const file of filesToUpload) {
                    try {
                        const uploadResult = await uploadFileToDirectory(file, window.fileToUploadAssnID, targetDirectory);
                        successCount++;
                        console.log(`Successfully uploaded: ${file.name}`);

                        // If there's an image upload callback (from custom image dialog), call it
                        if (window.imageUploadCallback && typeof window.imageUploadCallback === 'function') {
                            // Use the relative path from the upload result
                            window.imageUploadCallback(uploadResult.relativePath);
                            window.imageUploadCallback = null; // Clear after use
                        }
                    } catch (error) {
                        errorCount++;
                        errors.push(`${file.name}: ${error.message}`);
                        console.error(`Failed to upload ${file.name}:`, error);
                    }
                }

                // Show results for multiple files
                if (isMultiple) {
                    if (errorCount === 0) {
                        console.log(`Successfully uploaded ${successCount} files to "${targetDirectory}".`);
                    } else if (successCount === 0) {
                        alert(`Failed to upload all files:\n${errors.join('\n')}`);
                    } else {
                        alert(`Uploaded ${successCount} files successfully, ${errorCount} failed:\n${errors.join('\n')}`);
                    }
                }

                // Reopen the file browser to the target directory for continued operations
                openFileBrowser(window.fileToUploadAssnID, targetDirectory, null, 'browse');

                // Clear the global upload variables
                window.fileToUpload = null;
                window.filesToUpload = null;
                window.fileToUploadAssnID = null;
                window.originalPathBeforeUpload = null;

            } catch (error) {
                console.error("Error during upload confirmation:", error);
                alert("An error occurred while uploading the file(s).");

                // Clear variables even on error
                window.fileToUpload = null;
                window.filesToUpload = null;
                window.fileToUploadAssnID = null;
                window.originalPathBeforeUpload = null;
            }
        }

        function handleUploadCancel(event) {
            console.log("Upload Cancel button clicked. Event:", event);
            closeDialog(event);

            // Clear image upload callback if it exists
            if (window.imageUploadCallback) {
                window.imageUploadCallback = null;
                console.log("Cleared image upload callback");
            }

            // Reopen the File Manager dialog where the upload was initiated
            if (window.fileToUploadAssnID && window.originalPathBeforeUpload) {
                openFileBrowser(window.fileToUploadAssnID, window.originalPathBeforeUpload, null, 'browse');
            }

            // Clear global upload variables
            window.fileToUpload = null;
            window.filesToUpload = null;
            window.fileToUploadAssnID = null;
            window.originalPathBeforeUpload = null;

            console.log("Upload operation cancelled, global variables cleared.");
        }

        // --- NEW FILE OPERATION HANDLERS FOR DROPDOWN MENU ---

        async function handleDuplicateFile(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            // Check if this action is currently disabled
            const duplicateMenuItem = document.querySelector('#fileDropdownContent a[onclick*="handleDuplicateFile"]');
            if (duplicateMenuItem && duplicateMenuItem.classList.contains('file-dropdown-disabled')) {
                alert("Please select a file first by clicking on it in the file table.");
                return;
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();

            // Use multi-selection if available, otherwise fall back to single selection
            const filesToDuplicate = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (filesToDuplicate.length === 0) {
                alert("Please select one or more files to duplicate.");
                return;
            }

            // Check if any of the selected items are directories
            const directories = filesToDuplicate.filter(path => path.endsWith('/'));
            const files = filesToDuplicate.filter(path => !path.endsWith('/'));

            // Handle mixed selection or single selection types appropriately
            let confirmMessage = '';
            if (directories.length > 0 && files.length > 0) {
                confirmMessage = `Duplicate ${directories.length} directories and ${files.length} files?`;
            } else if (directories.length > 0) {
                confirmMessage = `Duplicate ${directories.length} director${directories.length === 1 ? 'y' : 'ies'}?`;
            } else {
                confirmMessage = `Duplicate ${files.length} file${files.length === 1 ? '' : 's'}?`;
            }

            // Confirm multi-item operation
            if (filesToDuplicate.length > 1) {
                if (!confirm(confirmMessage)) {
                    return;
                }
            }

            try {
                let successCount = 0;
                let errorCount = 0;
                const errors = [];

                for (const itemPath of filesToDuplicate) {
                    try {
                        if (itemPath.endsWith('/')) {
                            // Directory
                            await duplicateSingleDirectory(assn_ID, itemPath);
                        } else {
                            // File
                            await duplicateSingleFile(assn_ID, itemPath);
                        }
                        successCount++;
                    } catch (error) {
                        errorCount++;
                        const itemName = itemPath.endsWith('/') ?
                            itemPath.substring(itemPath.lastIndexOf('/', itemPath.length - 2) + 1, itemPath.length - 1) :
                            itemPath.substring(itemPath.lastIndexOf('/') + 1);
                        errors.push(`${itemName}: ${error.message}`);
                        console.error(`Failed to duplicate ${itemName}:`, error);
                    }
                }

                // Show results
                if (errorCount === 0) {
                    if (successCount === 1) {
                        // Single file success - no alert needed
                        console.log("File duplicated successfully.");
                    } else {
                        // Multiple files success - no alert needed
                        console.log(`Successfully duplicated ${successCount} files.`);
                    }
                } else {
                    const message = `Completed: ${successCount} successful, ${errorCount} failed.\n\nErrors:\n${errors.join('\n')}`;
                    alert(message);
                }

                // Refresh the file browser
                await updateBrowserView(assn_ID, currentBrowserPath, 'browse');

            } catch (error) {
                console.error("Duplicate operation error:", error);
                alert('Failed to complete duplicate operation: ' + error.message);
            }
        }

        async function duplicateSingleFile(assn_ID, filePath) {
            console.log("duplicateSingleFile called with:", {
                assn_ID,
                filePath,
                filePathType: typeof filePath
            });

            // Validate and clean the file path
            if (!filePath || typeof filePath !== 'string') {
                throw new Error(`Invalid file path: ${filePath}`);
            }

            // Clean the file path to remove any problematic characters
            let cleanedPath = filePath.replace(/#.*$/, '').trim();
            if (cleanedPath.endsWith('/') && cleanedPath.includes('.')) {
                cleanedPath = cleanedPath.replace(/\/+$/, '');
            }

            if (cleanedPath !== filePath) {
                console.log("duplicateSingleFile: Cleaned path from", filePath, "to", cleanedPath);
                filePath = cleanedPath;
            }

            const originalFileName = filePath.substring(filePath.lastIndexOf('/') + 1);
            const fileDirectory = filePath.substring(0, filePath.lastIndexOf('/') + 1);

            console.log("duplicateSingleFile: Parsed components:", {
                originalFileName,
                fileDirectory
            });

            // Extract name and extension
            const lastDotIndex = originalFileName.lastIndexOf('.');
            const baseName = lastDotIndex !== -1 ? originalFileName.substring(0, lastDotIndex) : originalFileName;
            const extension = lastDotIndex !== -1 ? originalFileName.substring(lastDotIndex) : '';

            // Check if this is a binary file (image, PDF, etc.)
            const isBinaryFile = isImageOrPdfFile(originalFileName);

            // Get list of existing files to determine copy number
            const fileListResult = await getFileList(assn_ID, fileDirectory);
            const existingFiles = fileListResult.files || [];

            // Find the highest copy number
            let copyNumber = 1;
            let newFileName;

            do {
                newFileName = `${baseName} copy${copyNumber > 1 ? ' ' + copyNumber : ''}${extension}`;
                copyNumber++;
            } while (existingFiles.some(file => file.name === newFileName));

            if (isBinaryFile) {
                // For binary files (images, PDFs), use copyFile action
                const formData = new FormData();
                formData.append('action', 'copyFile');
                formData.append('assn_ID', assn_ID);
                formData.append('sourceFile', filePath);
                formData.append('targetFile', fileDirectory + newFileName);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: Failed to copy binary file`);
                }

                const result = await response.json();

                if (result.error) {
                    throw new Error(result.error);
                }

                if (!result.success) {
                    throw new Error('Failed to copy binary file: ' + (result.message || 'Unknown error'));
                }
            } else {
                // For text files, use the existing content-based approach
                const formData = new FormData();
                formData.append('action', 'openFile');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', filePath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: Failed to read original file`);
                }

                const result = await response.json();

                if (result.error) {
                    throw new Error(result.error);
                }

                if (!result.content && result.content !== '') {
                    throw new Error('No content returned from original file');
                }

                // Save the duplicate with new name
                const saveFormData = new FormData();
                saveFormData.append('action', 'saveAs');
                saveFormData.append('assn_ID', assn_ID);
                saveFormData.append('pathFile', fileDirectory + newFileName);
                saveFormData.append('content', result.content);

                const saveResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: saveFormData
                });

                if (!saveResponse.ok) {
                    throw new Error(`HTTP ${saveResponse.status}: Failed to save duplicate file`);
                }

                const saveResult = await saveResponse.json();
                if (!saveResult.success) {
                    throw new Error('Failed to save duplicate file: ' + (saveResult.error || "Unknown error"));
                }
            }

            return newFileName;
        }

        // Directory Operations Functions ====================================

        async function handleDuplicateDirectory(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();

            // Use multi-selection if available, otherwise fall back to single selection
            const directoriesToDuplicate = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (directoriesToDuplicate.length === 0) {
                alert("Please select one or more directories to duplicate.");
                return;
            }

            // Check that all selected items are directories
            const nonDirectories = directoriesToDuplicate.filter(path => !path.endsWith('/'));
            if (nonDirectories.length > 0) {
                alert(`Only directories can be duplicated with this action.\n\nNon-directories selected: ${nonDirectories.length}`);
                return;
            }

            // Confirm multi-directory operation
            if (directoriesToDuplicate.length > 1) {
                if (!confirm(`Duplicate ${directoriesToDuplicate.length} directories?`)) {
                    return;
                }
            }

            try {
                let successCount = 0;
                let errorCount = 0;
                const errors = [];

                for (const dirPath of directoriesToDuplicate) {
                    try {
                        await duplicateSingleDirectory(assn_ID, dirPath);
                        successCount++;
                    } catch (error) {
                        errorCount++;
                        const dirName = dirPath.substring(dirPath.lastIndexOf('/', dirPath.length - 2) + 1, dirPath.length - 1);
                        errors.push(`${dirName}: ${error.message}`);
                        console.error(`Failed to duplicate ${dirName}:`, error);
                    }
                }

                // Show results
                if (errorCount === 0) {
                    if (successCount === 1) {
                        console.log("Directory duplicated successfully.");
                    } else {
                        console.log(`Successfully duplicated ${successCount} directories.`);
                    }
                } else {
                    const message = `Completed: ${successCount} successful, ${errorCount} failed.\n\nErrors:\n${errors.join('\n')}`;
                    alert(message);
                }

                // Refresh the file browser
                await updateBrowserView(assn_ID, currentBrowserPath, 'browse');

            } catch (error) {
                console.error("Directory duplicate operation error:", error);
                alert('Failed to complete directory duplicate operation: ' + error.message);
            }
        }

        async function duplicateSingleDirectory(assn_ID, dirPath) {
            console.log("duplicateSingleDirectory called with:", {
                assn_ID,
                dirPath
            });

            // Validate the directory path
            if (!dirPath || typeof dirPath !== 'string' || !dirPath.endsWith('/')) {
                throw new Error(`Invalid directory path: ${dirPath}`);
            }

            // Extract directory name and parent path
            const dirPathWithoutSlash = dirPath.slice(0, -1); // Remove trailing slash
            const originalDirName = dirPathWithoutSlash.substring(dirPathWithoutSlash.lastIndexOf('/') + 1);
            const parentPath = dirPathWithoutSlash.substring(0, dirPathWithoutSlash.lastIndexOf('/') + 1);

            console.log("duplicateSingleDirectory: Parsed components:", {
                originalDirName,
                parentPath
            });

            // Generate new directory name
            let newDirName = `${originalDirName} copy`;
            let counter = 1;

            // Check if the new name already exists and increment if needed
            while (await directoryExists(assn_ID, parentPath + newDirName + '/')) {
                counter++;
                newDirName = `${originalDirName} copy ${counter}`;
            }

            const newDirPath = parentPath + newDirName + '/';

            console.log("duplicateSingleDirectory: Creating new directory:", newDirPath);

            // Use the duplicateDirectory action in file_functions.php
            const formData = new FormData();
            formData.append('action', 'duplicateDirectory');
            formData.append('assn_ID', assn_ID);
            formData.append('sourcePath', dirPath);
            formData.append('newName', newDirName);

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: Failed to duplicate directory`);
            }

            const result = await response.json();
            if (!result.success) {
                throw new Error('Failed to duplicate directory: ' + (result.error || "Unknown error"));
            }

            return newDirName;
        }

        async function directoryExists(assn_ID, dirPath) {
            try {
                const formData = new FormData();
                formData.append('action', 'directoryExists');
                formData.append('assn_ID', assn_ID);
                formData.append('dirPath', dirPath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    return false; // Assume doesn't exist if we can't check
                }

                const result = await response.json();
                return result.exists === true;
            } catch (error) {
                console.error("Error checking directory existence:", error);
                return false; // Assume doesn't exist if we can't check
            }
        }

        async function handleDownloadDirectory(event, assn_ID, dirPath) {
            console.log("handleDownloadDirectory called with:", {
                event,
                assn_ID,
                dirPath
            });

            // Store original button state outside try block for proper cleanup
            let originalText = null;
            let targetButton = null;

            try {
                // Extract directory name for the download
                const dirPathWithoutSlash = dirPath.slice(0, -1); // Remove trailing slash
                const dirName = dirPathWithoutSlash.substring(dirPathWithoutSlash.lastIndexOf('/') + 1);

                // Show processing message
                if (event?.target) {
                    targetButton = event.target;
                    originalText = targetButton.innerHTML;
                    targetButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    targetButton.disabled = true;
                }

                // Request directory download as ZIP
                const formData = new FormData();
                formData.append('action', 'downloadDirectory');
                formData.append('assn_ID', assn_ID);
                formData.append('dirPath', dirPath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: Failed to prepare directory download`);
                }

                const result = await response.json();
                if (!result.success) {
                    throw new Error('Failed to prepare directory download: ' + (result.error || "Unknown error"));
                }

                // If a ZIP file was created, download it
                if (result.zipFile) {
                    const downloadLink = document.createElement('a');
                    downloadLink.href = result.zipFile;
                    downloadLink.download = `${dirName}.zip`;
                    document.body.appendChild(downloadLink);
                    downloadLink.click();
                    document.body.removeChild(downloadLink);
                } else {
                    throw new Error('No ZIP file was created');
                }

            } catch (error) {
                console.error("Directory download error:", error);
                alert('Failed to download directory: ' + error.message);
            } finally {
                // Restore button state using properly scoped variables
                if (targetButton && originalText !== null) {
                    targetButton.innerHTML = originalText;
                    targetButton.disabled = false;
                }
            }
        }

        async function handleRenameSelectedFile(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            // Check if this action is currently disabled
            const renameMenuItem = document.querySelector('#fileDropdownContent a[onclick*="handleRenameSelectedFile"]');
            if (renameMenuItem && renameMenuItem.classList.contains('file-dropdown-disabled')) {
                alert("Please select a file first by clicking on it in the file table.");
                return;
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();

            // Use multi-selection if available, otherwise fall back to single selection
            const filesToRename = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (filesToRename.length === 0) {
                alert("Please select a file first by clicking on it in the file table, then try renaming again.");
                return;
            }

            if (filesToRename.length > 1) {
                alert("Rename can only be performed on a single file. Please select only one file.");
                return;
            }

            const fileToRename = filesToRename[0];

            // Additional safety check to ensure fileToRename is a valid string
            if (typeof fileToRename !== 'string' || fileToRename.length === 0) {
                alert("Invalid file selection. Please select a file and try again.");
                selectedFilePathForOpen = null; // Reset the variable
                return;
            }

            try {
                console.log("About to extract filename from:", fileToRename);

                // Check if this is a directory (ends with /)
                const isDirectory = fileToRename.endsWith('/');
                let currentFileName;

                if (isDirectory) {
                    // For directories, remove trailing slash and get directory name
                    const pathWithoutSlash = fileToRename.slice(0, -1);
                    currentFileName = pathWithoutSlash.substring(pathWithoutSlash.lastIndexOf('/') + 1);
                } else {
                    // For files, normal processing
                    currentFileName = fileToRename.substring(fileToRename.lastIndexOf('/') + 1);
                }

                console.log("Extracted filename:", currentFileName, "isDirectory:", isDirectory);

                if (!currentFileName) {
                    throw new Error("Could not extract filename from path");
                }

                const itemType = isDirectory ? "directory" : "file";
                const newFileName = prompt(`Enter new ${itemType} name:`, currentFileName);

                if (!newFileName || newFileName === currentFileName) {
                    return; // User cancelled or entered same name
                }

                const formData = new FormData();
                formData.append('action', 'renameFile'); // Use renameFile for both files and directories
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', fileToRename); // Keep original path format (with trailing slash for directories)
                formData.append('newFileName', newFileName);

                console.log("Sending rename request...");
                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                console.log("Response status:", response.status);
                const result = await response.json();
                console.log("Response result:", result);

                if (response.ok && result.success) {
                    // Save the directory path BEFORE calling updateBrowserView (which may reset selectedFilePathForOpen)
                    const directory = fileToRename.substring(0, fileToRename.lastIndexOf('/') + 1);
                    const newFilePath = directory + newFileName;

                    // Clear selections and refresh the file browser
                    selectedFiles.clear();
                    selectedFilePathForOpen = null;
                    await updateBrowserView(assn_ID, currentBrowserPath, 'browse');

                    // Update selectedFilePathForOpen to the new path and select the renamed file
                    selectedFilePathForOpen = newFilePath;
                    setTimeout(() => {
                        const renamedFileRow = document.querySelector(`[data-file-path="${selectedFilePathForOpen}"]`);
                        if (renamedFileRow) {
                            selectFileForOpening(renamedFileRow, selectedFilePathForOpen);
                        }
                    }, 100);
                } else {
                    alert('Rename failed: ' + (result.error || 'Unknown error'));
                }
            } catch (error) {
                console.error("Rename error:", error);
                alert('An error occurred during rename.');
            }
        }

        async function handleMoveSelectedFile(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();

            // Use multi-selection if available, otherwise fall back to single selection
            const filesToMove = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (filesToMove.length === 0) {
                alert("Please select one or more files to move.");
                return;
            }

            if (filesToMove.length === 1) {
                // Use existing move functionality for single file
                await handleMoveInit(null, assn_ID, filesToMove[0], 'browse', currentBrowserPath);
            } else {
                // Multi-file move functionality
                await handleMultiMoveInit(assn_ID, filesToMove, currentBrowserPath);
            }
        }

        async function handleDownloadSelectedFile(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            // Use multi-selection if available, otherwise fall back to single selection
            const filesToDownload = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (filesToDownload.length === 0) {
                alert("Please select one or more files to download.");
                return;
            }

            // Download each file
            for (const filePath of filesToDownload) {
                try {
                    await handleDownloadClick(null, assn_ID, filePath);
                } catch (error) {
                    console.error(`Error downloading ${filePath}:`, error);
                    alert(`Error downloading ${filePath}: ${error.message}`);
                }
            }
        }

        // Helper function for enhanced delete handling with force delete support
        async function deleteFileWithEnhancedHandling(assn_ID, pathToFile, forceDelete = false) {
            try {
                const formData = new FormData();
                formData.append('action', 'deleteFile');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', pathToFile);
                if (forceDelete) {
                    formData.append('forceDelete', 'true');
                }

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                let result;
                try {
                    result = await response.json();
                } catch (jsonError) {
                    console.error("Failed to parse JSON response:", jsonError);
                    return {
                        success: false,
                        error: 'Invalid server response'
                    };
                }

                if (response.ok && result.success) {
                    return {
                        success: true
                    };
                } else if (response.status === 409 && result.canForceDelete && !forceDelete) {
                    // Directory is not empty, ask user if they want to force delete
                    // Handle directory name extraction properly (directories end with '/')
                    let fileName;
                    if (pathToFile.endsWith('/')) {
                        // Directory: remove trailing slash, then get name after last remaining slash
                        const pathWithoutTrailingSlash = pathToFile.slice(0, -1);
                        fileName = pathWithoutTrailingSlash.substring(pathWithoutTrailingSlash.lastIndexOf('/') + 1);
                    } else {
                        // File: get name after last slash
                        fileName = pathToFile.substring(pathToFile.lastIndexOf('/') + 1);
                    }

                    const fileCount = result.fileCount || 0;
                    const directoryCount = result.directoryCount || 0;
                    const totalItems = fileCount + directoryCount;

                    // Safely handle the files array
                    let fileList = '';
                    if (result.files && Array.isArray(result.files)) {
                        const displayFiles = result.files.slice(0, 5);
                        fileList = displayFiles.join(', ');
                        if (result.files.length > 5) {
                            fileList += ` and ${result.files.length - 5} more`;
                        }
                    } else {
                        fileList = 'files (details unavailable)';
                    }

                    // Enhanced warning message with directory and file breakdown
                    let itemBreakdown = '';
                    if (directoryCount > 0 && fileCount > 0) {
                        itemBreakdown = `${directoryCount} directories and ${fileCount} files`;
                    } else if (directoryCount > 0) {
                        itemBreakdown = `${directoryCount} directories`;
                    } else if (fileCount > 0) {
                        itemBreakdown = `${fileCount} files`;
                    } else {
                        itemBreakdown = 'no items';
                    }

                    // Create temporary functions for the force delete confirmation dialog
                    window._confirmForceDelete = function() {
                        closeDialog();
                        // Recursively call with forceDelete = true
                        deleteFileWithEnhancedHandling(assn_ID, pathToFile, true).then(result => {
                            // Handle the result here if needed
                            if (result.success) {
                                console.log('Force delete successful');
                            } else {
                                showAlert(result.error || 'Failed to delete directory', 'Error', 'error');
                            }
                        });
                        // Clean up temporary functions
                        delete window._confirmForceDelete;
                        delete window._cancelForceDelete;
                    };

                    window._cancelForceDelete = function() {
                        closeDialog();
                        // Clean up temporary functions
                        delete window._confirmForceDelete;
                        delete window._cancelForceDelete;
                    };

                    // Create enhanced modal warning for directory with contents
                    const forceDeleteContent = `
                        <div class="alert alert-danger" style="border-left: 5px solid #dc3545; background-color: #f8d7da; padding: 15px; margin-bottom: 20px;">
                            <div class="d-flex align-items-center mb-3">
                                <i class="fas fa-exclamation-triangle text-danger" style="font-size: 2em; margin-right: 15px;"></i>
                                <div>
                                    <div style="font-weight: bold; font-size: 1.2em; color: #721c24;">⚠️ DIRECTORY NOT EMPTY</div>
                                    <div style="color: #721c24; margin-top: 5px;">This directory contains ${itemBreakdown}</div>
                                </div>
                            </div>
                            <div style="background-color: #fff; border: 1px solid #dc3545; padding: 10px; border-radius: 4px; margin: 10px 0;">
                                <strong>Directory:</strong> "${fileName}"<br>
                                <strong>Contains:</strong> ${totalItems} total items (${itemBreakdown})<br>
                                <strong>Sample files:</strong> ${fileList}
                            </div>
                            <div style="color: #721c24; font-weight: bold; margin-top: 15px;">
                                🗑️ ALL ${totalItems} ITEMS WILL BE PERMANENTLY DELETED<br>
                                ❌ THIS CANNOT BE UNDONE
                            </div>
                        </div>
                        <p><strong>Do you want to delete the directory and ALL its contents?</strong></p>
                    `;

                    const forceDeleteOptions = {
                        title: 'Delete Non-Empty Directory',
                        dialogMsg: forceDeleteContent,
                        modal: true,
                        buttons: [{
                                text: 'Cancel',
                                class: 'btn btn-secondary',
                                onclick: '_cancelForceDelete()'
                            },
                            {
                                text: `Delete All ${totalItems} Items`,
                                class: 'btn btn-danger',
                                onclick: '_confirmForceDelete()'
                            }
                        ]
                    };

                    showDialog(forceDeleteOptions);

                    // Return a promise that resolves when user makes choice
                    return new Promise((resolve) => {
                        // Store the original functions and replace them with ones that resolve the promise
                        const originalConfirm = window._confirmForceDelete;
                        const originalCancel = window._cancelForceDelete;

                        window._confirmForceDelete = function() {
                            originalConfirm();
                            resolve({
                                success: true,
                                forceDeleteConfirmed: true
                            });
                        };

                        window._cancelForceDelete = function() {
                            originalCancel();
                            resolve({
                                success: false,
                                error: 'Deletion cancelled by user'
                            });
                        };
                    });
                } else {
                    return {
                        success: false,
                        error: result.error || 'Unknown error'
                    };
                }
            } catch (error) {
                console.error("Delete error:", error);
                return {
                    success: false,
                    error: error.message
                };
            }
        }

        // Wrapper function to call handleDeleteClick from dropdown menu
        async function handleDeleteFromDropdown(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            // Check if this action is currently disabled
            const deleteMenuItem = document.querySelector('#fileDropdownContent a[onclick*="handleDeleteFromDropdown"]');
            if (deleteMenuItem && deleteMenuItem.classList.contains('file-dropdown-disabled')) {
                alert("Please select a file first by clicking on it in the file table.");
                return;
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();
            const currentMode = dialogDiv ? dialogDiv.dataset.mode : 'browse';

            // Get the selected file path
            const filePath = selectedFiles.size > 0 ? Array.from(selectedFiles)[0] : selectedFilePathForOpen;

            if (!filePath) {
                alert("Please select a file or directory to delete.");
                return;
            }

            // Handle multi-file deletion separately (keep existing logic)
            if (selectedFiles.size > 1) {
                return handleDeleteSelectedFile(assn_ID, event);
            }

            // For single file/directory deletion, use the same function as inline delete icon
            // Create a dummy button element for the handleDeleteClick function
            const dummyButton = document.createElement('button');

            // Call the same function as inline delete icon to ensure consistent behavior
            await handleDeleteClick(dummyButton, filePath, assn_ID, currentMode);
        }

        async function handleDeleteSelectedFile(assn_ID, event = null) {
            // Prevent default link behavior if called from a link
            if (event) {
                event.preventDefault();
            }

            // Check if this action is currently disabled
            const deleteMenuItem = document.querySelector('#fileDropdownContent a[onclick*="handleDeleteSelectedFile"]');
            if (deleteMenuItem && deleteMenuItem.classList.contains('file-dropdown-disabled')) {
                alert("Please select a file first by clicking on it in the file table.");
                return;
            }

            const dialogDiv = document.querySelector(".file-browser-dialog");
            const currentBrowserPath = dialogDiv ? dialogDiv.dataset.currentPath : getCurrentDirectoryPath();

            // Use multi-selection if available, otherwise fall back to single selection
            const filesToDelete = selectedFiles.size > 0 ? Array.from(selectedFiles) :
                (selectedFilePathForOpen ? [selectedFilePathForOpen] : []);

            if (filesToDelete.length === 0) {
                alert("Please select one or more files to delete.");
                return;
            }

            // For single item deletion, use the same enhanced dialog as inline delete
            if (filesToDelete.length === 1) {
                const filePath = filesToDelete[0];
                const currentMode = dialogDiv ? dialogDiv.dataset.mode : 'browse';

                // Create a dummy button element for the handleDeleteClick function
                const dummyButton = document.createElement('button');

                // Call the same function as inline delete icon to ensure consistent behavior
                await handleDeleteClick(dummyButton, filePath, assn_ID, currentMode);
                return;
            }

            // For multiple items, use the existing multi-delete logic with confirm
            const confirmMessage = `Are you sure you want to delete these ${filesToDelete.length} items? This cannot be undone.`;

            if (!confirm(confirmMessage)) {
                return;
            }

            try {
                let successCount = 0;
                let errorCount = 0;
                const errors = [];

                for (const filePath of filesToDelete) {
                    try {
                        const result = await deleteFileWithEnhancedHandling(assn_ID, filePath);
                        if (result.success) {
                            successCount++;
                        } else {
                            errorCount++;
                            errors.push(`${filePath}: ${result.error || 'Unknown error'}`);
                        }
                    } catch (error) {
                        errorCount++;
                        errors.push(`${filePath}: ${error.message}`);
                    }
                }

                // Clear selections since files are deleted
                selectedFiles.clear();
                selectedFilePathForOpen = null;

                // Refresh the file browser
                await updateBrowserView(assn_ID, currentBrowserPath, 'browse');

                // Show results
                if (filesToDelete.length === 1) {
                    if (successCount === 1) {
                        // Single file success - no alert needed
                        console.log("File deleted successfully.");
                    } else {
                        alert('Delete failed: ' + errors[0]);
                    }
                } else {
                    if (errorCount === 0) {
                        // All files deleted successfully - no alert needed
                        console.log(`Successfully deleted ${successCount} files.`);
                    } else if (successCount === 0) {
                        alert(`Failed to delete all files:\n${errors.join('\n')}`);
                    } else {
                        alert(`Deleted ${successCount} files successfully, ${errorCount} failed:\n${errors.join('\n')}`);
                    }
                }

            } catch (error) {
                console.error("Delete error:", error);
                alert('An error occurred during deletion.');
            }
        }

        function selectFileForOpening(rowElement, filePath) {
            console.log("selectFileForOpening called with:", {
                rowElement,
                filePath
            });

            // Validate inputs
            if (!rowElement) {
                console.error("selectFileForOpening: rowElement is null");
                return;
            }
            if (!filePath || typeof filePath !== 'string') {
                console.error("selectFileForOpening: invalid filePath:", filePath);
                return;
            }

            // Clean the file path to remove any problematic characters
            // Remove hash characters and anything after them
            let cleanedPath = filePath.replace(/#.*$/, '');
            // Remove any trailing whitespace
            cleanedPath = cleanedPath.trim();
            // Remove any trailing slashes if it's not a directory
            if (cleanedPath.endsWith('/') && cleanedPath.includes('.')) {
                cleanedPath = cleanedPath.replace(/\/+$/, '');
            }

            if (cleanedPath !== filePath) {
                console.log("selectFileForOpening: Cleaned path from", filePath, "to", cleanedPath);
            }

            // Remove highlight from previously selected row
            document.querySelectorAll('.file-browser-dialog .selected-row').forEach(row => row.classList.remove('selected-row'));
            // Highlight the clicked row
            rowElement.classList.add('selected-row');
            // Store the cleaned file path
            selectedFilePathForOpen = cleanedPath;

            // Update dropdown menu items immediately when file selection changes
            updateDropdownMenuItems();

            // Enable/disable Open button based on file selection
            updateOpenButton();
        }

        // Function to update the Open button state in file browser dialogs
        function updateOpenButton() {
            const openButton = document.getElementById('filebrowser-open-button');
            if (openButton) {
                const hasValidFileSelected = selectedFilePathForOpen &&
                    !selectedFilePathForOpen.endsWith('/') && // Not a directory
                    selectedFilePathForOpen.trim() !== '' &&
                    selectedFilePathForOpen.includes('.'); // Has file extension

                if (hasValidFileSelected) {
                    openButton.disabled = false;
                    openButton.classList.remove('disabled');
                } else {
                    openButton.disabled = true;
                    openButton.classList.add('disabled');
                }
            }
        }

        // --- MULTI-FILE SELECTION FUNCTIONS ---

        function toggleSelectAll() {
            const selectAllCheckbox = document.getElementById('selectAll');
            // If there's no select all checkbox (e.g., in upload target selection mode), do nothing
            if (!selectAllCheckbox) {
                return;
            }

            const fileCheckboxes = document.querySelectorAll('.file-checkbox');
            const isChecked = selectAllCheckbox.checked;

            fileCheckboxes.forEach(checkbox => {
                checkbox.checked = isChecked;
                const filePath = checkbox.value;
                if (isChecked) {
                    selectedFiles.add(filePath);
                    checkbox.closest('tr').classList.add('selected-row');
                } else {
                    selectedFiles.delete(filePath);
                    checkbox.closest('tr').classList.remove('selected-row');
                }
            });

            updateMultiActionButtons();
            console.log(`Select all ${isChecked ? 'checked' : 'unchecked'}, selected files:`, Array.from(selectedFiles));
        }

        function handleFileCheckboxChange(event, filePath) {
            const checkbox = event.target;
            const row = checkbox.closest('tr');

            // Clean the file path to remove any problematic characters
            let cleanedPath = filePath.replace(/#.*$/, '').trim();
            if (cleanedPath.endsWith('/') && cleanedPath.includes('.')) {
                cleanedPath = cleanedPath.replace(/\/+$/, '');
            }

            if (cleanedPath !== filePath) {
                console.log("handleFileCheckboxChange: Cleaned path from", filePath, "to", cleanedPath);
            }

            if (checkbox.checked) {
                selectedFiles.add(cleanedPath);
                row.classList.add('selected-row');
            } else {
                selectedFiles.delete(cleanedPath);
                row.classList.remove('selected-row');
            }

            updateSelectAllCheckboxState();
            updateMultiActionButtons();
            console.log('File selection changed:', filePath, 'Selected files:', Array.from(selectedFiles));
        }

        function handleRowClick(event, row, filePath) {
            const isDirectory = row.dataset.isDirectory === 'true';

            if (isDirectory) {
                // For directories, select them instead of navigating immediately
                selectFileForOpening(row, filePath);
                return;
            }

            // Get the current mode from the dialog
            const dialogElement = document.querySelector('.file-browser-dialog');
            const mode = dialogElement ? dialogElement.dataset.mode : 'browse';

            // For files in open mode, handle single selection directly
            if (mode === 'open') {
                selectFileForOpening(row, filePath);
                return;
            }

            // For other modes, handle multi-selection with checkboxes
            const checkbox = row.querySelector('.file-checkbox');
            if (!checkbox) return;

            if (event.ctrlKey || event.metaKey) {
                // Ctrl/Cmd+click: toggle individual selection
                checkbox.checked = !checkbox.checked;
                handleFileCheckboxChange({
                    target: checkbox
                }, filePath);
            } else if (event.shiftKey && lastSelectedRow) {
                // Shift+click: select range
                const allRows = Array.from(document.querySelectorAll('.file-row'));
                const currentIndex = allRows.indexOf(row);
                const lastIndex = allRows.indexOf(lastSelectedRow);

                const startIndex = Math.min(currentIndex, lastIndex);
                const endIndex = Math.max(currentIndex, lastIndex);

                // Select all files in range
                for (let i = startIndex; i <= endIndex; i++) {
                    const rangeRow = allRows[i];
                    const rangeCheckbox = rangeRow.querySelector('.file-checkbox');
                    if (rangeCheckbox) {
                        rangeCheckbox.checked = true;
                        handleFileCheckboxChange({
                            target: rangeCheckbox
                        }, rangeCheckbox.value);
                    }
                }
            } else {
                // Regular click: single selection (clear others, select this one)
                document.querySelectorAll('.file-checkbox').forEach(cb => {
                    if (cb !== checkbox) {
                        cb.checked = false;
                        handleFileCheckboxChange({
                            target: cb
                        }, cb.value);
                    }
                });
                checkbox.checked = true;
                handleFileCheckboxChange({
                    target: checkbox
                }, filePath);

                // Also update the single-file selection for Open functionality
                selectFileForOpening(row, filePath);
            }

            lastSelectedRow = row;
        }

        function handleDoubleClick(event, row, filePath, assn_ID) {
            // Prevent the single-click handler from also firing
            event.stopPropagation();

            const isDirectory = row.dataset.isDirectory === 'true';
            if (isDirectory) {
                // For directories, navigate as before
                const mode = document.querySelector('.file-browser-dialog').dataset.mode || 'browse';
                navigateToSubdirectory(assn_ID, filePath, mode);
                return;
            }

            // For files, open directly
            // Set the selected file path and call the open function
            selectedFilePathForOpen = filePath;

            // Close the dialog and open the file
            closeDialog();
            openSelectedFile(assn_ID);
        }

        function updateSelectAllCheckboxState() {
            const selectAllCheckbox = document.getElementById('selectAll');
            // If there's no select all checkbox (e.g., in upload target selection mode), do nothing
            if (!selectAllCheckbox) {
                return;
            }

            const fileCheckboxes = document.querySelectorAll('.file-checkbox');
            const checkedCheckboxes = document.querySelectorAll('.file-checkbox:checked');

            if (checkedCheckboxes.length === 0) {
                selectAllCheckbox.indeterminate = false;
                selectAllCheckbox.checked = false;
            } else if (checkedCheckboxes.length === fileCheckboxes.length) {
                selectAllCheckbox.indeterminate = false;
                selectAllCheckbox.checked = true;
            } else {
                selectAllCheckbox.indeterminate = true;
                selectAllCheckbox.checked = false;
            }
        }

        function updateMultiActionButtons() {
            const selectedCount = selectedFiles.size;
            const hasSelectedFile = !!selectedFilePathForOpen;

            // Check if selection includes directories
            let hasDirectories = false;
            let hasFiles = false;
            if (hasSelectedFile) {
                const selectedRow = document.querySelector(`[data-file-path="${selectedFilePathForOpen}"]`);
                if (selectedRow?.dataset.isDirectory === 'true') {
                    hasDirectories = true;
                } else {
                    hasFiles = true;
                }
            }

            // Check multi-selection for mixed types
            selectedFiles.forEach(filePath => {
                const row = document.querySelector(`[data-file-path="${filePath}"]`);
                if (row?.dataset.isDirectory === 'true') {
                    hasDirectories = true;
                } else {
                    hasFiles = true;
                }
            });

            // Update dropdown menu items for multi-selection
            const menuItems = document.querySelectorAll('#fileDropdownContent a');
            menuItems.forEach(item => {
                const onclick = item.getAttribute('onclick');
                if (onclick && (onclick.includes('handleDuplicateFile') ||
                        onclick.includes('handleRenameSelectedFile') ||
                        onclick.includes('handleMoveSelectedFile') ||
                        onclick.includes('handleDownloadSelectedFile') ||
                        onclick.includes('handleDeleteSelectedFile'))) {

                    let shouldDisable = false;
                    let itemText = '';

                    // Update button text and state based on selection count and type
                    if (selectedCount > 1) {
                        if (onclick.includes('handleDuplicateFile')) {
                            if (hasDirectories && hasFiles) {
                                itemText = `Duplicate (${selectedCount} mixed items)`;
                            } else if (hasDirectories) {
                                itemText = `Duplicate (${selectedCount} directories)`;
                            } else {
                                itemText = `Duplicate (${selectedCount} files)`;
                            }
                        } else if (onclick.includes('handleRenameSelectedFile')) {
                            itemText = 'Rename (single item only)';
                            shouldDisable = true; // Rename only works on single items
                        } else if (onclick.includes('handleMoveSelectedFile')) {
                            if (hasDirectories && hasFiles) {
                                itemText = `Move (${selectedCount} mixed items)`;
                            } else if (hasDirectories) {
                                itemText = `Move (${selectedCount} directories)`;
                            } else {
                                itemText = `Move (${selectedCount} files)`;
                            }
                        } else if (onclick.includes('handleDownloadSelectedFile')) {
                            if (hasDirectories && hasFiles) {
                                itemText = `Download (mixed - files only)`;
                                shouldDisable = true; // Mixed selection not supported for download
                            } else if (hasDirectories) {
                                itemText = `Download (${selectedCount} directories as ZIP)`;
                            } else {
                                itemText = `Download (${selectedCount} files)`;
                            }
                        } else if (onclick.includes('handleDeleteSelectedFile')) {
                            if (hasDirectories && hasFiles) {
                                itemText = `Delete (${selectedCount} mixed items)`;
                            } else if (hasDirectories) {
                                itemText = `Delete (${selectedCount} directories)`;
                            } else {
                                itemText = `Delete (${selectedCount} files)`;
                            }
                        }
                    } else {
                        // Reset to original text for single/no selection
                        if (onclick.includes('handleDuplicateFile')) {
                            itemText = hasDirectories ? 'Duplicate Directory' : 'Duplicate File';
                        } else if (onclick.includes('handleRenameSelectedFile')) {
                            itemText = hasDirectories ? 'Rename Directory' : 'Rename File';
                        } else if (onclick.includes('handleMoveSelectedFile')) {
                            itemText = hasDirectories ? 'Move Directory' : 'Move File';
                        } else if (onclick.includes('handleDownloadSelectedFile')) {
                            itemText = hasDirectories ? 'Download Directory as ZIP' : 'Download File';
                        } else if (onclick.includes('handleDeleteSelectedFile')) {
                            itemText = hasDirectories ? 'Delete Directory' : 'Delete File';
                        }
                    }

                    item.textContent = itemText;

                    // Enable/disable based on selection count and type
                    const totalSelection = selectedCount + (hasSelectedFile && selectedCount === 0 ? 1 : 0);
                    if (totalSelection > 0 && !shouldDisable) {
                        item.classList.remove('file-dropdown-disabled');
                        item.style.pointerEvents = '';
                    } else {
                        item.classList.add('file-dropdown-disabled');
                        item.style.pointerEvents = 'none';
                    }
                }
            });
        }

        // Helper function to get current directory path using sessionStorage as primary source
        function getCurrentDirectoryPath() {
            return sessionStorage.getItem("currentPath") || getCurrentAreaSegment();
        }

        function clearFileSelection() {
            selectedFiles.clear();
            document.querySelectorAll('.file-checkbox').forEach(checkbox => {
                checkbox.checked = false;
                checkbox.closest('tr').classList.remove('selected-row');
            });
            updateSelectAllCheckboxState();
            updateMultiActionButtons();
            lastSelectedRow = null;
        }

        // Function to handle directory navigation via the dropdown
        async function navigateDirectory(event, assn_ID, mode) {
            console.log("navigateDirectory called - EDIT.PHP VERSION", {
                selectedValue: event.target.value,
                assn_ID: assn_ID,
                mode: mode,
                eventType: event.type
            });

            const selectedDirectory = event.target.value; // Get path from the select element that triggered the change

            // Preserve the filename in the input field only in 'save' mode
            if (mode === 'save') {
                const saveAsInput = document.getElementById("saveAsFileName");
                currentSaveAsName = saveAsInput ? saveAsInput.value : "<?php echo $untitledName ?>";
            }

            // Re-open the browser for the selected directory
            console.log("About to call updateBrowserView with:", selectedDirectory);
            await updateBrowserView(assn_ID, selectedDirectory, mode);
        }

        // Function to navigate to a subdirectory when a directory row is clicked
        async function navigateToSubdirectory(assn_ID, subdirectoryPath, mode) {
            // Re-open the browser for the clicked subdirectory
            await updateBrowserView(assn_ID, subdirectoryPath, mode);
        }

        // Function called by the 'Open' button in the file browser dialog
        async function handleOpenSelectedFile() {
            if (!selectedFilePathForOpen) {
                alert("Please select a file to open.");
                return;
            }

            const assn_ID = getAssnID();
            // Close the dialog and open the file
            closeDialog();
            await openSelectedFile(assn_ID);
        }

        // Function called by the 'Open' button ======================================
        async function openSelectedFile(assn_ID) {
            if (!selectedFilePathForOpen) {
                alert("Please select a file to open.");
                return;
            }

            // Check if a file is already open
            if (currentFile && currentFile !== "<?php echo $untitledName ?>") {
                const newFileName = selectedFilePathForOpen.substring(selectedFilePathForOpen.lastIndexOf('/') + 1);

                // Check if user is trying to open the same file that's already open
                if (newFileName === currentFile) {
                    alert(`The file "${currentFile}" is already open.`);
                    selectedFilePathForOpen = null;
                    return;
                }

                // Show modal dialog instead of alerts
                await showOpenFileConfirmationDialog(currentFile, newFileName, isDocumentChanged, assn_ID);
                return;
            }

            // No file currently open, proceed directly
            await proceedWithFileOpening(assn_ID);
        }

        // New function to handle the file opening confirmation process
        async function showOpenFileConfirmationDialog(currentFileName, newFileName, hasUnsavedChanges, assn_ID) {
            const dialogMessage = hasUnsavedChanges ?
                `<div style="margin-bottom: 15px;">
                    <p><strong>Current file:</strong> "${currentFileName}"</p>
                    <p><strong>New file to open:</strong> "${newFileName}"</p>
                    <p style="color: #d73527; font-weight: 500; margin-top: 12px;">
                        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>
                        The current file has unsaved changes.
                    </p>
                   </div>` :
                `<div style="margin-bottom: 15px;">
                    <p><strong>Current file:</strong> "${currentFileName}"</p>
                    <p><strong>New file to open:</strong> "${newFileName}"</p>
                   </div>`;

            const buttons = hasUnsavedChanges ? [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'handleOpenFileCancel()'
                },
                {
                    text: 'Discard Changes & Open',
                    class: 'btn btn-warning',
                    onclick: 'handleDiscardAndOpen()'
                },
                {
                    text: 'Save & Open New File',
                    class: 'btn btn-primary',
                    onclick: 'handleSaveAndOpen()'
                }
            ] : [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'handleOpenFileCancel()'
                },
                {
                    text: 'Close & Open New File',
                    class: 'btn btn-primary',
                    onclick: 'handleCloseAndOpen()'
                }
            ];

            // Create temporary functions for this dialog
            window.handleSaveAndOpen = async function() {
                const saved = await saveFile(assn_ID);
                if (saved) {
                    clearEditor();
                    closeDialog();
                    cleanupOpenFileDialogFunctions();
                    await proceedWithFileOpening(assn_ID);
                } else {
                    selectedFilePathForOpen = null;
                    cleanupOpenFileDialogFunctions();
                }
            };

            window.handleDiscardAndOpen = function() {
                clearEditor();
                closeDialog();
                cleanupOpenFileDialogFunctions();
                proceedWithFileOpening(assn_ID);
            };

            window.handleCloseAndOpen = function() {
                clearEditor();
                closeDialog();
                cleanupOpenFileDialogFunctions();
                proceedWithFileOpening(assn_ID);
            };

            window.handleOpenFileCancel = function() {
                selectedFilePathForOpen = null;
                closeDialog();
                cleanupOpenFileDialogFunctions();
            };

            // Cleanup function for temporary functions
            window.cleanupOpenFileDialogFunctions = function() {
                delete window.handleSaveAndOpen;
                delete window.handleDiscardAndOpen;
                delete window.handleCloseAndOpen;
                delete window.handleOpenFileCancel;
                delete window.cleanupOpenFileDialogFunctions;
            };

            showDialog({
                modal: true,
                title: 'Open Different File',
                dialogMsg: dialogMessage,
                buttons: buttons,
                width: '500px'
            });
        }

        // Separated function to handle the actual file opening process
        async function proceedWithFileOpening(assn_ID) {

            // Close the file browser dialog reliably
            const dialog = document.querySelector('.file-browser-dialog');
            const modalDialog = dialog?.closest('.modal, .non-modal-dialog');
            if (modalDialog) {
                modalDialog.remove();
                if (document.querySelectorAll('.modal, .non-modal-dialog').length === 0) {
                    const modalOverlay = document.getElementById('modalOverlay');
                    if (modalOverlay) modalOverlay.style.display = 'none';
                }
            }

            // Extract the directory path from the file path
            const directoryPath = selectedFilePathForOpen.substring(0, selectedFilePathForOpen.lastIndexOf('/') + 1);
            console.log(`File directory path: ${directoryPath}`);
            try {
                const formData = new FormData();
                formData.append("action", "openFile");
                formData.append("assn_ID", assn_ID);
                formData.append("pathFile", selectedFilePathForOpen);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: formData,
                });

                if (!response.ok) {
                    // Try to get error message from server response
                    let errorMsg = `HTTP error! status: ${response.status}`;
                    try {
                        const errorData = await response.json();
                        errorMsg = errorData.error || errorMsg;
                    } catch (e) {}
                    throw new Error(errorMsg);
                }
                const result = await response.json();
                if (result.error) {
                    alert("Error opening file: " + result.error);
                    return;
                }

                // Extract path and file information from selectedFilePathForOpen
                const newCurrentPath = directoryPath;
                const newCurrentFile = selectedFilePathForOpen.substring(selectedFilePathForOpen.lastIndexOf('/') + 1);
                const newCurrentPathFile = selectedFilePathForOpen;

                // Update file state consistently across all storage locations
                updateFileState(newCurrentPath, newCurrentFile, newCurrentPathFile);

                // Load content into the editor
                if (theEditor) {
                    // Detach the listener temporarily
                    if (editorChangeListener) {
                        theEditor.off("change", editorChangeListener);
                        console.log("Detached change listener.");
                    } else {
                        console.warn("editorChangeListener not found for detaching.");
                    }

                    // Set the image path for relative image URLs
                    theEditor.settings.imagePath = directoryPath;
                    sessionStorage.setItem("userArea", "docs_factory/userfiles/" + assn_ID + "/"); // Store user area
                    console.log(`Set editor image path to: ${directoryPath}`);

                    // Apply base path to preview container
                    setEditorBasePath(theEditor, directoryPath);

                    theEditor.setValue(result.content || "");

                    // Update DOM display
                    document.getElementById("showCurrentFile").innerHTML = currentFile;
                    console.log("File loaded into editor.");

                    isDocumentChanged = false;
                    console.log(`openSelectedFile: Set isDocumentChanged to: ${isDocumentChanged} after loading ${currentFile}`);
                    updateMainDropdownMenuItems(); // Update main dropdown state

                    // Schedule reattachment AND a final flag reset
                    setTimeout(() => {
                        console.log(`%cInside setTimeout callback. isDocumentChanged BEFORE final reset: ${isDocumentChanged}`, "color: blue;");
                        isDocumentChanged = false;
                        console.log(`%cInside setTimeout callback. isDocumentChanged AFTER final reset: ${isDocumentChanged}`, "color: blue; font-weight: bold;");

                        if (editorChangeListener) {
                            theEditor.on("change", editorChangeListener);
                            console.log("%cReattached change listener.", "color: blue;");
                        } else {
                            console.warn("Editor change listener not found for reattachment.");
                        }

                        // Preview refresh will happen automatically when content is loaded
                    }, 400);
                }
            } catch (error) {
                console.error("Error opening file:", error);
                alert("Cannot open this file. Only markdown files, e.g., 'myfile.md', can be edited and published.");
            } finally {
                console.log(`Finally block executing. isDocumentChanged is: ${isDocumentChanged}`);
                selectedFilePathForOpen = null;
                console.log(`Finally block finished. isDocumentChanged is: ${isDocumentChanged}`);
            }
            console.log(`Exiting openSelectedFile function. isDocumentChanged is: ${isDocumentChanged}`);
        }

        // Function called by the 'Save' link ======================================
        async function saveFile(assn_ID) {
            if (!isDocumentChanged) {
                console.log("No changes so no need to save.");
                return true; // Indicate success (nothing needed to be saved)
            }

            // Check if we're trying to save outside a publication directory
            const publicationValidation = await validatePublicationForSave();
            if (!publicationValidation.canProceed) {
                return publicationValidation.result; // Return the result from validation (could be false for failure, or true if user chose to continue elsewhere)
            }

            // Clean currentPathFile of any problematic characters
            let cleanPathFile = currentPathFile;
            if (cleanPathFile) {
                // Remove hash characters and any trailing unwanted characters
                cleanPathFile = cleanPathFile.replace(/#.*$/, ''); // Remove # and everything after it
                cleanPathFile = cleanPathFile.trim(); // Remove whitespace
                console.log("Cleaned path:", cleanPathFile);

                // Update the global variable with cleaned path
                currentPathFile = cleanPathFile;
                sessionStorage.setItem("currentPathFile", cleanPathFile);
            }

            // Get content and preprocess it for Pandoc
            const rawContent = theEditor.getMarkdown();
            const processedContent = preprocessImagesForPandoc(rawContent);

            console.log(`Saving changes to: ${currentPathFile}`);
            const formData = new FormData();
            formData.append("action", "saveAs");
            formData.append("assn_ID", assn_ID);
            formData.append("pathFile", cleanPathFile); // Use cleaned path (no encoding needed)
            formData.append("content", processedContent); // Use processed content

            const fetchUrl = "<?php echo $url_path_file_utils; ?>";

            try {
                const response = await fetch(fetchUrl, {
                    method: "POST",
                    body: formData,
                    credentials: 'same-origin',
                    redirect: 'follow'
                });
                if (!response.ok) {
                    const responseText = await response.text();
                    alert(`Save failed! Status: ${response.status}\n\nResponse: ${responseText.substring(0, 500)}`);
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }

                const data = await response.json();
                if (data.success) {
                    console.log("File saved successfully:", currentFile);
                    isDocumentChanged = false; // Reset change flag
                    lastSavedTimestamp = new Date(); // Record the save timestamp
                    updateLastSavedDisplay(); // Update the display
                    return true; // Indicate success
                } else {
                    alert("Failed to save file: " + (data.error || "Unknown error"));
                    return false; // Indicate failure
                }
            } catch (error) {
                console.error("Error saving file:", error);
                alert("Failed to save the file. Please check the console and try again.");
                return false; // Indicate failure
            }
        }

        // Function called by the 'Save As' button ======================================
        async function saveAsFile(assn_ID) {
            // Get the filename from the input field
            const fileNameInput = document.getElementById("saveAsFileName");
            if (!fileNameInput || !fileNameInput.value.trim()) {
                alert("Please enter a valid file name.");
                fileNameInput?.focus();
                return false;
            }

            const newFileName = fileNameInput.value.trim();

            // Get the current path from the dialog
            const dialogDiv = document.querySelector(".file-browser-dialog");
            if (!dialogDiv) {
                console.error("Save As: Could not find file browser dialog.");
                alert("Error: Could not determine save location.");
                return false;
            }

            const currentPath = dialogDiv.dataset.currentPath;
            if (!currentPath) {
                console.error("Save As: Could not get current path from dialog.");
                alert("Error: Could not determine save location.");
                return false;
            }

            // Check if we're trying to save outside a publication directory
            const publicationValidation = await validatePublicationForSave();
            if (!publicationValidation.canProceed) {
                return publicationValidation.result; // Return the result from validation
            }

            // Construct the full path
            const fullPathToSave = currentPath + newFileName;

            // Get content and preprocess it for Pandoc
            const rawContent = theEditor.getMarkdown();
            const processedContent = preprocessImagesForPandoc(rawContent);

            console.log(`Saving file to: ${fullPathToSave}`);

            try { // Check if file already exists
                const checkFormData = new FormData();
                checkFormData.append("action", "checkFileExists");
                checkFormData.append("assn_ID", assn_ID);
                checkFormData.append("filePathRelative", fullPathToSave);

                const checkResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: "POST",
                    body: checkFormData,
                });

                if (!checkResponse.ok) {
                    throw new Error(`Server check failed: ${checkResponse.status}`);
                }

                const checkResult = await checkResponse.json();

                if (checkResult.error) {
                    throw new Error(`Server check error: ${checkResult.error}`);
                }

                if (checkResult.exists) {
                    // File exists, ask user to confirm overwrite
                    if (!confirm(`A file named "${newFileName}" already exists in this directory. Do you want to overwrite it?`)) {
                        console.log("Save As cancelled by user due to existing file.");
                        // Do not close the dialog, allow user to change name
                        return false; // Indicate save was cancelled/failed
                    }
                    // User confirmed overwrite, proceed with saving
                    console.log("User confirmed overwrite.");
                }
                // File does not exist OR user confirmed overwrite, proceed to save

            } catch (error) {
                console.error("Error checking file existence:", error);
                alert("Could not verify if file exists. \nError: " + error.message);
                return false; // Indicate failure
            }

            console.log(`Saving file to: ${fullPathToSave}`);
            const formData = new FormData();
            formData.append("action", "saveAs"); // PHP action to save file
            formData.append("assn_ID", assn_ID);
            formData.append("pathFile", fullPathToSave); // Send the full path including new filename
            formData.append("content", processedContent);

            try {
                const response = await fetch("<?php echo $url_path_file_utils; ?>", { // Use URL path
                    method: "POST",
                    body: formData,
                });

                if (!response.ok) {
                    // Try to get error message from server response
                    let errorMsg = `HTTP error! status: ${response.status}`;
                    try {
                        const errorData = await response.json();
                        errorMsg = errorData.error || errorMsg;
                    } catch (e) {}
                    throw new Error(errorMsg);
                }
                const data = await response.json();
                if (data.success) {
                    console.log("File saved as:", newFileName);

                    // Update all variables consistently using updateFileState helper
                    updateFileState(currentPath, newFileName, fullPathToSave);
                    isDocumentChanged = false; // Reset change flag after saving
                    lastSavedTimestamp = new Date(); // Record the save timestamp
                    updateLastSavedDisplay(); // Update the display

                    // Close the file browser dialog reliably
                    const dialog = document.querySelector('.file-browser-dialog');
                    const modalDialog = dialog?.closest('.modal, .non-modal-dialog');
                    if (modalDialog) {
                        modalDialog.remove();
                        // Check if overlay needs hiding
                        if (document.querySelectorAll('.modal, .non-modal-dialog').length === 0) {
                            const modalOverlay = document.getElementById('modalOverlay');
                            if (modalOverlay) modalOverlay.style.display = 'none';
                        }
                    }
                    return true; // Indicate success

                } else {
                    // Server responded but indicated failure
                    alert("Failed to save file: " + (data.error || "Unknown error"));
                    return false; // Indicate failure
                }
            } catch (error) {
                // Network error or error thrown from !response.ok
                console.error("Error saving file:", error);
                alert("Failed to save the file. Please check the console and try again.");
                return false; // Indicate failure
            }
        }

        function handleAiEnhanceClick() {
            console.log('handleAiEnhanceClick called');
            showDialog({
                modal: true,
                title: 'AI Enhance',
                dialogMsg: 'Click Enhance to begin.',
                rightButtons: [{
                    class: 'dialog-button',
                    text: 'Cancel',
                    onClick: 'closeDialog()'
                }, {
                    class: 'dialog-button button-primary',
                    text: 'Enhance',
                    onClick: 'handleAiEnhance()'
                }]
            });
        }

        function handleAiEnhance() {
            // Close the dialog first
            closeDialog();

            // TODO: Add AI enhancement functionality here
            console.log('AI Enhancement started');
            alert('AI Enhancement functionality will be implemented here.');
        }

        /**
         * Preprocesses markdown content to properly format images for Pandoc
         * - Images without captions: Add blank lines before AND after
         * - Images with captions: Add blank line before, remove blank lines after
         */
        function preprocessImagesForPandoc(markdownContent) {
            // Split content into lines
            const lines = markdownContent.split('\n');
            const result = [];

            for (let i = 0; i < lines.length; i++) {
                const currentLine = lines[i];

                // Check if this line is an image expression
                const isImageLine = /^\s*!\[.*?\]\(.*?\)(?:\s*{.*?})?\s*$/.test(currentLine);

                if (isImageLine) {
                    // Determine if it has a caption - check both for caption attributes AND non-empty square brackets
                    const captionText = currentLine.match(/!\[(.*?)\]/);
                    const hasAttributeCaption = /{\s*(?:\.?caption|fig-cap)/.test(currentLine);
                    // Image has a caption if it has caption attributes OR non-empty text in square brackets
                    const hasCaption = hasAttributeCaption || (captionText && captionText[1].trim() !== "");

                    // Ensure there's a blank line before
                    if (result.length > 0 && result[result.length - 1] !== '') {
                        result.push('');
                    }

                    // Add the image line
                    result.push(currentLine);

                    if (!hasCaption) {
                        // For images WITHOUT captions, ensure a blank line after
                        if (i < lines.length - 1 && lines[i + 1] !== '') {
                            result.push('');
                        }
                    } else {
                        // For images WITH captions, skip any blank lines that follow
                        while (i + 1 < lines.length && lines[i + 1].trim() === '') {
                            i++;
                        }

                        // Add a special marker if needed (optional)
                        if (i + 1 < lines.length) {
                            //result.push('<!-- simulated-blank-line -->');
                        }
                    }
                } else {
                    // Not an image line or is the special marker
                    /*                     if (currentLine.trim() === '<!-- simulated-blank-line -->') {
                                            continue;
                                        }
                     */
                    result.push(currentLine);
                }
            }

            return result.join('\n');
        }

        // Function to handle the Rename button click
        async function handleRenameClick(buttonElement, oldPathFile, assn_ID, currentMode) {
            // Prevent the row's click event (like selectFileForOpening) if clicking the button
            event.stopPropagation();

            // Determine if this is a directory or file
            const isDirectory = oldPathFile.endsWith('/');
            const itemType = isDirectory ? 'directory' : 'file';

            // Extract the current name (remove trailing slash for directories)
            const cleanPath = isDirectory ? oldPathFile.slice(0, -1) : oldPathFile;
            const oldFileName = cleanPath.substring(cleanPath.lastIndexOf('/') + 1);

            // Create modal dialog for rename input
            const dialogContent = `
                <div class="mb-3">
                    <label for="renameInput" class="form-label">Rename ${itemType} "<strong>${oldFileName}</strong>" to:</label>
                    <input type="text" class="form-control" id="renameInput" value="${oldFileName}" autocomplete="off">
                    <div class="form-text">Enter the new name for this ${itemType}.</div>
                </div>
            `;

            const buttons = [{
                    text: 'Cancel',
                    class: 'btn-secondary',
                    onclick: 'closeDialog();'
                },
                {
                    text: `Rename ${itemType}`,
                    class: 'btn-primary',
                    onclick: 'handleRenameConfirm();'
                }
            ];

            // Show dialog using shared function from profiler_form.php
            showDialog({
                title: 'Rename ' + itemType.charAt(0).toUpperCase() + itemType.slice(1),
                dialogMsg: dialogContent,
                buttons: buttons
            });

            // Focus and select the input text
            setTimeout(() => {
                const input = document.getElementById('renameInput');
                if (input) {
                    input.focus();
                    input.select();

                    // Handle Enter key to confirm rename
                    input.addEventListener('keydown', function(e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            handleRenameConfirm();
                        } else if (e.key === 'Escape') {
                            e.preventDefault();
                            closeDialog();
                        }
                    });
                }
            }, 100);

            // Create temporary function for handling confirmation
            window.handleRenameConfirm = async function() {
                const input = document.getElementById('renameInput');
                const newFileName = input ? input.value.trim() : '';

                if (!newFileName || newFileName === oldFileName) {
                    if (!newFileName) {
                        showAlert('Please enter a valid name.', 'warning');
                    } else {
                        closeDialog(); // Just close if name unchanged
                    }
                    return;
                }

                // Basic validation: prevent slashes in the new name
                if (newFileName.includes('/') || newFileName.includes('\\')) {
                    showAlert('Invalid name. Slashes are not allowed.', 'error');
                    return;
                }

                // Close dialog and show progress
                closeDialog();

                // Disable button while processing
                const originalText = buttonElement.textContent;
                buttonElement.disabled = true;
                buttonElement.textContent = 'Renaming...';

                try {
                    const formData = new FormData();
                    formData.append("action", "renameFile");
                    formData.append("assn_ID", assn_ID);
                    formData.append("pathFile", oldPathFile); // Send the full path relative to documents/
                    formData.append("newFileName", newFileName); // Send only the new name

                    // Debug logging
                    console.log("Rename request data:", {
                        action: "renameFile",
                        assn_ID: assn_ID,
                        pathFile: oldPathFile,
                        newFileName: newFileName,
                        isDirectory: isDirectory
                    });

                    const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: "POST",
                        body: formData,
                    });

                    console.log("Rename response status:", response.status);

                    let result;
                    try {
                        result = await response.json();
                        console.log("Rename response data:", result);
                    } catch (parseError) {
                        console.error("Failed to parse JSON response:", parseError);
                        const responseText = await response.text();
                        console.error("Raw response text:", responseText);
                        throw new Error("Server returned invalid JSON response");
                    }

                    if (result && result.success) {
                        // Get the current browser path using the proper helper function
                        let currentBrowserPath = getCurrentDirectoryPath();

                        // Handle directory vs file path updates differently
                        let targetPath;

                        if (isDirectory) {
                            // For directory renames, we need to update currentBrowserPath if we're inside the renamed directory
                            const oldDirPath = oldPathFile; // already ends with /
                            const newDirPath = cleanPath.substring(cleanPath.lastIndexOf('/') + 1) === cleanPath ?
                                newFileName + '/' :
                                cleanPath.substring(0, cleanPath.lastIndexOf('/') + 1) + newFileName + '/';

                            // Check if current browser path is inside the renamed directory
                            if (currentBrowserPath && currentBrowserPath.startsWith(oldDirPath)) {
                                // Update currentBrowserPath to reflect the new directory name
                                currentBrowserPath = currentBrowserPath.replace(oldDirPath, newDirPath);
                                targetPath = currentBrowserPath;
                            } else {
                                // If we're not inside the renamed directory, refresh the parent directory
                                targetPath = oldDirPath.substring(0, oldDirPath.lastIndexOf('/', oldDirPath.length - 2) + 1);
                            }
                        } else {
                            // For file renames, just refresh the current directory
                            targetPath = oldPathFile.substring(0, oldPathFile.lastIndexOf('/') + 1);
                        }

                        await updateBrowserView(assn_ID, targetPath, currentMode);

                        // Show success message
                        showAlert(`${itemType.charAt(0).toUpperCase() + itemType.slice(1)} renamed successfully!`, 'Success', 'success');
                    } else {
                        const errorMsg = result ? (result.error || 'Unknown error') : 'No response data';
                        console.error("Rename failed:", {
                            responseStatus: response.status,
                            responseOk: response.ok,
                            resultData: result
                        });
                        showAlert(`Error renaming ${itemType}: ${errorMsg}`, 'error');
                        // Re-enable button on failure
                        buttonElement.disabled = false;
                        buttonElement.textContent = originalText;
                    }
                } catch (error) {
                    console.error("Rename fetch error:", error);
                    showAlert(`An error occurred while trying to rename the ${itemType}.`, 'error');
                    // Re-enable button on error
                    buttonElement.disabled = false;
                    buttonElement.textContent = originalText;
                }

                // Clean up temporary function
                delete window.handleRenameConfirm;
            };
        }

        // Function to handle the "Delete" action ======================================
        async function handleDeleteAction() {
            const assn_ID = fields.assn_ID.value;
            let proceedToDelete = true; // Assume we can proceed

            // Check if a file is actually loaded (cannot delete "untitled")
            if (!currentPathFile || currentFile === "<?php echo $untitledName ?>") {
                alert("Please select a file before deleting.");
                return;
            }

            if (isDocumentChanged) {
                console.log("Unsaved changes detected for Delete action, attempting auto-save...");
                const saveSuccess = await saveFile(assn_ID);
                if (!saveSuccess) {
                    console.error("Auto-save failed before delete. Aborting delete.");
                    // saveFile already shows an alert on failure
                    proceedToDelete = false; // Do not proceed
                } else {
                    console.log("Auto-save successful before delete.");
                }
            }

            if (proceedToDelete) {
                console.log("Proceeding to Delete logic for:", currentPathFile);
                // *** Add Delete Confirmation Dialog/Logic Here ***
                // Example: showDeleteConfirmation(assn_ID, currentPathFile);
                alert("Delete functionality not yet implemented.");
            }
        }

        // Function to handle the "New Folder" dialog ======================================
        function newFolderDialog(assn_ID, currentDirectoryInBrowser, mode) { // Renamed pathFile for clarity
            if (!currentDirectoryInBrowser) {
                console.error("New Folder: Could not determine current directory.");
                alert("Could not determine current directory.");
                return;
            }
            //const currentDirectoryInBrowser = selectElement.value;
            currentDirectoryInBrowser = selectElement.value;
            showDialog({
                modal: true,
                title: "Create New Folder",
                dialogMsg: `
                <div style="padding: 10px;">
                    <label for="newFolderName" style="margin-right: 5px;">Folder Name:</label>
                    <input type="text" id="newFolderName" name="newFolderName" autofocus>
                    <div style="font-size: 0.8em; color: <?php echo $color_inactive; ?>; margin-top: 5px;">Will be created inside: ${currentDirectoryInBrowser}</div>
                </div>
                `,
                rightButtons: [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: "closeDialog(event)"
                }, {
                    class: "dialog-button button-default",
                    text: "Create",
                    onClick: `createFolder('${assn_ID}', '${currentDirectoryInBrowser}', document.getElementById('newFolderName').value, '${mode}')`
                }],
                onOpen: () => {
                    // Focus the input field when dialog opens
                    document.getElementById('newFolderName')?.focus();
                }
            });
        }

        // Function to create a new folder
        async function createFolder(assn_ID, parentDirectory, newFolderName, mode) { // Updated parameters
            const folderName = newFolderName.trim(); // Use passed folder name
            if (!folderName) {
                alert("Please enter a folder name.");
                return;
            }
            // Basic validation for folder name (prevent slashes, etc.)
            if (/[\\/<>:"|?*]/.test(folderName)) {
                alert("Folder name contains invalid characters.");
                return;
            }

            const formData = new FormData();
            formData.append("action", "createFolder");
            formData.append("assn_ID", assn_ID);
            // Send the PARENT directory path (should be pathFile, not path)
            formData.append("pathFile", parentDirectory);
            // Send just the new folder NAME
            formData.append("folderName", folderName);

            try {
                const response = await fetch("<?php echo $url_path_file_utils; ?>", { // Use URL path
                    method: "POST",
                    body: formData,
                });
                const result = await response.json(); // Parse JSON response

                if (result.success) {
                    closeDialog(); // Close the new folder prompt dialog
                    await updateBrowserView(assn_ID, parentDirectory, mode);
                } else {
                    alert("Failed to create folder: " + (result.error || "Unknown error"));
                }
            } catch (error) {
                console.error("Error creating folder:", error);
                alert("Failed to create folder. Please try again.");
            }
        }

        // Function to set the base path for the editor preview, crucial for resolving relative paths
        function setEditorBasePath(editor, basePath) {
            // Add a <base> tag to the main page that affects all iframes
            let baseTag = document.getElementById('editor-base-tag');
            if (!baseTag) {
                baseTag = document.createElement('base');
                baseTag.id = 'editor-base-tag';
                document.head.appendChild(baseTag);
            }

            // 🔧 ENHANCED: Mode-aware base URL construction for proper image preview
            let baseUrl;
            const isCurrentlyAuthorMode = getCurrentAreaSegment() === "templates/";

            if (isCurrentlyAuthorMode) {
                // Author mode: use authorfiles path with proper author_id structure
                // Strip "templates/" prefix from basePath if present to avoid duplication
                const cleanBasePath = basePath.startsWith('templates/') ? basePath.substring('templates/'.length) : basePath;
                const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : '<?php echo $_SESSION["author_id"] ?? ""; ?>';

                if (authorId) {
                    // Follow config.php pattern: $url_base . $authorfiles_segment . $author_id . '/' . $templates_area_segment . $template_name . '/'
                    baseUrl = window.location.origin + '/<?php echo $authorfiles_segment; ?>' + authorId + '/templates/' + cleanBasePath;
                } else {
                    console.warn("⚠️ Author mode but no author_id available - falling back to basic path");
                    baseUrl = window.location.origin + '/<?php echo $authorfiles_segment; ?>templates/' + cleanBasePath;
                }
            } else {
                // Normal mode: use userfiles path for documents
                const userArea = sessionStorage.getItem("userArea") || "docs_factory/userfiles/" + fields.assn_ID.value + "/";
                baseUrl = window.location.origin + '/' + userArea + basePath;
            }

            baseTag.href = baseUrl;
            console.log("🖼️ Preview images base URL set to:", baseTag.href, "(Author mode:", isCurrentlyAuthorMode + ")");
        }

        async function previewDocument() {
            const assn_ID = fields.assn_ID.value;

            // Check if a valid document is being edited
            if (!currentPathFile || currentFile === "<?php echo $untitledName ?>") {
                if (currentFile === "<?php echo $untitledName ?>") {
                    alert("Please use the File menu to save your document, giving it a name, before creating a preview.");
                } else {
                    alert("Please use the File menu to open or create a document before creating a preview.");
                }
                return;
            }

            // Handle author mode template testing
            if (isAuthorModeActive) {
                await testTemplate();
                return;
            }

            // Standard preview functionality (existing code)
            // Show visual indicator that processing is happening
            const statusElement = document.createElement('div');
            statusElement.style.position = 'fixed';
            statusElement.style.top = '50%';
            statusElement.style.left = '50%';
            statusElement.style.transform = 'translate(-50%, -50%)';
            statusElement.style.padding = '20px';
            statusElement.style.background = 'rgba(255,255,255,0.9)';
            statusElement.style.border = '1px solid #888';
            statusElement.style.borderRadius = '5px';
            statusElement.style.zIndex = '1000';
            statusElement.innerHTML = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="30px"> Generating HTML preview...';
            document.body.appendChild(statusElement);

            try {
                // Save changes if needed before previewing
                if (isDocumentChanged) {
                    if (!await saveFile(assn_ID)) {
                        throw new Error("Failed to save document changes");
                    }
                }

                // Clean up path to prevent duplicate area segment prefix
                let mdFilePath = currentPathFile;
                const areaSegmentPrefix = getCurrentAreaSegment();

                if (mdFilePath.startsWith(areaSegmentPrefix)) {
                    mdFilePath = mdFilePath.substring(areaSegmentPrefix.length);
                }

                // Get directory name and file details using the same pattern as publish.php
                const lastSlashIndex = mdFilePath.lastIndexOf('/');
                const pubDirectory = lastSlashIndex !== -1 ? mdFilePath.substring(0, lastSlashIndex) : '';
                const fileName = lastSlashIndex !== -1 ? mdFilePath.substring(lastSlashIndex + 1) : mdFilePath;
                const baseName = fileName.substring(0, fileName.lastIndexOf('.'));

                // Use the directory name to identify the corresponding YAML file
                const yamlFilePath = `${pubDirectory}/${pubDirectory}_YAML.txt`;

                // Generate a temporary Rmd path (same format as publish.php)
                const tempRmdPath = `${pubDirectory}/temp_${baseName}.Rmd`;

                console.log("Proof generation - Files:", {
                    markdownFile: mdFilePath,
                    yamlFile: yamlFilePath,
                    tempRmdFile: tempRmdPath
                });

                // Ensure YAML file exists - directly use the getYamlData action (same as publish.php)
                console.log("Checking if YAML file exists:", yamlFilePath);
                const yamlFormData = new FormData();
                yamlFormData.append('action', 'getYamlData');
                yamlFormData.append('assn_ID', assn_ID);
                yamlFormData.append('yamlFileRelativePath', yamlFilePath);
                yamlFormData.append('publicationTitle', baseName || pubDirectory);

                const yamlResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: yamlFormData
                });

                if (!yamlResponse.ok) {
                    throw new Error(`Failed to verify YAML file: ${yamlResponse.status}`);
                }

                const yamlResult = await yamlResponse.json();
                if (!yamlResult.success) {
                    throw new Error(`Failed to ensure YAML file exists: ${yamlResult.message}`);
                }

                console.log("YAML file ready:", yamlFilePath);

                // Step 1: Prepare the Rmd file by combining YAML and markdown
                const prepareFormData = new FormData();
                prepareFormData.append('action', 'prepareRmdFile');
                prepareFormData.append('assn_ID', assn_ID);
                prepareFormData.append('markdownFileRelativePath', mdFilePath);
                prepareFormData.append('yamlFileRelativePath', yamlFilePath);
                prepareFormData.append('outputRmdFileRelativePath', tempRmdPath);

                const prepareResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: prepareFormData
                });

                if (!prepareResponse.ok) {
                    throw new Error(`Failed to prepare Rmd file: ${prepareResponse.status}`);
                }

                const prepareResult = await prepareResponse.json();

                if (!prepareResult.success) {
                    throw new Error(`Failed to prepare Rmd file: ${prepareResult.message}`);
                }

                // Step 2: Convert the temporary Rmd file to HTML
                const convertFormData = new FormData();
                convertFormData.append('assn_ID', assn_ID);
                convertFormData.append('markdownFile', tempRmdPath);
                convertFormData.append('format', 'html');
                convertFormData.append('isProof', 'true'); // Add this new parameter
                const convertResponse = await fetch("<?php echo $convert_util; ?>", {
                    method: 'POST',
                    body: convertFormData
                });

                // Remove the status indicator
                document.body.removeChild(statusElement);

                if (!convertResponse.ok) {
                    throw new Error(`Server returned ${convertResponse.status}: ${convertResponse.statusText}`);
                }

                const result = await convertResponse.json();

                if (result.success) {
                    // 🔧 ENHANCED: Build mode-aware URL to the generated HTML file
                    let htmlFileUrl;
                    const isCurrentlyAuthorMode = getCurrentAreaSegment() === "templates/";

                    if (isCurrentlyAuthorMode) {
                        // Author mode: HTML file is in authorfiles structure - needs author_id parameter
                        const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : '';
                        htmlFileUrl = window.location.origin +
                            '/docs_factory/authorfiles/' + authorId + '/templates/' +
                            result.output_file +
                            '?author_id=' + encodeURIComponent(authorId);
                    } else {
                        // Normal mode: HTML file is in userfiles structure  
                        htmlFileUrl = window.location.origin +
                            '/docs_factory/userfiles/' +
                            assn_ID + '/documents/' +
                            result.output_file;
                    }

                    console.log("Opening HTML preview:", htmlFileUrl);

                    // Try to open the window
                    const newWindow = window.open(htmlFileUrl, '_blank');

                    // Check if popup was blocked
                    if (!newWindow || newWindow.closed || typeof newWindow.closed === 'undefined') {
                        const notification = document.createElement('div'); // Create a semi-transparent overlay
                        const overlay = document.createElement('div');
                        overlay.style.position = 'fixed';
                        overlay.style.top = '0';
                        overlay.style.left = '0';
                        overlay.style.width = '100%';
                        overlay.style.height = '100%';
                        overlay.style.background = 'rgba(0, 0, 0, 0.5)';
                        overlay.style.zIndex = '1999';
                        document.body.appendChild(overlay);

                        // Style the notification to be centered and prominent
                        notification.style.position = 'fixed';
                        notification.style.top = '50%';
                        notification.style.left = '50%';
                        notification.style.transform = 'translate(-50%, -50%)';
                        notification.style.padding = '25px';
                        notification.style.background = '#ffffff';
                        notification.style.border = '2px solid #007bff';
                        notification.style.borderRadius = '8px';
                        notification.style.boxShadow = '0 4px 15px rgba(0, 0, 0, 0.3)';
                        notification.style.zIndex = '2000';
                        notification.style.width = '450px';
                        notification.style.maxWidth = '90%';
                        notification.style.textAlign = 'center';

                        notification.innerHTML = `
    <div style="margin-bottom:15px; font-weight:bold; font-size: 18px;">Popup Blocked</div>
    <p>Your browser blocked the preview window. You may...</p>
    <ol style="text-align: left; margin-left:30px; padding-left:0;">
         <li>Click the button below each time to open the preview, or</li>
       <li>Alter your browser's <em>popup blocker</em> settings to permit <em>popups</em> from this website</li>
    </ol>
    <div style="margin-top: 20px;">
        <button id="closeNotificationBtn" class="dialog-button" style="padding:8px 16px; margin-top:5px; margin-right:10px; cursor:pointer; border:1px solid #999; border-radius:5px; background-color:#f8f9fa; color:#333;">Dismiss</button>
        <button id="openPreviewBtn" class="dialog-button button-default" style="padding:8px 16px; margin-top:5px; cursor:pointer; background-color:#C7DFFC; color:black; border:1px solid #999; border-radius:5px; font-weight:bold;">Open Preview</button>
        <p style="text-align: center; margin-top: 10px; font-size: 0.7em; color: #666;">Browsers often block <em>pop-up</em> windows as sometimes they are used for ads or unwanted content. But you can allow pop-ups for this specific site in your browser settings.</p>
    </div>
`;

                        document.body.appendChild(notification);

                        // Function to handle opening preview and cleanup
                        function openPreviewAndClose() {
                            window.open(htmlFileUrl, '_blank');
                            document.body.removeChild(notification);
                            document.body.removeChild(overlay);
                        }

                        // Function to handle dismissing dialog and cleanup
                        function dismissDialogAndClose() {
                            document.body.removeChild(notification);
                            document.body.removeChild(overlay);
                        }

                        // Add click event listeners
                        document.getElementById('openPreviewBtn').addEventListener('click', openPreviewAndClose);
                        document.getElementById('closeNotificationBtn').addEventListener('click', dismissDialogAndClose);

                        // Add keyboard event listener for Enter key to trigger default action
                        function handleKeyPress(e) {
                            if (e.key === 'Enter') {
                                openPreviewAndClose();
                            } else if (e.key === 'Escape') {
                                dismissDialogAndClose();
                            }
                        }

                        // Add keyboard listener to the notification div and make it focusable
                        notification.tabIndex = -1; // Make div focusable
                        notification.addEventListener('keydown', handleKeyPress);

                        // Focus the notification div so keyboard events work immediately
                        setTimeout(() => {
                            notification.focus();
                        }, 100);
                    }
                } else {
                    alert(`Failed to generate proof: ${result.message || 'Unknown error'}`);
                }
            } catch (error) {
                // Clean up the status indicator if still present
                if (document.body.contains(statusElement)) {
                    document.body.removeChild(statusElement);
                }
                console.error('Error generating proof:', error);
                alert('Failed to generate HTML proof: ' + error.message);
            }
        }

        // Template Testing Functions (Author Mode) ==========================

        // Show information modal for template testing
        function showTemplateTestInfoModal() {
            showDialog({
                modal: true,
                title: "Template Testing Information",
                width: "600px",
                dialogMsg: `
                    <div style="line-height: 1.6; color: #333;">
                        <p><strong>What is Template Testing?</strong></p>
                        <p>This feature scans your template and flags any errors in red for you to correct. Only when this test indicates success with a "Template test passed" message will your template be ready for sharing with others.</p>
                        
                        <p><strong>Understanding the Results:</strong></p>
                        <p>The output you see is <em>not</em> intended to display what your final document will look like, but rather the Markdown document your template should produce for sharing with others.</p>
                        
                        <p><strong>Focus on Error Correction:</strong></p>
                        <p>Your focus should be on correcting the errors flagged in red until no more errors remain. Only when your template test indicates "Template test passed" can it be used by others to create documents.</p>
                        
                        <p><strong>How to Use:</strong></p>
                        <ul style="margin: 10px 0; padding-left: 20px;">
                            <li>Review any red-highlighted expressions that contain errors</li>
                            <li>Fix the template code in the editor</li>
                            <li>Re-run the test until all errors are resolved</li>
                            <li>Look for the "Template test passed" confirmation</li>
                        </ul>
                    </div>
                `,
                rightButtons: [{
                    text: "Got it",
                    class: "btn btn-primary",
                    onclick: "closeDialog()"
                }]
            });
        }

        async function testTemplate() {
            console.log("=== TEMPLATE AUTHOR MODE ACTIVATED ===");

            const assn_ID = fields.assn_ID.value;

            // Check if we're in author mode
            if (!isAuthorModeActive) {
                alert('Template testing is only available when Author Mode is enabled.');
                return;
            }

            // Check if a valid document is being edited
            if (!currentPathFile || currentFile === "<?php echo $untitledName ?>") {
                if (currentFile === "<?php echo $untitledName ?>") {
                    alert("Please use the File menu to save your document, giving it a name, before testing the template.");
                } else {
                    alert("Please use the File menu to open or create a document before testing the template.");
                }
                return;
            }

            // Set the global flag for template testing
            isTemplateTest = true;

            try {
                // Save changes if needed before testing
                if (isDocumentChanged) {
                    if (!await saveFile(assn_ID)) {
                        throw new Error("Failed to save document changes");
                    }
                }

                // Set up the template testing environment before processing
                setupTemplateTestEnvironment();

                // Create the non-modal results panel immediately (no popup)
                const resultsPanel = createNonModalResultsPanel();

                // Show initial processing state
                updateResultsPanel(resultsPanel, 'processing', 'Processing template expressions...');

                // Get the current document content
                const documentContent = theEditor.getMarkdown();
                console.log("Document content being processed:", documentContent.substring(0, 200) + "...");

                // Process JavaScript expressions in the template
                const processedContent = await processTemplateExpressions(documentContent);

                // Update with processing results
                updateResultsPanel(resultsPanel, 'processing', 'Finalizing results...');

                // Build final results content
                const resultsContent = buildTemplateTestResults(processedContent, documentContent);

                // Update panel with final results
                updateResultsPanel(resultsPanel, 'complete', resultsContent);

                // Create and save the template test file
                await saveTemplateTestFile(assn_ID, processedContent);

                console.log("Template test completed successfully");

            } catch (error) {
                console.error('Error testing template:', error);

                // Show error in results panel if it exists
                const existingPanel = document.getElementById('templateTestResults');
                if (existingPanel) {
                    updateResultsPanel(existingPanel, 'error', `Error testing template: ${error.message}`);
                } else {
                    alert('Failed to test template: ' + error.message);
                }
            } finally {
                // Always clear the flag when template testing completes
                isTemplateTest = false;
            }
        }

        // Create a non-modal results panel embedded in the page
        function createNonModalResultsPanel() {
            // Remove any existing results panel
            const existingPanel = document.getElementById('templateTestResults');
            if (existingPanel) {
                existingPanel.remove();
            }

            // Calculate position to cover full width with proper nav header offset
            const navBarHeight = 60; // Approximate nav header height
            const bottomMargin = 20; // Margin from window bottom
            const dialogWidth = window.innerWidth - 20; // Full width minus small margins
            const dialogHeight = window.innerHeight - navBarHeight - bottomMargin;
            const leftOffset = 10; // Small left margin

            // Create the results panel container (full width)
            const resultsPanel = document.createElement('div');
            resultsPanel.id = 'templateTestResults';
            resultsPanel.style.cssText = `
                position: fixed;
                top: ${navBarHeight}px;
                left: ${leftOffset}px;
                width: ${dialogWidth}px;
                height: ${dialogHeight}px;
                min-width: 800px;
                min-height: 400px;
                max-width: calc(100vw - 20px);
                max-height: calc(100vh - ${navBarHeight + bottomMargin}px);
                background: white;
                border: 2px solid #183F71;
                border-radius: 8px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.15);
                z-index: 1050;
                overflow: hidden;
                display: flex;
                flex-direction: column;
                resize: none;
                cursor: default;
            `;

            // Create header (draggable area)
            const header = document.createElement('div');
            header.id = 'templateTestHeader';
            header.style.cssText = `
                background: <?php echo $color_dev; ?>;
                color: white;
                padding: 12px 15px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                flex-shrink: 0;
                cursor: ns-resize;
                user-select: none;
                border-radius: 6px 6px 0 0;
            `;

            // Create title container with title and info icon
            const titleContainer = document.createElement('div');
            titleContainer.style.cssText = 'display: flex; align-items: center; gap: 8px;';

            const title = document.createElement('h3');
            title.style.cssText = 'margin: 0; font-size: 1.0rem; font-weight: 500; color: white;';
            title.textContent = `Test & Debug - ${currentFile}`;

            // Create info icon
            const infoIcon = document.createElement('i');
            infoIcon.className = 'fas fa-info-circle';
            infoIcon.style.cssText = `
                color: rgba(255,255,255,0.8);
                cursor: pointer;
                font-size: 1.1rem;
                padding: 2px;
                border-radius: 50%;
                transition: all 0.2s;
                user-select: none;
            `;
            infoIcon.title = 'Click for information about template testing';

            // Add hover effects
            infoIcon.addEventListener('mouseenter', () => {
                infoIcon.style.color = 'white';
                infoIcon.style.backgroundColor = 'rgba(255,255,255,0.2)';
            });
            infoIcon.addEventListener('mouseleave', () => {
                infoIcon.style.color = 'rgba(255,255,255,0.8)';
                infoIcon.style.backgroundColor = 'transparent';
            });

            // Add click handler for info modal
            infoIcon.addEventListener('click', (e) => {
                e.stopPropagation();
                showTemplateTestInfoModal();
            });

            titleContainer.appendChild(title);
            titleContainer.appendChild(infoIcon);

            const closeButton = document.createElement('button');
            closeButton.style.cssText = `
                background: ${window.HOA_THEME_COLORS ? window.HOA_THEME_COLORS.lightest : '<?php echo $color_lightest_norm; ?>'};
                border: 1px solid rgba(0,0,0,0.1);
                color: ${window.HOA_THEME_COLORS ? window.HOA_THEME_COLORS.darkest : '<?php echo $color_dark_norm; ?>'};
                border-radius: 4px;
                padding: 4px 8px;
                cursor: pointer;
                font-size: 0.85rem;
                transition: all 0.2s;
            `;
            closeButton.textContent = 'Return to Editor';
            closeButton.addEventListener('click', () => resultsPanel.remove());
            closeButton.addEventListener('mouseenter', () => {
                const hoverBg = window.HOA_THEME_COLORS ? window.HOA_THEME_COLORS.lightest : '<?php echo $color_lightest_norm; ?>';
                closeButton.style.background = `color-mix(in srgb, ${hoverBg} 80%, rgba(0,0,0,0.1) 20%)`;
            });
            closeButton.addEventListener('mouseleave', () => {
                closeButton.style.background = window.HOA_THEME_COLORS ? window.HOA_THEME_COLORS.lightest : '<?php echo $color_lightest_norm; ?>';
            });

            header.appendChild(titleContainer);
            header.appendChild(closeButton);

            // Create Template Error Fix Header (Phase 2)
            const fixHeader = document.createElement('div');
            fixHeader.id = 'templateFixHeader';
            fixHeader.style.cssText = `
                min-height: 120px;
                background: linear-gradient(145deg, #f8f9fa 0%, #e9ecef 100%);
                border-bottom: 2px solid #dee2e6;
                padding: 15px;
                flex-shrink: 0;
                overflow: hidden;
                display: flex;
                flex-direction: column;
                gap: 10px;
            `;

            // Error navigation bar
            const errorNavBar = document.createElement('div');
            errorNavBar.style.cssText = `
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 8px 12px;
                background: white;
                border: 1px solid #ced4da;
                border-radius: 6px;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            `;

            const errorNavLabel = document.createElement('span');
            errorNavLabel.style.cssText = 'font-weight: 600; color: #495057; font-size: 0.9em;';
            errorNavLabel.textContent = 'Next Error:';

            const errorNavControls = document.createElement('div');
            errorNavControls.style.cssText = 'display: flex; align-items: center; gap: 8px;';

            // Previous error button
            const prevErrorBtn = document.createElement('button');
            prevErrorBtn.id = 'prevErrorBtn';
            prevErrorBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
            prevErrorBtn.style.cssText = `
                background: #6c757d;
                border: none;
                color: white;
                border-radius: 4px;
                padding: 6px 8px;
                cursor: pointer;
                font-size: 0.8em;
                transition: background 0.2s;
                disabled: opacity: 0.5;
            `;
            prevErrorBtn.title = 'Previous error';
            prevErrorBtn.addEventListener('click', () => navigateTemplateError('prev'));

            // Error counter
            const errorCounter = document.createElement('span');
            errorCounter.id = 'errorCounter';
            errorCounter.style.cssText = `
                background: #dc3545;
                color: white;
                padding: 4px 8px;
                border-radius: 4px;
                font-size: 0.8em;
                font-weight: 600;
                min-width: 60px;
                text-align: center;
            `;
            errorCounter.textContent = '0 / 0';

            // Next error button
            const nextErrorBtn = document.createElement('button');
            nextErrorBtn.id = 'nextErrorBtn';
            nextErrorBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
            nextErrorBtn.style.cssText = `
                background: #6c757d;
                border: none;
                color: white;
                border-radius: 4px;
                padding: 6px 8px;
                cursor: pointer;
                font-size: 0.8em;
                transition: background 0.2s;
            `;
            nextErrorBtn.title = 'Next error';
            nextErrorBtn.addEventListener('click', () => navigateTemplateError('next'));

            // Remaining errors label and counter
            const remainingLabel = document.createElement('span');
            remainingLabel.style.cssText = 'font-weight: 600; color: #495057; font-size: 0.9em; margin-left: 12px;';
            remainingLabel.textContent = 'Remaining errors:';

            const remainingCounter = document.createElement('span');
            remainingCounter.id = 'remainingCounter';
            remainingCounter.style.cssText = `
                background: #dc3545;
                color: white;
                padding: 4px 8px;
                border-radius: 4px;
                font-size: 0.8em;
                font-weight: 600;
                min-width: 30px;
                text-align: center;
                margin-left: 6px;
            `;
            remainingCounter.textContent = '0';

            errorNavControls.appendChild(prevErrorBtn);
            errorNavControls.appendChild(errorCounter);
            errorNavControls.appendChild(nextErrorBtn);
            errorNavControls.appendChild(remainingLabel);
            errorNavControls.appendChild(remainingCounter);

            errorNavBar.appendChild(errorNavLabel);
            errorNavBar.appendChild(errorNavControls);

            // Error description container (to match fix area structure)
            const errorDescContainer = document.createElement('div');
            errorDescContainer.style.cssText = 'flex: 1; display: flex; flex-direction: column; min-height: 0;';

            // Error description field (no label)
            const errorDescArea = document.createElement('div');
            errorDescArea.style.cssText = `
                flex: 1;
                border: 1px solid #ced4da;
                border-radius: 6px;
                padding: 10px;
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                font-size: 0.95em;
                line-height: 1.4;
                min-height: 120px;
                overflow-y: auto;
                color: #495057;
            `;

            const errorDescContent = document.createElement('div');
            errorDescContent.id = 'errorDescContent';
            errorDescContent.style.cssText = 'color: #dc3545; font-size: 1em;';
            errorDescContent.textContent = 'Analyzing...';

            errorDescArea.appendChild(errorDescContent);
            errorDescContainer.appendChild(errorDescArea);

            // Fix textarea with label
            const fixAreaContainer = document.createElement('div');
            fixAreaContainer.style.cssText = 'flex: 1; display: flex; flex-direction: column; min-height: 0;';

            const fixLabel = document.createElement('div');
            fixLabel.style.cssText = 'font-weight: 600; color: #495057; font-size: 0.95em; margin-bottom: 4px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;';
            fixLabel.textContent = 'Edit and Correct this expression:';

            // Phase 3: Progressive debugging controls
            const progressiveControls = document.createElement('div');
            progressiveControls.id = 'progressiveControls';
            progressiveControls.style.cssText = 'display: none; margin-bottom: 8px; padding: 6px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px;';

            const progressiveToggle = document.createElement('div');
            progressiveToggle.style.cssText = 'margin-bottom: 6px; font-size: 0.9em; display: flex; align-items: center;';
            progressiveToggle.innerHTML = `
                <label style="display: inline-flex; align-items: center; cursor: pointer; color: #495057; margin-right: auto;">
                    <input type="checkbox" id="progressiveModeToggle" style="margin-right: 6px;" />
                    <i class="fas fa-route" style="margin-right: 4px; color: #007bff;"></i>
                    Step-by-step debugging mode
                </label>
            `;

            const progressiveNavigation = document.createElement('div');
            progressiveNavigation.id = 'progressiveNavigation';
            progressiveNavigation.style.cssText = 'display: none; margin-top: 6px; font-size: 0.85em;';
            progressiveNavigation.innerHTML = `
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <span id="progressiveStatus" style="color: #666;">Ready for step-by-step debugging</span>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span id="progressiveCounter" style="color: #495057; font-weight: 500; font-size: 0.9em; display: none;">1 of 1</span>
                        <div style="display: flex; gap: 6px;">
                            <button id="prevSubExpr" style="padding: 4px 8px; border: 1px solid #adb5bd; background: white; border-radius: 4px; cursor: pointer; font-size: 0.9em; color: #495057;">
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <button id="nextSubExpr" style="padding: 4px 8px; border: 1px solid #adb5bd; background: white; border-radius: 4px; cursor: pointer; font-size: 0.9em; color: #495057;">
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;

            progressiveControls.appendChild(progressiveToggle);
            progressiveControls.appendChild(progressiveNavigation);

            const fixTextarea = document.createElement('textarea');
            fixTextarea.id = 'fixTextarea';
            fixTextarea.style.cssText = `
                flex: 1;
                resize: none;
                border: 1px solid #ced4da;
                border-radius: 6px;
                padding: 8px;
                font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
                font-size: 0.95em;
                line-height: 1.3;
                background: white;
                min-height: 60px;
                height: 60px;
            `;
            fixTextarea.placeholder = 'Enter corrected expression here...';

            // Create Apply button container
            const applyButtonContainer = document.createElement('div');
            applyButtonContainer.style.cssText = 'margin-top: 8px; display: flex; gap: 8px; justify-content: flex-end;';

            const applyButton = document.createElement('button');
            applyButton.id = 'applyFixButton';
            applyButton.style.cssText = `
                padding: 6px 12px;
                background: #28a745;
                color: white;
                border: none;
                border-radius: 4px;
                font-size: 0.9em;
                cursor: pointer;
                transition: background 0.2s;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            `;
            applyButton.innerHTML = '<i class="fas fa-check"></i> Apply Fix';
            applyButton.disabled = true; // Start disabled until valid expression
            applyButton.style.opacity = '0.6'; // Initial disabled state
            applyButton.style.cursor = 'not-allowed'; // Initial disabled cursor

            applyButton.addEventListener('click', () => {
                applyExpressionFix();
            });

            // Add hover effects
            applyButton.addEventListener('mouseover', () => {
                if (!applyButton.disabled) {
                    applyButton.style.background = '#218838';
                }
            });
            applyButton.addEventListener('mouseout', () => {
                if (!applyButton.disabled) {
                    applyButton.style.background = '#28a745';
                }
            });

            applyButtonContainer.appendChild(applyButton);

            fixAreaContainer.appendChild(fixLabel);
            fixAreaContainer.appendChild(progressiveControls);
            fixAreaContainer.appendChild(fixTextarea);
            fixAreaContainer.appendChild(applyButtonContainer);

            fixHeader.appendChild(errorNavBar);
            fixHeader.appendChild(errorDescContainer);
            fixHeader.appendChild(fixAreaContainer);

            resultsPanel.appendChild(header);

            // Create two-pane container
            const twoPaneContainer = document.createElement('div');
            twoPaneContainer.style.cssText = `
                flex: 1;
                display: flex;
                min-height: 0;
                border-top: 2px solid #dee2e6;
            `;

            // Left pane - Processed Template Output
            const leftPane = document.createElement('div');
            leftPane.style.cssText = `
                flex: 1;
                display: flex;
                flex-direction: column;
                min-width: 0;
                border-right: 2px solid #dee2e6;
                background: #fafafa;
            `;

            // Left pane header
            const leftPaneHeader = document.createElement('div');
            leftPaneHeader.style.cssText = `
                padding: 12px 15px;
                background: #f8f9fa;
                border-bottom: 1px solid #dee2e6;
                font-weight: 600;
                color: #495057;
                font-size: 0.95em;
                flex-shrink: 0;
            `;
            leftPaneHeader.textContent = 'Processed Template Output';

            // Left pane content (renamed from 'content')
            const leftPaneContent = document.createElement('div');
            leftPaneContent.id = 'templateTestContent';
            leftPaneContent.style.cssText = `
                flex: 1;
                padding: 15px;
                overflow-y: auto;
                overflow-x: hidden;
                min-height: 0;
                font-size: 0.85em;
                line-height: 1.4;
                background: #fafafa;
            `;

            leftPane.appendChild(leftPaneHeader);
            leftPane.appendChild(leftPaneContent);

            // Right pane - Debugging/Editing Area (renamed from fixHeader)
            const rightPane = document.createElement('div');
            rightPane.id = 'templateFixHeader';
            rightPane.style.cssText = `
                flex: 1;
                display: flex;
                flex-direction: column;
                min-width: 0;
                min-height: 0;
                background: linear-gradient(145deg, #f8f9fa 0%, #e9ecef 100%);
                padding: 15px;
                overflow: hidden;
            `;

            // Create upper section of right pane (navigation and error description)
            const rightPaneUpper = document.createElement('div');
            rightPaneUpper.style.cssText = `
                flex: 1;
                display: flex;
                flex-direction: column;
                min-height: 0;
                gap: 10px;
                overflow-y: auto;
            `;

            // Create vertical divider for right pane
            const verticalDivider = document.createElement('div');
            verticalDivider.id = 'verticalDivider';
            verticalDivider.style.cssText = `
                height: 5px;
                background: linear-gradient(180deg, #dee2e6 0%, #adb5bd 50%, #dee2e6 100%);
                cursor: row-resize;
                border-top: 1px solid #ccc;
                border-bottom: 1px solid #ccc;
                flex-shrink: 0;
                position: relative;
                transition: background-color 0.2s ease;
                margin: 5px 0;
                user-select: none;
                pointer-events: auto;
                z-index: 10;
            `;

            // Add visual indicator to vertical divider
            verticalDivider.innerHTML = `
                <div style="
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    width: 20px;
                    height: 2px;
                    background: #6c757d;
                    border-radius: 1px;
                "></div>
            `;

            // Hover effect for vertical divider
            verticalDivider.addEventListener('mouseenter', function() {
                this.style.backgroundColor = '#007bff';
            });
            verticalDivider.addEventListener('mouseleave', function() {
                this.style.background = 'linear-gradient(180deg, #dee2e6 0%, #adb5bd 50%, #dee2e6 100%)';
            });

            // Create lower section of right pane (fix area)
            const rightPaneLower = document.createElement('div');
            rightPaneLower.style.cssText = `
                flex: 0 0 25%;
                display: flex;
                flex-direction: column;
                min-height: 0;
                overflow-y: auto;
            `;

            // Move fixHeader content to appropriate sections
            rightPaneUpper.appendChild(errorNavBar);
            rightPaneUpper.appendChild(errorDescContainer);
            rightPaneLower.appendChild(fixAreaContainer);

            // Assemble right pane with vertical divider
            rightPane.appendChild(rightPaneUpper);
            rightPane.appendChild(verticalDivider);
            rightPane.appendChild(rightPaneLower);

            // Create horizontal divider
            const horizontalDivider = document.createElement('div');
            horizontalDivider.id = 'horizontalDivider';
            horizontalDivider.style.cssText = `
                width: 5px;
                background: linear-gradient(90deg, #dee2e6 0%, #adb5bd 50%, #dee2e6 100%);
                cursor: col-resize;
                border-left: 1px solid #ccc;
                border-right: 1px solid #ccc;
                flex-shrink: 0;
                position: relative;
                transition: background-color 0.2s ease;
            `;

            // Add visual indicator to divider
            horizontalDivider.innerHTML = `
                <div style="
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    width: 2px;
                    height: 20px;
                    background: #6c757d;
                    border-radius: 1px;
                "></div>
            `;

            // Hover effect for divider
            horizontalDivider.addEventListener('mouseenter', function() {
                this.style.backgroundColor = '#007bff';
            });
            horizontalDivider.addEventListener('mouseleave', function() {
                this.style.background = 'linear-gradient(90deg, #dee2e6 0%, #adb5bd 50%, #dee2e6 100%)';
            });

            // Assemble two-pane layout
            twoPaneContainer.appendChild(leftPane);
            twoPaneContainer.appendChild(horizontalDivider);
            twoPaneContainer.appendChild(rightPane);
            resultsPanel.appendChild(twoPaneContainer);

            // Add to page
            document.body.appendChild(resultsPanel);

            // Make draggable and resizable (both vertical and horizontal)
            makeAdvancedDraggableAndResizable(resultsPanel, header, horizontalDivider, leftPane, rightPane, verticalDivider, rightPaneUpper, rightPaneLower);

            // Phase 3: Add progressive debugging event handlers
            setupProgressiveDebuggingEventHandlers();

            return resultsPanel;
        }

        // Enhanced draggable (vertical only) and resizable functionality with horizontal divider
        function makeAdvancedDraggableAndResizable(element, handle, horizontalDivider, leftPane, rightPane, verticalDivider, rightPaneUpper, rightPaneLower) {
            let isDragging = false;
            let isResizingHorizontal = false;
            let isResizingVertical = false;
            let currentY = 0,
                initialY = 0;
            let currentX = 0,
                initialX = 0;
            let yOffset = 0;

            // Variables for mathematically accurate vertical resizing
            let initialRightPaneHeight = 0;
            let initialUpperHeight = 0;
            let initialUpperPercent = 0;

            // Dragging functionality (vertical only)
            handle.addEventListener('mousedown', dragStart);

            // Horizontal resizing functionality
            if (horizontalDivider) {
                horizontalDivider.addEventListener('mousedown', resizeStartHorizontal);
            }

            // Vertical resizing functionality
            if (verticalDivider) {
                verticalDivider.addEventListener('mousedown', resizeStartVertical);
            }

            function dragStart(e) {
                // Only start dragging if not clicking on the close button
                if (e.target.tagName === 'BUTTON') return;

                isDragging = true;
                initialY = e.clientY - yOffset;
                handle.style.cursor = 'grabbing';
                e.preventDefault();
                e.stopPropagation();

                // Add event listeners for this specific drag operation
                document.addEventListener('mousemove', handleDragMove);
                document.addEventListener('mouseup', handleDragUp);
            }

            function resizeStartHorizontal(e) {
                isResizingHorizontal = true;
                initialX = e.clientX;
                e.preventDefault();
                e.stopPropagation();
                document.body.style.cursor = 'col-resize';

                // Prevent text selection during resize
                document.body.style.userSelect = 'none';

                // Add event listeners for this specific resize operation
                document.addEventListener('mousemove', handleHorizontalResize);
                document.addEventListener('mouseup', handleHorizontalResizeUp);
            }

            function resizeStartVertical(e) {
                isResizingVertical = true;
                initialY = e.clientY;

                // Store the initial state for accurate calculation
                const rightPaneRect = rightPane.getBoundingClientRect();
                const upperPaneRect = rightPaneUpper.getBoundingClientRect();

                initialRightPaneHeight = rightPaneRect.height;
                initialUpperHeight = upperPaneRect.height;
                initialUpperPercent = (initialUpperHeight / initialRightPaneHeight) * 100;

                e.preventDefault();
                e.stopPropagation();
                document.body.style.cursor = 'row-resize';

                // Prevent text selection during resize
                document.body.style.userSelect = 'none';

                // Add event listeners for this specific resize operation
                document.addEventListener('mousemove', handleVerticalResize);
                document.addEventListener('mouseup', handleVerticalResizeUp);
            }

            // Separate mouse move handlers for each operation type
            function handleDragMove(e) {
                e.preventDefault();
                // Only handle vertical movement
                currentY = e.clientY - initialY;
                yOffset = currentY;

                // Constrain to viewport (vertical only)
                const rect = element.getBoundingClientRect();
                const maxY = window.innerHeight - rect.height;

                currentY = Math.max(0, Math.min(currentY, maxY));

                element.style.transform = `translateY(${currentY}px)`;
            }

            function handleHorizontalResize(e) {
                e.preventDefault();

                const deltaX = e.clientX - initialX;
                const containerRect = element.getBoundingClientRect();
                const containerWidth = containerRect.width - 5; // Account for divider width

                // Calculate current left pane width
                const leftPaneRect = leftPane.getBoundingClientRect();
                const newLeftWidth = leftPaneRect.width + deltaX;

                // Set minimum and maximum widths (20% to 80% of container)
                const minWidth = containerWidth * 0.2;
                const maxWidth = containerWidth * 0.8;

                if (newLeftWidth >= minWidth && newLeftWidth <= maxWidth) {
                    const leftPercent = (newLeftWidth / containerWidth) * 100;
                    const rightPercent = 100 - leftPercent;

                    leftPane.style.flex = `0 0 ${leftPercent}%`;
                    rightPane.style.flex = `0 0 ${rightPercent}%`;

                    initialX = e.clientX;
                }
            }

            function handleVerticalResize(e) {
                e.preventDefault();
                e.stopPropagation();

                // Calculate mouse movement as percentage of right pane height
                const deltaY = e.clientY - initialY;
                const deltaPercent = (deltaY / initialRightPaneHeight) * 100;

                // Calculate target percentage directly
                const targetUpperPercent = initialUpperPercent + deltaPercent;
                const targetLowerPercent = 100 - targetUpperPercent;

                // Set minimum and maximum percentages (20% to 80%)
                const minPercent = 20;
                const maxPercent = 80;

                if (targetUpperPercent >= minPercent && targetUpperPercent <= maxPercent) {
                    rightPaneUpper.style.flex = `0 0 ${targetUpperPercent}%`;
                    rightPaneLower.style.flex = `0 0 ${targetLowerPercent}%`;
                }
            }

            // Separate mouse up handlers for each operation type
            function handleDragUp(e) {
                initialY = currentY;
                isDragging = false;
                handle.style.cursor = 'ns-resize';

                // Remove event listeners for this drag operation
                document.removeEventListener('mousemove', handleDragMove);
                document.removeEventListener('mouseup', handleDragUp);
            }

            function handleHorizontalResizeUp(e) {
                isResizingHorizontal = false;
                document.body.style.cursor = '';
                document.body.style.userSelect = '';

                // Remove event listeners for this resize operation
                document.removeEventListener('mousemove', handleHorizontalResize);
                document.removeEventListener('mouseup', handleHorizontalResizeUp);
            }

            function handleVerticalResizeUp(e) {
                isResizingVertical = false;
                document.body.style.cursor = '';
                document.body.style.userSelect = '';

                // Remove event listeners for this resize operation
                document.removeEventListener('mousemove', handleVerticalResize);
                document.removeEventListener('mouseup', handleVerticalResizeUp);
            }

            // Disable native resize to prevent conflicts with custom dividers
            element.style.resize = 'none';
            element.style.overflow = 'hidden';

            // Add subtle visual indicator for vertical resize only
            const resizeIndicator = document.createElement('div');
            resizeIndicator.style.cssText = `
                position: absolute;
                bottom: 1px;
                right: 1px;
                width: 12px;
                height: 12px;
                background: linear-gradient(transparent 30%, rgba(0, 123, 255, 0.3) 30%, rgba(0, 123, 255, 0.3) 70%, transparent 70%);
                opacity: 0.6;
                border-radius: 0 0 6px 0;
                pointer-events: none;
                z-index: 1;
            `;

            element.appendChild(resizeIndicator);
        }

        // Update the results panel content
        function updateResultsPanel(panel, state, content) {
            const contentDiv = panel.querySelector('#templateTestContent');
            if (!contentDiv) return;

            if (state === 'processing') {
                contentDiv.innerHTML = `
                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 200px; background: white; border-radius: 6px;">
                        <img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-bottom: 12px;">
                        <div style="font-weight: 600; color: #007bff; text-align: center;">${content}</div>
                    </div>
                `;
            } else if (state === 'error') {
                contentDiv.innerHTML = `
                    <div style="color: #dc3545; padding: 20px; text-align: center; background: white; border-radius: 6px;">
                        <div style="font-weight: bold; margin-bottom: 10px;">❌ Template Test Failed</div>
                        <div>${content}</div>
                    </div>
                `;
            } else if (state === 'complete') {
                contentDiv.innerHTML = content;
                // Update the fix header UI with current error information (Phase 2)
                setTimeout(() => {
                    console.log("Updating fix header UI after results complete");
                    const errorCollection = window.templateDebugger;
                    console.log("Error collection state:", errorCollection);
                    updateFixHeaderUI();
                }, 200); // Increased delay to ensure DOM is fully updated
            }
        }

        // Build the template test results HTML
        function buildTemplateTestResults(processedContent, originalContent) {
            // Use structured error collection instead of regex matching
            const errorCollection = window.templateDebugger;
            const errorCount = errorCollection.totalErrors;

            // Store the original total for "remaining of X" display
            if (!errorCollection.originalTotal) {
                errorCollection.originalTotal = errorCount;
            }

            // Auto-select first error if we have errors and none is selected
            if (errorCount > 0 && errorCollection.currentIndex === -1) {
                errorCollection.currentIndex = 0;
            }

            let statusHtml = '';
            if (errorCount === 0) {
                statusHtml = `
                    <div style="color: #155724; background: #d4edda; border-left: 4px solid #28a745; padding: 10px; margin-bottom: 15px; border-radius: 4px;">
                        <strong>✅ Template test passed!</strong> All expressions evaluated successfully.
                    </div>
                `;
            } else {
                statusHtml = `
                    <div style="color: #721c24; background: #f8d7da; border-left: 4px solid #dc3545; padding: 10px; margin-bottom: 15px; border-radius: 4px;">
                        <strong>⚠️ Found ${errorCount} error${errorCount !== 1 ? 's' : ''}:</strong> 
                        Please review and fix the highlighted expressions.
                    </div>
                `;
            }

            // Process content for display with enhanced error highlighting
            // CRITICAL: Use originalContent for position-based highlighting since evaluation positions were calculated on original content
            // But show processedContent with substitutions for better user experience
            let safeOriginalContent = originalContent.replace(/</g, '&lt;').replace(/>/g, '&gt;');
            let safeProcessedContent = processedContent.replace(/</g, '&lt;').replace(/>/g, '&gt;');

            // Enhanced error highlighting with precise expression targeting  
            let highlightedContent = safeOriginalContent;
            
            console.log(`🔧 HIGHLIGHTING DEBUG: Using originalContent (length ${originalContent.length}) for positions, showing processedContent (length ${processedContent.length})`);

            // For each error, highlight only the specific problematic expression using POSITION-BASED highlighting
            errorCollection.errors.forEach(errorData => {
                console.log(`🎯 POSITION-BASED HIGHLIGHTING: Processing error "${errorData.expression.substring(0, 50)}..."`);
                
                // Check if we have position data (from the updated evaluation system)
                if (errorData.startPosition !== undefined && errorData.endPosition !== undefined) {
                    console.log(`📍 USING POSITIONS: ${errorData.startPosition}-${errorData.endPosition} for "${errorData.fullMatch || errorData.expression}"`);
                    
                    // Use position-based highlighting - much more reliable than string matching
                    const startPos = errorData.startPosition;
                    const endPos = errorData.endPosition;
                    
                    // Ensure positions are valid
                    if (startPos >= 0 && endPos > startPos && endPos <= highlightedContent.length) {
                        const beforeError = highlightedContent.substring(0, startPos);
                        const errorText = highlightedContent.substring(startPos, endPos);
                        const afterError = highlightedContent.substring(endPos);
                        
                        // 🎯 SUB-EXPRESSION HIGHLIGHTING: Call profiler_form.php mathematical positioning function  
                        // 📍 ARCHITECTURAL: Mathematical positioning logic moved to profiler_form.php (single source of truth)
                        // 🚫 This edit.php function ONLY handles HTML formatting - NO calculation logic
                        if (errorData.subExpressionPosition !== undefined && errorData.subExpressionPosition !== null) {
                            console.log(`🎨 EDIT.PHP: Calling profiler_form.php mathematical positioning for error ${errorData.id}`);
                            
                            // Call the mathematical positioning function from profiler_form.php
                            const mathResult = calculateMathematicalErrorHighlighting(
                                errorData.expression,
                                errorData.errorMessage, 
                                parseInt(errorData.subExpressionPosition),
                                startPos,
                                endPos,
                                highlightedContent,
                                errorData.id
                            );
                            
                            // Handle result from profiler_form.php mathematical positioning 
                            if (mathResult.success) {
                                highlightedContent = mathResult.highlightedContent;
                                console.log(`✅ MATHEMATICAL POSITIONING SUCCESS: ${mathResult.message}`);
                            } else {
                                console.log(`⚠️ MATHEMATICAL POSITIONING FAILED: ${mathResult.message}`);
                                // Apply fallback full expression highlighting
                                const safeErrorText = errorText
                                    .replace(/&/g, '&amp;')
                                    .replace(/</g, '&lt;')
                                    .replace(/>/g, '&gt;');
                                const highlightedErrorText = `<span class="template-error-highlight-precise" data-error-id="${errorData.id}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorData.id}')">${safeErrorText}</span>`;
                                
                                highlightedContent = beforeError + highlightedErrorText + afterError;
                                console.log(`✅ FALLBACK HIGHLIGHTING: Applied full expression highlighting at positions ${startPos}-${endPos}`);
                            }
                            
                        } else {
                            // No sub-expression position available - use full expression highlighting
                            console.log(`⚠️ NO SUB-EXPRESSION POSITION: Using full expression highlighting`);
                            const safeErrorText = errorText
                                .replace(/&/g, '&amp;')
                                .replace(/</g, '&lt;')
                                .replace(/>/g, '&gt;');
                            const highlightedErrorText = `<span class="template-error-highlight-precise" data-error-id="${errorData.id}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorData.id}')">${safeErrorText}</span>`;
                            
                            highlightedContent = beforeError + highlightedErrorText + afterError;
                            console.log(`✅ FULL EXPRESSION HIGHLIGHTING: Applied at positions ${startPos}-${endPos}`);
                        }
                    } else {
                        console.log(`🚨 INVALID POSITIONS: ${startPos}-${endPos} (content length: ${highlightedContent.length})`);
                    }
                } else {
                            // OLD LOGIC REMOVED - handled by profiler_form.php calculateMathematicalErrorHighlighting()
                            // const originalExpressionText = errorData.expression;
                            console.log(`📝 ORIGINAL EXPRESSION LENGTH: ${originalExpressionText.length}`);
                            console.log(`� ORIGINAL EXPRESSION (first 100 chars): "${originalExpressionText.substring(0, 100)}..."`);
                            
                                // OLD LOGIC: Get the processed expression content first
                                // const processedExpressionText = highlightedContent.substring(startPos, endPos);
                                console.log(`🔄 PROCESSED EXPRESSION LENGTH: ${processedExpressionText.length}`);
                                console.log(`🔄 PROCESSED EXPRESSION (first 100 chars): "${processedExpressionText.substring(0, 100)}..."`);
                                
                                // OLD LOGIC: Calculate the mathematical position within the processed expression 
                                // const subExprPos = parseInt(errorData.subExpressionPosition);
                                
                                // Ensure position is within bounds of processed expression
                                if (subExprPos >= 0 && subExprPos < processedExpressionText.length) {
                                    // Extract error keyword to determine length
                                    const errorKeyword = extractErrorKeyword(errorData.expression, errorData.errorMessage);
                                    console.log(`🔍 ERROR KEYWORD: "${errorKeyword}"`);
                                    
                                    // Determine the length of the error pattern
                                    let patternLength;
                                    if (errorKeyword === 'valueOf') {
                                        patternLength = 'valueOf("assn_name")'.length; // 17 characters
                                    } else if (errorKeyword === 'sel_pub_name') {
                                        patternLength = 'sel_pub_name'.length; // 12 characters
                                    } else {
                                        patternLength = errorKeyword.length;
                                    }
                                    
                                    console.log(`📏 PATTERN LENGTH: ${patternLength}`);
                                    
                                    // Extract the error text from the processed expression at the mathematical position
                                    const errorTextFromProcessed = processedExpressionText.substring(subExprPos, subExprPos + patternLength);
                                    console.log(`🎯 ERROR TEXT AT POSITION ${subExprPos} IN PROCESSED: "${errorTextFromProcessed}"`);
                                
                                    // Try direct mathematical positioning first
                                    let foundMatch = false;
                                    let matchStart = -1;
                                    let matchEnd = -1;
                                    
                                    // Check if sub-expression position + pattern length fits within processed expression
                                    if (subExprPos + patternLength <= processedExpressionText.length) {
                                        // Use mathematical positioning directly
                                        matchStart = subExprPos;
                                        matchEnd = subExprPos + patternLength;
                                        foundMatch = true;
                                        
                                        const directExtractedText = processedExpressionText.substring(matchStart, matchEnd);
                                        console.log(`🎯 DIRECT MATHEMATICAL EXTRACT: "${directExtractedText}" at position ${subExprPos}-${matchEnd}`);
                                    } else {
                                        console.log(`⚠️ MATHEMATICAL POSITION OUT OF BOUNDS: ${subExprPos}+${patternLength} > ${processedExpressionText.length}`);
                                        
                                        // Fallback to pattern search if mathematical position doesn't work
                                        const searchPatterns = [
                                            errorTextFromProcessed, // Exact text from processed position  
                                            `valueOf("assn_name")`, // Known valueOf pattern
                                            `valueOf('assn_name')`, // Alternative quotes
                                            `valueOf(`, // Partial match start
                                            errorKeyword, // Just the function/variable name
                                            `sel_pub_name` // For the other error
                                        ];
                                        
                                        console.log(`🔍 FALLBACK SEARCH PATTERNS: ${JSON.stringify(searchPatterns)}`);
                                        
                                        for (let i = 0; i < searchPatterns.length; i++) {
                                            const pattern = searchPatterns[i];
                                            console.log(`🔍 TRYING PATTERN ${i + 1}/${searchPatterns.length}: "${pattern}"`);
                                            matchStart = processedExpressionText.indexOf(pattern);
                                            console.log(`🔍 SEARCH RESULT: indexOf("${pattern}") = ${matchStart}`);
                                            if (matchStart !== -1) {
                                                matchEnd = matchStart + pattern.length;
                                                foundMatch = true;
                                                console.log(`✅ FOUND PATTERN: "${pattern}" at offset ${matchStart}-${matchEnd} within processed expression`);
                                                break;
                                            }
                                        }
                                        
                                        if (!foundMatch) {
                                            console.log(`⚠️ NO PATTERNS FOUND. PROCESSED EXPRESSION CONTENT SAMPLE:`);
                                            console.log(`🔍 Around position ${subExprPos}: "${processedExpressionText.substring(Math.max(0, subExprPos-10), Math.min(processedExpressionText.length, subExprPos+30))}"`);
                                            console.log(`🔍 Search for "valueOf": ${processedExpressionText.indexOf('valueOf')}`);
                                            console.log(`🔍 Search for "sel_pub": ${processedExpressionText.indexOf('sel_pub')}`);
                                        }
                                    }
                                
                                if (foundMatch) {
                                    // Calculate absolute positions and apply highlighting
                                    const subExpressionAbsoluteStart = startPos + matchStart;
                                    const subExpressionAbsoluteEnd = startPos + matchEnd;
                                    const subExpressionText = highlightedContent.substring(subExpressionAbsoluteStart, subExpressionAbsoluteEnd);
                                    
                                    console.log(`🎯 SUB-EXPRESSION TEXT: "${subExpressionText}" at absolute positions ${subExpressionAbsoluteStart}-${subExpressionAbsoluteEnd}`);
                                    
                                    // Apply precise highlighting to just the sub-expression
                                    const beforeSubExpression = highlightedContent.substring(0, subExpressionAbsoluteStart);
                                    const afterSubExpression = highlightedContent.substring(subExpressionAbsoluteEnd);
                                    const safeSubExpressionText = subExpressionText
                                        .replace(/&/g, '&amp;')
                                        .replace(/</g, '&lt;')
                                        .replace(/>/g, '&gt;');
                                        
                                    const highlightedSubExpression = `<span class="template-error-highlight-precise" data-error-id="${errorData.id}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorData.id}')">${safeSubExpressionText}</span>`;
                                    
                                    highlightedContent = beforeSubExpression + highlightedSubExpression + afterSubExpression;
                                    console.log(`✅ SUB-EXPRESSION HIGHLIGHTING: Applied precise highlighting at positions ${subExpressionAbsoluteStart}-${subExpressionAbsoluteEnd}`);
                                } else {
                                    console.log(`⚠️ MATHEMATICAL APPROACH FAILED: Could not locate error pattern within processed content`);
                                    console.log(`🔍 DEBUG: Tried to find patterns within: "${processedExpressionText.substring(0, 200)}..."`);
                                }
                            } else {
                                console.log(`⚠️ SUB-EXPRESSION POSITION OUT OF BOUNDS: ${subExprPos} not in range [0, ${originalExpressionText.length}]`);
                            }
                            
                        } else {
                            // Fallback to full expression highlighting if no sub-expression position available
                            console.log(`⚠️ NO SUB-EXPRESSION POSITION: Using full expression highlighting`);
                            const safeErrorText = errorText
                                .replace(/&/g, '&amp;')
                                .replace(/</g, '&lt;')
                                .replace(/>/g, '&gt;');
                            const highlightedErrorText = `<span class="template-error-highlight-precise" data-error-id="${errorData.id}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorData.id}')">${safeErrorText}</span>`;
                            
                            highlightedContent = beforeError + highlightedErrorText + afterError;
                            console.log(`✅ FALLBACK HIGHLIGHTING: Applied full expression highlighting at positions ${startPos}-${endPos}`);
                        }
                    } else {
                        console.log(`🚨 INVALID POSITIONS: ${startPos}-${endPos} (content length: ${highlightedContent.length})`);
                    }
                } else {
                    // Fallback to string-based highlighting if position data isn't available
                    console.log(`⚠️ NO POSITION DATA: Falling back to string-based highlighting`);
                    
                    const preciseExpression = extractErrorKeyword(errorData.expression, errorData.errorMessage);
                    const safePreciseExpression = preciseExpression
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');

                    const escapedPreciseExpr = preciseExpression.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                    const preciseRegex = new RegExp(escapedPreciseExpr, 'g');

                    highlightedContent = highlightedContent.replace(preciseRegex,
                        `<span class="template-error-highlight-precise" data-error-id="${errorData.id}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorData.id}')">${safePreciseExpression}</span>`
                    );
                }
            });

            // Still highlight [ERROR:...] markers for any that remain
            highlightedContent = highlightedContent.replace(
                /\[ERROR:[^\]]*\]/g,
                (match) => {
                    // Find the corresponding error in our collection
                    const expression = match.match(/\[ERROR:\s*([^-]+)/)?.[1]?.trim();
                    const errorData = errorCollection.errors.find(err => err.expression === expression);
                    const errorId = errorData ? errorData.id : 0;

                    return `<span class="template-error-highlight" data-error-id="${errorId}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;" onclick="selectTemplateError('${errorId}')">${match}</span>`;
                }
            );

            // CRITICAL FIX: Un-escape our error highlighting HTML tags so they render properly
            // This fixes the issue where error highlighting appears as text instead of red highlighting
            highlightedContent = highlightedContent
                .replace(/&lt;span class="template-error-highlight(-precise)?"([^&]|&(?!gt;))*?&gt;/g, (match) => {
                    return match.replace(/&lt;/g, '<').replace(/&gt;/g, '>');
                })
                .replace(/&lt;\/span&gt;/g, '</span>');

            const htmlFormattedContent = highlightedContent.replace(/\n/g, '<br>');

            return `
                <div style="display: flex; flex-direction: column; height: 100%; overflow: hidden;">
                    <!-- Main scrollable content area -->
                    <div style="flex: 1; overflow-y: auto; padding-right: 5px;">
                        ${statusHtml}
    
                        <div style="margin-bottom: 15px;">
                            <div style="background: #e9ecef; padding: 8px 12px; font-weight: 600; color: #495057; border-radius: 6px 6px 0 0; font-size: 0.9em;">
                                📄 Processed Template Output
                            </div>
                            <div style="padding: 6px 0px; max-height: none; font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace; background: #f8f9fa; border-radius: 0 0 6px 6px; font-size: 0.95em !important; line-height: 1.4;">
                                <div style="font-size: 0.95em !important;">${htmlFormattedContent}</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pinned footer summary -->
                    <div style="flex-shrink: 0; background: white; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-top: 10px; border-top: 2px solid #e9ecef;">
                        <div style="background: #e9ecef; padding: 6px 12px; font-weight: 600; color: #495057; border-radius: 6px 6px 0 0; font-size: 0.85em;">
                            📝 Test Summary
                        </div>
                        <div style="padding: 10px 12px; line-height: 1.3; font-size: 0.85em;">
                            <div style="display: grid; grid-template-columns: auto 1fr; gap: 6px 10px; align-items: baseline;">
                                <strong>Test Profile:</strong> <span>${selectedTemplateProfile ? 
                                    (document.getElementById('templateProfileSelector')?.selectedOptions[0]?.textContent || 'Custom Profile') : 
                                    'Sample Data'}</span>
                                <strong>Summary:</strong> 
                                <span>
                                    <strong>Expressions:</strong> ${(originalContent.match(/\$\{[^}]+\}/g) || []).length} • 
                                    <strong>Errors:</strong> ${errorCount} • 
                                    <strong>Status:</strong> 
                                    <span style="font-weight: 600; ${errorCount === 0 ? 'color: #28a745;' : 'color: #dc3545;'}">
                                        ${errorCount === 0 ? 
                                            '✅ Ready' : 
                                            '⚠️ Needs fixes'
                                        }
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }

        // Global function to update current sub-expression - moved out of function scope for accessibility
        function updateCurrentSubExpression(currentError, subIndex) {
            if (!currentError || !currentError.subExpressions || subIndex >= currentError.subExpressions.length) {
                console.warn("Invalid sub-expression navigation:", {
                    currentError,
                    subIndex
                });
                return;
            }

            const subExpr = currentError.subExpressions[subIndex];
            const textarea = document.getElementById('fixTextarea');
            const statusElement = document.getElementById('progressiveStatus');

            if (textarea) {
                // CRITICAL: Show only the inner expression without braces for editing
                // Users focus on the logic, system handles the wrapper braces during evaluation
                let displayValue = subExpr.innerExpression || subExpr.fullMatch;

                // Remove outer braces if present for clean editing experience
                if (displayValue.startsWith('{') && displayValue.endsWith('}')) {
                    displayValue = displayValue.slice(1, -1);
                }

                textarea.value = displayValue;
                console.log("📝 Setting textarea to inner expression:", displayValue);
                console.log("📝 Original full match:", subExpr.fullMatch);
            }

            if (statusElement) {
                // Count only unfixed sub-expressions for status display
                const unfixedSubs = currentError.subExpressions.filter(sub => !sub.isFixed);
                const totalUnfixed = unfixedSubs.length;

                // Find position of current sub among unfixed subs
                let currentUnfixedPosition = 1; // 1-based for display
                for (let i = 0; i <= subIndex && i < currentError.subExpressions.length; i++) {
                    if (!currentError.subExpressions[i].isFixed) {
                        if (i === subIndex) break;
                        currentUnfixedPosition++;
                    }
                }

                const status = `Step ${currentUnfixedPosition} of ${totalUnfixed}: ${subExpr.innerExpression}`;
                statusElement.textContent = status;
                console.log("📊 Setting status:", status);
            }

            // Update navigation counter
            const counterElement = document.getElementById('progressiveCounter');
            console.log("🔍 DEBUG: Counter element found:", !!counterElement);
            if (counterElement) {
                // Count only unfixed sub-expressions for counter display
                const unfixedSubs = currentError.subExpressions.filter(sub => !sub.isFixed);
                const totalUnfixed = unfixedSubs.length;

                // Find position of current sub among unfixed subs
                let currentUnfixedPosition = 1; // 1-based for display
                for (let i = 0; i <= subIndex && i < currentError.subExpressions.length; i++) {
                    if (!currentError.subExpressions[i].isFixed) {
                        if (i === subIndex) break;
                        currentUnfixedPosition++;
                    }
                }

                const newCounterText = `${currentUnfixedPosition} of ${totalUnfixed}`;
                console.log("🔍 DEBUG: Setting counter from:", counterElement.textContent, "to:", newCounterText);
                counterElement.textContent = newCounterText;
                counterElement.style.display = 'inline'; // Show counter when sub-expressions are active
                console.log("📊 Setting counter:", counterElement.textContent);
                console.log("🔍 DEBUG: Counter visibility:", counterElement.style.display);
            } else {
                console.log("❌ DEBUG: progressiveCounter element not found!");
            }

            // Update button states
            const prevBtn = document.getElementById('prevSubExpr');
            const nextBtn = document.getElementById('nextSubExpr');

            if (prevBtn) {
                prevBtn.disabled = (subIndex === 0);
                console.log("⬅️ Previous button disabled:", prevBtn.disabled);
            }

            if (nextBtn) {
                nextBtn.disabled = (subIndex >= currentError.subExpressions.length - 1);
                console.log("➡️ Next button disabled:", nextBtn.disabled);
            }

            // Update the progressive mode state
            if (window.progressiveMode) {
                window.progressiveMode.currentSubIndex = subIndex;
                window.progressiveMode.totalSubs = currentError.subExpressions.length;
            }

            console.log("✅ Updated to sub-expression", subIndex + 1, "of", currentError.subExpressions.length);
        }

        // Phase 3: Setup progressive debugging event handlers
        function setupProgressiveDebuggingEventHandlers() {
            // Progressive mode toggle handler
            const progressiveModeToggle = document.getElementById('progressiveModeToggle');
            const progressiveNavigation = document.getElementById('progressiveNavigation');
            const progressiveControls = document.getElementById('progressiveControls');

            if (progressiveModeToggle) {
                progressiveModeToggle.addEventListener('change', function() {
                    const isProgressiveMode = this.checked;

                    if (progressiveNavigation) {
                        progressiveNavigation.style.display = isProgressiveMode ? 'block' : 'none';
                    }

                    if (isProgressiveMode) {
                        // Start progressive debugging
                        const errorCollection = window.templateDebugger;
                        if (errorCollection.hasErrors) {
                            const currentError = errorCollection.currentError;
                            if (currentError) {
                                startProgressiveDebugging(currentError);
                            }
                        }
                    } else {
                        // Exit progressive mode
                        completeProgressiveDebugging();
                    }
                });
            }

            // NOTE: Navigation event handlers are now set up in initializeProgressiveMode() 
            // to avoid conflicts between addEventListener and onclick approaches.
            // The handlers use currentError.progressiveState instead of window.progressiveMode.

            // Show progressive controls when errors are detected
            const errorCollection = window.templateDebugger;
            if (progressiveControls && errorCollection.hasErrors) {
                progressiveControls.style.display = 'block';
            }
        }

        // Add this function to edit.php - it should be placed near the other template testing functions
        function setupTemplateTestEnvironment() {
            console.log("Setting up template test environment...");

            // Create mock environment for generate.php functions
            if (typeof sel_pub_name === 'undefined') window.sel_pub_name = currentFile ? currentFile.replace(/\.(md|Rmd)$/i, '') + " (Template Test)" : "Template Test";
            if (typeof sel_pub_ID === 'undefined') window.sel_pub_ID = "test_template"; // This flag triggers template author mode in genDoc2
            if (typeof sel_pub_filename === 'undefined') window.sel_pub_filename = currentFile || "template_test.md";
            if (typeof sel_pub_folder === 'undefined') window.sel_pub_folder = currentPath || "";

            // Create mock sel_pub_div for genDoc2 compatibility
            if (typeof sel_pub_div === 'undefined') {
                window.sel_pub_div = {
                    dataset: {
                        pubId: "test_template",
                        pubTitle: sel_pub_name,
                        pubSubtitle: "Development Template Test",
                        pubAuthor: "Template Developer",
                        generatedDocFolderBase: "template_test",
                        defaultFormat: "html5"
                    },
                    classList: {
                        contains: function() {
                            return false;
                        }
                    }
                };
            }

            // Make sure template testing functions are available globally
            // Add a mock insertFile function for template testing if it doesn't exist
            if (typeof window.insertFile !== 'function') {
                window.insertFile = function(fileName) {
                    return Promise.resolve(`[TEMPLATE TEST: Contents of ${fileName} would be inserted here]`);
                };
            }

            console.log("Template test environment setup complete:", {
                sel_pub_name: sel_pub_name,
                sel_pub_ID: sel_pub_ID,
                sel_pub_filename: sel_pub_filename,
                sel_pub_folder: sel_pub_folder,
                insertFile: typeof window.insertFile
            });
        } // Display template test results in the test window
        function displayTemplateTestResults(testWindow, processedContent, originalContent) {
            const resultsContainer = testWindow.document.getElementById('results-container');

            // Count errors
            const errorMatches = processedContent.match(/\[ERROR:[^\]]*\]/g) || [];
            const errorCount = errorMatches.length;

            let statusHtml = '';
            if (errorCount === 0) {
                statusHtml = `
            <div class="success-message">
                ✅ <strong>Template test passed!</strong> All expressions evaluated successfully. 
                Template is ready for use in the publication system.
            </div>
        `;
            } else {
                statusHtml = `
            <div style="color: #721c24; background: #f8d7da; border: 1px solid #f5c6cb; padding: 12px; border-radius: 6px; margin-bottom: 15px;">
                ⚠️ <strong>Template test found ${errorCount} error${errorCount !== 1 ? 's' : ''}:</strong> 
                Please review and fix the highlighted expressions before using this template.
            </div>
        `;
            }

            // FIXED: Proper HTML processing order
            // 1. First escape ALL HTML to make content safe
            let safeContent = processedContent.replace(/</g, '&lt;').replace(/>/g, '&gt;');

            // 2. Then apply error highlighting to the escaped content (this creates actual HTML spans)
            const highlightedContent = safeContent.replace(
                /\[ERROR:[^\]]*\]/g,
                '<span class="error-highlight">$&</span>'
            );

            // 3. Convert line breaks to <br> tags for proper HTML display
            const htmlFormattedContent = highlightedContent.replace(/\n/g, '<br>');

            resultsContainer.innerHTML = `
        ${statusHtml}
        
        <div class="section">
            <div class="section-header">
                📄 Processed Template Output
            </div>
            <div>
                <div style="white-space: normal;">${htmlFormattedContent}</div>
            </div>
        </div>
        
        <div class="section">
            <div class="section-header">
                📝 Test Summary
            </div>
            <div style="padding: 6px 0px">
                <p><strong>Template File:</strong> ${currentFile}</p>
                <p><strong>Test Date:</strong> ${new Date().toLocaleString()}</p>
                <p><strong>Expressions Found:</strong> ${(originalContent.match(/\$\{[^}]+\}/g) || []).length}</p>
                <p><strong>Errors Found:</strong> ${errorCount}</p>
                <p><strong>Test File:</strong> ${getTemplateTestFileName()}</p>
                ${errorCount === 0 ? 
                    '<p style="color: #155724;"><strong>Status:</strong> ✅ Ready for publication use</p>' : 
                    '<p style="color: #721c24;"><strong>Status:</strong> ⚠️ Requires fixes before use</p>'
                }
            </div>
        </div>
    `;

            testWindow.focus();
        }

        // Process JavaScript expressions in template content
        // 🎯 PHASE 3 REFACTOR: Optimized single source of truth for template error management
        window.templateDebugger = {
            errors: [],
            currentIndex: 0,
            originalContent: '',
            processedContent: '',
            content: '',

            // Computed properties for current error and status
            get currentError() {
                return this.errors[this.currentIndex] || null;
            },

            get hasErrors() {
                return this.errors.length > 0;
            },

            get totalErrors() {
                return this.errors.length;
            },

            get isFirstError() {
                return this.currentIndex === 0;
            },

            get isLastError() {
                return this.currentIndex === this.errors.length - 1;
            },

            get progress() {
                if (this.errors.length === 0) return {
                    current: 0,
                    total: 0,
                    percentage: 0
                };
                return {
                    current: this.currentIndex + 1,
                    total: this.errors.length,
                    percentage: Math.round(((this.currentIndex + 1) / this.errors.length) * 100)
                };
            },

            // Helper methods for cleaner code
            reset() {
                this.errors = [];
                this.currentIndex = 0;
                this.content = '';
                this.originalContent = '';
                this.processedContent = '';
            },

            // Enhanced navigation method supporting both index and direction navigation
            navigateToError(indexOrDirection, updateUI = false) {
                if (this.errors.length === 0) return null;

                let newIndex;

                // Handle different navigation types
                if (typeof indexOrDirection === 'number') {
                    // Index-based navigation
                    if (indexOrDirection >= 0 && indexOrDirection < this.errors.length) {
                        newIndex = indexOrDirection;
                    } else {
                        return null;
                    }
                } else if (typeof indexOrDirection === 'string') {
                    // Direction-based navigation
                    const currentIndex = this.currentIndex;
                    const totalErrors = this.errors.length;

                    if (indexOrDirection === 'next') {
                        newIndex = (currentIndex + 1) % totalErrors;
                    } else if (indexOrDirection === 'prev' || indexOrDirection === 'previous') {
                        newIndex = currentIndex === 0 ? totalErrors - 1 : currentIndex - 1;
                    } else {
                        console.warn(`Invalid direction: ${indexOrDirection}. Use 'next', 'prev', or a number.`);
                        return null;
                    }
                } else {
                    console.warn('Invalid navigation parameter. Use a number (index) or string (direction).');
                    return null;
                }

                // Update the current index
                this.currentIndex = newIndex;

                // Optionally trigger UI update
                if (updateUI && typeof updateFixHeaderUI === 'function') {
                    updateFixHeaderUI();
                }

                return this.currentError;
            },

            // Select error by ID and optionally update UI
            selectError(errorId, updateUI = false) {
                const errorIndex = this.errors.findIndex(err => err.id === errorId);

                if (errorIndex !== -1) {
                    this.currentIndex = errorIndex;

                    if (updateUI && typeof updateFixHeaderUI === 'function') {
                        updateFixHeaderUI();
                    }

                    const selectedError = this.currentError;
                    console.log("Selected error:", selectedError);
                    console.log(`Error ${selectedError.id}: ${selectedError.expression} - ${selectedError.errorMessage}`);
                    console.log(`Context: "${selectedError.contextBefore}${selectedError.fullMatch}${selectedError.contextAfter}"`);

                    return selectedError;
                }

                console.warn(`Error with ID ${errorId} not found`);
                return null;
            },

            addError(errorObj) {
                this.errors.push(errorObj);
            },

            // Utility methods for error management
            removeError(errorId) {
                const index = this.errors.findIndex(err => err.id === errorId);
                if (index !== -1) {
                    this.errors.splice(index, 1);
                    // Adjust current index if necessary
                    if (this.currentIndex >= index && this.currentIndex > 0) {
                        this.currentIndex--;
                    }
                    if (this.currentIndex >= this.errors.length && this.errors.length > 0) {
                        this.currentIndex = this.errors.length - 1;
                    }
                    return true;
                }
                return false;
            },

            getErrorById(errorId) {
                return this.errors.find(err => err.id === errorId) || null;
            },

            getUnfixedErrors() {
                return this.errors.filter(err => !err.isFixed);
            },

            getFixedErrors() {
                return this.errors.filter(err => err.isFixed);
            },

            markAsFixed(errorId) {
                const error = this.getErrorById(errorId);
                if (error) {
                    error.isFixed = true;
                    return true;
                }
                return false;
            },

            // Navigation shortcuts
            goToNext() {
                return this.navigateToError('next', true);
            },

            goToPrevious() {
                return this.navigateToError('prev', true);
            },

            goToFirst() {
                return this.navigateToError(0, true);
            },

            goToLast() {
                return this.navigateToError(this.errors.length - 1, true);
            }
        };

        // STREAMLINED APPROACH: Use existing evalExpressions function for template testing
        // All evaluation functions are now centralized in profiler_form.php
        // buildFixQueueFromEvaluation function removed - using version from profiler_form.php

        async function processTemplateExpressions(content) {
            // Reset the template debugger for new content
            window.templateDebugger.reset();
            window.templateDebugger.originalContent = content;
            window.templateDebugger.processedContent = '';
            window.templateDebugger.content = content;
            
            // Store for later access to the processed content
            window._lastEvaluatedContent = null;

            // Reset progressive mode state for new template test
            resetProgressiveMode();

            // Determine which data to use for template testing
            let templateData;

            // 🏆 PRIORITY: Use current profile form data for template testing
            if (typeof fields !== 'undefined' && fields) {
                console.log("Using current profile form data for template testing:", fields);
                
                // Convert profile form fields to flat structure for template processing
                templateData = {};

                // Extract values from the global fields object (from profiler_form.php)
                for (const key in fields) {
                    if (fields.hasOwnProperty(key) && fields[key]) {
                        // Extract the value from the field object
                        if (typeof fields[key] === 'object' && fields[key].hasOwnProperty('value')) {
                            templateData[key] = fields[key].value;
                        } else {
                            templateData[key] = fields[key];
                        }
                    }
                }

                // Ensure critical fields have defaults for testing
                if (!templateData.yr_assn) {
                    templateData.yr_assn = "2006"; // Default year for testing yearsSince function
                }

                console.log("Extracted template data from profile form:", templateData);

                // Create nested objects for complex access (using current profile data)
                templateData.association = {
                    name: templateData.formal_name || templateData.assn_name || "Unknown Association",
                    address: [templateData.address1, templateData.city, templateData.state, templateData.zip].filter(Boolean).join(', ') || "No address provided",
                    phone: templateData.phone || "(000) 000-0000",
                    email: templateData.email || "no-email@example.com"
                };

                templateData.board = {
                    president: templateData.board_president || templateData.president || "President Name",
                    vice_president: templateData.board_vice_president || templateData.vice_president || "Vice President Name",
                    secretary: templateData.board_secretary || templateData.secretary || "Secretary Name",
                    treasurer: templateData.board_treasurer || templateData.treasurer || "Treasurer Name"
                };

                templateData.meeting = {
                    date: templateData.meeting_date || "TBD",
                    time: templateData.meeting_time || "TBD",
                    location: templateData.meeting_location || "TBD"
                };

                console.log("Final template data ready for testing:", templateData);
            } else if (selectedTemplateProfile) {
                // Fallback: Use selected profile data if available
                console.log("Fallback: Using selected profile data:", selectedTemplateProfile);

                // Convert profile data to flat structure for template processing
                templateData = {};

                // Copy all properties from the profile, extracting .value if it exists
                for (const key in selectedTemplateProfile) {
                    if (selectedTemplateProfile.hasOwnProperty(key)) {
                        const fieldData = selectedTemplateProfile[key];

                        // If this is a field object with a .value property, extract the value
                        if (fieldData && typeof fieldData === 'object' && fieldData.hasOwnProperty('value')) {
                            templateData[key] = fieldData.value;
                        } else {
                            // Otherwise use the data directly
                            templateData[key] = fieldData;
                        }
                    }
                }

                // Ensure critical fields have defaults for testing
                if (!templateData.yr_assn) {
                    templateData.yr_assn = "2006"; // Default year for testing yearsSince function
                }

                // Create nested objects for complex access (using profile data when available)
                templateData.association = {
                    name: templateData.formal_name || templateData.assn_name || "Unknown Association",
                    address: [templateData.address1, templateData.city, templateData.state, templateData.zip].filter(Boolean).join(', ') || "No address provided",
                    phone: templateData.phone || "(000) 000-0000",
                    email: templateData.email || "no-email@example.com"
                };

                templateData.board = {
                    president: templateData.board_president || templateData.president || "President Name",
                    vice_president: templateData.board_vice_president || templateData.vice_president || "Vice President Name",
                    secretary: templateData.board_secretary || templateData.secretary || "Secretary Name",
                    treasurer: templateData.board_treasurer || templateData.treasurer || "Treasurer Name"
                };

                templateData.meeting = {
                    date: templateData.meeting_date || "TBD",
                    time: templateData.meeting_time || "TBD",
                    location: templateData.meeting_location || "TBD"
                };

                console.log("Processed profile data for template testing:", templateData);
            } else {
                // Use default sample data
                templateData = {
                    // Direct access variables (flat structure)
                    formal_name: "Sample Homeowners Association",
                    assn_name: "Sample HOA",
                    has_manager: "true",
                    state: "California",
                    city: "Anytown",
                    docs_abbrev: "CC&Rs",
                    docs_name: "Covenants, Conditions & Restrictions",
                    mg_reference: "Association Manager",
                    yr_assn: "2006", // Add sample year association value for testing

                    // Nested objects for complex access
                    association: {
                        name: "Sample Homeowners Association",
                        address: "123 Main Street, Anytown, CA 12345",
                        phone: "(555) 123-4567",
                        email: "info@samplehoa.org"
                    },
                    board: {
                        president: "John Smith",
                        vice_president: "Jane Doe",
                        secretary: "Bob Johnson",
                        treasurer: "Mary Wilson"
                    },
                    meeting: {
                        date: "March 15, 2025",
                        time: "7:00 PM",
                        location: "Community Center"
                    }
                };
                console.log("Using default sample data for template testing");
            }

            // STREAMLINED APPROACH: Use existing evalExpressions function
            console.log("📋 Building fix queue using existing evalExpressions function...");

            // Check if buildFixQueueFromEvaluation is available
            console.log("🔧 buildFixQueueFromEvaluation available:", typeof buildFixQueueFromEvaluation === 'function');
            console.log("🔧 window.buildFixQueueFromEvaluation available:", typeof window.buildFixQueueFromEvaluation === 'function');

            // Build fix queue from evaluation results
            const buildFunction = window.buildFixQueueFromEvaluation || buildFixQueueFromEvaluation;
            if (typeof buildFunction !== 'function') {
                throw new Error("buildFixQueueFromEvaluation function not found - profiler_form.php may not be loaded");
            }

            const fixQueueResult = buildFunction(content, templateData);

            // Handle both synchronous and asynchronous results
            if (fixQueueResult && typeof fixQueueResult.then === 'function') {
                // Async result (Promise)
                return fixQueueResult.then(result => {
                    // Handle new return format with both fixQueue and processedContent
                    const fixQueue = result.fixQueue || result; // Fallback to old format
                    const processedContent = result.processedContent || content;
                    
                    console.log(`📊 Fix queue contains ${fixQueue.length} expression(s) that failed evaluation`);
                    console.log(`📊 Using processed content (${processedContent.length} chars)`);
                    
                    // Store errors in template debugger for UI display
                    window.templateDebugger.errors = fixQueue;

                    // Reset ExpressionReplacer for new error session
                    if (window.expressionReplacer && fixQueue.length > 0) {
                        window.expressionReplacer.reset();
                        console.log("🔄 ExpressionReplacer reset for new error session");
                    }

                    return processTemplateResults(fixQueue, processedContent, templateData);
                }).catch(error => {
                    console.error("❌ Error building fix queue:", error);
                    window.templateDebugger.reset();
                    return processTemplateResults([], content, templateData);
                });
            } else {
                // Synchronous result
                const result = fixQueueResult;
                // Handle new return format with both fixQueue and processedContent
                const fixQueue = result.fixQueue || result; // Fallback to old format
                const processedContent = result.processedContent || content;
                
                console.log(`📊 Fix queue contains ${fixQueue.length} expression(s) that failed evaluation`);
                console.log(`📊 Using processed content (${processedContent.length} chars)`);
                
                // Store errors in template debugger for UI display
                window.templateDebugger.errors = fixQueue;

                // Reset ExpressionReplacer for new error session
                if (window.expressionReplacer && fixQueue.length > 0) {
                    window.expressionReplacer.reset();
                    console.log("🔄 ExpressionReplacer reset for new error session");
                }

                return processTemplateResults(fixQueue, processedContent, templateData);
            }
        }

        // Helper function: Calculate unique sub-expression count to match MERGED ANALYZER
        function getUniqueSubExpressionCount(subExpressions) {
            if (!subExpressions || subExpressions.length === 0) return 0;

            const seen = new Set();
            let uniqueCount = 0;

            for (const sub of subExpressions) {
                const key = `${sub.category}:${sub.fullMatch}:${sub.innerExpression}`;
                if (!seen.has(key)) {
                    seen.add(key);
                    uniqueCount++;
                }
            }

            return uniqueCount;
        }

        function processTemplateResults(fixQueue, processedContent, templateData) {
            // 🎯 UNIFIED SYSTEM: processedContent parameter now contains already processed content
            // The unified evaluation system has already processed successful expressions
            
            console.log("🎯 processTemplateResults received processed content directly");
            console.log("🔧 Processed content length:", processedContent?.length || 0);
            console.log("🔧 First 100 chars:", processedContent?.substring(0, 100) || "No content");
            
            // 🔍 DEBUG: Check if successful substitutions are in the processed content
            console.log("🔍 Checking for successful substitutions in processed content:");
            console.log("🔍 Contains 'California':", processedContent?.includes('California') || false);
            console.log("🔍 Contains 'Cypress Point Lakes':", processedContent?.includes('Cypress Point Lakes') || false);
            console.log("🔍 Contains '{state}':", processedContent?.includes('{state}') || false);
            console.log("🔍 Contains '{assn_name}':", processedContent?.includes('{assn_name}') || false);

            // 🎯 SIMPLIFIED APPROACH: processedContent already has successful expressions replaced
            // We only need to highlight the remaining error expressions in red
            console.log(`📋 Processing ${fixQueue.length} errors for highlighting`);

            // 🎯 SIMPLE ERROR HIGHLIGHTING: Just highlight error expressions in the processed content
            fixQueue.forEach(errorEntry => {
                if (!errorEntry || !errorEntry.expression) return;
                
                console.log(`🔍 Highlighting error: "${errorEntry.expression}"`);
                
                // Create the error expression pattern to find in content
                const errorExpression = `{${errorEntry.expression}}`;
                
                if (processedContent.includes(errorExpression)) {
                    // Get user-friendly error message
                    const friendlyMessage = errorEntry.userFriendlyDescription ||
                        errorEntry.errorMessage ||
                        "Unknown error";
                    
                    // Create highlighted error
                    const errorHTML = `<span class="template-error-highlight" data-error-id="${errorEntry.id || 0}" style="color: #dc3545; font-weight: bold; background: #ffe6e6; padding: 1px 3px; border-radius: 2px; border: 1px solid #f5c6cb; cursor: pointer;">${errorExpression}</span>`;
                    
                    // Replace the error expression with highlighted version
                    processedContent = processedContent.replace(errorExpression, errorHTML);
                    
                    console.log(`✅ Highlighted error: ${errorExpression} → red highlight`);
                }
            });

            // Store the processed content
            window.templateDebugger.processedContent = processedContent;

            console.log("✅ Template results processed using unified system (no re-evaluation needed)");

            // 🔧 FIX: Update UI after errors are processed
            updateFixHeaderUI();

            return processedContent;
        }

        // Function to handle clicking on error highlights in template test results (Consolidated in Phase 3)
        function selectTemplateError(errorId) {
            window.templateDebugger.selectError(errorId, true);
        }

        // Navigate through template errors (Consolidated in Phase 3)
        function navigateTemplateError(direction) {
            console.log("🧭 Navigation Debug - Before:", {
                direction: direction,
                currentIndex: window.templateDebugger.currentIndex,
                totalErrors: window.templateDebugger.totalErrors,
                errorCollectionRef: 'window.templateDebugger'
            });

            const result = window.templateDebugger.navigateToError(direction, true);

            if (result) {
                console.log("🧭 Navigation Debug - After:", {
                    newIndex: window.templateDebugger.currentIndex,
                    errorCollection_currentIndex: window.templateDebugger.currentIndex
                });

                console.log(`Navigated to error ${result.id}: ${result.expression}`);
            }
        }

        // Update the fix header UI with current error information (Phase 3 Optimized)
        function updateFixHeaderUI() {
            try {
                console.log("🔍 updateFixHeaderUI starting...");

                // ✅ NEW: Reset Apply Fix button state when navigating to new error
                const applyFixButton = document.getElementById('applyFixButton');
                if (applyFixButton) {
                    applyFixButton.disabled = true; // Start disabled until valid expression
                    applyFixButton.style.background = "#28a745"; // Reset to green
                    applyFixButton.style.cursor = "not-allowed"; // Disabled cursor initially
                    applyFixButton.style.opacity = "0.6"; // Disabled opacity
                    applyFixButton.innerHTML = '<i class="fas fa-check"></i> Apply Fix'; // Reset text
                    console.log("🔄 Apply Fix button reset for new error");
                } else {
                    console.warn("⚠️ Apply Fix button not found during navigation reset");
                }

                const uiErrorCollection = window.templateDebugger;
                const uiCurrentError = uiErrorCollection.currentError;
                const uiTotalErrors = uiErrorCollection.totalErrors;

                // 🎭 SYNC WITH LEFT PANE: Use stored analysis from enhanced fixQueue
                // The right pane should show the same analysis as the left pane - no re-analysis needed
                console.log("🎭 SYNC CHECK: Using pre-computed analysis from enhanced fixQueue");
                console.log("🎭 Current error analysis properties:", {
                    errorType: uiCurrentError?.errorType,
                    userFriendlyDescription: uiCurrentError?.userFriendlyDescription,
                    hasSubExpressions: uiCurrentError?.subExpressions?.length || 0
                });

                console.log("🔍 updateFixHeaderUI: Basic setup completed, updating UI elements...");
                console.log("updateFixHeaderUI called - uiTotalErrors:", uiTotalErrors, "currentIndex:", uiErrorCollection.currentIndex);
                console.log("uiCurrentError:", uiCurrentError);
                console.log("errors array:", uiErrorCollection.errors);

                // Update error counter
                const errorCounter = document.getElementById('errorCounter');
                if (errorCounter) {
                    if (uiTotalErrors === 0) {
                        errorCounter.textContent = '0 / 0';
                        errorCounter.style.background = '#28a745'; // Green for no errors
                    } else {
                        errorCounter.textContent = `${uiErrorCollection.currentIndex + 1} / ${uiTotalErrors}`;
                        errorCounter.style.background = '#dc3545'; // Red for errors
                    }
                }

                // Update navigation button states
                const prevBtn = document.getElementById('prevErrorBtn');
                const nextBtn = document.getElementById('nextErrorBtn');
                if (prevBtn && nextBtn) {
                    const disabled = uiTotalErrors <= 1;
                    prevBtn.style.opacity = disabled ? '0.5' : '1';
                    nextBtn.style.opacity = disabled ? '0.5' : '1';
                    prevBtn.style.cursor = disabled ? 'not-allowed' : 'pointer';
                    nextBtn.style.cursor = disabled ? 'not-allowed' : 'pointer';
                }

                // Update error description
                const errorDescContent = document.getElementById('errorDescContent');
                if (errorDescContent) {
                    if (uiCurrentError) {
                        // Initialize displayExpression early to prevent temporal dead zone issues
                        let displayExpression = uiCurrentError.expression;

                        // Extract better context - completely ignore original context and extract fresh from full content
                        const getExpandedContext = (beforeText, afterText, uiErrorCollection, errorPos) => {
                            // 🌟 UNIFIED SMART CONTEXT: Use universal smart context function from profiler_form.php
                            const fullContent = uiErrorCollection && uiErrorCollection.content ? uiErrorCollection.content : '';
                            if (!fullContent || errorPos === undefined) {
                                console.log("❌ getExpandedContext: Missing content or error position");
                                return {
                                    before: 'No content available',
                                    after: 'No content available'
                                };
                            }

                            console.log("🌟 UNIFIED CONTEXT: Using universal smart context from profiler_form.php");
                            console.log("Full content length:", fullContent.length, "Error position:", errorPos);

                            // Use universal smart context function (defined in profiler_form.php shared scope)
                            const smartContext = getUniversalSmartContext(fullContent, errorPos, 150);

                            console.log("🎯 UNIFIED CONTEXT RESULT:", {
                                beforeLength: smartContext.contextBefore.length,
                                afterLength: smartContext.contextAfter.length,
                                contextBefore: smartContext.contextBefore.substring(Math.max(0, smartContext.contextBefore.length - 50)),
                                contextAfter: smartContext.contextAfter.substring(0, 50)
                            });

                            return {
                                before: smartContext.contextBefore,
                                after: smartContext.contextAfter
                            };
                        };

                        const expandedContext = getExpandedContext(
                            uiCurrentError.contextBefore,
                            uiCurrentError.contextAfter,
                            window.templateDebugger,
                            uiCurrentError.originalPosition
                        );

                        console.log("Context extraction debug:", {
                            originalBefore: uiCurrentError.contextBefore,
                            originalAfter: uiCurrentError.contextAfter,
                            expandedBefore: expandedContext.before,
                            expandedAfter: expandedContext.after,
                            errorPos: uiCurrentError.originalPosition
                        });

                        // Phase 1: Add complexity indicator to error display
                        let complexityBadge = '';
                        if (uiCurrentError.isComplex) {
                            const nestingInfo = uiCurrentError.hasNested ? ` (${uiCurrentError.complexity.nestingLevel} nested)` : '';
                            complexityBadge = `<span style="background: #fff3cd; color: #856404; padding: 2px 6px; border-radius: 3px; font-size: 0.85em; margin-left: 8px; border: 1px solid #ffeaa7;"><i class="fas fa-layer-group"></i> Complex${nestingInfo}</span>`;
                        }

                        // Helper function to format error messages for better readability
                        // Helper function to add visual position indicators to error messages
                        const addPositionVisualization = (formatted, errorObj) => {
                            // Extract position information from the error message
                            const positionMatch = formatted.match(/Position in expression: characters (\d+)-(\d+)/);
                            if (positionMatch && errorObj && errorObj.expression) {
                                const startPos = parseInt(positionMatch[1]);
                                const endPos = parseInt(positionMatch[2]);

                                // IMPORTANT: Use displayExpression from current debug step, not errorObj.expression
                                // displayExpression should be the actual expression with the error
                                let expression = displayExpression || errorObj.expression;

                                console.log('🎯 Position visualization debug:');
                                console.log('  Using expression:', expression);
                                console.log('  errorObj.expression:', errorObj.expression);
                                console.log('  displayExpression:', displayExpression);
                                console.log('  Error position:', startPos, '-', endPos);

                                // For display purposes, if the expression is very long, show a focused view around the error
                                let displayStartPos = startPos;
                                let displayExpr = expression;

                                if (expression.length > 100) {
                                    // Show context around the error (30 chars before and after)
                                    const contextStart = Math.max(0, startPos - 30);
                                    const contextEnd = Math.min(expression.length, endPos + 30);
                                    displayExpr = (contextStart > 0 ? '...' : '') +
                                        expression.substring(contextStart, contextEnd) +
                                        (contextEnd < expression.length ? '...' : '');
                                    displayStartPos = startPos - contextStart + (contextStart > 0 ? 3 : 0);
                                }

                                // Create a visual representation with arrows and highlighting
                                const beforeError = displayExpr.substring(0, displayStartPos);
                                const errorPart = displayExpr.substring(displayStartPos, displayStartPos + (endPos - startPos + 1));
                                const afterError = displayExpr.substring(displayStartPos + (endPos - startPos + 1));

                                // Create position indicator with arrows
                                const positionIndicator = '↓'.repeat(Math.max(1, errorPart.length));

                                const visualRepresentation = `
                                <div style="margin: 8px 0; padding: 8px; background: #f8f9fa; border-radius: 4px; font-family: 'SFMono-Regular', Consolas, 'Monaco', monospace;">
                                    <div style="font-size: 0.9em; color: #666; margin-bottom: 4px;">📍 Error Location:</div>
                                    <div style="line-height: 1.2; word-break: break-all;">
                                        <span style="color: #28a745;">${beforeError}</span><span style="background: #ffebee; color: #c62828; font-weight: bold; border: 1px solid #f8bbd9; border-radius: 2px; padding: 0 2px;">${errorPart}</span><span style="color: #28a745;">${afterError}</span>
                                    </div>
                                    <div style="color: #c62828; font-weight: bold; margin-left: ${beforeError.length * 0.6}ch;">
                                        ${positionIndicator}
                                    </div>
                                </div>`;

                                // Insert the visual representation after "Position in expression:" line
                                formatted = formatted.replace(
                                    /(Position in expression: characters \d+-\d+)/,
                                    `$1${visualRepresentation}`
                                );
                            }

                            return formatted;
                        };

                        // 🔍 NESTING ERROR FORMATTER
                        const formatNestingError = (nestingError) => {
                            console.log("🔧 Formatting nesting error:", nestingError);

                            const isLightMode = !currentEditorTheme || currentEditorTheme.includes('light') || currentEditorTheme.includes('default');
                            const primaryColor = isLightMode ? '#b66417ff' : '#ffa500';
                            const bgColor = isLightMode ? '#fff3cd' : '#4a3728';
                            const borderColor = isLightMode ? '#ffeaa7' : '#8b6914';
                            const textColor = isLightMode ? '#744500' : '#ffd700';

                            let formatted = `<div style="color: ${textColor}; font-weight: bold;">⚠️ Nested Expression Detected</div>`;
                            formatted += `<div style="margin-top: 8px; color: ${textColor};">${nestingError.description}</div>`;

                            // Add suggestion
                            if (nestingError.suggestion) {
                                formatted += `<div style="margin-top: 12px;"><strong style="color: ${primaryColor};">💡 Suggestion:</strong> ${nestingError.suggestion}</div>`;
                            }

                            // Add before/after preview if available
                            if (nestingError.canAutoFix && nestingError.suggestedFix && nestingError.beforePreview) {
                                formatted += `
                                <div style="margin-top: 16px; padding: 12px; background: ${bgColor}; border: 1px solid ${borderColor}; border-radius: 6px;">
                                    <div style="font-weight: bold; color: ${primaryColor}; margin-bottom: 8px;">🔧 Before/After Preview:</div>
                                    
                                    <div style="margin-bottom: 10px;">
                                        <strong style="color: #dc3545;">Before (Nested):</strong>
                                        <div style="font-family: monospace; background: #f8f9fa; padding: 8px; border-radius: 4px; margin-top: 4px; border-left: 3px solid #dc3545; word-break: break-all; font-size: 0.9em;">
                                            ${escapeHtml(nestingError.beforePreview)}
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <strong style="color: #28a745;">After (Flattened):</strong>
                                        <div style="font-family: monospace; background: #f8f9fa; padding: 8px; border-radius: 4px; margin-top: 4px; border-left: 3px solid #28a745; word-break: break-all; font-size: 0.9em;">
                                            ${escapeHtml(nestingError.afterPreview)}
                                        </div>
                                    </div>
                                </div>`;
                            }

                            // Add nesting analysis details
                            if (nestingError.nestingType && nestingError.nestingType !== 'none') {
                                const typeDescriptions = {
                                    'expression_in_expression': 'Expression contains other ${} expressions inside',
                                    'incomplete_brackets': 'Expression has unmatched brackets',
                                    'function_parameter_nesting': 'Function parameters contain nested expressions'
                                };

                                const description = typeDescriptions[nestingError.nestingType] || nestingError.nestingType;
                                formatted += `<div style="margin-top: 12px; font-size: 0.9em; color: ${textColor};">
                                <strong>Nesting Type:</strong> ${description}
                            </div>`;
                            }

                            return formatted;
                        };

                        // Helper function to escape HTML
                        const escapeHtml = (text) => {
                            const div = document.createElement('div');
                            div.textContent = text;
                            return div.innerHTML;
                        };

                        // ==================================================================================
                        // 🎨 HTML ERROR MESSAGE FORMATTING - PRESENTATION LAYER ONLY
                        // ==================================================================================
                        // This function handles ONLY HTML styling and formatting of error messages.
                        // Error analysis and type detection happens in: pages/profiler_form.php analyzeExpressionSyntax()
                        // Author-friendly messages come from: src/template-error-messages.json
                        // 
                        // ⚠️ DO NOT add error analysis logic here - use errorObj.errorType from analysis!
                        // ==================================================================================

                        const formatErrorMessage = (errorMsg, errorObj = null) => {
                            console.log("🎨 formatErrorMessage called with:", errorMsg);
                            console.log("🎨 formatErrorMessage errorObj:", errorObj);
                            console.log("🔧 DEBUG: formatErrorMessage v2.1 - Enhanced formatting active");

                            // 🔍 DIAGNOSTIC: Check if errorObj has userFriendlyDescription
                            if (errorObj) {
                                // Diagnostic info available in errorObj
                            }

                            if (!errorMsg) return '';

                            // 🎭 USER-FRIENDLY DESCRIPTION OVERRIDE
                            // Use userFriendlyDescription from analyzeExpressionSyntax if available
                            if (errorObj && errorObj.userFriendlyDescription) {
                                console.log("🎭 Using user-friendly description:", errorObj.userFriendlyDescription);
                                return errorObj.userFriendlyDescription;
                            } else {
                                console.log("🎭 NO USER-FRIENDLY DESCRIPTION - using original formatting logic");
                            }

                            // 🔍 ENHANCED NESTING ERROR HANDLING
                            if (errorObj && errorObj.isNestingIssue) {
                                console.log("🔧 Nesting error detected:", errorObj);
                                return formatNestingError(errorObj);
                            }

                            let formatted = errorMsg;

                            // Remove unnecessary preface
                            formatted = formatted.replace(/^Problem evaluating a template test\.\s*/i, '');

                            // === NESTED EXPRESSION ERROR ENHANCEMENT ===
                            // Handle "Unexpected token '{'" errors which usually indicate nested expressions
                            if (formatted.includes("Unexpected token '{'") && errorObj && errorObj.expression) {
                                const expression = errorObj.expression;

                                // Get theme-appropriate colors
                                const isAuthorMode = document.body.classList.contains('author-mode');
                                const mediumColor = isAuthorMode ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';
                                const lightColor = isAuthorMode ? '<?php echo $color_light_dev; ?>' : '<?php echo $color_light_norm; ?>';

                                // Create user-friendly nested expression error message
                                formatted = `<div style="background: ${lightColor}; border: 1px solid ${mediumColor}; border-radius: 6px; padding: 14px; margin: 8px 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;">
                                <div style="color: #d73527; font-weight: bold; font-size: 16px; margin-bottom: 8px;">❌ Nested Expression Error</div>
                                <div style="margin-bottom: 10px; line-height: 1.4;">
                                    You have an expression <strong>inside</strong> another expression, which creates syntax conflicts.
                                </div>
                                <div style="background: #ffffff; border: 1px solid #dee2e6; border-radius: 4px; padding: 10px; margin: 8px 0; font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace; font-size: 13px; line-height: 1.3;">
                                    <strong>Your expression:</strong><br>
                                    <span style="color: ${mediumColor}; font-weight: bold;">\${${escapeHtml(expression)}}</span>
                                </div>
                                <div style="margin: 10px 0; padding: 10px; background: #e7f3ff; border-left: 4px solid ${mediumColor}; border-radius: 0 4px 4px 0;">
                                    <strong style="color: ${mediumColor};">💡 Solution:</strong><br>
                                    Break nested expressions into separate parts or use flattened forms.<br>
                                    Each <code>\${...}</code> should contain only one expression without nested <code>\${...}</code> inside.
                                </div>
                            </div>`;

                                console.log("🎯 Nested expression error converted to user-friendly message");
                            }
                            // === UNDEFINED VARIABLE ERROR ENHANCEMENT ===
                            else if (formatted.includes("is not defined") && errorObj && errorObj.expression) {
                                const varMatch = formatted.match(/'(\w+)' is not defined/);
                                if (varMatch) {
                                    const varName = varMatch[1];

                                    // Get theme-appropriate colors
                                    const isAuthorMode = document.body.classList.contains('author-mode');
                                    const mediumColor = isAuthorMode ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';

                                    formatted = `<div style="background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 6px; padding: 14px; margin: 8px 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;">
                                    <div style="color: #d73527; font-weight: bold; font-size: 16px; margin-bottom: 8px;">❌ Unknown Variable</div>
                                    <div style="margin-bottom: 10px; line-height: 1.4;">
                                        The variable <strong style="color: ${mediumColor};">${varName}</strong> doesn't exist in your template data.
                                    </div>
                                    <div style="margin: 10px 0; padding: 10px; background: #e7f3ff; border-left: 4px solid ${mediumColor}; border-radius: 0 4px 4px 0;">
                                        <strong style="color: ${mediumColor};">💡 Available variables include:</strong><br>
                                        assn_name, state, assn_city, member_count, annual_fee, etc.<br>
                                        Check spelling and available field names in your profile.
                                    </div>
                                </div>`;

                                    console.log("🎯 Undefined variable error converted to user-friendly message");
                                }
                            }

                            // === USER-FRIENDLY EOF ERROR ENHANCEMENT ===
                            // Convert technical "Unexpected EOF" to user-friendly messages
                            // Skip if we already detected nested braces to avoid misleading messages
                            if (formatted.includes('Unexpected EOF') && errorObj && errorObj.expression &&
                                (!errorObj.errorType || errorObj.errorType !== 'nested_braces')) {
                                console.log("🎯 EOF error enhanced from 'Unexpected EOF' to user-friendly message");
                                const expression = errorObj.expression;
                                let parenCount = 0;
                                let braceCount = 0;
                                let inString = false;
                                let stringChar = null;
                                let hasQuotes = false;

                                // Analyze the expression for missing closing punctuation
                                for (let i = 0; i < expression.length; i++) {
                                    const char = expression[i];
                                    const prevChar = i > 0 ? expression[i - 1] : '';

                                    if ((char === '"' || char === "'") && prevChar !== '\\') {
                                        hasQuotes = true;
                                        if (!inString) {
                                            inString = true;
                                            stringChar = char;
                                        } else if (char === stringChar) {
                                            inString = false;
                                            stringChar = null;
                                        }
                                    }

                                    if (!inString) {
                                        if (char === '(') parenCount++;
                                        else if (char === ')') parenCount--;
                                        else if (char === '{') braceCount++;
                                        else if (char === '}') braceCount--;
                                    }
                                }

                                // Get theme-appropriate medium color for highlighting
                                const isAuthorMode = document.body.classList.contains('author-mode');
                                const mediumColor = isAuthorMode ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';

                                // Replace "Unexpected EOF" with user-friendly message
                                if (parenCount > 0) {
                                    formatted = formatted.replace(/Unexpected EOF/g,
                                        `Missing ${parenCount} closing parenthes${parenCount === 1 ? 'is' : 'es'} <span style="color: ${mediumColor}; font-weight: bold;">)</span>`);
                                } else if (braceCount > 0) {
                                    formatted = formatted.replace(/Unexpected EOF/g,
                                        `Missing ${braceCount} closing brace${braceCount === 1 ? '' : 's'} <span style="color: ${mediumColor}; font-weight: bold;">}</span>`);
                                } else if (inString || hasQuotes) {
                                    formatted = formatted.replace(/Unexpected EOF/g,
                                        `Missing closing quote <span style="color: ${mediumColor}; font-weight: bold;">"</span> or <span style="color: ${mediumColor}; font-weight: bold;">'</span>`);
                                } else {
                                    formatted = formatted.replace(/Unexpected EOF/g,
                                        `Expression appears incomplete - check for missing closing <span style="color: ${mediumColor}; font-weight: bold;">)</span> or <span style="color: ${mediumColor}; font-weight: bold;">}</span>`);
                                }

                                console.log("🎯 EOF error enhanced from 'Unexpected EOF' to user-friendly message");
                            }

                            // Clean up "The problem expression" to just "Problem expression" and make it bold
                            formatted = formatted.replace(/The problem expression is:/g, '<strong>Problem expression:</strong>');

                            // Add periods and spaces where missing (but NOT before Location context - that's handled separately)
                            formatted = formatted.replace(/(\w)Specific error:/g, '$1. Specific error:');
                            formatted = formatted.replace(/(\w)Position in expression:/g, '$1. Position in expression:');
                            formatted = formatted.replace(/(\w)Precise error location/g, '$1. Precise error location:');
                            formatted = formatted.replace(/(\w)Check for/g, '$1. Check for:');
                            formatted = formatted.replace(/(\w)Hint:/g, '$1. Hint:');
                            formatted = formatted.replace(/characters \d+-\d+Location/g, (match) => match.replace('Location', '. Location'));

                            // Add single line breaks (no double breaks) before key sections  
                            // Remove the redundant "Precise error location (token)" since we have the graphical version
                            formatted = formatted.replace(/(Specific error:|Hint:)/g, '<br><br><strong>$1</strong>');

                            // Remove the "Precise error location (token)" section entirely - it's redundant with the graphical display
                            formatted = formatted.replace(/<br><br><strong>Precise error location \([^)]+\):<\/strong>[^<]*(?:<[^>]*>[^<]*)*?(?=<br><br><strong>|$)/g, '');
                            formatted = formatted.replace(/Precise error location \([^)]+\):[^.]*\./g, ''); // Also remove non-HTML version

                            // Fix the period before Location context by cleaning up the formatting
                            formatted = formatted.replace(/\s*\.\s*Location\s+context:/g, '<br><br><strong>Location context:</strong>');

                            // === HYBRID SMART QUOTES SYSTEM v2 ===
                            // Clean approach: Strip HTML for quote processing, then reapply structure
                            const beforeFix = formatted;
                            console.log("🔧 HYBRID QUOTES v2 DEBUG - Input message:", formatted);
                            console.log("🔧 HYBRID QUOTES v2 DEBUG - displayExpression available:", !!displayExpression);
                            if (displayExpression) {
                                console.log("🔧 HYBRID QUOTES v2 DEBUG - displayExpression content:", displayExpression);
                            }

                            // Helper function to create smart quoted content with theme-aware color and typographical quotes
                            const isAuthorMode = document.body.classList.contains('author-mode');
                            const mediumColor = isAuthorMode ? '<?php echo $color_medium_dev; ?>' : '<?php echo $color_medium_norm; ?>';

                            const smartQuote = (content) => `<span style="color: ${mediumColor}; font-weight: bold;">\u201C</span>${content}<span style="color: ${mediumColor}; font-weight: bold;">\u201D</span>`;

                            // Step 1: Extract structure markers for later restoration
                            const structureMap = new Map();
                            let structureCounter = 0;

                            // Preserve important HTML structures
                            let processText = formatted;
                            processText = processText.replace(/<strong>([^<]+)<\/strong>/g, (match, content) => {
                                const marker = `__STRONG_${structureCounter++}__`;
                                structureMap.set(marker, {
                                    tag: 'strong',
                                    content: content
                                });
                                return marker;
                            });

                            processText = processText.replace(/<br\s*\/?>/g, (match) => {
                                const marker = `__BR_${structureCounter++}__`;
                                structureMap.set(marker, {
                                    tag: 'br',
                                    content: ''
                                });
                                return marker;
                            });

                            console.log("🔧 HYBRID QUOTES v2 - After structure extraction:", processText);

                            // Step 2: Apply smart quotes ONLY to structural quotes, not content quotes
                            // ONLY process "Problem with expression" quotes - leave all other quotes as ASCII
                            processText = processText.replace(/Problem with expression "([^"]+)"/g, (match, expression) => {
                                console.log("🔧 HYBRID QUOTES v2 - Processing Problem with expression:", JSON.stringify(expression));
                                return `Problem with expression ${smartQuote(expression)}`;
                            });

                            // Remove the general quote processing to avoid affecting template content quotes

                            console.log("🔧 HYBRID QUOTES v2 - After selective quote processing:", processText);

                            // Step 2b: Special handling for hint section problematic patterns
                            // Handle the specific "")" pattern that appears in hints - make it readable
                            processText = processText.replace(/token\s+""\)"/g, `token ${smartQuote(')"')}`);

                            console.log("🔧 HYBRID QUOTES v2 - After hint processing:", processText); // Step 3: Restore HTML structure with proper spacing
                            structureMap.forEach((structure, marker) => {
                                if (structure.tag === 'strong') {
                                    processText = processText.replace(marker, `<strong>${structure.content}</strong>`);
                                } else if (structure.tag === 'br') {
                                    // Restore as single <br><br>, not doubled
                                    processText = processText.replace(marker, '<br><br>');
                                }
                            });

                            // Step 4: Clean up any doubled line breaks that might have been created
                            processText = processText.replace(/(<br><br>){2,}/g, '<br><br>');

                            formatted = processText;
                            console.log("🔧 HYBRID QUOTES v2 - Final result:", formatted);

                            const wasChanged = beforeFix !== formatted;
                            console.log("🔧 HYBRID QUOTES: Applied typographic quotes, changed:", wasChanged);

                            // Enhanced Position Visualization: Add graphical location markers
                            if (errorObj) {
                                formatted = addPositionVisualization(formatted, errorObj);
                            } else {
                                console.log("⚠️ Skipping position visualization - no errorObj available");
                            }

                            // Ensure proper sentence endings
                            if (!formatted.match(/[.!?]$/)) {
                                formatted += '.';
                            }

                            console.log("🎨 formatErrorMessage result:", formatted);
                            console.log("🎨 formatErrorMessage raw HTML:", formatted.replace(/</g, '&lt;').replace(/>/g, '&gt;'));
                            return formatted;
                        };

                        // Phase 3: Check if we're in progressive mode and need to highlight sub-expressions
                        const uniqueSubExpressionCount = getUniqueSubExpressionCount(uiCurrentError.subExpressions);
                        console.log("🔍 Progressive mode check:", {
                            hasProgressiveState: !!uiCurrentError.progressiveState,
                            isActive: uiCurrentError.progressiveState ? uiCurrentError.progressiveState.isActive : false,
                            hasSubExpressions: !!uiCurrentError.subExpressions,
                            subExpressionsLength: uiCurrentError.subExpressions ? uiCurrentError.subExpressions.length : 0,
                            uniqueSubExpressionCount: uniqueSubExpressionCount
                        });

                        if (uiCurrentError.progressiveState && uiCurrentError.progressiveState.isActive && uiCurrentError.subExpressions) {
                            console.log("🎨 Getting highlighted expression for progressive mode");
                            displayExpression = createHighlightedExpression(uiCurrentError);
                            console.log("🎨 Display expression set to:", displayExpression);
                        } else {
                            console.log("📝 Using regular expression (not in progressive mode)");
                        }

                        // 🎯 SMART EXPRESSION TRUNCATION: Make massive expressions readable for authors
                        // 🎯 Using global extractErrorKeyword function from profiler_form.php

                        const truncateExpression = (expr) => {
                            const maxLength = 120; // Reasonable display length
                            if (expr.length <= maxLength) return expr;

                            // 🎯 ERROR-FOCUSED TRUNCATION: Center around the actual error location
                            // Try to find the error function/variable mentioned in the error message
                            let errorKeyword = null;
                            if (uiCurrentError.errorMessage && uiCurrentError.errorMessage.includes('valueOf')) {
                                errorKeyword = 'valueOf';
                            } else if (uiCurrentError.errorMessage && uiCurrentError.errorMessage.includes('function')) {
                                // Extract function name from error message
                                const funcMatch = uiCurrentError.errorMessage.match(/function[^"]*"([^"]+)"/);
                                if (funcMatch) errorKeyword = funcMatch[1];
                            }

                            if (errorKeyword) {
                                const errorPos = expr.indexOf(errorKeyword);
                                if (errorPos !== -1) {
                                    // Center truncation around the error
                                    const contextBefore = Math.floor(maxLength * 0.4); // 40% before error
                                    const contextAfter = Math.floor(maxLength * 0.4); // 40% after error

                                    const startPos = Math.max(0, errorPos - contextBefore);
                                    const endPos = Math.min(expr.length, errorPos + errorKeyword.length + contextAfter);

                                    let truncated = expr.substring(startPos, endPos);

                                    // Add ellipsis indicators
                                    if (startPos > 0) truncated = '...' + truncated;
                                    if (endPos < expr.length) truncated = truncated + '...';

                                    console.log('🎯 PROBLEM EXPRESSION: Error-focused truncation around', errorKeyword, 'at position', errorPos);
                                    return truncated;
                                } else {
                                    console.log('🎯 PROBLEM EXPRESSION: Error keyword not found in expression');
                                }
                            }

                            // Fallback: use original logic for logical break points
                            let truncated = expr.substring(0, maxLength);

                            // Look for natural break points (operators, spaces, etc.) within last 20 chars
                            const breakChars = [' ? ', ' : ', ' + ', ' - ', ' && ', ' || ', ', ', ') ', '} '];
                            let bestBreak = -1;

                            for (const breakChar of breakChars) {
                                const lastIndex = truncated.lastIndexOf(breakChar);
                                if (lastIndex > maxLength - 30 && lastIndex > bestBreak) {
                                    bestBreak = lastIndex + breakChar.length;
                                }
                            }

                            if (bestBreak > 0) {
                                truncated = expr.substring(0, bestBreak).trim();
                            }

                            console.log('🎯 PROBLEM EXPRESSION: Using fallback truncation');
                            return truncated + '... [truncated]';
                        };

                        const finalHTML = `
                        
                        <!-- Problem expression comes FIRST -->
                        <div style="margin-bottom: 16px; font-size: 1em;"><strong style="font-size: 1em; color: #000;">Problem expression:</strong> <div style="font-size: 1em; color: #000; margin-top: 4px; padding: 6px; background: #fff2f2; border: 1px solid #ffb3b3; border-radius: 3px; font-family: 'SFMono-Regular', Consolas, monospace;">${extractErrorKeyword(uiCurrentError.expression, uiCurrentError.errorMessage)}</div></div>

                        <!-- Error Description comes SECOND with multi-error prefacing -->
                        <!-- ERROR ORDERING NOTE: 
                             UI presentation order follows DOCUMENT ORDER - the sequence 
                             in which errors appear in the template from top to bottom.
                             
                             Error 1/4 = First error encountered when reading template top-to-bottom
                             Error 2/4 = Second error encountered when reading template top-to-bottom
                             etc.
                             
                             This is NOT related to:
                             - Evaluation dependency order
                             - Complexity order  
                             - Auto-fix capability
                             
                             The user sees errors in the same order they would encounter
                             them when reading through their template document.
                        -->
                        
                        <div style="margin-bottom: 4px; font-size: 1em;"><strong style="font-size: 1em; color: #000;">${(() => {
                            // Check if this is a multi-step error
                            const hasMultipleSteps = uiCurrentError.iterativeAutoFix && uiCurrentError.iterativeAutoFix.totalSteps > 1;
                            if (hasMultipleSteps) {
                                // Use the actual number of repair steps for consistency with Fix Suggestions
                                const stepCount = uiCurrentError.iterativeAutoFix.totalSteps;
                                return stepCount + ' issues. First Error Description:';
                            } else {
                                return 'Error Description:';
                            }
                        })()}</strong></div>
                        <div style="font-size: 1em; color: #000; margin-top: 4px; margin-bottom: 16px; line-height: 1.4;">${(() => {
                            // 🔍 DEBUG: Log right pane error data
                            console.log("🔍 RIGHT PANE DEBUG - Error ID:", uiCurrentError.id);
                            console.log("🔍 RIGHT PANE DEBUG - Expression:", uiCurrentError.expression);
                            console.log("🔍 RIGHT PANE DEBUG - Error Message:", uiCurrentError.errorMessage);
                            console.log("🔍 RIGHT PANE DEBUG - Error Type:", uiCurrentError.errorType);
                            console.log("🔍 RIGHT PANE DEBUG - User Friendly Description:", uiCurrentError.userFriendlyDescription);
                            
                            // 🎨 SIMPLIFIED SYSTEM: Use simple description without colored div or lightbulb
                            console.log("🎨 SIMPLIFIED SYSTEM: Using clean description format");
                            
                            // Return the user-friendly description directly without complex formatting
                            return uiCurrentError.userFriendlyDescription || uiCurrentError.errorMessage || 'Unknown error occurred';
                        })()}</div>${complexityBadge}

                        <!-- Enhanced suggestion section - now handled by unified system -->
                        ${(() => {
                            // 🎨 UNIFIED SYSTEM: Suggestions are now integrated into the main error display
                            // No separate suggestion panel needed - unified system handles everything
                            console.log("🎨 UNIFIED SYSTEM: Suggestions integrated into main error display");
                            return ''; // Empty - unified system handles all suggestions
                        })()}
                        
                        <div style="font-size: 1em;"><strong style="font-size: 1em; color: #000;">Where this appears:</strong></div>
                        <div style="font-size: 1em; color: #000; margin-top: 4px; padding: 6px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 3px; font-family: 'SFMono-Regular', Consolas, monospace;">${truncateExpression(uiCurrentError.expression)}</div>

                        <div style="font-size: 1em; margin-top: 16px;"><strong style="font-size: 1em; color: #000;">Document context:</strong></div>
                        <div style="font-size: 1em; color: #000; margin-top: 4px;">${(() => {
                            // 🌟 SMART CONTEXT: Use smart context with intelligent expression truncation
                            const beforeText = expandedContext.before.split('\n')[0] || '';
                            const afterText = expandedContext.after.split('\n')[0] || '';
                            
                            // 🎯 ERROR-FOCUSED TRUNCATION: Show context around the actual error
                            let highlightedExpression = uiCurrentError.fullMatch.split('\n')[0] || uiCurrentError.fullMatch;
                            
                            // If expression is too long, truncate around the error location
                            if (highlightedExpression.length > 100) {
                                const maxLength = 100;
                                
                                // Try to find the error function/variable mentioned in the error message
                                let errorKeyword = null;
                                if (uiCurrentError.errorMessage && uiCurrentError.errorMessage.includes('valueOf')) {
                                    errorKeyword = 'valueOf';
                                } else if (uiCurrentError.errorMessage && uiCurrentError.errorMessage.includes('function')) {
                                    // Extract function name from error message
                                    const funcMatch = uiCurrentError.errorMessage.match(/function[^"]*"([^"]+)"/);
                                    if (funcMatch) errorKeyword = funcMatch[1];
                                }
                                
                                if (errorKeyword) {
                                    const errorPos = highlightedExpression.indexOf(errorKeyword);
                                    if (errorPos !== -1) {
                                        // Center truncation around the error
                                        const contextBefore = Math.floor(maxLength * 0.4); // 40% before error
                                        const contextAfter = Math.floor(maxLength * 0.4);  // 40% after error
                                        
                                        const startPos = Math.max(0, errorPos - contextBefore);
                                        const endPos = Math.min(highlightedExpression.length, errorPos + errorKeyword.length + contextAfter);
                                        
                                        let truncated = highlightedExpression.substring(startPos, endPos);
                                        
                                        // Add ellipsis indicators
                                        if (startPos > 0) truncated = '...' + truncated;
                                        if (endPos < highlightedExpression.length) truncated = truncated + '...';
                                        
                                        highlightedExpression = truncated;
                                        console.log('🎯 ERROR-FOCUSED TRUNCATION: Centered around', errorKeyword, 'at position', errorPos);
                                    } else {
                                        // Fallback: truncate from beginning
                                        highlightedExpression = highlightedExpression.substring(0, maxLength) + '... [truncated]';
                                        console.log('🎯 FALLBACK TRUNCATION: Error keyword not found, using beginning');
                                    }
                                } else {
                                    // Fallback: truncate from beginning
                                    highlightedExpression = highlightedExpression.substring(0, maxLength) + '... [truncated]';
                                    console.log('🎯 FALLBACK TRUNCATION: No error keyword detected');
                                }
                            }
                            
                            return beforeText + '<span style="background: ' + 
                                   (document.body.classList.contains('author-mode') ? '<?php echo $color_lightest_dev; ?>' : '<?php echo $color_lightest_norm; ?>') + 
                                   '; padding: 2px 4px; font-size: 1em; border-radius: 2px; border: 1px solid ' + 
                                   (document.body.classList.contains('author-mode') ? '<?php echo $color_light_dev; ?>' : '<?php echo $color_light_norm; ?>') + 
                                   ';">' + highlightedExpression + '</span>' + afterText;
                        })()}</div>
                        
                        <!-- Auto-Fix Section - positioned after "Where this appears" -->
                        ${(() => {
                            // Only show Auto-Fix section when auto-fix is available
                            if (!uiCurrentError.canAutoFix || !uiCurrentError.suggestedFix) {
                                return '';
                            }
                            
                            // Determine step count for title
                            let stepCount = 1;
                            if (uiCurrentError.iterativeAutoFix && uiCurrentError.iterativeAutoFix.available) {
                                stepCount = uiCurrentError.iterativeAutoFix.totalSteps;
                            }
                            
                            const stepText = stepCount === 1 ? 'step' : 'steps';
                            const titleText = 'Auto-Fix Available (' + stepCount + ' ' + stepText + '):';
                            
                            let autoFixHtml = '<hr><div style="margin-bottom: 16px; padding: 10px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">';
                            autoFixHtml += '<div style="font-size: 1em; color: #000; font-weight: 700; margin-bottom: 8px;">';
                            autoFixHtml += titleText;
                            autoFixHtml += '</div>';
                            
                            autoFixHtml += '<div style="margin-top: 8px; padding: 6px; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 3px;">';
                            
                            // ✨ ITERATIVE AUTO-FIX: Enhanced display for multi-step repairs
                            if (uiCurrentError.iterativeAutoFix && uiCurrentError.iterativeAutoFix.available) {
                                autoFixHtml += '<code style="background: #e8f5e8; padding: 2px 6px; border-radius: 3px; font-family: \'SFMono-Regular\', Consolas, monospace; color: #2d5a2d; font-size: 0.9em;">';
                                autoFixHtml += uiCurrentError.suggestedFix.completeRepair || uiCurrentError.iterativeAutoFix.finalExpression;
                                autoFixHtml += '</code>';
                                
                                // Show repair steps in a collapsible section
                                if (uiCurrentError.iterativeAutoFix.repairSteps && uiCurrentError.iterativeAutoFix.repairSteps.length > 1) {
                                    autoFixHtml += '<div style="margin-top: 4px; font-size: 0.8em; color: #6c757d;">';
                                    autoFixHtml += '<span style="cursor: pointer; text-decoration: underline;" onclick="this.nextElementSibling.style.display = this.nextElementSibling.style.display === \'none\' ? \'block\' : \'none\'">Show repair steps →</span>';
                                    autoFixHtml += '<div style="display: none; margin-top: 4px; padding: 4px; background: #f1f3f4; border-left: 3px solid #dee2e6; font-family: monospace;">';
                                    
                                    uiCurrentError.iterativeAutoFix.repairSteps.forEach((step, index) => {
                                        autoFixHtml += 'Step ' + step.step + ': <span style="color: #dc3545;">' + step.before + '</span> → <span style="color: #28a745;">' + step.after + '</span><br>';
                                    });
                                    
                                    autoFixHtml += '</div></div>';
                                }
                                
                                // Add Auto-Fix button container (matching Edit box styling)
                                autoFixHtml += '<div style="margin-top: 8px; display: flex; gap: 8px; justify-content: flex-end;">';
                                autoFixHtml += '<button id="autoFixBtn_' + uiCurrentError.id + '" onclick="applySuggestedFix(\'' + uiCurrentError.id + '\')" style="padding: 6px 12px; background: #28a745; color: white; border: none; border-radius: 4px; font-size: 0.9em; cursor: pointer; transition: background 0.2s; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;" onmouseover="this.style.background=\'#218838\'" onmouseout="this.style.background=\'#28a745\'"><i class="fas fa-magic"></i> Auto-Fix</button>';
                                autoFixHtml += '</div>';
                            } else {
                                // Standard single-step fix display
                                autoFixHtml += '<div style="font-size: 0.9em; color: #495057; margin-bottom: 4px;"><strong>🔧 Suggested Fix:</strong></div>';
                                autoFixHtml += '<code style="background: #e9ecef; padding: 2px 6px; border-radius: 3px; font-family: \'SFMono-Regular\', Consolas, monospace; color: #495057; font-size: 0.9em;">';
                                // ✅ FIX: Display fixedExpression from object format
                                const fixToDisplay = uiCurrentError.suggestedFix?.fixedExpression || uiCurrentError.suggestedFix || 'No fix available';
                                autoFixHtml += fixToDisplay;
                                autoFixHtml += '</code>';
                                
                                // Add Auto-Fix button container (matching Edit box styling)
                                autoFixHtml += '<div style="margin-top: 8px; display: flex; gap: 8px; justify-content: flex-end;">';
                                autoFixHtml += '<button id="autoFixBtn_' + uiCurrentError.id + '" onclick="applySuggestedFix(\'' + uiCurrentError.id + '\')" style="padding: 6px 12px; background: #28a745; color: white; border: none; border-radius: 4px; font-size: 0.9em; cursor: pointer; transition: background 0.2s; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif;" onmouseover="this.style.background=\'#218838\'" onmouseout="this.style.background=\'#28a745\'"><i class="fas fa-magic"></i> Auto-Fix</button>';
                                autoFixHtml += '</div>';
                            }
                            
                            autoFixHtml += '</div>';
                            autoFixHtml += '</div>';
                            return autoFixHtml;
                        })()}
                    `;
                        console.log("🧩 Sub-expressions panel debug:", {
                            hasSubExpressions: uiCurrentError.hasSubExpressions,
                            subExpressionsLength: uiCurrentError.subExpressions ? uiCurrentError.subExpressions.length : 0,
                            uniqueSubExpressionCount: getUniqueSubExpressionCount(uiCurrentError.subExpressions),
                            panelShouldShow: !!uiCurrentError.hasSubExpressions,
                            subExpressionsArray: uiCurrentError.subExpressions,
                            subExpressionsType: typeof uiCurrentError.subExpressions,
                            isArray: Array.isArray(uiCurrentError.subExpressions)
                        });

                        console.log("🎨 Final HTML being set:", finalHTML.substring(0, 200) + "...");
                        console.log("🎨 BEFORE setting innerHTML - errorDescContent.innerHTML length:", errorDescContent.innerHTML.length);
                        errorDescContent.innerHTML = finalHTML;
                        console.log("🎨 AFTER setting innerHTML - errorDescContent.innerHTML length:", errorDescContent.innerHTML.length);
                        console.log("🎨 Verify innerHTML contains formatted message:", errorDescContent.innerHTML.includes('Problem expression:'));
                        console.log("📋 Error description HTML set with displayExpression:", displayExpression);
                    } else {
                        errorDescContent.textContent = uiTotalErrors === 0 ? 'No errors found - template is ready!' : 'No error selected';
                        errorDescContent.style.color = uiTotalErrors === 0 ? '#28a745' : '#495057';
                        errorDescContent.style.fontSize = '1em';
                    }
                }

                // Update remaining errors counter
                const remainingCounter = document.getElementById('remainingCounter');
                if (remainingCounter) {
                    if (uiTotalErrors === 0) {
                        remainingCounter.textContent = '0';
                        remainingCounter.style.background = '#28a745'; // Green for no errors
                    } else {
                        // Count unfixed errors
                        console.log("🔍 DEBUG remainingCounter - uiErrorCollection:", uiErrorCollection);
                        console.log("🔍 DEBUG remainingCounter - uiErrorCollection.errors:", uiErrorCollection.errors);
                        console.log("🔍 DEBUG remainingCounter - uiTotalErrors:", uiTotalErrors);

                        const unfixedErrors = uiErrorCollection.errors ?
                            uiErrorCollection.errors.filter(err => !err.isFixed).length :
                            uiTotalErrors;

                        console.log("🔍 DEBUG remainingCounter - unfixedErrors calculated:", unfixedErrors);

                        remainingCounter.textContent = unfixedErrors.toString();
                        remainingCounter.style.background = unfixedErrors === 0 ? '#28a745' : '#dc3545';
                    }
                }

                // Update fix textarea with current expression and add live validation
                const fixTextarea = document.getElementById('fixTextarea');
                if (fixTextarea && uiCurrentError) {
                    // Check if we're in progressive mode - if so, don't overwrite the sub-expression
                    const isProgressiveMode = uiCurrentError.progressiveState && uiCurrentError.progressiveState.isActive;

                    if (!isProgressiveMode) {
                        // Standard mode: show the inner expression without outer template braces
                        // Remove only the outer template braces {} for cleaner editing
                        displayExpression = uiCurrentError.expression || uiCurrentError.fullMatch;
                        // If we don't have the inner expression separately, extract it from fullMatch
                        if (!uiCurrentError.expression && uiCurrentError.fullMatch.startsWith('{') && uiCurrentError.fullMatch.endsWith('}')) {
                            displayExpression = uiCurrentError.fullMatch.slice(1, -1);
                        }

                        // Use fixed expression if available (for auto-fixable errors)
                        // 🎯 NEW BEHAVIOR: Show just the error keyword for focused editing
                        let textareaValue = extractErrorKeyword(displayExpression, uiCurrentError.errorMessage);

                        fixTextarea.value = textareaValue;
                        fixTextarea.placeholder = `Fix expression: ${textareaValue}`;
                    }
                    // In progressive mode, don't change the textarea - it's managed by enterProgressiveMode()

                    // Add live validation to the textarea
                    setupLiveValidation(fixTextarea, uiCurrentError);
                } else if (fixTextarea) {
                    fixTextarea.value = '';
                    fixTextarea.placeholder = uiTotalErrors === 0 ? 'No errors to fix!' : 'Enter corrected expression here...';

                    // Remove any existing validation
                    cleanupLiveValidation(fixTextarea);
                }

                // Phase 3: Update progressive debugging controls
                const progressiveControls = document.getElementById('progressiveControls');

                // Fallback sub-expression detection for complex expressions
                if (uiCurrentError && !uiCurrentError.hasSubExpressions) {
                    console.log("🔍 Checking for manual sub-expression detection fallback...");
                    const complexPatterns = [
                        /\$\{[^}]*\$\{[^}]+\}[^}]*\}/, // Nested ${...${...}...}
                        /\?[^:]*\$\{[^}]+\}/, // Ternary with embedded expressions
                        /\$\{[^}]*\?[^}]*:[^}]*\}/, // Ternary expressions
                        /\$\{[^}]{50,}\}/ // Very long expressions (50+ chars)
                    ];

                    const isComplexExpression = complexPatterns.some(pattern => pattern.test(uiCurrentError.fullMatch));

                    if (isComplexExpression) {
                        console.log("🎯 Manual detection: Complex expression found, creating fallback sub-expressions");

                        // Create manual sub-expressions using proper balanced parsing
                        const manualSubExpressions = [];

                        // Simplified approach: directly extract problematic components
                        const innerExpr = uiCurrentError.expression || uiCurrentError.fullMatch.replace(/^\${/, '').replace(/}$/, '');
                        console.log("� Analyzing expression for progressive debugging:", innerExpr);

                        // Look for common patterns that need sub-expression analysis
                        let foundSubExpressions = [];

                        // First priority: Extract nested ${...} expressions
                        const nestedMatches = innerExpr.match(/\$\{[^}]+\}/g);
                        if (nestedMatches) {
                            nestedMatches.forEach((nestedExpr, index) => {
                                console.log("� Found nested expression:", nestedExpr);
                                foundSubExpressions.push({
                                    fullMatch: nestedExpr,
                                    innerExpression: nestedExpr.replace(/^\${/, '').replace(/}$/, ''),
                                    originalFullMatch: nestedExpr,
                                    startPos: 0,
                                    endPos: nestedExpr.length,
                                    nestingLevel: 2,
                                    id: foundSubExpressions.length + 1,
                                    isFixed: false,
                                    analysisType: 'nested_expression',
                                    specificError: 'Nested expression requiring evaluation',
                                    expressionType: 'nested'
                                });
                            });
                        }

                        // Second priority: Extract expressions in grouping parentheses
                        const groupingMatches = innerExpr.match(/\([^)]+\)/g);
                        if (groupingMatches) {
                            groupingMatches.forEach((groupExpr, index) => {
                                // Only add if it's not already covered and contains meaningful logic
                                if (!foundSubExpressions.some(expr => expr.fullMatch.includes(groupExpr) || expr.innerExpression.includes(groupExpr))) {
                                    const innerGroup = groupExpr.replace(/^\(/, '').replace(/\)$/, '');
                                    // Only add if it contains operators, functions, or complex logic
                                    if (innerGroup.match(/[&|!=<>+\-*/]|[a-zA-Z_]\w*\(/) && innerGroup.length > 5) {
                                        console.log("🔢 Found grouping expression:", groupExpr);
                                        foundSubExpressions.push({
                                            fullMatch: '${' + innerGroup + '}',
                                            innerExpression: innerGroup,
                                            originalFullMatch: '${' + innerGroup + '}',
                                            startPos: 0,
                                            endPos: innerGroup.length,
                                            nestingLevel: 2,
                                            id: foundSubExpressions.length + 1,
                                            isFixed: false,
                                            analysisType: 'grouping_expression',
                                            specificError: 'Grouped expression requiring evaluation',
                                            expressionType: 'grouped'
                                        });
                                    }
                                }
                            });
                        }

                        // Third priority: Extract function calls not already covered
                        const functionMatches = innerExpr.match(/\w+\([^)]*\)/g);
                        if (functionMatches) {
                            functionMatches.forEach((func, index) => {
                                // Only add if not already covered by nested expressions
                                if (!foundSubExpressions.some(expr => expr.innerExpression.includes(func) || expr.fullMatch.includes(func))) {
                                    console.log("� Found standalone function call:", func);
                                    foundSubExpressions.push({
                                        fullMatch: '${' + func + '}',
                                        innerExpression: func,
                                        originalFullMatch: '${' + func + '}',
                                        startPos: 0,
                                        endPos: func.length,
                                        nestingLevel: 2,
                                        id: foundSubExpressions.length + 1,
                                        isFixed: false,
                                        analysisType: 'function_call',
                                        specificError: 'Function call requiring evaluation',
                                        expressionType: 'function'
                                    });
                                }
                            });
                        } // Add to manual sub-expressions
                        foundSubExpressions.forEach(expr => {
                            manualSubExpressions.push(expr);
                        });

                        console.log("📊 Simple pattern matching found", foundSubExpressions.length, "sub-expressions:", foundSubExpressions);

                        // If we found sub-expressions, add them to the error
                        if (manualSubExpressions.length > 0) {
                            uiCurrentError.hasSubExpressions = true;
                            uiCurrentError.subExpressions = manualSubExpressions;
                            uiCurrentError.analysisType = 'manual_fallback';
                            console.log(`✅ Created ${manualSubExpressions.length} fallback sub-expressions:`, manualSubExpressions);
                        } else {
                            console.log(`❌ No valid sub-expressions found (all matched main expression or were filtered out)`);
                        }
                    }
                }

                // Check if we should show progressive controls
                // 🔍 VALIDATION-AWARE: Use original count for UI decisions, filtered count for processing
                const originalCount = uiCurrentError?.originalSubExpressionCount || uiCurrentError?.subExpressions?.length || 0;
                const filteredCount = uiCurrentError?.subExpressions?.length || 0;

                const hasMultipleSubExpressions = uiCurrentError && uiCurrentError.hasSubExpressions &&
                    uiCurrentError.subExpressions && originalCount > 1;

                console.log("🎛️ Progressive controls check:", {
                    progressiveControls: !!progressiveControls,
                    currentError: !!uiCurrentError,
                    hasSubExpressions: uiCurrentError?.hasSubExpressions,
                    hasMultipleSubExpressions: hasMultipleSubExpressions,
                    subExpressionsLength: filteredCount,
                    originalSubExpressionCount: originalCount,
                    validationFiltered: uiCurrentError?.validationFiltered,
                    currentErrorObject: uiCurrentError
                });

                const hasStepByStepContent = uiCurrentError && (
                    uiCurrentError.errorType === 'nested_braces' ||
                    uiCurrentError.errorType === 'incomplete_conditional' ||
                    uiCurrentError.errorType === 'missing_closing_brace' ||
                    uiCurrentError.errorType === 'missing_closing_paren' ||
                    uiCurrentError.errorType === 'missing_closing_quote' ||
                    uiCurrentError.errorType === 'unmatched_parentheses' ||
                    uiCurrentError.errorType === 'unmatched_braces' ||
                    uiCurrentError.errorType === 'unmatched_quotes' ||
                    uiCurrentError.errorType === 'syntax_error' ||
                    uiCurrentError.hasQuickFix
                );

                const shouldShowControls = hasMultipleSubExpressions || hasStepByStepContent;

                // 🚨 FINAL VALIDATION: Don't show step-by-step if there are no useful sub-expressions after filtering
                const hasUsefulSubExpressions = filteredCount > 1 ||
                    (filteredCount === 1 && originalCount > 1); // Show for 1 filtered if original was multiple

                const finalShouldShow = shouldShowControls && hasUsefulSubExpressions;

                console.log("🎯 FINAL DECISION:", {
                    shouldShowControls: shouldShowControls,
                    hasUsefulSubExpressions: hasUsefulSubExpressions,
                    finalShouldShow: finalShouldShow,
                    originalCount: originalCount,
                    filteredCount: filteredCount
                });

                if (progressiveControls && uiCurrentError && finalShouldShow) {
                    // Show progressive controls for complex expressions or those with step-by-step help
                    console.log("✅ Showing progressive controls and initializing mode");
                    progressiveControls.style.display = 'block';
                    initializeProgressiveMode(uiCurrentError);
                } else if (progressiveControls) {
                    // Hide progressive controls for simple expressions or single sub-expressions
                    console.log("❌ Hiding progressive controls - conditions not met:", {
                        hasProgressiveControls: !!progressiveControls,
                        hasCurrentError: !!uiCurrentError,
                        hasMultipleSubExpressions: hasMultipleSubExpressions,
                        hasStepByStepContent: hasStepByStepContent,
                        shouldShowControls: shouldShowControls,
                        hasUsefulSubExpressions: hasUsefulSubExpressions,
                        finalShouldShow: finalShouldShow,
                        reasonForHiding: !uiCurrentError ? "No current error" :
                            !hasUsefulSubExpressions ? "No useful sub-expressions after validation filter" :
                            !hasMultipleSubExpressions && !hasStepByStepContent ? "Only single sub-expression or no step-by-step content" : "Unknown"
                    });
                    progressiveControls.style.display = 'none';
                }

            } catch (error) {
                console.error("🚨 Error in updateFixHeaderUI:", error);
                // Continue with basic functionality even if enhanced features fail
            }
        }

        // Enhanced nested expression extractor with balanced parsing for both ${} and ()
        function extractNestedExpressions(expression) {
            console.log("🔍 Extracting nested expressions from:", expression);
            const expressions = [];

            // First, find all ${...} expressions using balanced parsing
            const dollarExpressions = findBalancedDollarExpressions(expression);

            // Then, for each ${...} expression, analyze its internal structure
            dollarExpressions.forEach(expr => {
                const analysisResult = analyzeExpressionStructure(expr);
                expressions.push(...analysisResult);
            });

            // Sort by nesting level (deepest first for dependency order)
            expressions.sort((a, b) => (b.nestingLevel || 0) - (a.nestingLevel || 0));

            console.log(`📋 Found ${expressions.length} nested expressions:`, expressions);
            return expressions;
        }

        // Find all ${...} expressions with proper balanced parsing
        function findBalancedDollarExpressions(content) {
            console.log("🔍 Starting balanced parsing for:", content);
            const expressions = [];
            let pos = 0;

            while (pos < content.length) {
                // Find the start of an expression
                const startPos = content.indexOf('${', pos);
                if (startPos === -1) break;

                console.log("Found ${ at position", startPos);

                // Find the matching closing brace using balanced parsing
                let braceCount = 0; // Count braces inside the expression
                let endPos = startPos + 2; // Start after ${
                let inString = false;
                let stringChar = null;

                while (endPos < content.length) {
                    const char = content[endPos];

                    if (inString) {
                        if (char === stringChar && content[endPos - 1] !== '\\') {
                            inString = false;
                            stringChar = null;
                        }
                    } else {
                        if (char === '"' || char === "'") {
                            inString = true;
                            stringChar = char;
                        } else if (char === '{') {
                            braceCount++;
                            console.log("Opening brace at", endPos, "count:", braceCount);
                        } else if (char === '}') {
                            if (braceCount === 0) {
                                // This is the closing brace for our ${
                                const fullMatch = content.substring(startPos, endPos + 1);
                                const innerExpression = content.substring(startPos + 2, endPos);

                                console.log("Found complete expression:", fullMatch);

                                expressions.push({
                                    fullMatch: fullMatch,
                                    innerExpression: innerExpression,
                                    startIndex: startPos,
                                    endIndex: endPos,
                                    nestingLevel: 1
                                });
                                break;
                            } else {
                                braceCount--;
                                console.log("Closing brace at", endPos, "count:", braceCount);
                            }
                        }
                    }
                    endPos++;
                }

                if (endPos >= content.length && braceCount >= 0) {
                    // Reached end without finding closing brace
                    console.warn("Unmatched opening brace at position", startPos);
                    break;
                }

                pos = endPos + 1;
            }

            console.log("Balanced parsing complete, found", expressions.length, "expressions");
            return expressions;
        }

        // 🚨 ARCHITECTURAL MIGRATION: analyzeExpressionStructure moved to profiler_form.php
        // This function has been MIGRATED to profiler_form.php as the single source of truth
        // for expression structure analysis. The merged implementation combines the sophisticated
        // logic from this edit.php version with proper data format compatibility.
        // 
        // 🏗️ ARCHITECTURAL RULE: ALL expression analysis functions belong in profiler_form.php
        // 🚫 DO NOT re-implement this function here - it will override the profiler_form.php version
        // due to JavaScript scope sharing, causing conflicts and breaking sub-expression detection.
        //
        // ✅ CORRECT PATTERN:
        //   - profiler_form.php = Analysis functions (analyzeExpressionStructure, extractFunctionComponentsMerged, etc.)
        //   - edit.php = Display functions (formatErrorMessage, UI components, etc.)
        //
        // 📍 Related functions also in profiler_form.php:
        //   - analyzeExpressionSyntax() - error type detection
        //   - extractFunctionComponentsMerged() - function parsing
        //   - extractTernaryComponentsMerged() - conditional parsing
        //   - getUserFriendlyDescription() - user-friendly error messages

        // Extract function name and arguments with balanced parentheses parsing
        function extractFunctionComponents(expression) {
            const components = {
                functionName: '',
                arguments: [],
                isValid: false
            };

            const openParenPos = expression.indexOf('(');
            if (openParenPos === -1) return components;

            components.functionName = expression.substring(0, openParenPos).trim();

            // Find matching closing parenthesis
            let parenCount = 0;
            let pos = openParenPos;
            let closeParenPos = -1;
            let inString = false;
            let stringChar = null;

            while (pos < expression.length) {
                const char = expression[pos];

                if (inString) {
                    if (char === stringChar && expression[pos - 1] !== '\\') {
                        inString = false;
                        stringChar = null;
                    }
                } else {
                    if (char === '"' || char === "'") {
                        inString = true;
                        stringChar = char;
                    } else if (char === '(') {
                        parenCount++;
                    } else if (char === ')') {
                        parenCount--;
                        if (parenCount === 0) {
                            closeParenPos = pos;
                            break;
                        }
                    }
                }
                pos++;
            }

            if (closeParenPos === -1) return components;

            // Extract arguments
            const argsString = expression.substring(openParenPos + 1, closeParenPos);
            const args = parseArgumentList(argsString);

            components.arguments = args;
            components.isValid = true;

            return components;
        }

        // Parse function arguments, handling nested expressions and quoted strings
        function parseArgumentList(argsString) {
            if (!argsString.trim()) return [];

            const arguments = [];
            let pos = 0;
            let currentArg = '';
            let parenCount = 0;
            let braceCount = 0;
            let inString = false;
            let stringChar = null;
            let argStartPos = 0;

            while (pos <= argsString.length) {
                const char = pos < argsString.length ? argsString[pos] : ','; // Treat end as comma

                if (inString) {
                    if (char === stringChar && argsString[pos - 1] !== '\\') {
                        inString = false;
                        stringChar = null;
                    }
                    currentArg += char;
                } else {
                    if (char === '"' || char === "'") {
                        inString = true;
                        stringChar = char;
                        currentArg += char;
                    } else if (char === '(') {
                        parenCount++;
                        currentArg += char;
                    } else if (char === ')') {
                        parenCount--;
                        currentArg += char;
                    } else if (char === '{') {
                        braceCount++;
                        currentArg += char;
                    } else if (char === '}') {
                        braceCount--;
                        currentArg += char;
                    } else if (char === ',' && parenCount === 0 && braceCount === 0) {
                        // End of argument
                        const trimmedArg = currentArg.trim();
                        if (trimmedArg) {
                            arguments.push({
                                content: trimmedArg,
                                startPos: argStartPos,
                                endPos: pos - 1,
                                isComplex: trimmedArg.includes('${') || trimmedArg.includes('(') || trimmedArg.includes('?')
                            });
                        }
                        currentArg = '';
                        argStartPos = pos + 1;
                    } else {
                        currentArg += char;
                    }
                }
                pos++;
            }

            return arguments;
        }

        // Extract ternary conditional components (condition ? true : false)
        function extractTernaryComponents(expression) {
            const components = {
                condition: '',
                trueValue: '',
                falseValue: '',
                isValid: false
            };

            let questionPos = -1;
            let colonPos = -1;
            let parenCount = 0;
            let braceCount = 0;
            let inString = false;
            let stringChar = null;

            // Find the main ? and : operators (not inside nested expressions)
            for (let pos = 0; pos < expression.length; pos++) {
                const char = expression[pos];

                if (inString) {
                    if (char === stringChar && expression[pos - 1] !== '\\') {
                        inString = false;
                        stringChar = null;
                    }
                } else {
                    if (char === '"' || char === "'") {
                        inString = true;
                        stringChar = char;
                    } else if (char === '(') {
                        parenCount++;
                    } else if (char === ')') {
                        parenCount--;
                    } else if (char === '{') {
                        braceCount++;
                    } else if (char === '}') {
                        braceCount--;
                    } else if (char === '?' && parenCount === 0 && braceCount === 0 && questionPos === -1) {
                        questionPos = pos;
                    } else if (char === ':' && parenCount === 0 && braceCount === 0 && questionPos !== -1 && colonPos === -1) {
                        colonPos = pos;
                        break;
                    }
                }
            }

            if (questionPos !== -1 && colonPos !== -1) {
                components.condition = expression.substring(0, questionPos).trim();
                components.trueValue = expression.substring(questionPos + 1, colonPos).trim();
                components.falseValue = expression.substring(colonPos + 1).trim();
                components.isValid = true;
            }

            return components;
        }

        // ============================================================================
        // Progressive Debugging System - Phase 1: Core Controller Functions
        // ============================================================================
        // Provides automated expression analysis and step-by-step debugging workflow
        // Integrates with existing expression analysis infrastructure in profiler_form.php
        // ============================================================================

        // Main progressive debugging controller
        function startProgressiveDebugging(content, templateData) {
            console.log("🚀 Starting progressive debugging session...");

            // Find all root expressions in content using existing profiler_form.php function
            const rootExpressions = findBalancedExpressions(content);
            console.log(`📋 Found ${rootExpressions.length} root expressions to debug`);

            // Build progressive debug queue with dependency analysis
            const debugQueue = buildProgressiveDebugQueue(rootExpressions, templateData);
            console.log(`🎯 Built debug queue with ${debugQueue.length} items`);

            if (debugQueue.length === 0) {
                console.log("✅ No expressions need debugging!");
                return;
            }

            // Initialize progressive debugging state
            window.progressiveDebugState = {
                originalContent: content,
                currentContent: content,
                templateData: templateData,
                debugQueue: debugQueue,
                currentIndex: 0,
                successCount: 0,
                isActive: true
            };

            // Start debugging the first expression
            processNextDebugItem();
        }

        // Build ordered debug queue with dependency analysis
        function buildProgressiveDebugQueue(rootExpressions, templateData) {
            const debugQueue = [];

            // Set up evaluation context using existing infrastructure
            const originalFields = window.fields;
            const testFields = {};
            for (const key in templateData) {
                if (typeof templateData[key] !== 'object') {
                    testFields[key] = {
                        value: templateData[key]
                    };
                }
            }
            window.fields = testFields;

            // Test each root expression and build sub-expression analysis
            for (const rootExpr of rootExpressions) {
                try {
                    // Try to evaluate the expression
                    eval(rootExpr.innerExpression);
                    console.log(`✅ Expression "${rootExpr.innerExpression}" evaluates successfully`);
                } catch (error) {
                    console.log(`❌ Expression "${rootExpr.innerExpression}" failed: ${error.message}`);

                    // Use existing Phase 3 analysis from profiler_form.php
                    const subExpressionAnalysis = analyzeExpressionForProgressive(rootExpr, templateData);

                    debugQueue.push({
                        rootExpression: rootExpr,
                        subExpressions: subExpressionAnalysis.subExpressions,
                        currentSubIndex: 0,
                        error: error,
                        isCompleted: false
                    });
                }
            }

            // Restore original fields
            window.fields = originalFields;
            return debugQueue;
        }

        // Analyze expression for progressive debugging (dependency-ordered sub-expressions)
        function analyzeExpressionForProgressive(rootExpression, templateData) {
            console.log(`🔍 Analyzing expression for progressive debugging: "${rootExpression.innerExpression}"`);

            // Use existing Phase 3 tree analysis from profiler_form.php
            const expressionTree = createExpressionTree(rootExpression.innerExpression);

            // Extract all evaluable sub-expressions in dependency order
            const subExpressions = extractDependencyOrderedSubExpressions(expressionTree, rootExpression.innerExpression);

            console.log(`📊 Found ${subExpressions.length} sub-expressions in dependency order`);

            return {
                subExpressions: subExpressions,
                hasSubExpressions: subExpressions.length > 0,
                analysisType: 'progressive'
            };
        }

        // Extract sub-expressions in dependency order (deepest first)
        function extractDependencyOrderedSubExpressions(tree, originalExpression) {
            const subExpressions = [];

            // Recursive function to collect sub-expressions by depth (deepest first)
            function collectByDepth(node, depth = 0) {
                const items = [];

                // Add this node if it's evaluable
                if (node.type === 'parentheses' || (node.type === 'token' && node.expression.length > 1)) {
                    items.push({
                        expression: node.expression,
                        fullExpression: node.fullExpression || node.expression,
                        startPos: node.startPos,
                        endPos: node.endPos,
                        depth: depth,
                        type: node.type,
                        dependencies: []
                    });
                }

                // Recursively collect from children
                if (node.children) {
                    for (const child of node.children) {
                        items.push(...collectByDepth(child, depth + 1));
                    }
                }

                return items;
            }

            const allItems = collectByDepth(tree);

            // Sort by depth (deepest first) then by position
            allItems.sort((a, b) => {
                if (a.depth !== b.depth) {
                    return b.depth - a.depth; // Deeper items first
                }
                return a.startPos - b.startPos; // Then by position
            });

            // Filter to only include actually testable expressions
            const testableExpressions = allItems.filter(item => {
                // Skip simple tokens that are just field names or simple values
                if (item.type === 'token') {
                    const expr = item.expression.trim();
                    // Skip simple field names, numbers, or quoted strings
                    if (/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(expr) ||
                        /^[\d.]+$/.test(expr) ||
                        /^["'][^"']*["']$/.test(expr)) {
                        return false;
                    }
                }
                return true;
            });

            // Add the root expression as the final item
            testableExpressions.push({
                expression: originalExpression,
                fullExpression: originalExpression,
                startPos: 0,
                endPos: originalExpression.length - 1,
                depth: 0,
                type: 'root',
                dependencies: testableExpressions.map(item => item.expression)
            });

            return testableExpressions;
        }

        // Process next item in debug queue
        function processNextDebugItem() {
            const state = window.progressiveDebugState;
            if (!state || !state.isActive || state.currentIndex >= state.debugQueue.length) {
                completeProgressiveDebugging();
                return;
            }

            const currentItem = state.debugQueue[state.currentIndex];
            const currentSubExpression = currentItem.subExpressions[currentItem.currentSubIndex];

            console.log(`🎯 Processing debug item ${state.currentIndex + 1}/${state.debugQueue.length}, sub-expression ${currentItem.currentSubIndex + 1}/${currentItem.subExpressions.length}`);

            // Update the progressive debug UI
            updateProgressiveDebugUI(currentItem, currentSubExpression);
        }

        // Update progressive debug UI with current expression
        function updateProgressiveDebugUI(debugItem, subExpression) {
            const outputPane = document.querySelector('.template-output-content');
            const errorPane = document.querySelector('.error-description-content');
            const codeEditor = document.querySelector('.code-editor-content textarea');

            if (!outputPane || !errorPane || !codeEditor) {
                console.error("Progressive debug UI elements not found");
                return;
            }

            // Highlight the current root expression in output pane
            const highlightedContent = highlightCurrentExpression(
                window.progressiveDebugState.currentContent,
                debugItem.rootExpression
            );
            outputPane.innerHTML = `<pre style="white-space: pre-wrap; font-family: monospace;">${highlightedContent}</pre>`;

            // Update error description with context
            const progressInfo = `Expression ${window.progressiveDebugState.currentIndex + 1} of ${window.progressiveDebugState.debugQueue.length}`;
            const subProgressInfo = `Sub-expression ${debugItem.currentSubIndex + 1} of ${debugItem.subExpressions.length}`;

            errorPane.innerHTML = `
                <div style="background: #e7f3ff; padding: 12px; border-radius: 6px; margin-bottom: 12px;">
                    <div style="font-weight: bold; color: #0066cc; margin-bottom: 8px;">🔧 Progressive Debugging</div>
                    <div style="font-size: 0.9em; color: #333;">
                        <div>${progressInfo}</div>
                        <div>${subProgressInfo}</div>
                    </div>
                </div>
                <div style="margin-bottom: 12px;">
                    <strong>Current sub-expression:</strong><br>
                    <code style="background: #f8f9fa; padding: 4px 8px; border-radius: 4px; display: inline-block; margin-top: 4px;">${subExpression.expression}</code>
                </div>
                <div style="margin-bottom: 12px;">
                    <strong>Instructions:</strong><br>
                    Edit the expression above in the code editor, then click "Test Expression" to validate your fix.
                </div>
            `;

            // Set the current sub-expression in the code editor
            codeEditor.value = subExpression.expression;
            codeEditor.focus();

            // Add test expression buttons if not present
            addTestExpressionButton();
        }

        // Add Test Expression button to debug interface
        function addTestExpressionButton() {
            // Check if buttons already exist
            const existingTestBtn = document.getElementById('testExpressionBtn');
            if (existingTestBtn) return;

            const codeEditorContainer = document.querySelector('.code-editor-content');
            if (!codeEditorContainer) return;

            // Create button container
            const buttonContainer = document.createElement('div');
            buttonContainer.style.cssText = 'margin-top: 8px; display: flex; gap: 8px;';

            // Test Expression button
            const testBtn = document.createElement('button');
            testBtn.id = 'testExpressionBtn';
            testBtn.className = 'btn btn-primary btn-sm';
            testBtn.innerHTML = '<i class="fas fa-play"></i> Test Expression';
            testBtn.onclick = testCurrentExpression;

            // Skip Expression button
            const skipBtn = document.createElement('button');
            skipBtn.className = 'btn btn-secondary btn-sm';
            skipBtn.innerHTML = '<i class="fas fa-forward"></i> Skip';
            skipBtn.onclick = skipCurrentExpression;

            buttonContainer.appendChild(testBtn);
            buttonContainer.appendChild(skipBtn);
            codeEditorContainer.appendChild(buttonContainer);
        }

        // Test current expression being edited
        function testCurrentExpression() {
            const codeEditor = document.querySelector('.code-editor-content textarea');
            if (!codeEditor) return;

            const editedExpression = codeEditor.value.trim();
            const state = window.progressiveDebugState;
            const currentItem = state.debugQueue[state.currentIndex];

            console.log(`🧪 Testing expression: "${editedExpression}"`);

            try {
                // Set up test environment
                const originalFields = window.fields;
                const testFields = {};
                for (const key in state.templateData) {
                    if (typeof state.templateData[key] !== 'object') {
                        testFields[key] = {
                            value: state.templateData[key]
                        };
                    }
                }
                window.fields = testFields;

                // Test the expression
                const result = eval(editedExpression);
                console.log(`✅ Expression result: ${result}`);

                // Restore fields
                window.fields = originalFields;

                // Expression worked - save it and advance
                currentItem.subExpressions[currentItem.currentSubIndex].fixedExpression = editedExpression;
                showProgressiveSuccess("Expression fixed successfully!");

                setTimeout(() => {
                    advanceToNextSubExpression();
                }, 1000);

            } catch (error) {
                console.log(`❌ Expression failed: ${error.message}`);
                showProgressiveError(`Still has errors: ${error.message}`);
            }
        }

        // Skip current expression and move to next
        function skipCurrentExpression() {
            console.log("⏭️ Skipping current sub-expression");
            advanceToNextSubExpression();
        }

        // Advance to next sub-expression or next root expression
        function advanceToNextSubExpression() {
            const state = window.progressiveDebugState;
            const currentItem = state.debugQueue[state.currentIndex];

            // Move to next sub-expression
            currentItem.currentSubIndex++;

            if (currentItem.currentSubIndex >= currentItem.subExpressions.length) {
                // Completed this root expression - try the complete expression
                const success = tryCompleteRootExpression(currentItem);

                if (success) {
                    // Root expression works - update document and move to next
                    updateDocumentWithFixedExpression(currentItem);
                    showProgressiveSuccess("Root expression completed successfully!");
                    state.currentIndex++;
                    setTimeout(() => {
                        processNextDebugItem();
                    }, 1500);
                } else {
                    // Root expression still has issues - restart sub-expression analysis
                    showProgressiveError("Root expression still has issues. Restarting sub-expression analysis.");
                    currentItem.currentSubIndex = 0;
                    setTimeout(() => {
                        processNextDebugItem();
                    }, 1500);
                }
            } else {
                // Move to next sub-expression
                processNextDebugItem();
            }
        }

        // Complete progressive debugging
        function completeProgressiveDebugging() {
            const state = window.progressiveDebugState;
            if (!state) return;

            console.log("🎉 Progressive debugging complete!");

            showProgressiveSuccess(`Debugging complete! Fixed ${state.successCount} expressions.`);

            // Clean up progressive debug state
            window.progressiveDebugState = null;

            // Remove test buttons
            const testBtn = document.getElementById('testExpressionBtn');
            if (testBtn) testBtn.remove();

            const skipBtn = document.querySelector('button[onclick="skipCurrentExpression"]');
            if (skipBtn) skipBtn.remove();
        }

        // Live validation system for expression testing
        let validationTimeout = null;
        let lastValidationResult = null;

        function setupLiveValidation(textarea, currentError) {
            // Clear any existing validation
            cleanupLiveValidation(textarea);

            // Create validation feedback element
            let feedbackEl = document.getElementById('expressionFeedback');
            if (!feedbackEl) {
                feedbackEl = document.createElement('div');
                feedbackEl.id = 'expressionFeedback';
                feedbackEl.style.cssText = `
                    margin-top: 8px;
                    padding: 8px 12px;
                    border-radius: 4px;
                    font-size: 0.9em;
                    font-family: 'SFMono-Regular', Consolas, monospace;
                    transition: all 0.3s ease;
                    display: none;
                `;
                textarea.parentNode.insertBefore(feedbackEl, textarea.nextSibling);
            }

            // Add input listener with debouncing for validation AND re-analysis
            const validateExpression = () => {
                clearTimeout(validationTimeout);
                validationTimeout = setTimeout(() => {
                    const rawUserInput = textarea.value.trim();
                    const isProgressiveMode = currentError.progressiveState && currentError.progressiveState.isActive;

                    // CRITICAL: Check for braces in sub-expression editing mode
                    if (isProgressiveMode && (rawUserInput.includes('{') || rawUserInput.includes('}'))) {
                        feedbackEl.style.display = 'block';
                        feedbackEl.style.background = '#f8d7da';
                        feedbackEl.style.border = '1px solid #f5c6cb';
                        feedbackEl.style.color = '#721c24';
                        feedbackEl.innerHTML = `<i class="fas fa-exclamation-triangle"></i> <strong>Template Syntax Error:</strong> Braces { } may not contain other braces { }<br>
                            <small style="color: #666;">💡 In sub-expression mode, enter only the inner expression - braces are handled automatically</small>`;

                        lastValidationResult = {
                            success: false,
                            error: "Nested braces not allowed in sub-expressions"
                        };

                        // Track validation state for success detection
                        previousValidationState = false;

                        // Disable apply button
                        const applyButton = document.getElementById('applyFixButton');
                        if (applyButton) {
                            applyButton.disabled = true;
                            applyButton.style.opacity = '0.6';
                            applyButton.style.cursor = 'not-allowed';
                        }
                        return;
                    }

                    // CRITICAL: Check for deprecated ${...} syntax
                    if (rawUserInput.includes('${')) {
                        feedbackEl.style.display = 'block';
                        feedbackEl.style.background = '#f8d7da';
                        feedbackEl.style.border = '1px solid #f5c6cb';
                        feedbackEl.style.color = '#721c24';
                        feedbackEl.innerHTML = `<i class="fas fa-exclamation-triangle"></i> <strong>Syntax Error:</strong> Use {expression} not \${expression}<br>
                            <small style="color: #666;">💡 The template syntax has been simplified - use curly braces without the dollar sign</small>`;

                        lastValidationResult = {
                            success: false,
                            error: "Deprecated ${} syntax - use {} instead"
                        };

                        // Track validation state for success detection
                        previousValidationState = false;

                        // Disable apply button
                        const applyButton = document.getElementById('applyFixButton');
                        if (applyButton) {
                            applyButton.disabled = true;
                            applyButton.style.opacity = '0.6';
                            applyButton.style.cursor = 'not-allowed';
                        }
                        return;
                    }

                    // Smart validation approach: ALWAYS wrap sub-expressions for evaluation
                    let expressionToTest = rawUserInput;
                    let validationStrategy = 'raw';

                    if (isProgressiveMode && rawUserInput) {
                        // In progressive mode, ALWAYS wrap the user input for evaluation
                        // Users see just the inner expression, but evaluation needs the braces
                        expressionToTest = '{' + rawUserInput + '}';
                        validationStrategy = 'sub-expression';
                        console.log("🎯 Sub-expression mode: wrapping for evaluation:", expressionToTest);
                        console.log("🎯 User sees:", rawUserInput);
                    }

                    // 🔄 TRIGGER RE-ANALYSIS if in progressive mode and expression changed significantly
                    if (isProgressiveMode && rawUserInput !== (currentError.originalUserInput || '')) {
                        console.log("🔄 Expression changed in progressive mode - scheduling re-analysis");
                        currentError.originalUserInput = rawUserInput; // Track original user input

                        scheduleExpressionReAnalysis(currentError, rawUserInput, (error, updatedError) => {
                            if (!error && updatedError && updatedError.reAnalyzed) {
                                console.log("✅ Re-analysis complete - updating progressive mode");
                                // Update current error with new sub-expressions
                                Object.assign(currentError, updatedError);

                                // Reset navigation to first sub-expression if structure changed
                                if (currentError.progressiveState) {
                                    currentError.progressiveState.currentSubIndex = 0;
                                    currentError.progressiveState.totalSubs = currentError.subExpressions.length;

                                    // Update UI to reflect new structure
                                    updateCurrentSubExpression(currentError, 0);
                                    updateNavigationButtonStates(currentError);
                                }
                            }
                        });
                    }

                    // Pass validation strategy info to testExpressionLive
                    testExpressionLive(expressionToTest, feedbackEl, currentError, textarea, {
                        strategy: validationStrategy,
                        rawInput: rawUserInput
                    });
                }, 500); // 500ms debounce for both validation and re-analysis
            };

            textarea.addEventListener('input', validateExpression);
            textarea.addEventListener('paste', validateExpression);

            // Store cleanup function on the textarea
            textarea._cleanupValidation = () => {
                clearTimeout(validationTimeout);
                textarea.removeEventListener('input', validateExpression);
                textarea.removeEventListener('paste', validateExpression);
                if (feedbackEl && feedbackEl.parentNode) {
                    feedbackEl.parentNode.removeChild(feedbackEl);
                }
            };
        }

        function cleanupLiveValidation(textarea) {
            if (textarea && textarea._cleanupValidation) {
                textarea._cleanupValidation();
                delete textarea._cleanupValidation;
            }
            clearTimeout(validationTimeout);
        }

        // Highlight error position in textarea using cursor selection
        function highlightErrorInTextarea(textarea, errorPosition, originalError) {
            if (!textarea || errorPosition < 0) {
                // Clear any existing highlighting
                if (textarea) {
                    textarea.style.boxShadow = '';
                }
                return;
            }

            try {
                const textContent = textarea.value;
                let actualPosition = errorPosition;

                // If in progressive mode, adjust position since textarea might not include ${} wrapper
                const isProgressiveMode = originalError && originalError.progressiveState && originalError.progressiveState.isActive;
                if (isProgressiveMode && textContent && !textContent.startsWith('${')) {
                    // The error position is relative to the full ${...} expression,
                    // but the textarea only contains the inner content
                    // Adjust position by subtracting the '${' offset
                    actualPosition = Math.max(0, errorPosition - 2);
                }

                // Ensure position is within textarea bounds
                actualPosition = Math.min(actualPosition, textContent.length);

                // Set cursor/selection to highlight the error character
                textarea.focus();

                // Highlight a small range around the error for visibility
                const highlightStart = actualPosition;
                const highlightEnd = Math.min(actualPosition + 1, textContent.length);

                // Set selection to highlight the problematic character
                textarea.setSelectionRange(highlightStart, highlightEnd);

                // Add visual emphasis to the textarea border
                textarea.style.boxShadow = '0 0 0 2px rgba(220, 53, 69, 0.5)';

                // Clear the highlighting after a few seconds to not be too intrusive
                setTimeout(() => {
                    if (textarea) {
                        textarea.style.boxShadow = '';
                    }
                }, 3000);

                console.log(`🎯 Highlighted error at position ${actualPosition} in textarea`);

            } catch (e) {
                console.error('Error highlighting position in textarea:', e);
            }
        }

        // 🔀 ISOLATED LIVE VALIDATION: Use unified evaluation system from profiler_form.php
        // 
        // ⚠️  ARCHITECTURAL CAVEAT - READ BEFORE MODIFYING ⚠️
        // 
        // This function MUST use the centralized evaluation system from profiler_form.php.
        // DO NOT implement separate evaluation logic here - it will lack:
        //   - Profile field context (yr_assn, state_abbr, etc.)
        //   - Template functions (yearsSince, numberToWords, etc.) 
        //   - Symfony evaluation with proper error messages
        //   - Unified error handling and validation
        // 
        // ALL template expression evaluation should go through:
        //   ✅ evaluateExpression() - main unified evaluator in profiler_form.php
        //   ✅ evalExpressions() - batch evaluator in profiler_form.php  
        //   ❌ eval() - lacks context and functions
        //   ❌ Custom parsing - duplicates existing logic
        // 
        // Remember: profiler_form.php is the main entry point that loads all other files
        // and provides the shared JavaScript scope where evaluation functions are defined.
        //
        async function evaluateExpressionForLiveValidation(expression) {
            try {
                console.log("🔍 LIVE VALIDATION DEBUG: Starting evaluation");
                console.log("🔍 Input expression:", expression);
                console.log("🔍 typeof evaluateExpression:", typeof evaluateExpression);
                console.log("🔍 evaluateExpression function available:", typeof evaluateExpression === 'function');

                // Clean the expression - ensure it has proper wrapper
                let wrappedExpression = expression.trim();
                if (!wrappedExpression.startsWith('{')) {
                    wrappedExpression = `{${wrappedExpression}}`;
                }

                console.log("🔍 Wrapped expression:", wrappedExpression);

                // Use the same unified evaluation system from profiler_form.php
                if (typeof evaluateExpression === 'function') {
                    console.log("🔍 Using evaluateExpression function from profiler_form.php");

                    // Get the current template data (same as used in template testing)
                    let templateData;
                    if (selectedTemplateProfile) {
                        // Extract only the actual values from selectedTemplateProfile, not the metadata objects
                        templateData = {};
                        for (const key in selectedTemplateProfile) {
                            if (selectedTemplateProfile.hasOwnProperty(key)) {
                                const fieldData = selectedTemplateProfile[key];
                                // Extract just the value from field objects
                                if (fieldData && typeof fieldData === 'object' && fieldData.hasOwnProperty('value')) {
                                    templateData[key] = fieldData.value;
                                } else if (typeof fieldData === 'string' || typeof fieldData === 'number' || typeof fieldData === 'boolean') {
                                    templateData[key] = fieldData;
                                }
                                // Skip complex objects and functions that aren't field values
                            }
                        }
                        console.log("🔍 Using selectedTemplateProfile - extracted values:", Object.keys(templateData));
                    } else {
                        // Use default sample data
                        templateData = {
                            formal_name: "Sample HOA Community Association",
                            assn_name: "Sample HOA",
                            has_manager: "yes",
                            state: "California",
                            city: "San Francisco",
                            docs_abbrev: "SHOA",
                            docs_name: "Sample HOA Documents",
                            mg_reference: "Sample Management",
                            yr_assn: "2005", // Add missing field
                            state_abbr: "CA" // Add missing field
                        };
                        console.log("🔍 Using default templateData:", Object.keys(templateData));
                    }

                    console.log("🔍 Template data yr_assn value:", templateData.yr_assn);
                    console.log("🔍 About to call evaluateExpression...");

                    // Call evaluateExpression with proper parameters
                    const result = await evaluateExpression(wrappedExpression, templateData);
                    console.log("🔍 evaluateExpression returned:", result);
                    console.log("🔍 Result success:", result?.success);
                    console.log("🔍 Result error:", result?.error);
                    console.log("🔍 Result value:", result?.value);

                    if (result && result.success) {
                        console.log("🔍 RETURNING SUCCESS:", result.value);
                        return result.value || "";
                    } else {
                        console.log("🔍 RETURNING ERROR:", result?.error);
                        return `[LIVE_ERROR: ${result?.error || 'Evaluation failed'}]`;
                    }
                } else {
                    console.log("🔍 evaluateExpression function not available, using fallback");
                    console.log("🔍 Available functions:", Object.keys(window).filter(key => typeof window[key] === 'function' && key.includes('eval')));

                    // Fallback: try simple field lookup
                    const cleanExpression = expression.replace(/[{}]/g, '').trim();
                    const fieldMatch = cleanExpression.match(/^[a-z_]+$/);
                    if (fieldMatch && window.fields && window.fields[fieldMatch[0]]) {
                        console.log("🔍 Using simple field lookup for:", fieldMatch[0]);
                        return window.fields[fieldMatch[0]].value || "";
                    }

                    console.log("🔍 RETURNING FALLBACK ERROR");
                    return `[LIVE_ERROR: Evaluation system not available]`;
                }

            } catch (e) {
                console.log("🔍 LIVE VALIDATION EXCEPTION:", e);
                console.log("🔍 Exception message:", e.message);
                console.log("🔍 Exception stack:", e.stack);
                return `[LIVE_ERROR: ${e.message}]`;
            }
        }

        // Success detection system - track transitions from error to success
        let previousValidationState = null;
        let successAnimationTimeout = null;
        let fadeAnimationTimeout = null;

        // Success animation function
        function showSuccessAnimation(feedbackEl, originalError) {
            console.log("🎉 Showing success animation");

            // Clear any existing timeouts
            if (successAnimationTimeout) clearTimeout(successAnimationTimeout);
            if (fadeAnimationTimeout) clearTimeout(fadeAnimationTimeout);

            // Create the success checkmark animation
            const originalBackground = feedbackEl.style.background;
            const originalBorder = feedbackEl.style.border;
            const originalColor = feedbackEl.style.color;
            const originalContent = feedbackEl.innerHTML;

            // Show animated green checkmark
            feedbackEl.style.background = 'linear-gradient(90deg, #d4edda, #c3e6cb)';
            feedbackEl.style.border = '2px solid #28a745';
            feedbackEl.style.color = '#155724';
            feedbackEl.style.transition = 'all 0.3s ease-in-out';
            feedbackEl.innerHTML = `
                <div style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                    <div style="font-size: 1.5em; animation: checkmark-bounce 0.6s ease-in-out;">✓</div>
                    <div><strong>Success!</strong> Sub-expression fixed</div>
                </div>
            `;

            // Add bounce animation styles if not already present
            if (!document.getElementById('successAnimationStyles')) {
                const style = document.createElement('style');
                style.id = 'successAnimationStyles';
                style.textContent = `
                    @keyframes checkmark-bounce {
                        0% { transform: scale(0) rotate(-45deg); opacity: 0; }
                        50% { transform: scale(1.3) rotate(-45deg); opacity: 1; }
                        100% { transform: scale(1) rotate(0deg); opacity: 1; }
                    }
                    @keyframes fade-out {
                        0% { opacity: 1; transform: scale(1); }
                        100% { opacity: 0.7; transform: scale(0.95); }
                    }
                `;
                document.head.appendChild(style);
            }

            // Start fade at 1 second
            fadeAnimationTimeout = setTimeout(() => {
                feedbackEl.style.animation = 'fade-out 0.5s ease-out forwards';
                console.log("🔄 Starting success fade animation");
            }, 1000);

            // Complete animation and auto-advance at 1.5 seconds
            successAnimationTimeout = setTimeout(() => {
                console.log("✅ Success animation complete, triggering auto-advancement");

                // Reset to normal state
                feedbackEl.style.background = originalBackground;
                feedbackEl.style.border = originalBorder;
                feedbackEl.style.color = originalColor;
                feedbackEl.style.transition = '';
                feedbackEl.style.animation = '';
                feedbackEl.innerHTML = originalContent;

                // Trigger auto-advancement if we're in progressive mode
                if (originalError?.progressiveState?.isActive) {
                    autoAdvanceToNextSubExpression(originalError);
                }
            }, 1500);
        }

        // Auto-advancement function
        function autoAdvanceToNextSubExpression(errorObj) {
            if (!errorObj?.progressiveState?.isActive) return;

            const currentIndex = errorObj.progressiveState.currentSubIndex || 0;

            // Count remaining unfixed sub-expressions
            const unfixedSubs = errorObj.subExpressions.filter(sub => !sub.isFixed);
            const totalUnfixed = unfixedSubs.length;

            console.log(`🚀 Auto-advancing from current index ${currentIndex}, ${totalUnfixed} unfixed remaining`);

            // Find the next unfixed sub-expression
            let nextUnfixedIndex = -1;
            for (let i = currentIndex + 1; i < errorObj.subExpressions.length; i++) {
                if (!errorObj.subExpressions[i].isFixed) {
                    nextUnfixedIndex = i;
                    break;
                }
            }

            if (nextUnfixedIndex !== -1) {
                // Check dependencies before advancing
                if (canAdvanceToNextSubExpression(errorObj)) {
                    console.log(`✅ Auto-advancing to sub-expression at index ${nextUnfixedIndex}`);

                    // Update the progressive state to point to the next unfixed sub-expression
                    errorObj.progressiveState.currentSubIndex = nextUnfixedIndex;
                    errorObj.progressiveState.totalSubs = totalUnfixed;

                    updateCurrentSubExpression(errorObj, nextUnfixedIndex);
                    updateNavigationButtonStates(errorObj);

                    // Focus the textarea for immediate editing
                    const textarea = document.getElementById('templateFixTextarea');
                    if (textarea) {
                        setTimeout(() => {
                            textarea.focus();
                            textarea.select();
                        }, 100);
                    }
                } else {
                    console.log(`🚫 Cannot auto-advance to next unfixed sub-expression - dependency block`);
                    // Show user they've completed this sub-expression but can't advance yet
                    showAlert("Sub-expression fixed! Complete the remaining dependencies before advancing.", "Progress Update", "info");
                }
            } else {
                console.log("🎉 All sub-expressions completed!");
                showAlert("Congratulations! All sub-expressions have been fixed.", "Template Debugging Complete", "success");

                // Exit progressive mode since all sub-expressions are fixed
                exitProgressiveMode();
            }
        }

        async function testExpressionLive(expression, feedbackEl, originalError, textarea, validationContext = {}) {
            if (!expression || !feedbackEl) return;

            const strategy = validationContext.strategy || 'raw';
            const rawInput = validationContext.rawInput || expression;

            console.log(`🔍 Live validation using ${strategy} strategy:`, {
                expression,
                rawInput
            });

            try {
                // Show testing state
                feedbackEl.style.display = 'block';
                feedbackEl.style.background = '#fff3cd';
                feedbackEl.style.border = '1px solid #ffeaa7';
                feedbackEl.style.color = '#856404';

                // Show which strategy we're using for transparency
                const strategyLabel = strategy === 'auto-wrapped' ? ' (auto-wrapped)' :
                    strategy === 'user-syntax' ? ' (user syntax)' : '';
                feedbackEl.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Testing expression${strategyLabel}...`;

                // Use the global evalExpressions function from profiler_form.php
                if (typeof evalExpressions === 'function') {
                    // Get the current template data (same as used in template testing)
                    let templateData;
                    if (selectedTemplateProfile) {
                        // Extract only the actual values from selectedTemplateProfile, not the metadata objects
                        templateData = {};
                        for (const key in selectedTemplateProfile) {
                            if (selectedTemplateProfile.hasOwnProperty(key)) {
                                const fieldData = selectedTemplateProfile[key];
                                // Extract just the value from field objects
                                if (fieldData && typeof fieldData === 'object' && fieldData.hasOwnProperty('value')) {
                                    templateData[key] = fieldData.value;
                                } else if (typeof fieldData === 'string' || typeof fieldData === 'number' || typeof fieldData === 'boolean') {
                                    templateData[key] = fieldData;
                                }
                                // Skip complex objects and functions that aren't field values
                            }
                        }
                    } else {
                        // Use default sample data
                        templateData = {
                            formal_name: "Sample HOA Community Association",
                            assn_name: "Sample HOA",
                            has_manager: "yes",
                            state: "California",
                            city: "San Francisco",
                            docs_abbrev: "SHOA",
                            docs_name: "Sample HOA Documents",
                            mg_reference: "Sample Management"
                        };
                    }

                    // The expression should already include ${...} wrapper
                    console.log("Testing expression live:", expression);

                    // Temporarily set up fields object for template validation if using test profile
                    let originalFields = null;
                    if (selectedTemplateProfile) {
                        // Backup original fields
                        originalFields = window.fields;

                        // Create temporary fields object with test profile data
                        window.fields = {};
                        for (const key in selectedTemplateProfile) {
                            if (selectedTemplateProfile.hasOwnProperty(key)) {
                                const fieldData = selectedTemplateProfile[key];
                                // Convert to fields format: fields[key] = { value: ... }
                                if (fieldData && typeof fieldData === 'object' && fieldData.hasOwnProperty('value')) {
                                    window.fields[key] = {
                                        value: fieldData.value
                                    };
                                } else {
                                    window.fields[key] = {
                                        value: fieldData
                                    };
                                }
                            }
                        }
                        console.log("Temporary fields object created for validation:", window.fields);
                    }

                    try {
                        // 🔍 ISOLATED LIVE VALIDATION: Use separate evaluation that doesn't affect global errors
                        const processedText = await evaluateExpressionForLiveValidation(expression);
                        console.log("Live test result:", processedText);

                        // Ensure we have a string for validation checks
                        const processedTextStr = processedText !== null && processedText !== undefined ? String(processedText) : "";

                        // Check if the expression was successfully evaluated
                        // If successful, processedText should not contain error markers like [LIVE_ERROR:
                        // NOTE: Don't check for { in result - valid results may contain curly braces!
                        const hasErrors = processedTextStr.includes('[LIVE_ERROR:');

                        if (!hasErrors) {
                            // Expression was successfully evaluated (no error markers found)
                            feedbackEl.style.background = '#d4edda';
                            feedbackEl.style.border = '1px solid #c3e6cb';
                            feedbackEl.style.color = '#155724';

                            // Show different messages based on validation strategy
                            let successMessage;
                            if (strategy === 'sub-expression') {
                                successMessage = `<i class="fas fa-check-circle"></i> <strong>✓ Valid:</strong> "${processedTextStr}"<br>
                                    <small style="color: #666;">✨ Expression evaluates correctly - braces handled automatically</small>`;
                            } else if (strategy === 'auto-wrapped') {
                                successMessage = `<i class="fas fa-check-circle"></i> <strong>✓ Valid (auto-wrapped):</strong> "${processedTextStr}"<br>
                                    <small style="color: #666;">💡 Try wrapping your input with <code>{...}</code> to match template syntax!</small>`;
                            } else {
                                successMessage = `<i class="fas fa-check-circle"></i> <strong>✓ Valid:</strong> "${processedTextStr}"`;
                            }
                            feedbackEl.innerHTML = successMessage;

                            lastValidationResult = {
                                success: true,
                                value: processedTextStr,
                                strategy: strategy,
                                rawInput: rawInput
                            };

                            // 🎉 SUCCESS DETECTION: Check if this is a transition from error to success
                            const isNewSuccess = previousValidationState === false || previousValidationState === null;
                            if (isNewSuccess && originalError?.progressiveState?.isActive) {
                                console.log("🎉 SUCCESS DETECTED! Triggering success animation...");
                                showSuccessAnimation(feedbackEl, originalError);
                            }
                            previousValidationState = true;

                            // Enable apply button
                            const applyButton = document.getElementById('applyFixButton');
                            if (applyButton) {
                                applyButton.disabled = false;
                                applyButton.style.opacity = '1';
                                applyButton.style.cursor = 'pointer';
                            }
                        } else {
                            // Expression has errors or wasn't evaluated
                            let errorMessage;
                            let errorPosition = -1;

                            if (processedTextStr.includes('[LIVE_ERROR:')) {
                                // Extract error message from processed text
                                const errorMatch = processedTextStr.match(/\[LIVE_ERROR:\s*([^\]]+)\]/);
                                errorMessage = errorMatch && errorMatch[1] ? errorMatch[1] : 'Expression evaluation failed';

                                // Try to extract error position from global genErrors if available
                                if (window.genErrors && window.genErrors.length > 0) {
                                    const latestError = window.genErrors[window.genErrors.length - 1];
                                    if (latestError) {
                                        // latestError is an object, need to get the error message string
                                        const errorText = typeof latestError === 'object' ?
                                            (latestError.enhancedError || latestError.error) : latestError;

                                        if (errorText && typeof errorText === 'string') {
                                            // Try to extract precise error position like we do in template testing
                                            const positionMatch = errorText.match(/Position in expression: <\/span><span class="errorCode">characters (\d+)-(\d+)/);
                                            if (positionMatch) {
                                                errorPosition = parseInt(positionMatch[1]);
                                            }
                                        }
                                    }
                                }
                            } else if (processedTextStr === expression) {
                                // Expression wasn't processed at all
                                errorMessage = 'Expression not recognized or invalid';
                            } else {
                                errorMessage = 'Unknown validation error';
                            }

                            feedbackEl.style.background = '#f8d7da';
                            feedbackEl.style.border = '1px solid #f5c6cb';
                            feedbackEl.style.color = '#721c24';

                            // Enhanced error message with strategy info
                            let errorHTML = `<i class="fas fa-exclamation-triangle"></i> <strong>Error:</strong> ${errorMessage}`;
                            if (errorPosition >= 0) {
                                errorHTML += ` <span style="font-size: 0.8em; color: #dc3545;">(Character ${errorPosition})</span>`;
                            }

                            // Add helpful hints based on strategy
                            if (strategy === 'sub-expression') {
                                errorHTML += `<br><small style="color: #666;">🎯 Sub-expression mode: Focus on the inner logic - braces are handled automatically</small>`;
                            } else if (strategy === 'user-syntax' && !rawInput.includes('{')) {
                                errorHTML += `<br><small style="color: #666;">💡 Template expressions should be wrapped with <code>{...}</code></small>`;
                            } else if (strategy === 'auto-wrapped') {
                                errorHTML += `<br><small style="color: #666;">🔧 Auto-wrapped for testing - original: "${rawInput}"</small>`;
                            }

                            feedbackEl.innerHTML = errorHTML;

                            // 🎯 NEW: Highlight error position in textarea
                            highlightErrorInTextarea(textarea, errorPosition, originalError);

                            lastValidationResult = {
                                success: false,
                                error: errorMessage,
                                errorPosition: errorPosition
                            };

                            // Track validation state for success detection
                            previousValidationState = false;

                            // Disable apply button
                            const applyButton = document.getElementById('applyFixButton');
                            if (applyButton) {
                                applyButton.disabled = true;
                                applyButton.style.opacity = '0.6';
                                applyButton.style.cursor = 'not-allowed';
                            }
                        }

                    } catch (validationError) {
                        console.error("evalExpressions validation error:", validationError);
                        feedbackEl.style.background = '#f8d7da';
                        feedbackEl.style.border = '1px solid #f5c6cb';
                        feedbackEl.style.color = '#721c24';
                        feedbackEl.innerHTML = `<i class="fas fa-exclamation-triangle"></i> <strong>Validation Error:</strong> ${validationError.message}`;

                        lastValidationResult = {
                            success: false,
                            error: validationError.message
                        };

                        // Track validation state for success detection
                        previousValidationState = false;
                    } finally {
                        // Restore original fields object
                        if (originalFields !== null) {
                            window.fields = originalFields;
                            console.log("Restored original fields object");
                        }
                    }
                } else {
                    // Fallback if evalExpressions is not available
                    feedbackEl.style.background = '#f8d7da';
                    feedbackEl.style.border = '1px solid #f5c6cb';
                    feedbackEl.style.color = '#721c24';
                    feedbackEl.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Live validation unavailable';

                    console.warn("evalExpressions function not found - live validation disabled");
                }

            } catch (error) {
                console.error("Live validation error:", error);
                feedbackEl.style.background = '#f8d7da';
                feedbackEl.style.border = '1px solid #f5c6cb';
                feedbackEl.style.color = '#721c24';
                feedbackEl.innerHTML = `<i class="fas fa-exclamation-triangle"></i> <strong>Validation Error:</strong> ${error.message}`;

                lastValidationResult = {
                    success: false,
                    error: error.message
                };
            }
        }

        // Smart Expression Replacement System with Offset Accumulation
        class ExpressionReplacer {
            constructor() {
                this.offsetAccumulator = 0; // Running total of length changes
                this.debugStats = {
                    exactMatches: 0,
                    nearMatches: 0,
                    fullRescans: 0,
                    searchOffsets: []
                };
                console.log("🔧 ExpressionReplacer initialized");
            }

            applyFix(error, newExpression, editor) {
                console.log("🔧 Applying fix with smart position tracking:", {
                    errorId: error.id,
                    originalExpression: error.fullMatch,
                    newExpression: newExpression,
                    recordedPosition: error.startPosition,
                    currentOffset: this.offsetAccumulator
                });

                const content = editor.getValue();
                const adjustedStart = error.startPosition + this.offsetAccumulator;
                const adjustedEnd = error.endPosition + this.offsetAccumulator;

                // Phase 1: Try exact position with offset
                if (adjustedStart >= 0 && adjustedEnd <= content.length) {
                    const actualText = content.substring(adjustedStart, adjustedEnd);

                    if (actualText === error.fullMatch) {
                        console.log("✅ Exact position match with offset");
                        this.debugStats.exactMatches++;
                        return this.replaceAtPosition(content, adjustedStart, adjustedEnd, newExpression, editor, error);
                    }

                    console.log(`❓ Position mismatch. Expected: "${error.fullMatch}", Found: "${actualText}"`);
                }

                // Phase 2: Try nearby search (±20 chars, or whatever we discover works)
                const nearbyPosition = this.searchNearby(content, error.fullMatch, adjustedStart, 20);

                if (nearbyPosition !== null) {
                    const offsetDiff = nearbyPosition - adjustedStart;
                    console.log(`✅ Found expression ${offsetDiff} chars from expected position`);
                    this.debugStats.nearMatches++;
                    this.debugStats.searchOffsets.push(offsetDiff);

                    // Update offset accumulator with the correction
                    this.offsetAccumulator += offsetDiff;

                    const nearbyEnd = nearbyPosition + error.fullMatch.length;
                    return this.replaceAtPosition(content, nearbyPosition, nearbyEnd, newExpression, editor, error);
                }

                // Phase 3: Full rescan (last resort)
                console.warn("⚠️ Falling back to context-based search");
                this.debugStats.fullRescans++;
                return this.contextBasedReplace(content, error, newExpression, editor);
            }

            replaceAtPosition(content, startPos, endPos, newExpression, editor, error) {
                // ✅ FIX: Wrap newExpression with braces since UI shows inner expression only
                // The original error.fullMatch contains {expression}, user edits inner expression
                const wrappedExpression = "{" + newExpression + "}";

                console.log(`🔧 Wrapping expression: "${newExpression}" → "${wrappedExpression}"`);
                console.log(`🔧 Replacing in document: "${error.fullMatch}" → "${wrappedExpression}"`);

                const newContent = content.substring(0, startPos) +
                    wrappedExpression +
                    content.substring(endPos);

                editor.setValue(newContent);

                // Update offset accumulator (use wrappedExpression length for delta)
                const lengthDelta = wrappedExpression.length - error.fullMatch.length;
                this.offsetAccumulator += lengthDelta;

                console.log(`📊 Applied fix. Length delta: ${lengthDelta}, Running offset: ${this.offsetAccumulator}`);
                return true;
            }

            searchNearby(content, target, expectedPos, searchRange) {
                const searchStart = Math.max(0, expectedPos - searchRange);
                const searchEnd = Math.min(content.length, expectedPos + target.length + searchRange);
                const searchRegion = content.substring(searchStart, searchEnd);

                const localIndex = searchRegion.indexOf(target);
                return localIndex !== -1 ? searchStart + localIndex : null;
            }

            contextBasedReplace(content, error, newExpression, editor) {
                // Find expression using context matching
                const contextBefore = error.context?.before?.slice(-20) || ''; // Last 20 chars of before context
                const contextAfter = error.context?.after?.slice(0, 20) || ''; // First 20 chars of after context

                console.log("🔍 Trying context-based search:", {
                    contextBefore: contextBefore,
                    target: error.fullMatch,
                    contextAfter: contextAfter
                });

                const position = this.findWithContext(content, error.fullMatch, contextBefore, contextAfter);
                if (position) {
                    // ✅ FIX: Wrap newExpression with braces since UI shows inner expression only
                    const wrappedExpression = "{" + newExpression + "}";

                    console.log(`🔧 Context-based wrapping: "${newExpression}" → "${wrappedExpression}"`);
                    console.log(`🔧 Context-based replacing: "${error.fullMatch}" → "${wrappedExpression}"`);

                    const newContent = content.substring(0, position.start) +
                        wrappedExpression +
                        content.substring(position.end);
                    editor.setValue(newContent);

                    // Reset offset accumulator since we found exact position
                    const previousOffset = this.offsetAccumulator;
                    this.offsetAccumulator = 0;
                    console.log(`🔄 Offset accumulator reset from ${previousOffset} to 0 after context search`);

                    return true;
                }

                console.error("❌ Could not locate expression even with context search");
                return false;
            }

            findWithContext(content, target, beforeContext, afterContext) {
                if (!beforeContext && !afterContext) {
                    // Simple search if no context
                    const index = content.indexOf(target);
                    return index !== -1 ? {
                        start: index,
                        end: index + target.length
                    } : null;
                }

                // Build search pattern with context
                const escapedBefore = this.escapeRegex(beforeContext);
                const escapedTarget = this.escapeRegex(target);
                const escapedAfter = this.escapeRegex(afterContext);

                const pattern = escapedBefore + escapedTarget + escapedAfter;
                const regex = new RegExp(pattern);
                const match = content.match(regex);

                if (match) {
                    const startPos = match.index + beforeContext.length;
                    return {
                        start: startPos,
                        end: startPos + target.length
                    };
                }

                return null;
            }

            escapeRegex(string) {
                return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            }

            printDebugStats() {
                console.log("📊 ExpressionReplacer Statistics:", this.debugStats);
                if (this.debugStats.searchOffsets.length > 0) {
                    const avgOffset = this.debugStats.searchOffsets.reduce((a, b) => a + b, 0) / this.debugStats.searchOffsets.length;
                    console.log(`📊 Average search offset: ${avgOffset.toFixed(1)} chars`);
                    console.log(`📊 Search offset range: ${Math.min(...this.debugStats.searchOffsets)} to ${Math.max(...this.debugStats.searchOffsets)}`);
                }

                const total = this.debugStats.exactMatches + this.debugStats.nearMatches + this.debugStats.fullRescans;
                if (total > 0) {
                    console.log(`📊 Success rates: Exact: ${(this.debugStats.exactMatches/total*100).toFixed(1)}%, Nearby: ${(this.debugStats.nearMatches/total*100).toFixed(1)}%, Rescan: ${(this.debugStats.fullRescans/total*100).toFixed(1)}%`);
                }
            }

            reset() {
                this.offsetAccumulator = 0;
                this.debugStats = {
                    exactMatches: 0,
                    nearMatches: 0,
                    fullRescans: 0,
                    searchOffsets: []
                };
                console.log("🔄 ExpressionReplacer reset");
            }
        }

        // Global instance of ExpressionReplacer
        window.expressionReplacer = window.expressionReplacer || new ExpressionReplacer();

        // Apply suggested automatic fix from enhanced error analysis
        function applySuggestedFix(errorId) {
            console.log("🔧 Applying suggested fix for error ID:", errorId);

            // ✅ Prevent multiple rapid clicks
            if (window.applySuggestedFixInProgress) {
                console.log("🚫 Apply Suggested Fix already in progress, ignoring duplicate click");
                return;
            }
            window.applySuggestedFixInProgress = true;

            // Reset the flag after a short delay
            setTimeout(() => {
                window.applySuggestedFixInProgress = false;
            }, 1000);

            const uiErrorCollection = window.templateDebugger;
            if (!uiErrorCollection || !uiErrorCollection.errors) {
                console.warn("Cannot apply suggested fix - no error collection available");
                return;
            }

            // Find the error by ID
            const errorIndex = uiErrorCollection.errors.findIndex(err => err.id == errorId);
            if (errorIndex === -1) {
                console.warn("Cannot find error with ID:", errorId);
                return;
            }

            const uiCurrentError = uiErrorCollection.errors[errorIndex];
            if (!uiCurrentError.canAutoFix || !uiCurrentError.suggestedFix) {
                console.warn("Error does not have a valid suggested fix");
                return;
            }

            // ✨ ITERATIVE AUTO-FIX: Use complete repair if available
            let fixToApply;
            let isIterativeFix = false;

            if (uiCurrentError.iterativeAutoFix && uiCurrentError.iterativeAutoFix.available) {
                // Use the complete repair from iterative simulation
                fixToApply = uiCurrentError.iterativeAutoFix.finalExpression;
                isIterativeFix = true;

                console.log(`✨ ITERATIVE AUTO-FIX: Applying complete ${uiCurrentError.iterativeAutoFix.totalSteps}-step repair`);
                console.log(`🔄 Repair sequence: ${uiCurrentError.expression} → ${fixToApply}`);

                // Log the repair steps for debugging
                if (uiCurrentError.iterativeAutoFix.repairSteps) {
                    uiCurrentError.iterativeAutoFix.repairSteps.forEach((step, index) => {
                        console.log(`  Step ${step.step}: ${step.before} → ${step.after} (${step.fix?.type || 'unknown fix'})`);
                    });
                }
            } else {
                // ✅ FIX: Extract fixedExpression from object format
                fixToApply = uiCurrentError.suggestedFix?.fixedExpression || uiCurrentError.suggestedFix;
                console.log(`🔄 Applying single-step fix: "${uiCurrentError.expression}" → "${fixToApply}"`);
            }

            // Apply the fix by updating the textarea with the suggested fix
            const fixTextarea = document.getElementById('fixTextarea');
            if (fixTextarea) {
                fixTextarea.value = fixToApply;

                // ✅ FIX: Use existing live validation logic instead of missing validateExpression function
                // Trigger the existing input event handler to validate the expression
                const inputEvent = new Event('input');
                fixTextarea.dispatchEvent(inputEvent);

                // Auto-apply if validation succeeds (check after a brief delay for async validation)
                setTimeout(() => {
                    // ✅ REMOVED AUTO-APPLY: Let user click Apply Fix button manually
                    // This prevents multiple clicks needed and gives user control

                    // Show success message that fix has been loaded into textarea
                    const successMessage = isIterativeFix ?
                        `✅ Complete ${uiCurrentError.iterativeAutoFix.totalSteps}-step repair loaded - click Apply Fix to apply` :
                        "✅ Suggested fix loaded - click Apply Fix to apply";
                    console.log(successMessage);

                    // ✅ NEW: Disable the Auto-Fix button after clicking
                    const autoFixButton = document.getElementById(`autoFixBtn_${errorId}`);
                    if (autoFixButton) {
                        autoFixButton.disabled = true;
                        autoFixButton.style.background = "#6c757d"; // Gray out disabled button
                        autoFixButton.style.cursor = "not-allowed";
                        autoFixButton.textContent = isIterativeFix ? "Loaded - Apply Below ✓" : "Loaded ✓";
                        console.log("🚫 Auto-Fix button disabled after successful application");
                    }

                }, 100); // Brief delay for validation to complete
            }
        }

        // Apply the fixed expression to the document
        function applyExpressionFix() {
            console.log("🔧 Apply Fix button clicked - applyExpressionFix() called");

            // ✅ Prevent multiple rapid clicks
            if (window.applyFixInProgress) {
                console.log("🚫 Apply Fix already in progress, ignoring duplicate click");
                return;
            }
            window.applyFixInProgress = true;

            // Reset the flag after a short delay
            setTimeout(() => {
                window.applyFixInProgress = false;
            }, 1000);

            const uiErrorCollection = window.templateDebugger;
            if (!uiErrorCollection || !uiErrorCollection.errors || uiErrorCollection.currentIndex === undefined) {
                console.warn("Cannot apply fix - no error collection available");
                return;
            }

            const fixTextarea = document.getElementById('fixTextarea');
            if (!fixTextarea || !lastValidationResult || !lastValidationResult.success) {
                console.warn("Cannot apply fix - no valid expression or validation failed");
                return;
            }

            const uiCurrentError = uiErrorCollection.errors[uiErrorCollection.currentIndex];
            if (!uiCurrentError) {
                console.warn("Cannot apply fix - no current error selected");
                return;
            }

            const newExpression = fixTextarea.value.trim();

            // Check if we're in progressive mode
            const isProgressiveMode = uiCurrentError.progressiveState && uiCurrentError.progressiveState.isActive;

            if (isProgressiveMode && uiCurrentError.subExpressions && uiCurrentError.subExpressions.length > 0) {
                console.log("🔄 Progressive mode: applying sub-expression fix");
                applySubExpressionFix(uiCurrentError, newExpression);
            } else {
                console.log("📝 Standard mode: applying complete expression fix");
                applyCompleteExpressionFix(uiCurrentError, newExpression);
                console.log("🏁 After applyCompleteExpressionFix call");
            }
        }

        // Handle sub-expression fixing in progressive mode
        function applySubExpressionFix(currentError, newInnerExpression) {
            const currentSubIndex = currentError.progressiveState.currentSubIndex;
            const currentSub = currentError.subExpressions[currentSubIndex];

            console.log("🔧 Fixing sub-expression", currentSubIndex + 1, "of", currentError.subExpressions.length);
            console.log("🔧 Old sub-expression:", currentSub.innerExpression);
            console.log("🔧 New inner expression (user input):", newInnerExpression);

            // CRITICAL: In sub-expression mode, user provides inner expression, we wrap with braces
            // Update the sub-expression with the fixed version
            currentSub.innerExpression = newInnerExpression;
            currentSub.fullMatch = "{" + newInnerExpression + "}"; // Use new {...} syntax
            currentSub.isFixed = true;

            console.log("🔧 Constructed full expression:", currentSub.fullMatch);

            // Show progress feedback with success animation and auto-advancement
            const feedbackEl = document.getElementById('expressionFeedback');
            if (feedbackEl && currentError.progressiveState?.isActive) {
                // Trigger success animation which will handle auto-advancement
                console.log("🎉 Triggering success animation for sub-expression fix...");
                showSuccessAnimation(feedbackEl, currentError);
            } else {
                // Fallback to simple feedback if animation system not available
                showFixFeedback(`Sub-expression ${currentSubIndex + 1} fixed! ✅`);
            }

            // Update the remaining count for display purposes
            const remainingCount = currentError.subExpressions.filter(sub => !sub.isFixed).length;
            if (currentError.progressiveState) {
                currentError.progressiveState.totalSubs = remainingCount;
            }

            console.log("🔍 Remaining unfixed sub-expressions:", remainingCount);

            // Note: Navigation advancement is handled by showSuccessAnimation -> autoAdvanceToNextSubExpression
            // This prevents double-navigation conflicts between immediate and delayed advancement
        }

        // Navigate to a specific sub-expression in progressive mode
        function navigateToSubExpression(currentError, subIndex) {
            const fixTextarea = document.getElementById('fixTextarea');
            const status = document.getElementById('progressiveStatus');

            currentError.progressiveState.currentSubIndex = subIndex;
            const currentSub = currentError.subExpressions[subIndex];

            // Update textarea to show current sub-expression (hidden braces strategy)
            if (fixTextarea) {
                // Show only the inner expression without braces for editing
                let displayValue = currentSub.innerExpression || currentSub.fullMatch;
                if (displayValue.startsWith('{') && displayValue.endsWith('}')) {
                    displayValue = displayValue.slice(1, -1);
                }
                fixTextarea.value = displayValue;

                // Count only unfixed sub-expressions for placeholder
                const unfixedSubs = currentError.subExpressions.filter(sub => !sub.isFixed);
                const totalUnfixed = unfixedSubs.length;
                let currentUnfixedPosition = 1;
                for (let i = 0; i <= subIndex && i < currentError.subExpressions.length; i++) {
                    if (!currentError.subExpressions[i].isFixed) {
                        if (i === subIndex) break;
                        currentUnfixedPosition++;
                    }
                }
                fixTextarea.placeholder = "Fix sub-expression " + currentUnfixedPosition + " of " + totalUnfixed;
            }

            // Update status with unfixed counting
            if (status) {
                const unfixedSubs = currentError.subExpressions.filter(sub => !sub.isFixed);
                const totalUnfixed = unfixedSubs.length;
                let currentUnfixedPosition = 1;
                for (let i = 0; i <= subIndex && i < currentError.subExpressions.length; i++) {
                    if (!currentError.subExpressions[i].isFixed) {
                        if (i === subIndex) break;
                        currentUnfixedPosition++;
                    }
                }
                status.textContent = "Step " + currentUnfixedPosition + " of " + totalUnfixed + ": " + currentSub.innerExpression;
            }

            // Update navigation buttons
            updateProgressiveNavigation(currentError);

            // Update highlighting
            updateFixHeaderUI();

            console.log("📍 Now editing sub-expression:", currentSub.fullMatch);
        }

        // Reconstruct the complete expression from fixed sub-expressions
        function reconstructCompleteExpression(currentError) {
            let reconstructed = currentError.expression;

            // Replace each sub-expression with its fixed version (reverse order for proper indexing)
            const sortedSubs = [...currentError.subExpressions].sort((a, b) => b.startPos - a.startPos);

            for (const sub of sortedSubs) {
                if (sub.isFixed) {
                    // Find the original sub-expression in the main expression and replace it
                    const originalFullMatch = sub.originalFullMatch || sub.fullMatch;
                    reconstructed = reconstructed.replace(originalFullMatch, sub.fullMatch);
                }
            }

            console.log("🔨 Reconstructed expression:", reconstructed);

            // Exit progressive mode
            currentError.progressiveState.isActive = false;

            // Show final reconstructed expression in textarea
            const fixTextarea = document.getElementById('fixTextarea');
            if (fixTextarea) {
                fixTextarea.value = "${" + reconstructed + "}";
                fixTextarea.placeholder = "Complete expression - review and apply final fix";
            }

            // Update status
            const status = document.getElementById('progressiveStatus');
            if (status) {
                status.textContent = "✅ All sub-expressions fixed! Review complete expression above.";
            }

            // Hide progressive navigation
            const navigation = document.getElementById('progressiveNavigation');
            if (navigation) {
                navigation.style.display = 'none';
            }

            showFixFeedback("🎉 All sub-expressions fixed! Review the complete expression and apply final fix.");
        }

        // Handle complete expression fixing (non-progressive mode)
        function applyCompleteExpressionFix(currentError, newExpression) {
            // Inner function that does the actual work
            function applyCompleteExpressionFix(currentError, newExpression) {
                console.log("Applying complete expression fix:", {
                    oldExpression: currentError.expression,
                    newExpression: newExpression
                });

                try {
                    // Get the current editor content
                    console.log("🔍 CodeMirror debug:", {
                        templateCodeMirror: window.templateCodeMirror,
                        codeMirrorEditor: window.codeMirrorEditor,
                        theEditor: window.theEditor,
                        hasTemplateCodeMirror: !!window.templateCodeMirror,
                        hasCodeMirrorEditor: !!window.codeMirrorEditor,
                        hasTheEditor: !!window.theEditor,
                        theEditorType: typeof window.theEditor,
                        hasGetCodeMirror: window.theEditor && typeof window.theEditor.getCodeMirror === 'function'
                    });

                    let editor;
                    if (window.theEditor) {
                        // Use Editor.md proper method to get CodeMirror instance
                        if (typeof window.theEditor.getCodeMirror === 'function') {
                            console.log("🎯 Using theEditor.getCodeMirror() - proper Editor.md method");
                            editor = window.theEditor.getCodeMirror();

                            if (editor && typeof editor.getValue === 'function' && typeof editor.setValue === 'function') {
                                console.log("🎯 SUCCESS: Got proper CodeMirror instance via getCodeMirror()");
                            } else {
                                console.error("🚨 getCodeMirror() returned invalid object:", editor);
                                return;
                            }
                        } else {
                            console.log("🔍 getCodeMirror() not available, trying property access");
                            console.log("🔍 theEditor.codeMirror:", window.theEditor.codeMirror);
                            console.log("🔍 theEditor.codeMirror type:", typeof window.theEditor.codeMirror);
                            console.log("🔍 theEditor.codeMirror has getValue:", !!(window.theEditor.codeMirror && window.theEditor.codeMirror.getValue));

                            if (window.theEditor.codeMirror && window.theEditor.codeMirror.getValue) {
                                editor = window.theEditor.codeMirror;
                                console.log("🎯 SUCCESS: Using theEditor.codeMirror");
                            } else if (window.theEditor.editor && window.theEditor.editor.getValue) {
                                editor = window.theEditor.editor;
                                console.log("🎯 Using theEditor.editor fallback");
                            } else if (window.theEditor.cm && window.theEditor.cm.getValue) {
                                editor = window.theEditor.cm;
                                console.log("🎯 Using theEditor.cm fallback");
                            } else {
                                // Let's try all the editor-like properties we found
                                console.log("🔍 Checking all editor properties:");
                                console.log("🔍 theEditor.codeEditor:", window.theEditor.codeEditor, "has getValue:", !!(window.theEditor.codeEditor && window.theEditor.codeEditor.getValue));

                                if (window.theEditor.codeEditor && window.theEditor.codeEditor.getValue) {
                                    editor = window.theEditor.codeEditor;
                                    console.log("🎯 Using theEditor.codeEditor");
                                } else {
                                    editor = window.templateCodeMirror || window.codeMirrorEditor;
                                    console.log("🎯 Using final fallback references");
                                }
                            }
                        }
                    } else {
                        editor = window.templateCodeMirror || window.codeMirrorEditor;
                        console.log("🎯 theEditor not found, using fallbacks");
                    }
                    if (!editor) {
                        console.error("🚨 CodeMirror editor not found - stopping Apply Fix");
                        return;
                    }

                    console.log("🔧 Apply Fix: Got editor object, testing methods...");
                    console.log("🔧 editor type:", typeof editor);
                    console.log("🔧 editor has getValue:", typeof editor.getValue === 'function');
                    console.log("🔧 editor has setValue:", typeof editor.setValue === 'function');

                    if (typeof editor.getValue !== 'function') {
                        console.error("🚨 editor.getValue is not a function:", typeof editor.getValue);
                        return;
                    }

                    if (typeof editor.setValue !== 'function') {
                        console.error("🚨 editor.setValue is not a function:", typeof editor.setValue);
                        return;
                    }

                    let currentContent;
                    try {
                        currentContent = editor.getValue();
                        console.log("🔧 Successfully got current content, length:", currentContent.length);
                        console.log("🔧 First 100 chars:", currentContent.substring(0, 100));
                    } catch (error) {
                        console.error("🚨 Error calling editor.getValue():", error);
                        return;
                    }

                    // 🚀 NEW: Use smart position tracking instead of simple string replace
                    console.log("🔧 Using ExpressionReplacer for smart position tracking");
                    console.log("🔧 Current error object:", currentError);
                    console.log("🔧 New expression:", newExpression);
                    console.log("🔧 Editor object:", editor);

                    const success = window.expressionReplacer.applyFix(currentError, newExpression, editor);

                    if (success) {
                        console.log("✅ Smart replacement successful!");

                        // Print debug statistics for analysis
                        window.expressionReplacer.printDebugStats();

                        // Mark this error as fixed
                        currentError.isFixed = true;
                        currentError.fixedExpression = newExpression;
                        currentError.fixedAt = new Date().toISOString();

                        console.log("Expression fixed successfully:", currentError);

                        // ✅ NEW: Auto-navigate to next error after successful Apply Fix
                        console.log("⏭️ Scheduling navigation to next error in 800ms...");
                        setTimeout(() => {
                            console.log("⏭️ Timeout fired, calling navigateToNextError()");
                            navigateToNextError();
                        }, 800); // Brief delay for smooth transition

                        // ❌ REMOVED: Manual UI status update - navigateToNextError() handles this
                    } else {
                        console.error("🚨 ExpressionReplacer failed to apply fix");
                        console.error("🔍 Debug - Error object:", currentError);
                        console.error("🔍 Debug - New expression:", newExpression);
                        console.error("🔍 Debug - Editor content length:", editor ? editor.getValue().length : 'NO EDITOR');
                        showFixFeedback("❌ Failed to apply fix - see console for details");
                    }

                } catch (error) {
                    console.error("Error applying fix:", error);
                    showFixFeedback(`❌ Error applying fix: ${error.message}`, true);
                }
            } // End of inner applyCompleteExpressionFix function

            // Helper function to show feedback messages
            function showFixFeedback(message, isError = false) {
                const feedbackEl = document.getElementById('expressionFeedback');
                if (feedbackEl) {
                    if (isError) {
                        feedbackEl.style.background = '#f8d7da';
                        feedbackEl.style.border = '1px solid #f5c6cb';
                        feedbackEl.style.color = '#721c24';
                    } else {
                        feedbackEl.style.background = '#d1ecf1';
                        feedbackEl.style.border = '1px solid #bee5eb';
                        feedbackEl.style.color = '#0c5460';
                    }
                    feedbackEl.innerHTML = message;
                    feedbackEl.style.display = 'block';

                    // Clear after 3 seconds
                    setTimeout(() => {
                        if (feedbackEl) {
                            feedbackEl.style.display = 'none';
                        }
                    }, 3000);
                }
            }

            // Navigate to the next error after successful fix
            function navigateToNextError() {
                console.log("🔄 navigateToNextError() called");
                const uiErrorCollection = window.templateDebugger;
                if (!uiErrorCollection || !uiErrorCollection.errors) {
                    console.log("🎉 No error collection - all done!");
                    return;
                }

                // Remove the current fixed error from the collection
                const currentIndex = uiErrorCollection.currentIndex || 0;
                console.log("🔍 Current error index before removal:", currentIndex);
                console.log("🔍 Errors before removal:", uiErrorCollection.errors.length);

                if (uiErrorCollection.errors[currentIndex]) {
                    console.log("🗑️ Removing fixed error:", uiErrorCollection.errors[currentIndex].id);
                    uiErrorCollection.errors.splice(currentIndex, 1); // Remove the fixed error
                    uiErrorCollection.totalErrors = uiErrorCollection.errors.length;
                }

                console.log("🔍 Errors after removal:", uiErrorCollection.errors.length);

                // Check if there are remaining errors to navigate to
                if (uiErrorCollection.errors.length === 0) {
                    console.log("🎉 No more errors to fix!");
                    showFixFeedback("🎉 All expressions have been fixed!");
                    return;
                }

                // Stay at same index (since we removed current error, next one shifts down)
                // But ensure we don't go past the end of the array
                if (currentIndex >= uiErrorCollection.errors.length) {
                    uiErrorCollection.currentIndex = 0; // Wrap to first error
                } else {
                    uiErrorCollection.currentIndex = currentIndex; // Stay at same position
                }

                const nextError = uiErrorCollection.errors[uiErrorCollection.currentIndex];

                if (nextError) {
                    console.log("📍 Navigating to next error:", nextError.id);
                    console.log("📍 New current index:", uiErrorCollection.currentIndex);
                    updateFixHeaderUI(); // Refresh the UI with the next error
                } else {
                    console.log("🎉 No next error found - all done!");
                    showFixFeedback("🎉 All expressions have been fixed!");
                }
            }

            // Update progressive navigation button states
            function updateProgressiveNavigation(currentError) {
                if (!currentError.progressiveState || !currentError.progressiveState.isActive) return;

                const prevBtn = document.getElementById('prevSubExpr');
                const nextBtn = document.getElementById('nextSubExpr');
                const currentIndex = currentError.progressiveState.currentSubIndex;
                const totalSubs = currentError.progressiveState.totalSubs;

                if (prevBtn) {
                    prevBtn.disabled = (currentIndex === 0);
                    prevBtn.style.opacity = prevBtn.disabled ? '0.4' : '1';
                }

                if (nextBtn) {
                    nextBtn.disabled = (currentIndex >= totalSubs - 1);
                    nextBtn.style.opacity = nextBtn.disabled ? '0.4' : '1';
                }
            }

            // Call the inner function to actually perform the fix
            console.log("🎯 OUTER calling INNER applyCompleteExpressionFix");
            applyCompleteExpressionFix(currentError, newExpression);
        }

        // Add visual indicator showing precise error location within expression
        function addPreciseErrorIndicator(subExpression, containerElement) {
            // Remove any existing error indicator
            const existingIndicator = containerElement.querySelector('.precise-error-indicator');
            if (existingIndicator) {
                existingIndicator.remove();
            }

            // Only show if we have precise position data
            if (subExpression.preciseErrorPos === undefined || !subExpression.preciseErrorToken) {
                return;
            }

            const expression = subExpression.innerExpression;
            const errorPos = subExpression.preciseErrorPos;
            const errorToken = subExpression.preciseErrorToken;

            // For syntax errors, try to find where the error token appears in the complete expression
            let actualErrorPos = errorPos;
            if (errorToken && expression.includes(errorToken)) {
                const foundPos = expression.indexOf(errorToken);
                if (foundPos >= 0) {
                    actualErrorPos = foundPos;
                }
            }

            // Create visual indicator element
            const indicator = document.createElement('div');
            indicator.className = 'precise-error-indicator';
            indicator.style.cssText = `
                margin: 8px 0;
                padding: 8px;
                background: #fff3cd;
                border: 1px solid #ffeaa7;
                border-radius: 4px;
                font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
                font-size: 13px;
                line-height: 1.4;
                overflow-x: auto;
                width: 100%;
                max-width: 100%;
                display: block;
                clear: both;
                box-sizing: border-box;
            `;

            // Build the highlighted expression
            let highlightedExpression = '';
            let currentPos = 0;

            // Text before error
            if (actualErrorPos > 0) {
                highlightedExpression += `<span style="color: #333;">${escapeHtml(expression.substring(0, actualErrorPos))}</span>`;
                currentPos = actualErrorPos;
            }

            // Highlighted error token(s) - handle both single character and token highlighting
            let errorEndPos;
            if (errorToken && currentPos + errorToken.length <= expression.length) {
                errorEndPos = currentPos + errorToken.length;
            } else {
                // Fallback: highlight at least one character
                errorEndPos = Math.min(currentPos + 1, expression.length);
            }

            if (currentPos < errorEndPos) {
                const errorText = expression.substring(currentPos, errorEndPos);
                highlightedExpression += `<span style="background: #dc3545; color: white; padding: 1px 3px; border-radius: 2px; font-weight: bold; text-decoration: underline;" title="Error: ${escapeHtml(subExpression.specificError)}">${escapeHtml(errorText)}</span>`;
                currentPos = errorEndPos;
            }

            // Text after error
            if (currentPos < expression.length) {
                highlightedExpression += `<span style="color: #333;">${escapeHtml(expression.substring(currentPos))}</span>`;
            }

            // Create position indicator with appropriate spacing
            let positionIndicator = '';
            if (actualErrorPos < 100) { // Only show arrow for reasonable positions
                positionIndicator = '&nbsp;'.repeat(Math.max(0, actualErrorPos)) + '<span style="color: #dc3545; font-weight: bold; font-size: 14px;">↑</span>';
            }

            indicator.innerHTML = `
                <div style="color: #856404; font-weight: 600; margin-bottom: 6px; font-size: 12px;">
                    <i class="fas fa-crosshairs"></i> Precise Error Location (Character ${actualErrorPos}):
                </div>
                <div style="background: white; padding: 8px; border: 1px solid #ddd; border-radius: 3px; margin-bottom: 4px; word-break: break-all; overflow-wrap: break-word;">
                    ${highlightedExpression}
                </div>
                ${positionIndicator ? `<div style="background: white; padding: 3px 8px; border: 1px solid #ddd; border-radius: 3px; font-size: 11px; color: #dc3545; overflow-x: auto; white-space: nowrap;">${positionIndicator}</div>` : ''}
                <div style="font-size: 11px; color: #856404; margin-top: 6px; background: #f8f9fa; padding: 4px 6px; border-radius: 3px;">
                    <strong>Error:</strong> ${escapeHtml(subExpression.specificError)}
                    ${errorToken ? `<br><strong>Problem Token:</strong> ${smartQuoteToken(errorToken)}` : ''}
                </div>
            `;

            // Insert after the status element and ensure proper stacking layout
            const statusElement = containerElement.querySelector('.progressive-status');

            // Ensure the container supports full-width stacking
            if (containerElement) {
                containerElement.style.cssText += `
                    display: block;
                    width: 100%;
                    box-sizing: border-box;
                `;
            }

            // Ensure the status element takes full width too
            if (statusElement) {
                statusElement.style.cssText += `
                    display: block;
                    width: 100%;
                    box-sizing: border-box;
                    clear: both;
                    margin-bottom: 8px;
                `;
            }

            if (statusElement && statusElement.nextSibling) {
                containerElement.insertBefore(indicator, statusElement.nextSibling);
            } else {
                containerElement.appendChild(indicator);
            }

            console.log(`🎯 Added precise error indicator at position ${actualErrorPos} for token "${errorToken}"`);
        }

        // Utility function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Smart typographical quotes for tokens - elegant and never confusing
        function smartQuoteToken(token) {
            const escaped = escapeHtml(token);
            // Use dimmed smart quotes (U+201C opening, U+201D closing) for elegant, unambiguous display
            return `<span style="color: #bbb;">"</span>${escaped}<span style="color: #bbb;">"</span>`;
        }

        // Reset progressive mode for new template test
        function resetProgressiveMode() {
            console.log("🔄 Resetting progressive mode for new template test");

            const toggle = document.getElementById('progressiveModeToggle');
            const navigation = document.getElementById('progressiveNavigation');
            const prevBtn = document.getElementById('prevSubExpr');
            const nextBtn = document.getElementById('nextSubExpr');

            // Clear initialization flags
            if (toggle) {
                toggle._progressiveInitialized = false;
                toggle._currentError = null;
                toggle.checked = false;
            }

            if (prevBtn) {
                prevBtn._progressiveInitialized = false;
            }

            if (nextBtn) {
                nextBtn._progressiveInitialized = false;
            }

            if (navigation) {
                navigation.style.display = 'none';
            }

            console.log("✅ Progressive mode reset complete");
        }

        // Phase 3: Progressive debugging system functions
        function initializeProgressiveMode(currentError) {
            console.log("🚀 initializeProgressiveMode called with:", currentError);

            const toggle = document.getElementById('progressiveModeToggle');
            const navigation = document.getElementById('progressiveNavigation');
            const status = document.getElementById('progressiveStatus');

            console.log("🎛️ UI Elements found:", {
                toggle: !!toggle,
                navigation: !!navigation,
                status: !!status
            });

            if (!toggle || !navigation || !status) {
                console.log("❌ Missing UI elements for progressive mode");
                return;
            }

            // Prevent multiple initialization - check if already initialized
            if (toggle._progressiveInitialized) {
                console.log("⚠️ Progressive mode already initialized, skipping");
                // Just update the current error reference and status
                toggle._currentError = currentError;

                // Count unique sub-expressions to match MERGED ANALYZER
                const uniqueCount = getUniqueSubExpressionCount(currentError.subExpressions);
                const originalCount = currentError.originalSubExpressionCount || uniqueCount;
                const wasFiltered = originalCount !== uniqueCount;

                console.log(`🔢 Sub-expressions: ${currentError.subExpressions ? currentError.subExpressions.length : 0} total, ${uniqueCount} unique, ${originalCount} original`);

                const statusText = wasFiltered ?
                    `${uniqueCount} of ${originalCount} sub-expressions need repair` :
                    uniqueCount + " sub-expressions found";

                status.textContent = statusText;
                console.log("📝 Status updated to:", statusText);
                return;
            }

            // Mark as initialized
            toggle._progressiveInitialized = true;
            console.log("🔧 First-time initialization of progressive mode");

            // Initialize progressive mode state on the error object
            if (!currentError.progressiveState) {
                currentError.progressiveState = {
                    isActive: false,
                    currentSubIndex: 0,
                    totalSubs: currentError.subExpressions.length
                };
                console.log("📊 Initialized progressive state:", currentError.progressiveState);
            }

            // Store current error reference on toggle for event handlers
            toggle._currentError = currentError;

            // Update status text - count unique sub-expressions to match MERGED ANALYZER
            const uniqueCount = getUniqueSubExpressionCount(currentError.subExpressions);
            const originalCount = currentError.originalSubExpressionCount || uniqueCount;
            const wasFiltered = originalCount !== uniqueCount;

            console.log(`🔢 Sub-expressions: ${currentError.subExpressions ? currentError.subExpressions.length : 0} total, ${uniqueCount} unique, ${originalCount} original`);

            const statusText = wasFiltered ?
                `${uniqueCount} of ${originalCount} sub-expressions need repair` :
                uniqueCount + " sub-expressions found";

            status.textContent = statusText;
            console.log("📝 Status updated to:", statusText);

            // Set up toggle event listener - only once!
            toggle.onchange = function() {
                console.log("🔄 Toggle changed to:", toggle.checked, "by user interaction");
                const currentErr = toggle._currentError;
                if (!currentErr) {
                    console.log("❌ No current error available for toggle");
                    return;
                }

                currentErr.progressiveState.isActive = toggle.checked;
                console.log("🎛️ Setting navigation display to:", toggle.checked ? 'block' : 'none');
                console.log("🎛️ Navigation element found:", !!navigation);
                navigation.style.display = toggle.checked ? 'block' : 'none';
                console.log("🎛️ Navigation display after setting:", navigation.style.display);

                if (toggle.checked) {
                    console.log("▶️ Entering progressive mode");
                    enterProgressiveMode(currentErr);
                } else {
                    console.log("⏹️ Exiting progressive mode");
                    exitProgressiveMode(currentErr);
                }
            };

            // Set up navigation event listeners - only once!
            const prevBtn = document.getElementById('prevSubExpr');
            const nextBtn = document.getElementById('nextSubExpr');

            if (prevBtn && !prevBtn._progressiveInitialized) {
                prevBtn._progressiveInitialized = true;
                prevBtn.onclick = function() {
                    console.log("⬅️ Previous sub-expression clicked");
                    const currentErr = toggle._currentError;
                    if (currentErr && currentErr.progressiveState && currentErr.subExpressions) {
                        const currentIndex = currentErr.progressiveState.currentSubIndex;

                        // Check bounds - don't allow navigation before first item
                        if (currentIndex > 0) {
                            const newIndex = currentIndex - 1;
                            currentErr.progressiveState.currentSubIndex = newIndex;
                            updateCurrentSubExpression(currentErr, newIndex);

                            // Update button states and tooltips
                            updateNavigationButtonStates(currentErr);
                            console.log("✅ Navigated to sub-expression " + (newIndex + 1));
                        } else {
                            console.log("❌ Already at first sub-expression");
                        }
                    }
                };
            }

            if (nextBtn && !nextBtn._progressiveInitialized) {
                nextBtn._progressiveInitialized = true;
                nextBtn.onclick = function() {
                    console.log("➡️ Next sub-expression clicked");
                    const currentErr = toggle._currentError;
                    if (currentErr && currentErr.progressiveState && currentErr.subExpressions) {
                        const currentIndex = currentErr.progressiveState.currentSubIndex;
                        const totalSubs = currentErr.subExpressions.length;

                        // Check bounds - don't allow navigation beyond last item
                        if (currentIndex < totalSubs - 1) {
                            // 🚦 CHECK DEPENDENCIES before advancing
                            const advanceCheck = canAdvanceToNextSubExpression(currentErr, currentIndex);

                            if (advanceCheck.canAdvance) {
                                const newIndex = currentIndex + 1;
                                currentErr.progressiveState.currentSubIndex = newIndex;
                                updateCurrentSubExpression(currentErr, newIndex);

                                // Update button states and tooltips
                                updateNavigationButtonStates(currentErr);
                                console.log("✅ Navigated to sub-expression " + (newIndex + 1));
                            } else {
                                console.log("🚫 Navigation blocked:", advanceCheck.reason);
                                // Update tooltip to show dependency message
                                nextBtn.title = advanceCheck.reason;
                                nextBtn.disabled = true;

                                // Show temporary visual feedback
                                nextBtn.style.opacity = '0.4';
                                setTimeout(() => {
                                    nextBtn.style.opacity = '';
                                }, 1000);
                            }
                        } else {
                            console.log("❌ Already at last sub-expression");
                        }
                    }
                };
            }

            // Reset to initial state - IMPORTANT: Do this without triggering events
            console.log("🔄 Resetting toggle to unchecked state");
            toggle.checked = false;
            navigation.style.display = 'none';
            console.log("✅ Progressive mode initialized successfully");
        }

        // Helper function to update navigation button states and tooltips
        function updateNavigationButtonStates(currentError) {
            const prevBtn = document.getElementById('prevSubExpr');
            const nextBtn = document.getElementById('nextSubExpr');

            if (!currentError || !currentError.progressiveState || !currentError.subExpressions) {
                return;
            }

            const currentIndex = currentError.progressiveState.currentSubIndex;
            const unfixedSubs = currentError.subExpressions.filter(sub => !sub.isFixed);
            const totalSubs = unfixedSubs.length;

            // Find position of current sub among unfixed subs
            let currentUnfixedPosition = 0;
            for (let i = 0; i <= currentIndex && i < currentError.subExpressions.length; i++) {
                if (!currentError.subExpressions[i].isFixed) {
                    if (i === currentIndex) break;
                    currentUnfixedPosition++;
                }
            }

            // Update previous button
            if (prevBtn) {
                const isFirstItem = (currentUnfixedPosition === 0);
                prevBtn.disabled = isFirstItem;
                prevBtn.style.opacity = isFirstItem ? '0.5' : '1';
                prevBtn.style.cursor = isFirstItem ? 'not-allowed' : 'pointer';
                prevBtn.title = isFirstItem ? 'Already on item 1 of ' + totalSubs : 'Previous sub-expression';
            }

            // Update next button  
            if (nextBtn) {
                const isLastItem = (currentUnfixedPosition === totalSubs - 1);
                nextBtn.disabled = isLastItem;
                nextBtn.style.opacity = isLastItem ? '0.5' : '1';
                nextBtn.style.cursor = isLastItem ? 'not-allowed' : 'pointer';
                nextBtn.title = isLastItem ? 'Already on item ' + (currentUnfixedPosition + 1) + ' of ' + totalSubs : 'Next sub-expression';
            }
        }

        function enterProgressiveMode(currentError) {
            console.log("🚪 enterProgressiveMode called with:", currentError);

            const fixTextarea = document.getElementById('fixTextarea');
            const status = document.getElementById('progressiveStatus');

            if (!currentError.subExpressions || currentError.subExpressions.length === 0) {
                console.log("❌ No sub-expressions available for progressive mode");
                return;
            }

            console.log("📊 Sub-expressions available:", currentError.subExpressions.length);

            // Start with the first sub-expression
            currentError.progressiveState.currentSubIndex = 0;
            const currentSub = currentError.subExpressions[0];

            // Update textarea to show current sub-expression (complete editable content)
            if (fixTextarea) {
                // Use the actual sub-expression, not the full complex expression
                let editableContent;

                if (currentError.analysisType === 'manual_fallback') {
                    // For manual fallback, use the specific nested expression that was detected
                    editableContent = currentSub.fullMatch; // This should be something like ${numberToWords(${yearsSince("yr_assn")})}
                    console.log("🔧 Manual fallback: Using detected nested sub-expression");
                } else if (currentSub.analysisType === 'tree' && currentSub.fullMatch) {
                    // For tree analysis, use the specific faulty node
                    editableContent = currentSub.fullMatch;
                    console.log("🔧 Tree analysis: Using faulty node expression");
                } else {
                    // Fallback to inner expression
                    editableContent = currentSub.innerExpression;
                    console.log("🔧 Using inner expression from sub-expression analysis");
                }

                console.log("📝 Setting textarea to sub-expression content:", editableContent);
                fixTextarea.value = editableContent;

                if (currentError.progressiveState.totalSubs === 1) {
                    fixTextarea.placeholder = "Edit this expression to fix the error";
                } else {
                    fixTextarea.placeholder = "Fix sub-expression " + (currentError.progressiveState.currentSubIndex + 1) + " of " + currentError.progressiveState.totalSubs;
                }

                // Set up live validation for progressive mode
                setupLiveValidation(fixTextarea, currentError);
            }

            // Update status with precise error highlighting
            if (status) {
                let statusText;
                const subExprToShow = currentError.analysisType === 'manual_fallback' ?
                    currentSub.fullMatch :
                    (currentSub.fullMatch || currentSub.innerExpression);

                if (currentError.progressiveState.totalSubs === 1) {
                    statusText = "Fix the problematic sub-expression: " + subExprToShow;
                } else {
                    statusText = "Step " + (currentError.progressiveState.currentSubIndex + 1) + " of " + currentError.progressiveState.totalSubs + ": " + subExprToShow;
                }
                console.log("📊 Setting status:", statusText);
                status.textContent = statusText;

                // Update navigation counter
                const counterElement = document.getElementById('progressiveCounter');
                if (counterElement) {
                    counterElement.textContent = `${currentError.progressiveState.currentSubIndex + 1} of ${currentError.progressiveState.totalSubs}`;
                    counterElement.style.display = 'inline'; // Show counter when sub-expressions are active
                    console.log("📊 Setting counter:", counterElement.textContent);
                }

                // 🎯 Add visual error location indicator if we have precise position data
                if (currentSub.preciseErrorPos !== undefined && currentSub.preciseErrorToken) {
                    addPreciseErrorIndicator(currentSub, status.parentElement);
                }
            }

            // Update navigation button states with tooltips
            updateNavigationButtonStates(currentError);

            console.log("✅ Entered progressive mode for:", currentSub.fullMatch);

            // Note: updateFixHeaderUI() is not called here to avoid overriding the textarea content
            // The textarea content is managed exclusively within progressive mode
        }

        function exitProgressiveMode(currentError) {
            const fixTextarea = document.getElementById('fixTextarea');

            // Reset to full expression
            if (fixTextarea) {
                fixTextarea.value = currentError.fullMatch;
                fixTextarea.placeholder = `Fix expression: ${currentError.fullMatch}`;
            }

            // Hide navigation counter
            const counterElement = document.getElementById('progressiveCounter');
            if (counterElement) {
                counterElement.style.display = 'none';
                console.log("📊 Counter hidden when exiting progressive mode");
            }

            console.log("Exited progressive mode, back to full expression");

            // Update the error description to remove highlighting
            updateFixHeaderUI();
        }

        function navigateSubExpression(currentError, direction) {
            console.log("🧭 navigateSubExpression called with direction:", direction);
            console.log("Current error:", currentError);
            console.log("Progressive state:", currentError.progressiveState);
            console.log("Sub-expressions:", currentError.subExpressions);

            if (!currentError.progressiveState || !currentError.subExpressions) {
                console.log("❌ Missing progressive state or sub-expressions");
                return;
            }

            const currentIndex = currentError.progressiveState.currentSubIndex;
            const newIndex = currentIndex + direction;
            const totalSubs = currentError.subExpressions.length;

            console.log("Navigation details:", {
                currentIndex: currentIndex,
                direction: direction,
                newIndex: newIndex,
                totalSubs: totalSubs
            });

            // Boundary checking
            console.log("🔍 DEBUG: Boundary check values:");
            console.log("🔍 DEBUG: newIndex:", newIndex, "< 0 ?", newIndex < 0);
            console.log("🔍 DEBUG: newIndex:", newIndex, ">= totalSubs:", totalSubs, "?", newIndex >= currentError.subExpressions.length);
            console.log("🔍 DEBUG: currentError.subExpressions.length:", currentError.subExpressions.length);

            if (newIndex < 0 || newIndex >= currentError.subExpressions.length) {
                console.log("❌ Navigation blocked - out of bounds");
                return;
            }

            console.log("✅ Navigation allowed - updating index");
            currentError.progressiveState.currentSubIndex = newIndex;
            console.log("🔍 DEBUG: Updated currentSubIndex to:", newIndex);

            // Use the existing updateCurrentSubExpression function to ensure consistency
            console.log("🔍 DEBUG: Calling updateCurrentSubExpression with subIndex:", newIndex);
            updateCurrentSubExpression(currentError, newIndex);

            console.log("✅ Navigated to sub-expression " + (newIndex + 1) + ":", currentError.subExpressions[newIndex].fullMatch);

            // Update the error description to show highlighting
            updateFixHeaderUI();
        }

        // Create highlighted expression showing current sub-expression in progressive mode
        function createHighlightedExpression(currentError) {
            console.log("🎨 createHighlightedExpression called with error:", currentError);

            if (!currentError.progressiveState || !currentError.progressiveState.isActive || !currentError.subExpressions) {
                console.log("❌ Not in progressive mode or no sub-expressions");
                return currentError.expression;
            }

            const currentSubIndex = currentError.progressiveState.currentSubIndex;
            const currentSub = currentError.subExpressions[currentSubIndex];

            console.log("🎯 Current sub-expression index:", currentSubIndex, "out of", currentError.subExpressions.length);
            console.log("🎯 Current sub-expression:", currentSub);

            if (!currentSub) {
                console.log("❌ No current sub-expression found at index:", currentSubIndex);
                return currentError.expression;
            }

            // Use fullMatch instead of truncated expression for highlighting
            let highlightedExpression = currentError.fullMatch || currentError.expression;
            console.log("📝 Using full expression for highlighting:", highlightedExpression);

            // Escape the sub-expression for safe HTML insertion
            const safeSubExpression = currentSub.fullMatch
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#x27;');

            // Create a regex to find this specific sub-expression
            // We need to escape special regex characters in the sub-expression
            const escapedSubExpr = currentSub.fullMatch.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

            try {
                // Highlight the current sub-expression with a bright yellow background
                console.log("🎨 Attempting to highlight sub-expression:", currentSub.fullMatch);
                console.log("🎨 Escaped regex pattern:", escapedSubExpr);

                const highlightRegex = new RegExp(escapedSubExpr, 'g');
                console.log("🎨 Regex object:", highlightRegex);

                const beforeReplace = highlightedExpression;
                highlightedExpression = highlightedExpression.replace(
                    highlightRegex,
                    `<span style="background: #ffeb3b; color: #000; padding: 1px 3px; border: 2px solid #ffc107; border-radius: 3px; font-weight: bold; animation: pulse 1s infinite;">${safeSubExpression}</span>`
                );

                console.log("🎨 Expression before replace:", beforeReplace);
                console.log("🎨 Expression after replace:", highlightedExpression);
                console.log("🎨 Replacement successful:", beforeReplace !== highlightedExpression);

            } catch (regexError) {
                console.warn("Could not highlight sub-expression:", regexError);
                // Fallback: just return the original expression
                return currentError.expression;
            }

            console.log("✅ Final highlighted expression:", highlightedExpression);
            return highlightedExpression;
        }

        // Generate template test filename
        function getTemplateTestFileName() {
            if (!currentFile || currentFile === "<?php echo $untitledName ?>") {
                return "template_test.md";
            }

            // Remove extension and add test suffix
            const baseName = currentFile.replace(/\.(md|Rmd)$/i, '');
            return baseName + "_template_test.md";
        }

        // Save the template test file
        async function saveTemplateTestFile(assn_ID, processedContent) {
            try {
                const testFileName = getTemplateTestFileName();
                const testFilePath = (currentPath || "") + testFileName;

                console.log(`Saving template test file: ${testFilePath}`);

                const formData = new FormData();
                formData.append('action', 'saveAs');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', testFilePath);
                formData.append('content', processedContent);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    throw new Error(`Failed to save test file: ${response.status}`);
                }

                const result = await response.json();
                if (!result.success) {
                    throw new Error(`Failed to save test file: ${result.error || 'Unknown error'}`);
                }

                console.log(`✅ Template test file saved: ${testFileName}`);
                return testFileName;

            } catch (error) {
                console.error('Error saving template test file:', error);
                // Don't throw - test can still show results even if file save fails
                return null;
            }
        }

        // Generate and display variable test results in a new browser window
        async function generateVariableTestWindow() {
            console.log("Generating variable test window...");

            // Open the window IMMEDIATELY to avoid popup blocker issues
            const newWindow = window.open('', '_blank', 'width=1000,height=700,scrollbars=yes,resizable=yes');

            if (!newWindow) {
                showAlert('Failed to open new window. Please check your popup blocker settings.', 'Popup Blocked', 'error');
                return;
            }

            // Write initial loading content
            newWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Loading Variable Test Results...</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 40px; text-align: center; }
                        .loading { font-size: 18px; color: #666; }
                    </style>
                </head>
                <body>
                    <div class="loading">Loading Variable Test Results...</div>
                </body>
                </html>
            `);

            try {
                // Clean up any old test files first
                await cleanupTestFiles();

                // Get all field names from the fields object
                const fieldNames = Object.keys(fields).filter(key => {
                    // Filter out any functions or non-field properties
                    return fields[key] && typeof fields[key] === 'object' && fields[key].hasOwnProperty('value');
                });

                console.log(`Found ${fieldNames.length} field variables:`, fieldNames);

                // Get template name from current file
                const templateName = currentFile && currentFile !== "<?php echo $untitledName ?>" ? currentFile : "Untitled Template";

                // Get test profile name from dropdown selection
                const profileDropdown = document.getElementById('templateProfileSelector');
                let selectedProfileName;

                if (profileDropdown && profileDropdown.value) {
                    // A specific profile is selected
                    selectedProfileName = profileDropdown.options[profileDropdown.selectedIndex]?.textContent || profileDropdown.value;
                } else {
                    // No profile selected - using default (current user's profile)
                    // Try to get the actual association name from the fields
                    // Follow the same pattern as profiler_form.php line 3894
                    const defaultAssocName =
                        (fields.assn_name && fields.assn_name.value) ||
                        (fields.formal_name && fields.formal_name.value) ||
                        "Default Profile";

                    console.log("Profile name detection:", {
                        assn_name: fields.assn_name?.value,
                        formal_name: fields.formal_name?.value,
                        defaultAssocName: defaultAssocName
                    });

                    selectedProfileName = defaultAssocName !== "Default Profile" ?
                        defaultAssocName + " (Current)" :
                        "Default Profile";
                }

                // Get organized sections from profiler_form.php's existing function
                let organizedSections = [];
                if (typeof getProfileVariables === 'function') {
                    try {
                        organizedSections = getProfileVariables();
                        console.log('Organized sections from getProfileVariables:', organizedSections.length);
                    } catch (error) {
                        console.warn('Error getting organized sections:', error);
                    }
                }

                // Create the test content with variable expressions in HTML format
                let testContent = `<h1>Variable Test Results</h1>
<p><strong>Template:</strong> ${templateName}</p>
<p><strong>Test Profile:</strong> ${selectedProfileName}</p>
<p><strong>Generated:</strong> ${new Date().toLocaleString()}</p>
<p><strong>Total Variables:</strong> ${fieldNames.length}</p>

<h1>Profile Variables by Section</h1>
<p>The variables below are organized by form sections, with variables in each section sorted alphabetically:</p>
`;

                // Add variables organized by sections if available
                if (organizedSections.length > 0) {
                    organizedSections.forEach(section => {
                        testContent += `<h2>${section.sectionTitle}</h2>`;

                        // Sort variables alphabetically within each section
                        const sortedVariables = section.variables.sort((a, b) => a.key.localeCompare(b.key));

                        sortedVariables.forEach(variable => {
                            testContent += `<p><strong>${variable.key}:</strong> \${${variable.key}}</p>`;
                        });
                    });
                } else {
                    // Fallback: show all field variables if section organization not available
                    testContent += `<h2>All Variables (Alphabetical)</h2>`;
                    const sortedFieldNames = fieldNames.sort();
                    sortedFieldNames.forEach(fieldName => {
                        testContent += `<p><strong>${fieldName}:</strong> \${${fieldName}}</p>`;
                    });
                }

                // Add some common nested object tests
                testContent += `<h1>Nested Object Tests</h1>
<p><strong>association.name:</strong> \${association.name}</p>
<p><strong>association.address:</strong> \${association.address}</p>
<p><strong>association.phone:</strong> \${association.phone}</p>
<p><strong>association.email:</strong> \${association.email}</p>
<p><strong>board.president:</strong> \${board.president}</p>
<p><strong>board.vice_president:</strong> \${board.vice_president}</p>
<p><strong>board.secretary:</strong> \${board.secretary}</p>
<p><strong>board.treasurer:</strong> \${board.treasurer}</p>
<p><strong>meeting.date:</strong> \${meeting.date}</p>
<p><strong>meeting.time:</strong> \${meeting.time}</p>
<p><strong>meeting.location:</strong> \${meeting.location}</p>

<h1>Function Tests</h1>
<p><strong>pluralize(pools, "pool"):</strong> \${pluralize(pools, "pool")}</p>
<p><strong>yearsSince("yr_assn"):</strong> \${yearsSince("yr_assn")}</p>
<p><strong>numberToWords(5):</strong> \${numberToWords(5)}</p>

<h1>Conditional Tests</h1>
<p><strong>State check:</strong> \${state_abbr === "CA" ? "California" : state}</p>
<p><strong>Has manager:</strong> \${mg_type ? "Yes" : "No"}</p>
`;

                console.log("Test content created, now resolving expressions...");

                // Use resolveExpressions to evaluate all the variables
                let resolvedContent = await resolveExpressions(testContent);

                console.log("Expressions resolved, processing error messages...");

                // --- Apply the same error message substitution as Test Template ---
                // This replaces **[Error N]** markers with actual error details
                if (typeof genErrNum !== 'undefined' && genErrNum > 0) {
                    console.log(`Found ${genErrNum} errors, substituting error messages...`);

                    // Add error summary at the top if errors exist
                    if (!resolvedContent.startsWith('**Evaluation Errors Found**')) {
                        resolvedContent = `**Evaluation Errors Found: ${genErrNum} error(s) detected**\n\n` + resolvedContent;
                    }

                    // Substitute each error marker with the actual error message
                    for (let i = 0; i < genErrors.length; i++) {
                        const placeholder = `**[Error ${i + 1}]**`;
                        if (resolvedContent.includes(placeholder)) {
                            const errorData = genErrors[i + 1];

                            // All errors are now objects with enhanced pattern-aware suggestions
                            if (errorData && typeof errorData === 'object') {
                                let errorMsg = `Problem evaluating a ${errorData.itemBeingChecked}`;
                                if (errorData.fieldContext) {
                                    errorMsg += ` for field '${errorData.fieldContext}'`;
                                }

                                // Use enhanced error message if available
                                const errorDetail = errorData.enhancedError || errorData.error;
                                errorMsg += `. Expression: "${errorData.expression}". ${errorDetail}`;

                                // Add suggestion if available
                                if (errorData.suggestion) {
                                    errorMsg += ` **Suggestion:** ${errorData.suggestion}`;
                                }

                                // Add auto-fix option if available
                                if (errorData.canAutoFix && errorData.suggestedFix) {
                                    // ✅ FIX: Extract fixedExpression from object format
                                    const fixText = errorData.suggestedFix?.fixedExpression || errorData.suggestedFix;
                                    errorMsg += ` **Possible fix:** \`${fixText}\``;
                                }

                                const formattedError = `**[Error ${i + 1}]**: ${errorMsg}`;
                                resolvedContent = resolvedContent.replace(placeholder, formattedError);
                                console.log(`Replaced error ${i + 1}: ${placeholder} → enhanced error message with suggestions`);
                            } else {
                                console.warn(`Invalid error data at index ${i + 1}:`, errorData);
                                const formattedError = `**[Error ${i + 1}]**: Error data unavailable`;
                                resolvedContent = resolvedContent.replace(placeholder, formattedError);
                            }
                        }
                    }
                } else {
                    console.log("No evaluation errors found");
                }

                console.log("Error message processing complete, creating display window...");

                // Process content for display (convert formatting, handle errors)
                let processedContent = resolvedContent;

                // Convert line breaks to HTML
                processedContent = processedContent.replace(/\n/g, '<br>');

                // Style error markers that weren't substituted
                processedContent = processedContent.replace(/\*\*\[Error \d+\]\*\*/g, '<span class="error">$&</span>');

                // Style error explanations (look for lines that start with **[Error N]**:)
                processedContent = processedContent.replace(/\*\*\[Error (\d+)\]\*\*: (.+?)(?=<br>|$)/g,
                    '<span class="errorExplan">[Error $1]: $2</span>');

                // Style error summaries
                processedContent = processedContent.replace(/\*\*Evaluation Errors Found: (.+?)\*\*/g,
                    '<span class="errorExplan">⚠️ Evaluation Errors Found: $1</span>');

                // Convert markdown-style bold to HTML (for non-error content)
                processedContent = processedContent.replace(/\*\*([^*]+?)\*\*/g, '<strong>$1</strong>');

                // Create HTML content for the new window
                const htmlContent = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Variable Test Results</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 10pt;
            line-height: 1.3;
            max-width: 900px;
            margin: 0 auto;
            padding: 12px;
            background-color: #f8f9fa;
        }
        .container {
            background: white;
            padding: 15px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2c3e50;
            border-bottom: 3px solid #3498db;
            padding-bottom: 6px;
            margin-top: 15px;
            margin-bottom: 10px;
            font-size: 13pt;
        }
        h2 {
            color: #34495e;
            margin-top: 12px;
            margin-bottom: 6px;
            border-left: 4px solid #3498db;
            padding-left: 12px;
            font-size: 11pt;
        }
        h3 {
            color: #34495e;
            margin-top: 8px;
            margin-bottom: 4px;
            border-bottom: 1px solid #bdc3c7;
            padding-bottom: 2px;
            font-size: 10pt;
        }
        p {
            margin: 3px 0;
            padding: 0;
        }
        #content div {
            line-height: 1.6;
        }
        pre {
            background-color: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 4px;
            padding: 8px;
            white-space: pre-wrap;
            word-wrap: break-word;
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            font-size: 10pt;
            margin: 3px 0;
            line-height: 1.3;
        }
        .error {
            color: #e74c3c;
            font-weight: bold;
        }
        .errorExplan {
            color: #e74c3c;
            background-color: #fdf2f2;
            border-left: 4px solid #e74c3c;
            padding: 4px 8px;
            margin: 2px 0;
            border-radius: 4px;
            font-weight: bold;
        }
        .errorCode {
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            background-color: #f8f8f8;
            padding: 2px 4px;
            border-radius: 3px;
            font-weight: normal;
        }
        .success {
            color: #27ae60;
        }
        .controls {
            margin-bottom: 20px;
            padding: 15px;
            background-color: #ecf0f1;
            border-radius: 5px;
        }
        button {
            background-color: #3498db;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 10px;
        }
        button:hover {
            background-color: #2980b9;
        }
        .stats {
            background-color: #e8f4f8;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="controls">
            <button onclick="window.print()">Print Results</button>
            <button onclick="copyToClipboard()">Copy to Clipboard</button>
            <button onclick="window.close()">Close Window</button>
        </div>
        
        <div class="stats">
            <strong>Template:</strong> ${templateName} | 
            <strong>Profile:</strong> ${selectedProfileName} | 
            <strong>Variables:</strong> ${fieldNames.length} | 
            <strong>Generated:</strong> ${new Date().toLocaleString()}${(typeof genErrNum !== 'undefined' && genErrNum > 0) ? ` | <span style="color: #e74c3c;"><strong>⚠️ Errors:</strong> ${genErrNum}</span>` : ' | <span style="color: #27ae60;"><strong>✅ No Errors</strong></span>'}
        </div>

        <div id="content">
            <div>${processedContent}</div>
        </div>
    </div>

    <` + `script>
        function copyToClipboard() {
            const content = document.getElementById('content').innerHTML;
            navigator.clipboard.writeText(content).then(function() {
                alert('Content copied to clipboard!');
            }).catch(function(err) {
                console.error('Could not copy text: ', err);
                alert('Failed to copy to clipboard');
            });
        }
    </` + `script>
</body>
</html>`;

                // Write the final content to the window that was opened earlier
                newWindow.document.open();
                newWindow.document.write(htmlContent);
                newWindow.document.close();
                newWindow.focus();

                console.log("✅ Variable test window opened successfully");

            } catch (error) {
                console.error('Error generating variable test window:', error);

                // Close the window if there was an error
                if (newWindow) {
                    newWindow.close();
                }

                showAlert(`Failed to generate variable test window: ${error.message}`, 'Error', 'error');
            }
        }

        // Clean up any test files that may have been created
        async function cleanupTestFiles() {
            try {
                const assn_ID = fields.assn_ID.value;
                const testFileName = 'test_variables.md';
                const testFilePath = (currentPath || "") + testFileName;

                console.log(`Checking for test file to cleanup: ${testFilePath}`);

                const formData = new FormData();
                formData.append('action', 'deleteFile');
                formData.append('assn_ID', assn_ID);
                formData.append('pathFile', testFilePath);

                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const result = await response.json();
                    if (result.success) {
                        console.log(`✅ Test file cleaned up: ${testFileName}`);
                    }
                }
                // Silently ignore errors - file may not exist
            } catch (error) {
                console.log(`Test file cleanup attempt completed (file may not have existed)`);
            }
        }

        // Modify the writeToEditor function to check the template test flag
        function writeToEditor(text) {
            if (isTemplateTestInProgress) {
                console.log("writeToEditor() blocked during template testing - preventing editor corruption");
                return; // Don't write to editor during template testing
            }

            console.log("Text written to editor:");

            if (theEditor) {
                try {
                    // Try EasyMDE's native value method first
                    if (typeof theEditor.value === 'function') {
                        theEditor.value(text);
                    } else if (typeof theEditor.setValue === 'function') {
                        // Fallback to setValue compatibility method
                        theEditor.setValue(text);
                    } else {
                        console.error('No compatible method found for writing to editor');
                    }
                } catch (error) {
                    console.error('Error in writeToEditor:', error);
                    // Last resort: try direct CodeMirror access
                    if (theEditor.codemirror && typeof theEditor.codemirror.setValue === 'function') {
                        theEditor.codemirror.setValue(text);
                    }
                }
            } else {
                console.error('EasyMDE instance not available for writeToEditor');
            }
        }

        // Generate preview from processed file
        async function generatePreviewFromFile(filePath, assn_ID, statusElement, isTemplateTest = false) {
            // Extract path components
            let mdFilePath = filePath;
            const areaSegmentPrefix = getCurrentAreaSegment();

            if (mdFilePath.startsWith(areaSegmentPrefix)) {
                mdFilePath = mdFilePath.substring(areaSegmentPrefix.length);
            }

            // Get directory name and file details using the same pattern as publish.php
            const lastSlashIndex = mdFilePath.lastIndexOf('/');
            const pubDirectory = lastSlashIndex !== -1 ? mdFilePath.substring(0, lastSlashIndex) : '';
            const fileName = lastSlashIndex !== -1 ? mdFilePath.substring(lastSlashIndex + 1) : mdFilePath;
            const baseName = fileName.substring(0, fileName.lastIndexOf('.'));

            // Use the directory name to identify the corresponding YAML file
            const yamlFilePath = `${pubDirectory}/${pubDirectory}_YAML.txt`;

            // Generate a temporary Rmd path
            const tempRmdPath = `${pubDirectory}/temp_${baseName}.Rmd`;

            // Ensure YAML file exists
            const yamlFormData = new FormData();
            yamlFormData.append('action', 'getYamlData');
            yamlFormData.append('assn_ID', assn_ID);
            yamlFormData.append('yamlFileRelativePath', yamlFilePath);
            yamlFormData.append('publicationTitle', baseName || pubDirectory);

            const yamlResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: yamlFormData
            });

            if (!yamlResponse.ok) {
                throw new Error(`Failed to verify YAML file: ${yamlResponse.status}`);
            }

            const yamlResult = await yamlResponse.json();
            if (!yamlResult.success) {
                throw new Error(`Failed to ensure YAML file exists: ${yamlResult.message}`);
            }

            // Prepare the Rmd file
            const prepareFormData = new FormData();
            prepareFormData.append('action', 'prepareRmdFile');
            prepareFormData.append('assn_ID', assn_ID);
            prepareFormData.append('markdownFileRelativePath', mdFilePath);
            prepareFormData.append('yamlFileRelativePath', yamlFilePath);
            prepareFormData.append('outputRmdFileRelativePath', tempRmdPath);

            const prepareResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: prepareFormData
            });

            if (!prepareResponse.ok) {
                throw new Error(`Failed to prepare Rmd file: ${prepareResponse.status}`);
            }

            const prepareResult = await prepareResponse.json();
            if (!prepareResult.success) {
                throw new Error(`Failed to prepare Rmd file: ${prepareResult.message}`);
            }

            // Convert to HTML
            const convertFormData = new FormData();
            convertFormData.append('assn_ID', assn_ID);
            convertFormData.append('markdownFile', tempRmdPath);
            convertFormData.append('format', 'html');
            convertFormData.append('isProof', 'true');
            if (isTemplateTest) {
                convertFormData.append('isTemplateTest', 'true');
            }

            const convertResponse = await fetch("<?php echo $convert_util; ?>", {
                method: 'POST',
                body: convertFormData
            });

            // Remove the status indicator
            if (document.body.contains(statusElement)) {
                document.body.removeChild(statusElement);
            }

            if (!convertResponse.ok) {
                throw new Error(`Server returned ${convertResponse.status}: ${convertResponse.statusText}`);
            }

            const result = await convertResponse.json();

            if (result.success) {
                // 🔧 ENHANCED: Build mode-aware URL to the generated HTML file
                let htmlFileUrl;
                const isCurrentlyAuthorMode = getCurrentAreaSegment() === "templates/";

                if (isCurrentlyAuthorMode) {
                    // Author mode: HTML file is in authorfiles structure - needs author_id parameter
                    const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : '';
                    htmlFileUrl = window.location.origin +
                        '/docs_factory/authorfiles/' + authorId + '/templates/' +
                        result.output_file +
                        '?author_id=' + encodeURIComponent(authorId);
                } else {
                    // Normal mode: HTML file is in userfiles structure  
                    htmlFileUrl = window.location.origin +
                        '/docs_factory/userfiles/' +
                        assn_ID + '/documents/' +
                        result.output_file;
                }

                console.log("Opening template test preview:", htmlFileUrl);

                // Open preview window
                const newWindow = window.open(htmlFileUrl, '_blank');

                // Handle popup blocking (same logic as standard preview)
                if (!newWindow || newWindow.closed || typeof newWindow.closed === 'undefined') {
                    showPopupBlockedDialog(htmlFileUrl, isTemplateTest);
                }
            } else {
                throw new Error(`Failed to generate preview: ${result.message || 'Unknown error'}`);
            }
        }

        // Show popup blocked dialog (enhanced for template testing)
        function showPopupBlockedDialog(htmlFileUrl, isTemplateTest = false) {
            const notification = document.createElement('div');
            const overlay = document.createElement('div');

            overlay.style.position = 'fixed';
            overlay.style.top = '0';
            overlay.style.left = '0';
            overlay.style.width = '100%';
            overlay.style.height = '100%';
            overlay.style.background = 'rgba(0, 0, 0, 0.5)';
            overlay.style.zIndex = '1999';
            document.body.appendChild(overlay);

            notification.style.position = 'fixed';
            notification.style.top = '50%';
            notification.style.left = '50%';
            notification.style.transform = 'translate(-50%, -50%)';
            notification.style.padding = '25px';
            notification.style.background = '#ffffff';
            notification.style.border = '2px solid #007bff';
            notification.style.borderRadius = '8px';
            notification.style.boxShadow = '0 4px 15px rgba(0, 0, 0, 0.3)';
            notification.style.zIndex = '2000';
            notification.style.width = '450px';
            notification.style.maxWidth = '90%';
            notification.style.textAlign = 'center';

            const title = isTemplateTest ? "Template Test Blocked" : "Popup Blocked";
            const actionText = isTemplateTest ? "template test" : "preview";

            notification.innerHTML = `
                <div style="margin-bottom:15px; font-weight:bold; font-size: 18px;">${title}</div>
                <p>Your browser blocked the ${actionText} window. You may...</p>
                <ol style="text-align: left; margin-left:30px; padding-left:0;">
                     <li>Click the button below each time to open the ${actionText}, or</li>
                   <li>Alter your browser's <em>popup blocker</em> settings to permit <em>popups</em> from this website</li>
                </ol>
                <div style="margin-top: 20px;">
                    <button id="closeNotificationBtn" class="dialog-button" style="padding:8px 16px; margin-top:5px; margin-right:10px; cursor:pointer; border:1px solid #999; border-radius:5px; background-color:#f8f9fa; color:#333;">Dismiss</button>
                    <button id="openPreviewBtn" class="dialog-button button-default" style="padding:8px 16px; margin-top:5px; cursor:pointer; background-color:#C7DFFC; color:black; border:1px solid #999; border-radius:5px; font-weight:bold;">Open ${isTemplateTest ? 'Test' : 'Preview'}</button>
                </div>
            `;

            document.body.appendChild(notification);

            // Event handlers
            function openPreviewAndClose() {
                window.open(htmlFileUrl, '_blank');
                document.body.removeChild(notification);
                document.body.removeChild(overlay);
            }

            function dismissDialogAndClose() {
                document.body.removeChild(notification);
                document.body.removeChild(overlay);
            }

            document.getElementById('openPreviewBtn').addEventListener('click', openPreviewAndClose);
            document.getElementById('closeNotificationBtn').addEventListener('click', dismissDialogAndClose);

            // Keyboard events
            function handleKeyPress(e) {
                if (e.key === 'Enter') {
                    openPreviewAndClose();
                } else if (e.key === 'Escape') {
                    dismissDialogAndClose();
                }
            }

            notification.tabIndex = -1;
            notification.addEventListener('keydown', handleKeyPress);
            setTimeout(() => notification.focus(), 100);
        }

        // Clean up temporary files
        async function deleteTemporaryFile(filePath, assnID) {
            try {
                const deleteFormData = new FormData();
                deleteFormData.append('action', 'deleteFile');
                deleteFormData.append('assn_ID', assnID);
                deleteFormData.append('pathFile', filePath);

                await fetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: deleteFormData
                });
            } catch (error) {
                console.warn('Failed to clean up temporary file:', filePath, error);
            }
        }

        // Button functions
        $("#show-btn").bind("click", function() {
            theEditor.show();
        });

        $("#hide-btn").bind("click", function() {
            theEditor.hide();
        });

        $("#get-md-btn").bind("click", function() {
            alert(theEditor.getMarkdown());
        });

        $("#get-html-btn").bind("click", function() {
            alert(theEditor.getHTML());
        });

        $("#watch-btn").bind("click", function() {
            if (window.seePreview) {
                theEditor.watch();
            } else {
                theEditor.unwatch();
            }
            window.seePreview = (window.seePreview === true ? false : true);
        });

        $("#preview-btn").bind("click", function() {
            theEditor.previewing();
        });

        $("#fullscreen-btn").bind("click", function() {
            theEditor.fullscreen();
        });

        $("#show-toolbar-btn").bind("click", function() {
            if (window.showToolbar) {
                theEditor.showToolbar();
            } else {
                theEditor.hideToolbar();
            }
            window.showToolbar = (window.showToolbar === true ? false : true);
            // theEditor.showToolbar();
        });

        $("#toc-menu-btn").click(function() {
            theEditor.config({
                tocDropdown: true,
                tocTitle: "目录 Table of Contents",
            });
        });

        $("#toc-default-btn").click(function() {
            theEditor.config("tocDropdown", false);
        });

        // Function to open a new window with a link
        function openWin(link) {
            window.open(link);
        }

        // DEBUG: Monitor preview positioning
        function logPreviewPositioning() {
            const container = document.querySelector('.EasyMDEContainer');
            const previewSide = document.querySelector('.editor-preview-side');
            const previewFull = document.querySelector('.editor-preview-full');
            const toolbar = document.querySelector('.editor-toolbar');

            console.log('=== PREVIEW POSITIONING DEBUG ===');

            if (container) {
                console.log('Container classes:', container.className);
                console.log('Container position:', {
                    position: getComputedStyle(container).position,
                    top: getComputedStyle(container).top,
                    left: getComputedStyle(container).left,
                    zIndex: getComputedStyle(container).zIndex
                });
            }

            if (previewSide) {
                console.log('Side preview display:', getComputedStyle(previewSide).display);
                console.log('Side preview position:', {
                    position: getComputedStyle(previewSide).position,
                    top: getComputedStyle(previewSide).top,
                    right: getComputedStyle(previewSide).right,
                    height: getComputedStyle(previewSide).height
                });
            }

            if (previewFull) {
                console.log('Full preview display:', getComputedStyle(previewFull).display);
                console.log('Full preview position:', {
                    position: getComputedStyle(previewFull).position,
                    top: getComputedStyle(previewFull).top,
                    left: getComputedStyle(previewFull).left,
                    right: getComputedStyle(previewFull).right,
                    bottom: getComputedStyle(previewFull).bottom,
                    zIndex: getComputedStyle(previewFull).zIndex
                });
            }

            if (toolbar) {
                console.log('Toolbar position:', {
                    position: getComputedStyle(toolbar).position,
                    top: getComputedStyle(toolbar).top,
                    zIndex: getComputedStyle(toolbar).zIndex
                });
            }
        }

        // Make debug function available globally
        window.logPreviewPositioning = logPreviewPositioning;

        // Auto-monitor preview mode changes
        setTimeout(function() {
            // Monitor for class changes on container
            if (typeof MutationObserver !== 'undefined') {
                const container = document.querySelector('.EasyMDEContainer');
                if (container) {
                    const observer = new MutationObserver(function(mutations) {
                        mutations.forEach(function(mutation) {
                            if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
                                console.log('Container class changed:', mutation.target.className);
                                setTimeout(logPreviewPositioning, 100);
                            }
                        });
                    });

                    observer.observe(container, {
                        attributes: true,
                        attributeFilter: ['class']
                    });
                }
            }

            // Also monitor preview elements directly
            const previewElements = document.querySelectorAll('.editor-preview-full, .editor-preview-side');
            previewElements.forEach(function(element) {
                if (typeof MutationObserver !== 'undefined') {
                    const observer = new MutationObserver(function(mutations) {
                        mutations.forEach(function(mutation) {
                            if (mutation.type === 'attributes' && (mutation.attributeName === 'style' || mutation.attributeName === 'class')) {
                                console.log('Preview element changed:', mutation.target.className);
                                setTimeout(logPreviewPositioning, 100);
                            }
                        });
                    });

                    observer.observe(element, {
                        attributes: true,
                        attributeFilter: ['style', 'class']
                    });
                }
            });

            console.log('Preview positioning monitoring active. Use window.logPreviewPositioning() for manual check.');

            // Test the logging function immediately
            logPreviewPositioning();
        }, 1000);

        // Also test logging immediately when page loads
        console.log('EDIT.PHP: Basic test log message');

        // DEBUG: Simple DOM change monitoring
        setTimeout(function() {
            console.log('DEBUG: Setting up simple DOM monitoring for preview elements');

            // Debug interval removed to reduce console noise
        }, 1000);
    </script>
</body>

</html>