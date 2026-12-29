(function (wp) {
    'use strict';
    var __ = wp.i18n.__, sprintf = wp.i18n.sprintf;
    var host = document.getElementById('rlic-health'), timer;
    if (!host) { return; }
    function refresh() {
        if (document.hidden) { return; }
        wp.apiFetch({path:'/rlic/v1/status'}).then(function (state) {
            host.replaceChildren();
            var summary = document.createElement('p');
            /* translators: 1: indexed posts, 2: scanned posts, 3: pending jobs, 4: running jobs, 5: failed jobs. */
            summary.textContent = sprintf(__('Indexed: %1$d · Scanned: %2$d · Pending: %3$d · Running: %4$d · Failed: %5$d', 'related-links-inside-content'), state.indexed, state.scanned, state.pending, state.running, state.failed);
            host.append(summary);
            if (state.stalled) { var warning = document.createElement('p'); warning.textContent = __('Background work is overdue. Check WP-Cron or run wp rlic process with your existing scheduler.', 'related-links-inside-content'); host.append(warning); }
            state.errors.forEach(function (error) {
                var line = document.createElement('p');
                line.textContent = '#' + error.post_id + ' (' + error.kind + '): ' + error.error;
                host.append(line);
            });
            if (state.scanning || state.pending || state.running) { timer = setTimeout(refresh, 10000); }
        }).catch(function () { host.textContent = __('Could not refresh index status. Reload the page to try again.', 'related-links-inside-content'); });
    }
    document.addEventListener('visibilitychange', function () { clearTimeout(timer); if (!document.hidden) { refresh(); } });
    refresh();
}(window.wp));
