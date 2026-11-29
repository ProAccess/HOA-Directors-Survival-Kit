// Run on a page that has loaded inline-symbol-preview.js and EasyMDE.
function runInlineSymbolPreviewBrowserTests() {
    const textarea = document.createElement('textarea');
    document.body.appendChild(textarea);
    const editor = new EasyMDE({
        element: textarea, autoDownloadFontAwesome: false, spellChecker: false,
        status: false, toolbar: false,
        previewRender(text) {
            return HOAInlineSymbolPreview.render(this.parent.markdown(text), '1.15', document);
        }
    });
    try {
        const markdown = '# Choice ☐(s12pt)\n\n'
            + '- ☐(s1.4x,c#336699,y-2px) [☑](https://example.com) `☒(1.3)`\n\n'
            + '```\n▢(1.3)\n```\n\n☐(optional)\n\n'
            + '![☑(1.3)](data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7)';
        const host = document.createElement('div');
        host.innerHTML = editor.options.previewRender(markdown);
        const heading = host.querySelector('h1 .hoa-inline-symbol');
        const list = host.querySelector('li .hoa-inline-symbol');
        const link = host.querySelector('a .hoa-inline-symbol');
        if (heading?.style.fontSize !== '12pt' || list?.style.fontSize !== '1.4em'
            || list.style.color !== 'rgb(51, 102, 153)' || list.style.top !== '2px'
            || link?.textContent !== '☑' || link.style.fontSize !== '1.15em'
            || host.querySelector('li code')?.textContent !== '☒(1.3)'
            || host.querySelector('pre code')?.textContent.trim() !== '▢(1.3)'
            || host.querySelector('img')?.alt !== '☑(1.3)'
            || !host.textContent.includes('☐(optional)')) {
            throw new Error('Editor preview did not preserve symbol formatting or literal content.');
        }
        host.innerHTML = HOAInlineSymbolPreview.render('<p>☐(s0)</p>', '1.15', document);
        if (!host.querySelector('[role=alert]')?.textContent.includes('invalid options')
            || !host.querySelector('p')?.textContent.includes('☐(s0)')) {
            throw new Error('Invalid options must remain visible alongside a warning.');
        }
        host.innerHTML = HOAInlineSymbolPreview.render('☐(1.2)', '1.15', document);
        if (host.querySelector('.hoa-inline-symbol')?.style.fontSize !== '1.2em') {
            throw new Error('Top-level text should be formatted.');
        }
        host.innerHTML = HOAInlineSymbolPreview.render('<p>☐</p>', 'bad', document);
        if (!host.querySelector('[role=alert]')?.textContent.includes('administrator')) {
            throw new Error('Invalid configuration must produce a visible warning.');
        }
        return 'PASS EasyMDE preview formatting, literal content, and warnings';
    } finally {
        editor.toTextArea();
        textarea.remove();
    }
}
