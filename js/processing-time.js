/**
 * What to tell a user about how long a document run will take, shared by Create Documents and Publish.
 *
 * Two sources, both measured: how long this kind of run usually takes on this server, and a countdown while the AI
 * customizes topics to the association's documents. With neither, nothing is said: a wrong estimate is worse than none.
 */
(function (global) {
    'use strict';

    const MARGIN = 1.2;
    const REASONS = {
        first_time: (count, adds) => `Customizing ${count} to your CC&Rs and Bylaws, which adds ${adds}. The results are saved, so your next documents will be faster.`,
        documents_changed: (count, adds) => `Your governing documents have changed or were read again. Updating ${count} adds ${adds}.`,
        guidance_updated: (count, adds) => `State guidance has been updated. Refreshing ${count} adds ${adds}.`,
        other: (count, adds) => `Updating ${count} for your association, which adds ${adds}.`
    };
    let current = null;

    /** Rounded up: finishing early is a pleasant surprise, finishing late is not. */
    function duration(seconds) {
        const minutes = Math.ceil(seconds / 60);
        return seconds < 50 ? 'less than a minute' : `about ${minutes} minute${minutes === 1 ? '' : 's'}`;
    }

    function customizationNote(work, now) {
        const topics = `${work.total} topic${work.total === 1 ? '' : 's'}`;
        const reason = (REASONS[work.reason] || REASONS.other)(topics, duration(work.total * work.perTopic * MARGIN));
        // The opening average gives way to this run's own pace as topics finish.
        const finished = work.done - work.doneAtStart;
        const pace = (work.perTopic * 3 + (work.changedAt - work.startedAt) / 1000) / (3 + finished);
        const waiting = (now - work.changedAt) / 1000;
        if (waiting > Math.max(45, pace * 4)) return `${reason} Taking longer than usual, still working.`;
        return `${reason} ${remaining(Math.max(0, pace * (work.total - work.done) - Math.min(waiting, pace)) * MARGIN)} left.`;
    }

    function remaining(seconds) {
        const text = duration(seconds);
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    async function ask(run, seconds = null) {
        const data = new FormData();
        data.append('action', 'processingTime');
        for (const [name, value] of Object.entries(run.key)) data.append(name, value);
        if (seconds !== null) data.append('seconds', String(seconds));
        const response = await global.hoaFetch(run.url, { method: 'POST', body: data });
        return response.ok ? response.json() : null;
    }

    global.HOAProcessingTime = {
        /**
         * Starts timing a run, known by its catalog `publication` ID or by its Markdown file, `entry`, from which the server
         * finds that ID. The usual time arrives shortly after; a failure to get it only means nothing is shown.
         */
        begin({ url, kind, publication = '', entry = '', format, options = [], state = '', now = Date.now() }) {
            const run = {
                url, startedAt: now, untimedMs: 0, usual: null, busy: false, work: null,
                key: { run_kind: kind, run_publication: publication, run_entry: entry, run_format: String(format || '').toLowerCase(), run_options: [...options].sort().join('+'),
                    run_state: /^[a-z]{2}$/i.test(state || '') ? state.toUpperCase() : '' }
            };
            current = run;
            ask(run).then(reply => {
                if (reply?.success) Object.assign(run, { usual: reply.usual_seconds, busy: reply.busy });
            }).catch(error => console.warn('Usual processing time unavailable:', error));
            return run;
        },

        /** Passes on the server's progress while topics are being customized; null when that step ends. */
        customizing(progress, now = Date.now()) {
            const run = current;
            if (!run) return;
            const total = Number(progress?.ai_topics_total || 0);
            if (!total) {
                if (run.work) run.untimedMs += now - run.work.startedAt;
                run.work = null;
                return;
            }
            const done = Number(progress.ai_topics_done || 0);
            if (!run.work) {
                run.work = {
                    total, done, doneAtStart: done, reason: progress.ai_reason, startedAt: now, changedAt: now,
                    perTopic: Number(progress.ai_seconds_per_topic) || 10
                };
            } else if (done !== run.work.done) {
                Object.assign(run.work, { done, changedAt: now });
            }
        },

        /** Leaves out time spent waiting for the user to answer a question. */
        exclude(milliseconds) {
            if (current) current.untimedMs += Math.max(0, milliseconds);
        },

        /** One plain-text sentence or two for the top of the status, or '' when there is nothing reliable to say. */
        note(run = current, now = Date.now()) {
            if (!run) return '';
            if (run.work) return customizationNote(run.work, now);
            const busy = run.busy ? 'The server is busy, so this may take longer.' : '';
            if (!run.usual) return busy;
            if ((now - run.startedAt - run.untimedMs) / 1000 > run.usual) return 'Taking longer than usual, still working.';
            return `This usually takes ${duration(run.usual)}.${busy ? ' ' + busy : ''}`;
        },

        /** Ends a run. Only a successful one is timed, without the customization, which is announced separately, or the user's own delays. */
        end(run, succeeded = false, now = Date.now()) {
            if (!run || run.ended) return;
            run.ended = true;
            if (run.work) run.untimedMs += now - run.work.startedAt;
            run.work = null;
            if (current === run) current = null;
            if (succeeded) {
                ask(run, Math.round((now - run.startedAt - run.untimedMs) / 100) / 10)
                    .catch(error => console.warn('Processing time not recorded:', error));
            }
        },

        current: () => current,

        /** "about 7 minutes", from seconds that already include the margin. */
        duration,

        /** Time left in work done in parts: the seconds expected for the part under way and each later one, and how long this one has run. */
        partsLeft(expected, elapsed) {
            if (elapsed > Math.max(60, expected[0] * 2)) return 'Taking longer than usual';
            return `${remaining(expected.reduce((sum, seconds) => sum + seconds, -Math.min(elapsed, expected[0])))} left`;
        }
    };
})(window);
