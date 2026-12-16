(function (root) {
    function create(data, options) {
        if (!data?.fields || typeof data.fields !== 'object' ||
            !data.formsdata || typeof data.formsdata !== 'object') {
            throw new TypeError('Profile preview proof requires isolated fields and definitions.');
        }
        if (typeof options?.fetch !== 'function' || typeof options?.onError !== 'function' ||
            typeof options?.csrf !== 'string' || !options.csrf) {
            throw new TypeError('Profile preview proof requires fetch, error and CSRF dependencies.');
        }
        if (typeof root.HOAProfileExpressionValues?.fieldValue !== 'function') {
            throw new Error('Profile preview proof value conversion is unavailable.');
        }
        const fields = data.fields;
        const definitions = data.formsdata;
        let active = null;
        let revision = 0;
        let disposed = false;

        function ensureActive() {
            if (disposed) throw new Error('Profile preview proof instance has been disposed.');
        }

        function snapshot(section) {
            if (!Object.values(definitions).includes(section)) {
                throw new Error('Proof section does not belong to this profile preview.');
            }
            const proof = section.section_proof ?? "Warning: No proof text has been provided for this section.";
            if (typeof proof !== 'string') throw new TypeError('Profile section proof must be text.');
            const types = Object.fromEntries(Object.entries(fields).map(([name, field]) => [name, field.type]));
            const values = Object.fromEntries(Object.entries(fields).map(([name, field]) =>
                [name, root.HOAProfileExpressionValues.fieldValue(field) ?? '']));
            const key = JSON.stringify({proof, types, values});
            return {key, input: JSON.parse(key)};
        }

        function invalidate() {
            ensureActive();
            revision++;
            const previous = active;
            active = null;
            if (previous) previous.controller.abort();
        }

        function isCurrent(request) {
            return !disposed && active === request && revision === request.revision &&
                Object.values(definitions).includes(request.section) &&
                snapshot(request.section).key === request.key;
        }

        function stale(request) {
            if (active === request) {
                active = null;
                revision++;
            }
            return {status: 'stale'};
        }

        function render(section) {
            ensureActive();
            const input = snapshot(section);
            if (active && active.section === section && active.key === input.key) return active.promise;
            invalidate();
            const request = {section, key: input.key, revision, controller: new AbortController()};
            active = request;
            request.promise = (async () => {
                let timer;
                let abortHandler;
                try {
                    const body = await Promise.race([
                        (async () => {
                            const response = await options.fetch('/docs_factory/utilities/form_definition_editor.php', {
                                method: 'POST',
                                headers: {'Content-Type': 'application/json'},
                                signal: request.controller.signal,
                                body: JSON.stringify({action: 'profile_preview_proof', csrf: options.csrf, ...input.input})
                            });
                            const body = await response.json();
                            if (!response.ok || body?.success !== true) {
                                throw new Error(typeof body?.error === 'string' && body.error
                                    ? body.error : `Profile proof request failed (${response.status}).`);
                            }
                            if (body.read_only !== true || typeof body.html !== 'string') {
                                throw new Error('Invalid profile proof response.');
                            }
                            return body;
                        })(),
                        new Promise((_, reject) => {
                            timer = setTimeout(() => {
                                reject(new Error('Profile proof request timed out.'));
                                request.controller.abort();
                            }, options.timeoutMs ?? 15000);
                        }),
                        new Promise((_, reject) => {
                            abortHandler = () => reject(new Error('Profile proof request aborted.'));
                            request.controller.signal.addEventListener('abort', abortHandler, {once: true});
                        })
                    ]);
                    if (!isCurrent(request)) return stale(request);
                    return {status: 'ready', html: body.html};
                } catch (error) {
                    if (!isCurrent(request)) return stale(request);
                    active = null;
                    options.onError(error);
                    return {status: 'error'};
                } finally {
                    clearTimeout(timer);
                    if (abortHandler) request.controller.signal.removeEventListener('abort', abortHandler);
                }
            })();
            return request.promise;
        }

        function isResultCurrent(section, result) {
            ensureActive();
            return !!active && active.section === section && isCurrent(active) &&
                active.result === result;
        }

        function dispose() {
            if (disposed) return;
            invalidate();
            disposed = true;
        }

        return Object.freeze({
            render(section) {
                const promise = render(section);
                const request = active;
                return promise.then(result => {
                    if (active === request && result.status === 'ready') request.result = result;
                    return result;
                });
            },
            isResultCurrent,
            invalidate,
            dispose
        });
    }

    root.HOAProfilePreviewProof = Object.freeze({create});
})(window);
