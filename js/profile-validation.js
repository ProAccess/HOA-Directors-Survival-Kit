(function () {
    'use strict';

    function create(options) {
        let revision = 0;
        let active = null;
        let state = {status: 'idle', results: null, message: ''};

        function snapshot() {
            const values = options.snapshot();
            return {values, key: JSON.stringify([options.context(), values])};
        }

        function publish(next) {
            state = next;
            options.onChange(next);
        }

        function invalidate() {
            revision++;
            if (active) active.controller.abort();
            active = null;
            publish({status: 'idle', results: null, message: ''});
        }

        function current() {
            if (active && snapshot().key !== active.key) invalidate();
            return state;
        }

        async function validate() {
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
                try {
                    if (active !== request || request.revision !== revision) return {status: 'stale'};
                    const body = await Promise.race([
                        (async () => {
                            const response = await options.fetch('/docs_factory/utilities/profile_validation.php', {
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
                                request.controller.abort();
                                reject(new Error('Profile validation request timed out.'));
                            }, options.timeoutMs ?? 15000);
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
                }
            })().then(resolveRequest, rejectRequest);
            return request.promise;
        }

        return Object.freeze({current, invalidate, validate});
    }

    window.HOAProfileValidation = Object.freeze({create});
})();
