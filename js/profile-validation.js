(function () {
    'use strict';

    function create(options) {
        let revision = 0;
        let active = null;
        let state = {status: 'idle', results: null, message: ''};
        let disposed = false;

        function ensureActive() {
            if (disposed) throw new Error('Profile validation instance has been disposed.');
        }

        function snapshot() {
            const values = options.snapshot();
            const context = options.context();
            return {values, context, key: JSON.stringify([context, values])};
        }

        function publish(next) {
            state = next;
            options.onChange(next);
        }

        function invalidate() {
            ensureActive();
            revision++;
            if (active) active.controller.abort();
            active = null;
            publish({status: 'idle', results: null, message: ''});
        }

        function current() {
            ensureActive();
            if (active && snapshot().key !== active.key) invalidate();
            return state;
        }

        async function validate() {
            ensureActive();
            const input = snapshot();
            if (active && active.key === input.key && state.status === 'pending') return active.promise;
            if (active) active.controller.abort();
            const request = {key: input.key, revision: ++revision, controller: new AbortController()};
            active = request;
            let resolveRequest;
            let rejectRequest;
            request.promise = new Promise((resolve, reject) => {
                resolveRequest = resolve;
                rejectRequest = reject;
            });
            publish({status: 'pending', results: null, message: ''});

            (async () => {
                let timer;
                let abortHandler;
                try {
                    if (active !== request || request.revision !== revision) return {status: 'stale'};
                    const body = await Promise.race([
                        (async () => {
                            const response = options.request
                                ? await options.request(input, request.controller.signal)
                                : await options.fetch('/docs_factory/utilities/profile_validation.php', {
                                method: 'POST',
                                headers: {'Content-Type': 'application/json'},
                                signal: request.controller.signal,
                                body: JSON.stringify({values: input.values}),
                            });
                            if (!response.ok) throw new Error(`Profile validation request failed (${response.status}).`);
                            return response.json();
                        })(),
                        new Promise((_, reject) => {
                            timer = setTimeout(() => {
                                reject(new Error('Profile validation request timed out.'));
                                request.controller.abort();
                            }, options.timeoutMs ?? 15000);
                        }),
                        new Promise((_, reject) => {
                            abortHandler = () => reject(new Error('Profile validation request aborted.'));
                            request.controller.signal.addEventListener('abort', abortHandler, {once: true});
                        }),
                    ]);
                    const results = body?.results;
                    const expected = Object.keys(input.values).sort();
                    if (body?.success !== true || !results || typeof results !== 'object' ||
                        Array.isArray(results) || JSON.stringify(Object.keys(results).sort()) !== JSON.stringify(expected)) {
                        throw new Error('Invalid profile validation response.');
                    }
                    for (const result of Object.values(results)) {
                        if (!result || !['valid', 'invalid', 'error'].includes(result.status) ||
                            typeof result.message !== 'string' ||
                            (result.status === 'valid' && result.message !== '') ||
                            (result.status !== 'valid' && result.message === '')) {
                            throw new Error('Invalid profile validation field result.');
                        }
                    }
                    if (Object.values(results).some(result => result.status === 'error')) {
                        throw new Error('Profile validation returned an evaluation error.');
                    }
                    if (request.controller.signal.aborted) throw new Error('Profile validation request timed out.');
                    if (active !== request || request.revision !== revision || snapshot().key !== request.key) {
                        if (active === request) invalidate();
                        return {status: 'stale'};
                    }
                    const ready = {status: 'ready', results, message: ''};
                    publish(ready);
                    return ready;
                } catch (error) {
                    if (active !== request || request.revision !== revision || snapshot().key !== request.key) {
                        if (active === request) invalidate();
                        return {status: 'stale'};
                    }
                    options.onError(error);
                    if (active !== request || request.revision !== revision || snapshot().key !== request.key) {
                        if (active === request) invalidate();
                        return {status: 'stale'};
                    }
                    const failed = {status: 'error', results: null, message: 'Profile validation is unavailable. Please try again.'};
                    publish(failed);
                    return failed;
                } finally {
                    clearTimeout(timer);
                    if (abortHandler) request.controller.signal.removeEventListener('abort', abortHandler);
                }
            })().then(resolveRequest, rejectRequest);
            return request.promise;
        }

        function dispose() {
            if (disposed) return;
            disposed = true;
            revision++;
            const request = active;
            active = null;
            if (request) request.controller.abort();
        }

        return Object.freeze({current, invalidate, validate, dispose});
    }

    window.HOAProfileValidation = Object.freeze({create});
})();
