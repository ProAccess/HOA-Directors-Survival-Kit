(function (root) {
    function mount(host, definition, options) {
        if (!(host instanceof Element) || !host.isConnected || !host.closest('dialog')?.open) {
            throw new TypeError('Profile preview panel requires a connected host in an open dialog.');
        }
        if (typeof root.HOAProfilePreviewRoot?.mount !== 'function') {
            throw new Error('Profile preview renderer is unavailable.');
        }
        if (typeof options?.fetch !== 'function' || typeof options?.csrf !== 'string' || !options.csrf ||
            !options?.registry || typeof options.registry !== 'object' || Array.isArray(options.registry)) {
            throw new TypeError('Profile preview panel requires fetch, CSRF and organization registry.');
        }

        const panel = document.createElement('section');
        panel.className = 'hoa-profile-preview-panel';
        const heading = document.createElement('h3');
        heading.textContent = 'Profile form preview';
        const description = document.createElement('p');
        description.textContent = 'Sample entries are temporary. Button actions and uploads are unavailable.';
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        status.textContent = 'Enter sample values and check a section to preview validation.';
        const error = document.createElement('p');
        error.setAttribute('role', 'alert');
        const proof = document.createElement('section');
        proof.hidden = true;
        const proofHeading = document.createElement('h4');
        const proofBody = document.createElement('div');
        const closeProof = document.createElement('button');
        closeProof.type = 'button';
        closeProof.textContent = 'Close proof';
        closeProof.addEventListener('click', () => { proof.hidden = true; });
        proof.append(proofHeading, proofBody, closeProof);
        const rendererHost = document.createElement('div');
        panel.append(heading, description, status, error, proof, rendererHost);
        host.appendChild(panel);

        let instance;
        try {
            instance = root.HOAProfilePreviewRoot.mount(rendererHost, definition, {
                fetch: options.fetch,
                csrf: options.csrf,
                registry: options.registry,
                timeoutMs: options.timeoutMs,
                onHelpUpdated() {},
                onValuesChanged() {
                    proof.hidden = true;
                    status.textContent = 'Sample values changed. Check a section to refresh validation.';
                },
                onValidationChange(state) {
                    if (state.status === 'pending') {
                        error.textContent = '';
                        status.textContent = 'Checking sample values...';
                    } else if (state.status === 'error') {
                        status.textContent = state.message;
                    }
                },
                onCompleteness(result) {
                    status.textContent = result.complete
                        ? 'All sample entries passed validation.'
                        : 'Some sample entries need attention.';
                },
                onError(cause, source) {
                    console.error(`Profile preview ${source} failed:`, cause);
                    error.textContent = `Preview ${source} error: ${cause.message}`;
                },
                onDebug: message => console.debug('Profile preview:', message),
                notify: message => { status.textContent = message; },
                showProof(section, html) {
                    proofHeading.textContent = `Proof text: ${section.section_descrip}`;
                    proofBody.innerHTML = html;
                    proof.hidden = false;
                }
            });
        } catch (cause) {
            panel.remove();
            throw cause;
        }
        let disposed = false;
        return Object.freeze({
            root: instance.root,
            dispose() {
                if (disposed) return;
                disposed = true;
                instance.dispose();
                panel.remove();
            }
        });
    }

    root.HOAProfilePreviewPanel = Object.freeze({mount});
})(window);
