(function () {
    'use strict';
    function create(options) {
        const slots = new Map();
        const requests = new Map();
        let config = options;
        let disposed = false;
        const state = Vue.observable({revision: 0});

        function ensureActive() {
            if (disposed) {
                const error = new Error('Profile help instance has been disposed.');
                error.name = 'AbortError';
                throw error;
            }
        }

        function snapshot(source, definitions) {
            ensureActive();
            const values = {};
            const types = {};
            for (const section of Object.values(definitions)) {
                if (!section || typeof section !== 'object') continue;
                for (const [name, field] of Object.entries(section)) {
                    if (!field || typeof field !== 'object' || !field.type) continue;
                    types[name] = field.type;
                    const input = source[name];
                    const record = input && typeof input === 'object'
                        ? {...field, ...input} : {...field, value: input ?? field.default_value ?? ''};
                    values[name] = config.fieldValue(record) ?? '';
                }
            }
            return {values, types};
        }

        function messages(definitions) {
            return [...new Set(Object.values(definitions).flatMap(section =>
                section && typeof section === 'object' ? Object.values(section)
                    .filter(field => field && typeof field.hlpMsg === 'string')
                    .map(field => field.hlpMsg) : []))];
        }

        function unavailable(expression, pending = false) {
            return pending ? '[Loading help...]' : config.author()
                ? `[Help unavailable: {${expression}}]` : '[Help unavailable]';
        }

        function render(text, results, pending = false) {
            const expressions = config.parse(text);
            let output = '';
            let offset = 0;
            for (const item of expressions) {
                output += text.slice(offset, item.startIndex);
                const result = results?.get(item.innerExpression);
                output += !item.isIncomplete && result?.success && result.result !== null
                    ? String(result.result) : unavailable(item.innerExpression, pending && !item.isIncomplete);
                offset = item.endIndex;
            }
            return output + text.slice(offset);
        }

        function entry(source, definitions, extra = '') {
            const input = snapshot(source, definitions);
            const texts = messages(definitions);
            if (extra && !texts.includes(extra)) texts.push(extra);
            const key = JSON.stringify([input, texts, config.author()]);
            let slot = slots.get(source);
            if (!slot || slot.key !== key) {
                if (slot?.timer) clearTimeout(slot.timer);
                slot = {key, input, texts, results: null, promise: null, timer: null};
                slots.set(source, slot);
                if (slots.size > 4) {
                    const oldest = slots.keys().next().value;
                    const removed = slots.get(oldest);
                    if (removed.timer) clearTimeout(removed.timer);
                    slots.delete(oldest);
                }
            }
            return slot;
        }

        async function fetchResults(slot, source) {
            const parsed = slot.texts.flatMap(text => config.parse(text));
            for (const item of parsed.filter(item => item.isIncomplete)) {
                console.warn('Profile help expression failed:', item.innerExpression, 'Incomplete help expression.');
            }
            const expressions = [...new Set(parsed.filter(item => !item.isIncomplete).map(item => item.innerExpression))];
            const results = new Map();
            try {
                for (let offset = 0; offset < expressions.length; offset += 200) {
                    ensureActive();
                    const batch = expressions.slice(offset, offset + 200);
                    const controller = new AbortController();
                    const timeout = setTimeout(() => controller.abort(), 15000);
                    requests.set(controller, timeout);
                    let body;
                    try {
                        const response = await config.fetch('/docs_factory/utilities/profile_help.php', {
                            method: 'POST', headers: {'Content-Type': 'application/json'}, signal: controller.signal,
                            body: JSON.stringify({expressions: batch, ...slot.input}),
                        });
                        if (!response.ok) throw new Error(`Profile help request failed (${response.status}).`);
                        body = await response.json();
                        ensureActive();
                    } finally {
                        clearTimeout(timeout);
                        requests.delete(controller);
                    }
                    if (!body || body.success !== true || !Array.isArray(body.results) || body.results.length !== batch.length) {
                        throw new Error(body?.error || 'Invalid profile help response.');
                    }
                    body.results.forEach(result => {
                        if (!result || typeof result.success !== 'boolean' ||
                            (result.success && result.result !== null && !['string', 'number', 'boolean'].includes(typeof result.result))) {
                            throw new Error('Invalid profile help result.');
                        }
                        if (typeof result.result === 'number' && !Number.isFinite(result.result)) {
                            throw new Error('Invalid numeric profile help result.');
                        }
                    });
                    body.results.forEach((result, index) => {
                        if (!result.success || result.result === null) {
                            console.warn('Profile help expression failed:', batch[index], result.error || 'Null help result.');
                        }
                        results.set(batch[index], result);
                    });
                }
            } catch (error) {
                ensureActive();
                console.error('Profile help unavailable:', error);
                for (const expression of expressions) {
                    if (!results.has(expression)) results.set(expression, {success: false, result: null});
                }
            }
            slot.results = results;
            if (!disposed && slots.get(source) === slot) {
                state.revision++;
                config.updated();
            }
            return results;
        }

        function start(slot, source) {
            ensureActive();
            if (!slot.promise) slot.promise = fetchResults(slot, source);
            return slot.promise;
        }

        function schedule(slot, source) {
            if (!slot.results && !slot.promise && !slot.timer) {
                slot.timer = setTimeout(() => {
                    slot.timer = null;
                    start(slot, source).catch(error => {
                        if (!disposed) console.error('Profile help unavailable:', error);
                    });
                }, 120);
            }
        }

        return Object.freeze({
            state,
            configure(options) {ensureActive(); config = options;},
            snapshot,
            read(text, source, definitions) {
                ensureActive();
                void state.revision;
                if (!config.parse(text).length) return text;
                const slot = entry(source, definitions, text);
                schedule(slot, source);
                return render(text, slot.results, !slot.results);
            },
            async ready(source, definitions) {
                ensureActive();
                const slot = entry(source, definitions);
                if (slot.timer) {clearTimeout(slot.timer); slot.timer = null;}
                const results = slot.results || await start(slot, source);
                ensureActive();
                return text => {ensureActive(); return render(text, results);};
            },
            refresh(sources, definitions) {
                ensureActive();
                for (const source of sources) {
                    const slot = entry(source, definitions);
                    schedule(slot, source);
                }
            },
            dispose() {
                if (disposed) return;
                disposed = true;
                for (const slot of slots.values()) {
                    if (slot.timer) clearTimeout(slot.timer);
                }
                slots.clear();
                for (const [controller, timeout] of requests) {
                    clearTimeout(timeout);
                    controller.abort();
                }
                requests.clear();
            },
        });
    }

    const live = create();
    const {dispose, ...liveApi} = live;
    window.HOAProfileHelp = Object.freeze({
        ...liveApi,
        create,
        refresh() {
            const sources = [fields];
            if (typeof selectedTemplateProfile !== 'undefined' && selectedTemplateProfile) sources.push(selectedTemplateProfile);
            live.refresh(sources, formsdata);
            const panel = document.getElementById('panelVariablesContent');
            if (panel) panel.innerHTML = getVariablesTabContent();
        }
    });
})();
