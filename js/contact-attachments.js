(function () {
    'use strict';
    const form = document.getElementById('msg_form');
    const input = document.getElementById('contact_files');
    const drop = document.getElementById('drop-area');
    const list = document.getElementById('contact_file_list');
    const total = document.getElementById('contact_file_total');
    const error = document.getElementById('contact_file_error');
    const maxFiles = Number(form.dataset.maxFiles);
    const maxBytes = Number(form.dataset.maxBytes);
    let files = [];

    function render() {
        list.replaceChildren();
        files.forEach((file, index) => {
            const item = document.createElement('li');
            item.append(document.createTextNode(`${file.name} (${(file.size / 1000000).toFixed(2)} MB) `));
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-outline-secondary';
            remove.textContent = 'Remove';
            remove.setAttribute('aria-label', `Remove ${file.name}`);
            remove.addEventListener('click', () => {
                files.splice(index, 1);
                error.textContent = '';
                render();
            });
            item.append(remove);
            list.append(item);
        });
        const bytes = files.reduce((sum, file) => sum + file.size, 0);
        total.textContent = `${(bytes / 1000000).toFixed(2)} MB (${bytes.toLocaleString()} bytes) of ${(maxBytes / 1000000).toFixed(2)} MB`;
    }

    function add(incoming) {
        const selected = [...incoming];
        if (files.length + selected.length > maxFiles) {
            error.textContent = `Select no more than ${maxFiles} files.`;
        } else if ([...files, ...selected].reduce((sum, file) => sum + file.size, 0) > maxBytes) {
            error.textContent = 'The combined attachment size exceeds the allowed limit.';
        } else {
            files.push(...selected);
            error.textContent = '';
            render();
        }
        input.value = '';
    }

    input.addEventListener('change', () => add(input.files));
    for (const event of ['dragenter', 'dragover']) {
        drop.addEventListener(event, e => {
            e.preventDefault();
            drop.classList.add('highlight');
        });
    }
    for (const event of ['dragleave', 'drop']) {
        drop.addEventListener(event, e => {
            e.preventDefault();
            drop.classList.remove('highlight');
        });
    }
    drop.addEventListener('drop', e => add(e.dataTransfer.files));
    form.addEventListener('formdata', e => {
        e.formData.delete('attachments[]');
        for (const file of files) e.formData.append('attachments[]', file, file.name);
    });
    form.addEventListener('reset', () => {
        files = [];
        error.textContent = '';
        render();
    });
    render();
}());
