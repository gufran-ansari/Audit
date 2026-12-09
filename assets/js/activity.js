/**
 * Background audit activity.
 *
 * - Shows a small spinning ring in the top bar while any audit you can see is
 *   running or queued (hover for project and progress, click to open it).
 * - While a job is active, asks the server to process the next batch, so
 *   audits keep moving whenever any app page is open (cron does this too).
 *   The project page runs its own loop; this one stands down there.
 */
(function () {
    'use strict';

    var indicator = document.getElementById('bgJobIndicator');
    if (!indicator || !window.UI) return;

    var pct = document.getElementById('bgJobPct');
    var timer = null;
    var processing = false;

    function render(jobs) {
        if (!jobs.length) {
            indicator.classList.add('hidden');
            indicator.classList.remove('inline-flex');
            return;
        }
        var running = jobs.filter(function (j) { return j.status === 'processing'; })[0] || jobs[0];
        var p = Math.round(Number(running.progress_percent || 0));
        indicator.classList.remove('hidden');
        indicator.classList.add('inline-flex');
        indicator.href = '/project.php?uuid=' + encodeURIComponent(running.project_uuid) + '#urls';
        pct.textContent = p + '%';
        var lines = jobs.map(function (j) {
            return (j.status === 'queued' ? 'Waiting: ' : 'Auditing: ') + j.project_name + ', ' +
                Number(j.processed_pages || 0).toLocaleString() + ' of ' + Number(j.total_pages || 0).toLocaleString() + ' pages';
        });
        indicator.setAttribute('data-tip', lines.join('\n') + '\nRuns in the background. Click to open.');
        indicator.setAttribute('aria-label', lines.join('. '));
    }

    function nudge() {
        // The project page drives processing itself (project-audits.js)
        if (processing || window.__projectJobLoop) return;
        processing = true;
        UI.api('/api/jobs', { action: 'process' }, 'POST').then(function () { processing = false; }, function () { processing = false; });
    }

    function poll() {
        UI.api('/api/jobs', { action: 'active' }).then(function (res) {
            var jobs = (res && res.success && res.jobs) || [];
            render(jobs);
            if (jobs.length) nudge();
            schedule(jobs.length ? 5000 : 30000);
        });
    }

    function schedule(ms) {
        clearTimeout(timer);
        timer = setTimeout(poll, ms);
    }

    // Other scripts call this right after starting a job
    window.AuditActivity = { refresh: function () { schedule(300); } };

    document.addEventListener('visibilitychange', function () { if (!document.hidden) schedule(500); });
    poll();
})();
