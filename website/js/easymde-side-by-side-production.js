/**
 * EasyMDE Enhancement - Image URL Processing Only
 * 
 * This script provides MINIMAL enhancement to EasyMDE's native functionality:
 * 1. Processes image URLs in preview content for proper display
 * 2. Works with ALL three native modes: Preview, Side-by-Side, Fullscreen
 * 3. Does NOT interfere with native button states or mode toggling
 * 4. Uses native EasyMDE's previewRender option for seamless integration
 *
 * ARCHITECTURE NOTES:
 * - Completely relies on EasyMDE's native mode handling
 * - Only provides custom image URL processing enhancement
 * - Runs in shared JavaScript scope with profiler_form.php and included files
 * - Relies on window.theEditor global from EasyMDE initialization
 */

// Function to log messages with timestamp
function logSideBySide(message, data) {
    const timestamp = new Date().toISOString().substring(11, 19);
    console.log(`[Enhancement ${timestamp}] ${message}`, data || '');
}

/**
 * Process image URLs to resolve relative paths correctly for preview
 * Since EasyMDE preview doesn't inherit base tag, we need to resolve paths explicitly
 */
function processImageUrls(html) {
    return html.replace(/<img([^>]*)\ssrc="([^"]*)"([^>]*)>/gi, function (match, beforeSrc, src, afterSrc) {
        // Skip if already absolute URL
        if (src.startsWith('http://') || src.startsWith('https://') || src.startsWith('data:')) {
            return match;
        }

        logSideBySide(`🔧 Processing image path: ${src}`);

        // Get the base URL from the base tag set by edit.php
        const baseTag = document.getElementById('editor-base-tag');
        let resolvedSrc = src;

        if (baseTag && baseTag.href) {
            // Construct the full URL using the base tag href
            const baseUrl = baseTag.href.endsWith('/') ? baseTag.href : baseTag.href + '/';
            resolvedSrc = baseUrl + src;
            logSideBySide(`🔧 Resolved image URL: ${resolvedSrc}`);
        } else {
            logSideBySide(`⚠️ No base tag found, using original path: ${src}`);
        }

        // Still add styling for better preview appearance
        return `<img${beforeSrc} src="${resolvedSrc}"${afterSrc} style="max-width: 100%; height: auto; margin: 10px 0; border: 1px solid #ddd; border-radius: 4px;">`;
    });
}

document.addEventListener('DOMContentLoaded', function () {
    logSideBySide('Image URL enhancement script loaded');

    // Wait for EasyMDE to initialize
    (function checkForEditor() {
        if (!window.theEditor || !document.querySelector('.CodeMirror')) {
            setTimeout(checkForEditor, 300);
            return;
        }

        logSideBySide('Editor found, enhancing native EasyMDE preview rendering');

        // Store the original previewRender function
        const originalPreviewRender = window.theEditor.options.previewRender;

        // Override previewRender to add image URL processing
        window.theEditor.options.previewRender = function (plainText, preview) {
            logSideBySide('🔄 previewRender called with text length:', plainText?.length || 0);

            // Call original preview render (which calls theEditor.markdown)
            let html;
            if (originalPreviewRender) {
                html = originalPreviewRender.call(this, plainText, preview);
                logSideBySide('📝 UPDATED VERSION - Original preview render result:', typeof html, `"${html}"`);
            } else {
                // Fallback to default behavior
                if (window.theEditor && typeof window.theEditor.markdown === 'function') {
                    html = window.theEditor.markdown(plainText);
                    logSideBySide('📝 UPDATED VERSION - Fallback markdown result:', typeof html, `"${html}"`);
                } else {
                    html = plainText;
                    logSideBySide('📝 UPDATED VERSION - No markdown processor available, using plain text');
                }
            }

            // 🔧 FIX: If we got back the same text as input, empty string, or no HTML, the markdown processor isn't working
            // Let's do our own basic markdown processing
            logSideBySide('🔍 Detailed analysis:',
                `html type: ${typeof html}, length: ${html?.length || 0}, value: "${html}", charCodes: [${html ? Array.from(html).map(c => c.charCodeAt(0)).join(',') : 'none'}]`);
            logSideBySide('🔍 Condition checks:',
                `html === plainText: ${html === plainText}, 
                 !html: ${!html}, 
                 html.trim() === '': ${html && html.trim() === ''}, 
                 !html.includes('<'): ${html && !html.includes('<')}`);

            if (html === plainText || !html || (html && html.trim() === '') || (html && !html.includes('<'))) {
                logSideBySide('🔧 TRIGGERING MANUAL CONVERSION with input:', plainText?.substring(0, 100));

                // Manual markdown processing for images
                html = plainText.replace(/!\[([^\]]*)\]\(([^)]+)\)(\{[^}]*\})?/g, function (match, alt, src, options) {
                    logSideBySide('🖼️ Converting markdown image:', match);
                    return `<img src="${src}" alt="${alt}" />`;
                });

                // Basic header processing
                html = html.replace(/^# (.+)$/gm, '<h1>$1</h1>');
                html = html.replace(/^## (.+)$/gm, '<h2>$1</h2>');
                html = html.replace(/^### (.+)$/gm, '<h3>$1</h3>');

                // Template expression processing (don't break these)
                html = html.replace(/\{([^}]+)\}/g, '<code style="background: #f0f0f0; padding: 2px 4px; border-radius: 3px;">{$1}</code>');

                // Basic paragraph processing - split by double newlines
                const paragraphs = html.split(/\n\s*\n/);
                html = paragraphs.map(p => {
                    p = p.trim();
                    if (p.length === 0) return '';
                    // Don't wrap headers or images in paragraphs
                    if (p.startsWith('<h') || p.startsWith('<img')) return p;
                    return `<p>${p.replace(/\n/g, '<br>')}</p>`;
                }).filter(p => p.length > 0).join('\n');

                logSideBySide('📝 Manual markdown processing completed:', html.substring(0, 150));
            }

            // 🔧 FIX: EasyMDE's markdown processor wraps image markdown in <p> tags instead of converting to <img>
            // Let's convert any wrapped markdown image syntax to actual <img> tags
            if (html) {
                logSideBySide('🔧 Checking for wrapped markdown images in HTML:', html.substring(0, 200));

                // Convert markdown images that are wrapped in <p> tags to actual <img> tags
                html = html.replace(/<p>!\[([^\]]*)\]\(([^)]+)\)(\{[^}]*\})?<\/p>/g, function (match, alt, src, options) {
                    logSideBySide('🔧 Converting wrapped markdown image to img tag:', match);
                    return `<img src="${src}" alt="${alt}" />`;
                });

                // Also handle inline markdown images (not wrapped in <p>)
                html = html.replace(/!\[([^\]]*)\]\(([^)]+)\)(\{[^}]*\})?/g, function (match, alt, src, options) {
                    logSideBySide('🔧 Converting inline markdown image to img tag:', match);
                    return `<img src="${src}" alt="${alt}" />`;
                });

                logSideBySide('🔧 After markdown image conversion:', html.substring(0, 200));
            }

            // Process image URLs if we got HTML content
            if (typeof html === 'string' && html.includes('<img')) {
                const processedHtml = processImageUrls(html);
                logSideBySide('🖼️ Image URL processing completed, images found:', processedHtml !== html);
                return processedHtml;
            } else {
                logSideBySide('⚠️ No HTML img tags found to process, returning as-is');
                return html;
            }
        };

        logSideBySide('Native EasyMDE preview rendering enhanced with image URL processing');
    })();
});