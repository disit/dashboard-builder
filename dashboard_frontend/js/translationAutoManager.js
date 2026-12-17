/* RootAdmin controls. Status/proposals are always rendered as plain text. */
(function () {
    'use strict';
    function init() {
        var panel = document.getElementById('translation-auto');
        if (!panel) return;
        var button = document.getElementById('translation-auto-start');
        var language = document.getElementById('translation-auto-language');
        var reset = document.getElementById('translation-auto-reset');
        var status = document.getElementById('translation-auto-status');
        var results = document.getElementById('translation-auto-results');
        var log = document.getElementById('translation-auto-log');
        var logState = document.getElementById('translation-auto-log-state');
        var missingTotal = document.getElementById('translation-auto-missing-total');
        var missingRows = document.getElementById('translation-auto-missing-rows');
        var missingUpdated = document.getElementById('translation-auto-missing-updated');
        var missingGeneration = 0, lastRunState;
        var timer, posting = false, enabled = false, resumable = false, runId = null, requestGeneration = 0;
        var activePollMilliseconds = 2500, checkingWorker = false, interruptionCandidate = null, pollSequence = 0;
        var dictionary = window.translationDictionaryTable, selectedButton = document.getElementById('translation-auto-selected');
        var selectionNote = document.getElementById('translation-auto-selection-note');
        var submitted = null, readingResults = false;
        // A page reload can reconnect to the worker and refresh these rows when it finishes.
        var storageKey = 's4c.translation.selection:' + location.pathname;
        function rememberSelection(value) {
            submitted = value;
            try {
                if (value) sessionStorage.setItem(storageKey, JSON.stringify(value));
                else sessionStorage.removeItem(storageKey);
            } catch (ignore) { /* Tracking in memory still works when storage is disabled. */ }
        }
        try {
            var saved = JSON.parse(sessionStorage.getItem(storageKey));
            if (dictionary && saved && /^[a-f0-9]{32}$/.test(saved.key) && Array.isArray(saved.ids) && saved.ids.length)
                submitted = saved;
        } catch (ignore) { /* No saved selection for this tab. */ }
        function note(message) {
            if (selectionNote) { selectionNote.textContent = message; selectionNote.hidden = !message; }
        }
        function updateSelectionButton() {
            if (dictionary) dictionary.setAvailable(!button.disabled && !resumable && !posting && !submitted);
        }
        function refreshSelection(data) {
            if (!submitted || readingResults) return;
            if (data.run && data.run.id === submitted.runId && (data.busy || data.resumable || checkingWorker)) return;
            var selection = submitted;
            readingResults = true;
            api({action: 'selection_results', request_key: selection.key, ids: selection.ids}).then(function (reply) {
                if (reply.active) { selection.runId = reply.run_id; return; }
                var accepted = !!reply.run_id;
                dictionary.applyResults(selection.ids, reply.rows, accepted);
                var queued = reply.queued;
                note(accepted ? 'Selected: ' + selection.ids.length + '. Queued for translation: ' + queued +
                    '. Skipped before launch: ' + (selection.ids.length - queued) + '.' : 'Selection was not started. Check the service status and retry.');
                rememberSelection(null);
            }).catch(function () {
                note('Could not refresh the selected rows. Retrying on the next status check.');
            }).finally(function () { readingResults = false; updateSelectionButton(); });
        }
        button.disabled = true;
        function api(body) {
            var controller = new AbortController();
            var timeout = setTimeout(function () { controller.abort(); }, (body.action === 'start' || body.action === 'start_selected') ? 20000 : 10000);
            return fetch(panel.getAttribute('data-endpoint') || 'translationauto.php', {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Content-Type': 'application/json', 'X-S4C-Translation-Registration': '1',
                    'X-S4C-Translation-Csrf': panel.getAttribute('data-csrf')},
                body: JSON.stringify(body)
            }).then(function (response) {
                if (!response.ok) throw new Error('unavailable');
                return response.json();
            }).finally(function () { clearTimeout(timeout); });
        }
        function refreshMissing() {
            if (!missingTotal || !missingRows || !missingUpdated) return;
            var generation = ++missingGeneration;
            api({action: 'missing'}).then(function (data) {
                if (generation !== missingGeneration) return;
                var summary = data.missing;
                if (!summary || !Array.isArray(summary.languages)) throw new Error('unavailable');
                missingTotal.textContent = String(summary.total);
                while (missingRows.firstChild) missingRows.removeChild(missingRows.firstChild);
                summary.languages.forEach(function (entry) {
                    var row = document.createElement('tr'), name = document.createElement('td'), count = document.createElement('td');
                    name.textContent = (entry.language || 'Unspecified') + (entry.automatic ? '' : ' (not in automatic targets)');
                    count.textContent = String(entry.count);
                    row.appendChild(name); row.appendChild(count); missingRows.appendChild(row);
                });
                if (!summary.languages.length) {
                    var row = document.createElement('tr'), cell = document.createElement('td');
                    cell.colSpan = 2; cell.textContent = 'No missing translations.'; row.appendChild(cell); missingRows.appendChild(row);
                }
                missingUpdated.textContent = 'Dictionary snapshot: ' + summary.updated_at + ' UTC. Refreshed when a run stops or this page reloads.';
            }).catch(function () {
                if (generation !== missingGeneration) return;
                missingTotal.textContent = 'Unavailable';
                while (missingRows.firstChild) missingRows.removeChild(missingRows.firstChild);
                missingUpdated.textContent = 'Could not read missing translations. Reload the page to retry.';
            });
        }
        function render(data) {
            // A live worker takes precedence over a conflicting resumable snapshot.
            if (data.busy === true || data.worker_active === true)
                data = Object.assign({}, data, {busy: true, resumable: false});
            checkingWorker = false;
            if (data.resumable === true && data.run && data.run.status !== 'waiting_auth') {
                var progressCounts = data.run.counts || {};
                var progress = Object.keys(progressCounts).sort().map(function (key) { return [key, progressCounts[key]]; });
                var signature = JSON.stringify([data.run.id, data.run.status, data.run.heartbeat_at, data.run.error_code, progress]);
                var observedAt = performance.now();
                if (!interruptionCandidate || interruptionCandidate.signature !== signature)
                    interruptionCandidate = {signature: signature, seenAt: observedAt};
                checkingWorker = observedAt - interruptionCandidate.seenAt < activePollMilliseconds;
            } else interruptionCandidate = null;
            var runState = (data.run ? data.run.id + ':' + data.run.status : 'none') + ':' + (data.busy === true || checkingWorker);
            if (lastRunState !== undefined && lastRunState !== runState && data.busy !== true && !checkingWorker) refreshMissing();
            lastRunState = runState;
            enabled = data.enabled === true;
            if (dictionary && data.max_items) dictionary.setLimit(data.max_items);
            resumable = data.resumable === true && !checkingWorker;
            runId = data.run ? data.run.id : null;
            button.disabled = posting || !enabled || data.busy === true || checkingWorker;
            button.textContent = resumable ? 'Resume translation' : 'Translate missing texts';
            language.disabled = button.disabled || resumable;
            updateSelectionButton();
            refreshSelection(data);
            if (reset) {
                reset.hidden = !enabled || !resumable;
                reset.disabled = posting || button.disabled || !resumable || !runId;
            }
            if (!submitted && (resumable || data.busy || checkingWorker) && data.run) { language.value = (data.run.languages || []).length === 1 ? data.run.languages[0] : ''; }
            while (results.firstChild) results.removeChild(results.firstChild);
            if (!enabled) {
                if (logState) logState.textContent = 'Disabled';
                status.textContent = 'Manual translation is disabled. Enable it in the server configuration.';
                return;
            }
            var run = data.run, text = '';
            if (run) {
                var counts = run.counts || {};
                var authentication = run.auth_mode === 'dedicated' ? 'Technical account' :
                    (run.auth_mode === 'session' ? 'Signed-in user' : '');
                if (logState) logState.textContent = (checkingWorker ? 'Checking worker status' : (data.busy ? 'In progress' : (resumable ? 'Resume required' : run.status))) +
                    (authentication ? ' · ' + authentication : '') +
                    ' · ' + (counts.applied || 0) + ' applied · ' + (counts.review || 0) + ' review';
                if (checkingWorker) {
                    text = 'Checking whether the translation worker is still running… ';
                } else if (data.busy) {
                    text = data.already_running ? 'Translation already running. ' : 'Translation in progress. ';
                    text += 'Started by ' + (run.started_by || run.requested_by || run.origin) + ' at ' + (run.launch_at || run.started_at || run.created_at) + ' UTC. ';
                    if (!data.worker_active) text += 'Waiting for the authenticated worker. ';
                } else if (resumable) {
                    text = run.status === 'waiting_auth' ?
                        (String(run.error_code || '').indexOf('dedicated_') === 0 ?
                            'Technical authentication is unavailable or was rejected. Check dedicated credentials and API/IP permissions, then resume. ' :
                            'The session token expired or was rejected by the LLM. Sign in again or check API permissions, then resume. ') :
                        'The translation worker is not running. Resume translation to continue; the original selection is preserved. ';
                } else text = 'Last run: ' + run.status + '. ';
                if (authentication) text += 'Authentication: ' + authentication + '. ';
                text += 'Applied: ' + (counts.applied || 0) +
                    ', preserved: ' + (counts.preserved || 0) + ', review: ' + (counts.review || 0) +
                    ', deferred/errors: ' + (counts.failed || 0) +
                    (counts.cancelled ? ', cancelled: ' + counts.cancelled : '') +
                    ', pending: ' + ((counts.pending || 0) + (counts.generated || 0)) + '.';
                if (run.error_code) text += ' Error: ' + run.error_code + '.';
                (run.samples || []).forEach(function (item) {
                    var li = document.createElement('li');
                    li.textContent = item.target_language + ': ' + item.menu_text + ' → ' +
                        (item.proposed_text || '') + ' [' + item.status + ']' +
                        (item.error_code ? ' — ' + item.error_code : '');
                    results.appendChild(li);
                });
            } else {
                text = 'Ready. Start a missing-text run or check dictionary rows to translate.';
                if (logState) logState.textContent = 'Ready';
            }
            status.textContent = text;
        }
        function schedule(busy) {
            clearTimeout(timer);
            timer = setTimeout(poll, document.hidden ? 30000 : (busy ? activePollMilliseconds : 15000));
        }
        function poll() {
            if (posting) { schedule(true); return; }
            var generation = requestGeneration, sequence = ++pollSequence;
            api({action: 'status'}).then(function (data) {
                if (generation !== requestGeneration || sequence !== pollSequence) return;
                render(data); schedule(data.busy || checkingWorker);
            }).catch(function () {
                if (generation !== requestGeneration || sequence !== pollSequence) return;
                checkingWorker = false; interruptionCandidate = null;
                button.disabled = true; language.disabled = true;
                updateSelectionButton();
                if (reset) reset.disabled = true;
                var configMessage = panel.getAttribute('data-config-message');
                if (logState) logState.textContent = configMessage ? 'Configuration error' : 'Status unavailable';
                status.textContent = configMessage || 'Translation status unavailable. Check your session and the service configuration.';
                schedule(false);
            });
        }
        function start(ids) {
            if (button.disabled || (ids && (!ids.length || submitted || resumable))) return;
            var bytes = new Uint8Array(16); window.crypto.getRandomValues(bytes);
            var key = Array.prototype.map.call(bytes, function (b) {return ('0' + b.toString(16)).slice(-2);}).join('');
            requestGeneration++;
            posting = true; button.disabled = true; language.disabled = true; clearTimeout(timer);
            if (reset) reset.disabled = true;
            if (log) log.open = true;
            if (logState) logState.textContent = 'Starting…';
            status.textContent = 'Starting translation…';
            var body = {action: 'start', mode: 'apply', request_key: key};
            if (ids) {
                rememberSelection({key: key, ids: ids, runId: null});
                body.action = 'start_selected'; body.ids = ids;
                note('');
            } else body.languages = (resumable && submitted) ? [] : (language.value ? [language.value] : []);
            updateSelectionButton();
            api(body).then(function (data) {
                if (ids && data.selection_accepted === false) {
                    rememberSelection(null);
                    note('Another translation run already exists. Your selection has been kept.');
                } else if (ids && data.selection_run_id) {
                    submitted.runId = data.selection_run_id;
                    rememberSelection(submitted);
                }
                posting = false; render(data); schedule(data.busy || checkingWorker);
            }).catch(function () {
                posting = false;
                status.textContent = 'Could not confirm the start. Checking the server status…';
                poll();
            });
        }
        button.addEventListener('click', function () { start(null); });
        if (selectedButton && dictionary) selectedButton.addEventListener('click', function (event) {
            event.stopPropagation();
            if (!selectedButton.disabled) start(dictionary.ids());
        });
        if (reset) reset.addEventListener('click', function () {
            if (posting || reset.disabled || !resumable || !runId) return;
            requestGeneration++;
            posting = true; reset.disabled = true; button.disabled = true; language.disabled = true; clearTimeout(timer);
            if (log) log.open = true;
            updateSelectionButton();
            if (logState) logState.textContent = 'Resetting…';
            status.textContent = 'Resetting pending translation…';
            api({action: 'reset', run_id: runId})
                .then(function (data) { posting = false; render(data); schedule(data.busy || checkingWorker); })
                .catch(function () {
                    posting = false;
                    status.textContent = 'Could not confirm the reset. Checking the server status…';
                    poll();
                });
        });
        document.addEventListener('visibilitychange', function () {if (!document.hidden && !posting) poll();});
        refreshMissing();
        poll();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
