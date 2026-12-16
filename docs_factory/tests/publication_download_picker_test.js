async function runPublicationDownloadPickerTests() {
    const response = await fetch('../pages/publish.php');
    const source = await response.text();
    const start = source.indexOf('    function initializePublicationDownloadPicker()');
    const end = source.indexOf('    /**', start);
    if (start < 0 || end < start) throw new Error('Download picker source not found.');
    const fixture = document.createElement('section');
    fixture.style.cssText = 'position:absolute;left:-10000px;';
    fixture.innerHTML = `
        <input id="modal_prePublished" type="checkbox">
        <input id="modal_customize" type="checkbox" checked>
        <input id="modal_allowAiEnhancement" type="checkbox" checked>
        <div id="modal_customizationSettings"></div>
        <fieldset id="modal_availableDownloads">
            <input id="modal_downloadBaseName" readonly>
            <input data-publication-available-format type="checkbox" value="docx" aria-readonly="true" onclick="event.preventDefault()">
            <input data-publication-available-format type="checkbox" value="pdf" aria-readonly="true" onclick="event.preventDefault()">
            <button id="modal_chooseDownloadFiles" type="button">Choose/replace download files</button>
            <div id="modal_downloadStatus"></div>
        </fieldset>`;
    document.body.append(fixture);
    let nativeInput;
    const scopedDocument = {
        getElementById: id => fixture.querySelector('#' + id),
        createElement: tag => {
            const element = document.createElement(tag);
            if (tag === 'input') {
                nativeInput = element;
                element.click = () => { browserOpen = true; opens++; };
            }
            return element;
        },
        createTextNode: text => document.createTextNode(text)
    };
    const panel = fixture.querySelector('fieldset');
    let browserOpen = false;
    let fileSelected = null;
    let opens = 0;
    const prePublished = fixture.querySelector('#modal_prePublished');
    let formats = [];
    let failure = false;
    let selectedSource = '';
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const wait = async predicate => {
        for (let i = 0; i < 100; i++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 10));
        }
        throw new Error('Timed out waiting for picker update.');
    };

        async function runPublicationDownloadFileManagerTests() {
            const response = await fetch('../pages/edit.php');
            const source = await response.text();
            const extract = (start, end) => {
                const first = source.indexOf(start);
                const last = source.indexOf(end, first);
                if (first < 0 || last < first) throw new Error('File Manager source not found: ' + start);
                return source.slice(first, last);
            };
            const fixture = document.createElement('section');
            fixture.style.cssText = 'position:absolute;left:-10000px;';
            document.body.append(fixture);
            const scopedDocument = {
                querySelector: selector => fixture.querySelector(selector),
                querySelectorAll: selector => fixture.querySelectorAll(selector),
                getElementById: id => fixture.querySelector('#' + id),
                addEventListener() {},
                removeEventListener() {}
            };
            let files = [
                { name: 'images-md', type: 'directory' },
                { name: 'Ready.PDF', type: 'file', size: 100 },
                { name: 'Ready.docx', type: 'file', size: 200 },
                { name: 'Preview.html', type: 'file', size: 100 },
                { name: 'Chapter.md', type: 'file', size: 100 }
            ];
            let selected = '';
            let alert = '';
            let checks = 0;
            const check = (condition, message) => {
                if (!condition) throw new Error(message);
                checks++;
            };
            const dialogMock = options => {
                const dialog = document.createElement('div');
                dialog.className = 'non-modal-dialog';
                dialog.innerHTML = options.dialogMsg;
                const footer = document.createElement('footer');
                for (const item of options.rightButtons) {
                    const button = document.createElement('button');
                    button.textContent = item.text;
                    button.setAttribute('onclick', item.onClick);
                    footer.append(button);
                }
                dialog.append(footer);
                fixture.append(dialog);
                options.onOpen?.();
            };
            const code = extract('        async function openFileBrowser(', '        // --- Function to update existing browser view ---') +
                extract('        function generateFileTableRows(', '        // Helper function to determine if a file can be previewed');
            const open = new Function('document', 'getFileList', 'showDialog', 'showAlert',
                'generateDirectoryOptions', 'isEditingMarkdownFile', 'sortFiles', 'updateSortIndicators',
                'setTimeout', 'isDocumentChanged', 'currentPathFile', 'currentFile',
                'let currentFileTypeFilter; let currentFileList; let selectedFilePathForOpen; let currentSortColumn="name"; let currentSortDirection="asc";\n' +
                code + '\nreturn openFileBrowser;'
            )(scopedDocument, async () => ({ files }), dialogMock, message => { alert = message; },
                () => '', () => false, list => list, () => {}, callback => callback(), false, '', '');
            const selectRow = new Function('document', 'selectFileForOpening',
                extract('        function handleRowClick(', '        function handleDoubleClick(') +
                '\nreturn handleRowClick;'
            )(scopedDocument, row => {
                fixture.querySelectorAll('.selected-row').forEach(other => other.classList.remove('selected-row'));
                row.classList.add('selected-row');
            });
            try {
                await open('1', 'Guide/', null, 'publication_download_selection', path => { selected = path; });
                let browser = fixture.querySelector('.file-browser-dialog');
                check(browser.textContent.includes('Select PDF (.pdf) or Word (.docx) file for user to download:'), 'Selection instructions appear in File Manager.');
                check(browser.textContent.includes('images-md') && browser.textContent.includes('Ready.PDF') &&
                    browser.textContent.includes('Ready.docx'), 'Folders and both formats are listed.');
                check(!browser.textContent.includes('Chapter.md') && !browser.textContent.includes('Preview.html'), 'Other file types are filtered.');
                check(!browser.querySelector('.file-browser-actions'), 'Editing actions are omitted in selection mode.');
                const dialog = browser.closest('.non-modal-dialog');
                check(getComputedStyle(dialog).zIndex === '3002', 'Download File Manager appears above Publication Properties.');
                check(dialog.querySelector('footer').textContent === 'CancelSelect', 'Footer contains Cancel and Select.');
                dialog.dispatchEvent(new CustomEvent('publicationDownloadSelected'));
                check(alert.includes('Select a PDF') && !selected, 'Select without a file reports validation.');
                const row = browser.querySelector('tr[data-file-path="Guide/Ready.PDF"]');
                check(!!row, 'PDF row keeps its server path.');
                selectRow(new MouseEvent('click'), row, row.dataset.filePath);
                dialog.dispatchEvent(new CustomEvent('publicationDownloadSelected'));
                check(selected === 'Guide/Ready.PDF' && !dialog.isConnected, 'Select routes the chosen file to its callback and closes only the browser.');
                files = [{ name: 'Other.docx', type: 'file', size: 200 }];
                selected = '';
                await open('1', 'Guide/images-md/', null, 'publication_download_selection', path => { selected = path; });
                browser = fixture.querySelector('.file-browser-dialog');
                browser.querySelector('tr[data-file-path]').dispatchEvent(new MouseEvent('dblclick', { bubbles: true }));
                check(selected === 'Guide/images-md/Other.docx', 'Double-click routes selection from a nested folder.');
                check(fixture.isConnected, 'Originating properties container survives browser selection.');
                return { checks };
            } finally {
                fixture.remove();
            }
        }
    const mockFetch = async (url, options) => {
        const data = options.body;
        check(data.get('publicationEntryPath') === 'My_Template/Universal Guide.md', 'Request keeps the originating entry.');
        check(data.get('forceAuthorMode') === 'true', 'Request uses author storage.');
        if (data.get('operation') === 'upload') {
            selectedSource = data.getAll('downloadFiles[]').map(file => file.name).join(',');
            if (failure) return { ok: false, json: async () => ({ success: false, message: 'Cannot copy selected file.' }) };
            formats = ['docx', 'pdf'];
        }
        return { ok: true, json: async () => ({
            success: true, base_name: 'Universal Guide', available_formats: formats
        }) };
    };
    const initialize = new Function('document', 'getLastPublicationSelection', 'getCurrentModeForStorage',
        'fields', 'hoaFetch', 'console', 'openFileBrowser',
        source.slice(start, end) + '\nreturn initializePublicationDownloadPicker;'
    )(scopedDocument, () => ({ selectedMdFile: 'My_Template/Universal Guide.md' }), () => 'author',
        { assn_ID: { value: '1' } }, mockFetch, { error() {} },
        async (id, path, activeFile, mode, callback) => {
            check(id === '1' && path === 'templates/My_Template/' && activeFile === null, 'File Manager starts in originating template folder with root navigation.');
            check(mode === 'publication_download_selection', 'File Manager uses dedicated selection mode.');
            fileSelected = callback;
            browserOpen = true;
            opens++;
        });
    try {
        initialize();
        await wait(() => fixture.querySelector('#modal_downloadBaseName').value === 'Universal Guide');
        check(!browserOpen, 'Opening Properties does not force a picker.');
        const customize = fixture.querySelector('#modal_customize');
        const allowAi = fixture.querySelector('#modal_allowAiEnhancement');
        check(panel.hidden && !customize.disabled && !allowAi.disabled, 'Ordinary customized publication enables both controls.');
        customize.checked = false;
        panel.onDeliveryChanged();
        check(allowAi.disabled && allowAi.checked, 'Disabling Customize disables AI without losing its preference.');
        customize.checked = true;
        panel.onDeliveryChanged();
        check(!allowAi.disabled && allowAi.checked, 'Re-enabling Customize restores AI availability.');
        prePublished.checked = true;
        panel.onDeliveryChanged();
        check(!panel.hidden && customize.disabled && allowAi.disabled, 'Pre-published enables downloads and disables both settings.');
        await panel.onCustomizationChanged();
        check(!browserOpen, 'Selecting Pre-published waits for user activation of the native chooser.');
        fixture.querySelector('#modal_chooseDownloadFiles').click();
        check(nativeInput.type === 'file' && nativeInput.multiple && nativeInput.accept === '.pdf,.docx',
            'Native chooser supports PDF and Word multi-selection.');
        browserOpen = false;
        check(prePublished.checked, 'Cancel leaves the properties setting and dialog in place.');
        fixture.querySelector('#modal_chooseDownloadFiles').click();
        await wait(() => browserOpen);
        failure = true;
        browserOpen = false;
        const selectFiles = () => {
            const transfer = new DataTransfer();
            transfer.items.add(new File(['PDF'], 'Imported Guide.PDF', { type: 'application/pdf' }));
            transfer.items.add(new File(['Word'], 'Imported Guide.docx'));
            nativeInput.files = transfer.files;
            nativeInput.dispatchEvent(new Event('change'));
        };
        selectFiles();
        await wait(() => !panel.downloadImportPending && fixture.querySelector('#modal_downloadStatus').textContent.includes('Cannot copy'));
        check(fixture.isConnected, 'Failed copy preserves properties for retry and reports an error.');
        check(!panel.querySelector('[value="pdf"]').checked, 'Failed import does not promise a download.');
        failure = false;
        fixture.querySelector('#modal_chooseDownloadFiles').click();
        await wait(() => browserOpen);
        browserOpen = false;
        selectFiles();
        await wait(() => !panel.downloadImportPending && panel.querySelector('[value="pdf"]').checked);
        check(selectedSource === 'Imported Guide.PDF,Imported Guide.docx', 'Both native-selected files are uploaded.');
        check(Array.from(panel.querySelectorAll('[data-publication-available-format]')).every(input => input.checked && !input.disabled && input.getAttribute('aria-readonly') === 'true'),
            'Successful imported formats are checked, noneditable indicators.');
        const pdf = panel.querySelector('[value="pdf"]');
        const checkedStyle = getComputedStyle(pdf);
        check(checkedStyle.appearance === 'auto' && checkedStyle.filter === 'none',
            'Read-only indicators retain normal native appearance without disabled fading.');
        pdf.click();
        check(pdf.checked, 'Click cannot change reported PDF availability.');
        pdf.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 0 }));
        check(pdf.checked, 'Keyboard-style activation cannot change reported availability.');
        check(fixture.querySelector('#modal_downloadBaseName').readOnly, 'Destination base name is permanently read-only.');
        const priorOpens = opens;
        await panel.onCustomizationChanged();
        check(opens === priorOpens, 'Existing downloads do not force another picker.');
        return { checks };
    } finally {
        fixture.remove();
    }
}
