(function (wp) {
    'use strict';
    var __ = wp.i18n.__, sprintf = wp.i18n.sprintf, _n = wp.i18n._n;
    function setup() {
        var root = document.getElementById('rlic-settings');
        if (!root || root.dataset.ready) { return; }
        var automatic = root.querySelector('#rlic-automatic'), placement = root.querySelector('#rlic-placement');
        var label = root.querySelector('#rlic-label'), count = root.querySelector('#rlic-count'), mode = root.querySelector('#rlic-mode');
        var gap = root.querySelector('#rlic-gap'), maximum = root.querySelector('#rlic-inline-max');
        function number(input, low, high) { return Math.max(low, Math.min(high, Number(input.value) || low)); }
        function preview() {
            var inline = automatic.checked && placement.value === 'inline', limit = number(count, 1, 12), heading = label.value.trim() || __('Related Story', 'related-links-inside-content');
            root.querySelector('#rlic-placement-fields').hidden = !automatic.checked;
            root.querySelector('#rlic-inline-fields').hidden = placement.value !== 'inline';
            root.querySelector('#rlic-placement-badge').textContent = automatic.checked ? __('On', 'related-links-inside-content') : __('Off', 'related-links-inside-content');
            root.querySelector('#rlic-preview-label').textContent = heading; root.querySelector('#rlic-inline-label').textContent = heading;
            root.querySelector('#rlic-example-list').hidden = inline; root.querySelector('#rlic-example-inline').hidden = !inline; root.querySelector('#rlic-preview-paragraphs').hidden = !inline;
            root.querySelector('#rlic-preview-type').textContent = !automatic.checked ? __('Block or shortcode', 'related-links-inside-content') : (inline ? __('Between paragraphs', 'related-links-inside-content') : __('End of content', 'related-links-inside-content'));
            root.querySelectorAll('#rlic-example-list li').forEach(function (item, index) { item.hidden = index >= limit; });
            var more = root.querySelector('#rlic-preview-more'); more.hidden = limit <= 3;
            /* translators: %d: number of links not included in the small example preview. */
            more.textContent = sprintf(_n('+ %d more link', '+ %d more links', limit - 3, 'related-links-inside-content'), Math.max(0, limit - 3));
            var help = {
                hybrid:__('Hybrid keeps your selected links first and fills remaining spaces with relevant matches.', 'related-links-inside-content'),
                manual:__('Only the links you choose in each post will appear, in your chosen order.', 'related-links-inside-content'),
                automatic:__('Relevant matches are prepared from each article’s content. Unrelated results are omitted.', 'related-links-inside-content')
            };
            root.querySelector('#rlic-mode-help').textContent = help[mode.value];
            root.querySelector('#rlic-placement-help').textContent = placement.value === 'inline' ? __('Small contextual links appear between eligible paragraphs. Matches are prepared in the background.', 'related-links-inside-content') : __('A related links list appears after the article.', 'related-links-inside-content');
            /* translators: 1: maximum inline links, 2: eligible paragraphs between placements. */
            root.querySelector('#rlic-preview-note').textContent = !automatic.checked ? __('Automatic placement is off. Add a block or shortcode where you want links.', 'related-links-inside-content') : (inline ? sprintf(__('Up to %1$d links, after every %2$d eligible paragraphs. Positions without a useful match are skipped.', 'related-links-inside-content'), Math.min(limit, number(maximum, 1, 12)), number(gap, 2, 20)) : __('One list after the article. Explicit blocks and shortcodes prevent an extra insertion.', 'related-links-inside-content'));
        }
        [automatic, placement, label, count, mode, gap, maximum].forEach(function (control) { control.addEventListener('input', preview); control.addEventListener('change', preview); });
        var copy = root.querySelector('#rlic-settings-copy'), code = root.querySelector('#rlic-settings-shortcode'), copyStatus = root.querySelector('#rlic-settings-copy-status'); copy.hidden = false;
        copy.addEventListener('click', function () {
            function fallback() { code.focus(); code.select(); copyStatus.textContent = __('Shortcode selected. Use your copy shortcut to copy it.', 'related-links-inside-content'); }
            if (!navigator.clipboard || !navigator.clipboard.writeText) { fallback(); return; }
            navigator.clipboard.writeText(code.value).then(function () { copyStatus.textContent = __('Shortcode copied.', 'related-links-inside-content'); }).catch(fallback);
        });
        code.addEventListener('click', function () { code.select(); });
        preview(); root.dataset.ready = '1';
        var host = root.querySelector('#rlic-health'), timer, inFlight = false;
        var refreshButton = root.querySelector('#rlic-health-refresh'), error = root.querySelector('#rlic-health-error'); refreshButton.hidden = false;
        function refresh() {
            clearTimeout(timer);
            if (document.hidden || inFlight) { return; }
            inFlight = true; refreshButton.disabled = true; host.setAttribute('aria-busy', 'true');
            root.querySelector('#rlic-health-updated').textContent = __('Refreshing status…', 'related-links-inside-content');
            wp.apiFetch({path:'/rlic/v1/status'}).then(function (state) {
                if (!state || !Array.isArray(state.errors) || !['indexed','pending','running','failed','scanned'].every(function (key) { return Number.isFinite(state[key]) && state[key] >= 0; })) { throw new Error('Invalid index status'); }
                var busy = state.scanning || state.pending || state.running, attention = state.failed || state.stalled;
                var badge = root.querySelector('#rlic-health-state');
                badge.textContent = attention ? __('Needs attention', 'related-links-inside-content') : (busy ? __('Updating index', 'related-links-inside-content') : (state.indexed ? __('Ready', 'related-links-inside-content') : __('No indexed content yet', 'related-links-inside-content')));
                badge.dataset.tone = attention ? 'warning' : (busy ? 'busy' : 'success');
                /* translators: %d: number of indexed public posts and pages. */
                root.querySelector('#rlic-health-summary').textContent = sprintf(__('Indexed: %d public posts and pages.', 'related-links-inside-content'), state.indexed);
                root.querySelector('#rlic-stat-indexed').textContent = state.indexed; root.querySelector('#rlic-stat-queued').textContent = state.pending + state.running; root.querySelector('#rlic-stat-failed').textContent = state.failed;
                var detail;
                if (state.stalled) { detail = __('Background work is overdue. Check WP-Cron or use your existing scheduler with wp rlic process.', 'related-links-inside-content'); }
                else if (state.scanning) {
                    /* translators: %d: posts processed in the current rebuild scan. */
                    detail = sprintf(__('Scanning content: %d processed. Existing usable recommendations stay available.', 'related-links-inside-content'), state.scanned);
                } else if (busy) { detail = __('Background tasks are processing. You can keep writing and choose manual links now.', 'related-links-inside-content'); }
                else if (state.indexed) { detail = __('Your index is ready. New and updated articles are processed automatically.', 'related-links-inside-content'); }
                else { detail = __('Publish an eligible post or page to start building your content index.', 'related-links-inside-content'); }
                root.querySelector('#rlic-health-detail').textContent = detail;
                var errors = root.querySelector('#rlic-health-errors'); errors.replaceChildren(); errors.hidden = state.errors.length === 0;
                state.errors.forEach(function (item) { var line = document.createElement('li'); line.textContent = '#' + item.post_id + ': ' + item.error; errors.append(line); });
                error.hidden = true; error.textContent = ''; host.dataset.ready = '1';
                root.querySelector('#rlic-health-updated').textContent = __('Updated just now. Status refreshes while work is running.', 'related-links-inside-content');
                if (busy) { timer = setTimeout(refresh, 10000); }
            }).catch(function () {
                error.hidden = false; error.dataset.tone = 'error'; error.textContent = __('Could not refresh status. Your last known counts are still shown. Try Refresh status again.', 'related-links-inside-content');
                root.querySelector('#rlic-health-updated').textContent = __('Live status is unavailable.', 'related-links-inside-content');
            }).then(function () { inFlight = false; refreshButton.disabled = false; host.setAttribute('aria-busy', 'false'); });
        }
        refreshButton.addEventListener('click', refresh);
        document.addEventListener('visibilitychange', function () { clearTimeout(timer); if (!document.hidden) { refresh(); } });
        refresh();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', setup); } else { setup(); }
}(window.wp));
