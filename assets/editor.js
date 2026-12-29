(function (wp) {
    'use strict';
    var __ = wp.i18n.__, sprintf = wp.i18n.sprintf, _n = wp.i18n._n;
    function setup() {
        var root = document.querySelector('.rlic-editor');
        if (!root || root.dataset.ready) { return; }
        var field = root.querySelector('#rlic-manual'), list = root.querySelector('#rlic-pins');
        var status = root.querySelector('#rlic-status'), results = root.querySelector('#rlic-results');
        var search = root.querySelector('#rlic-search'), timer, sequence = 0, controller, undoAction;
        var suggest = root.querySelector('#rlic-suggest'), undo = root.querySelector('#rlic-undo');
        var dismissedField = root.querySelector('#rlic-dismissed'), feedbackField = root.querySelector('#rlic-feedback');
        var dismissed = dismissedField.value.split(',').map(Number).filter(Boolean), feedback = {};
        try { var parsed = JSON.parse(feedbackField.value); if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) { feedback = parsed; } } catch (ignore) {}
        var pins = Array.from(list.children).map(function (row) { return {id:Number(row.dataset.id), title:row.dataset.title, url:row.dataset.url}; });
        function changed(input) { input.dispatchEvent(new Event('change', {bubbles:true})); }
        function announce(message, error) { status.textContent = message; status.dataset.tone = error ? 'error' : 'info'; }
        function button(text, action, disabled, className) {
            var control = document.createElement('button');
            control.type = 'button'; control.className = className || 'button'; control.textContent = text; control.disabled = !!disabled;
            control.addEventListener('click', action); return control;
        }
        function setUndo(action, label) { undoAction = action; undo.hidden = !action; undo.textContent = label || __('Undo', 'related-links-inside-content'); }
        function reviewFields() { dismissedField.value = dismissed.join(','); feedbackField.value = JSON.stringify(feedback); changed(dismissedField); changed(feedbackField); reviewCount(); }
        function reviewCount() { root.querySelector('#rlic-dismissed-count').textContent = dismissed.length ? '(' + dismissed.length + ')' : ''; }
        function linkTitle(item, className) {
            var title = document.createElement('span');
            try {
                var url = new URL(item.url, window.location.href);
                if (item.url && /^(https?:)$/.test(url.protocol)) { title = document.createElement('a'); title.href = url.href; title.target = '_blank'; title.rel = 'noopener noreferrer'; title.title = __('Open in a new tab', 'related-links-inside-content');
                    /* translators: %s: destination title. */
                    title.setAttribute('aria-label', sprintf(__('%s (opens in a new tab)', 'related-links-inside-content'), item.title || __('Untitled', 'related-links-inside-content'))); }
            } catch (ignore) {}
            title.className = className; title.textContent = item.title || __('Untitled', 'related-links-inside-content'); return title;
        }
        function selectedButtons() {
            results.querySelectorAll('[data-add]').forEach(function (control) {
                var selected = pins.some(function (pin) { return pin.id === Number(control.dataset.add); });
                control.textContent = selected ? __('Added', 'related-links-inside-content') : __('Add link', 'related-links-inside-content');
                /* translators: %s: destination title. */
                control.setAttribute('aria-label', sprintf(selected ? __('Selected: %s', 'related-links-inside-content') : __('Add %s', 'related-links-inside-content'), control.dataset.title));
                control.disabled = selected || pins.length >= 12;
            });
        }
        function render(persist, focusId, focusAction) {
            list.replaceChildren();
            pins.forEach(function (pin, index) {
                var row = document.createElement('li'), heading = document.createElement('div'), number = document.createElement('span'), actions = document.createElement('div');
                row.dataset.id = pin.id; heading.className = 'rlic-pin__heading'; number.className = 'rlic-pin__number'; number.textContent = String(index + 1); number.setAttribute('aria-hidden', 'true');
                heading.append(number, linkTitle(pin, 'rlic-pin__title')); actions.className = 'rlic-pin__actions';
                function move(offset) { var previous = pins[index + offset]; pins[index + offset] = pin; pins[index] = previous; setUndo(null); render(true, pin.id, offset < 0 ? 0 : 1); announce(__('Link order changed. Save the post to keep it.', 'related-links-inside-content')); }
                actions.append(button(__('Move up', 'related-links-inside-content'), function () { move(-1); }, index === 0));
                actions.append(button(__('Move down', 'related-links-inside-content'), function () { move(1); }, index === pins.length - 1));
                actions.append(button(__('Remove', 'related-links-inside-content'), function () {
                    pins.splice(index, 1); render(true, pins[index] ? pins[index].id : (pins[index - 1] ? pins[index - 1].id : 0), 2);
                    setUndo(function () { pins.splice(Math.min(index, pins.length), 0, pin); render(true, pin.id, 2); announce(__('Link restored. Save the post to keep it.', 'related-links-inside-content')); }, __('Undo removal', 'related-links-inside-content'));
                    announce(__('Link removed. Use Undo removal to restore it.', 'related-links-inside-content'));
                }, false, 'button-link rlic-remove'));
                row.append(heading, actions); list.append(row);
            });
            field.value = pins.map(function (pin) { return pin.id; }).join(',');
            root.querySelector('#rlic-selected-count').textContent = pins.length + ' / 12'; root.querySelector('#rlic-no-pins').hidden = pins.length !== 0;
            selectedButtons();
            if (persist) { changed(field); }
            if (focusId !== undefined) {
                var row = list.querySelector('[data-id="' + focusId + '"]');
                var control = row ? row.querySelectorAll('button')[focusAction] : search;
                if (control && control.disabled) { control = row.querySelectorAll('button')[2]; }
                if (control) { control.focus(); }
            }
        }
        function show(items) {
            results.replaceChildren();
            announce(items.length ? __('Choose Add link to include a result. Save the post to keep your choices.', 'related-links-inside-content') : __('No matching public posts found.', 'related-links-inside-content'));
            var renderedSequence = sequence;
            items.forEach(function (item) {
                var row = document.createElement('li'), actions = document.createElement('div'); actions.className = 'rlic-result__actions';
                row.append(linkTitle(item, 'rlic-result__title'));
                var add = button(__('Add link', 'related-links-inside-content'), function () {
                    if (pins.length >= 12 || pins.some(function (pin) { return pin.id === item.id; })) { return; }
                    setUndo(null); pins.push(item); render(true, item.id, 2); announce(__('Link added. Save the post to keep your choices.', 'related-links-inside-content'));
                });
                add.dataset.add = item.id; add.dataset.title = item.title; actions.append(add);
                if (item.reason) {
                    var reason = document.createElement('p'); reason.className = 'rlic-reason';
                    /* translators: %s: comma-separated matching terms. */
                    reason.textContent = sprintf(__('Matched on: %s', 'related-links-inside-content'), (item.reason.terms || []).join(', ')); row.append(reason);
                    var useful = button(__('Useful', 'related-links-inside-content'), function () {
                        setUndo(null); feedback[item.id] = 3; reviewFields(); useful.setAttribute('aria-pressed', 'true'); announce(__('Marked useful. Save the post to keep your review.', 'related-links-inside-content'));
                    }, false, 'button-link rlic-review');
                    useful.setAttribute('aria-pressed', feedback[item.id] === 3 ? 'true' : 'false'); actions.append(useful);
                    actions.append(button(__('Dismiss', 'related-links-inside-content'), function () {
                        if (dismissed.indexOf(item.id) === -1 && dismissed.length >= 200) { announce(__('The dismissal limit is reached. Reset dismissed suggestions to start again.', 'related-links-inside-content'), true); return; }
                        var previous = feedback[item.id], next = row.nextSibling;
                        if (dismissed.indexOf(item.id) === -1) { dismissed.push(item.id); }
                        feedback[item.id] = 0; reviewFields(); row.remove();
                        setUndo(function () {
                            dismissed = dismissed.filter(function (id) { return id !== item.id; });
                            if (previous === undefined) { delete feedback[item.id]; } else { feedback[item.id] = previous; }
                            reviewFields();
                            if (sequence === renderedSequence) {
                                if (next && next.parentNode === results) { results.insertBefore(row, next); } else { results.append(row); }
                                selectedButtons(); add.focus();
                            } announce(__('Suggestion restored. Save the post to keep your review.', 'related-links-inside-content'));
                        }, __('Undo dismissal', 'related-links-inside-content'));
                        undo.focus(); announce(__('Suggestion dismissed for this post. Use Undo dismissal to restore it.', 'related-links-inside-content'));
                    }, false, 'button-link'));
                }
                row.append(actions); results.append(row);
            });
            selectedButtons();
        }
        function busy(value) { results.setAttribute('aria-busy', value ? 'true' : 'false'); suggest.disabled = value; root.querySelector('#rlic-loading').classList.toggle('is-active', value); }
        function cancel() { ++sequence; if (controller) { controller.abort(); } busy(false); }
        function load(path, data) {
            cancel(); controller = new AbortController(); var current = sequence;
            busy(true); announce(__('Finding relevant content…', 'related-links-inside-content'));
            wp.apiFetch({path:path, method:data ? 'POST' : 'GET', data:data, signal:controller.signal}).then(function (items) {
                if (current === sequence) { show(items); }
            }).catch(function () {
                if (current === sequence) { results.replaceChildren(); announce(__('Could not load links. Check your connection and permissions, then try again.', 'related-links-inside-content'), true); }
            }).then(function () { if (current === sequence) { busy(false); } });
        }
        search.addEventListener('input', function () {
            clearTimeout(timer); cancel(); results.replaceChildren();
            if (search.value.trim().length < 2) { announce(__('Type at least two characters.', 'related-links-inside-content')); return; }
            timer = setTimeout(function () { load('/rlic/v1/search?post=' + encodeURIComponent(root.dataset.post) + '&search=' + encodeURIComponent(search.value)); }, 250);
        });
        function draft() {
            var title = document.querySelector('#title'), body = document.querySelector('#content'), editor = wp.data && wp.data.select('core/editor');
            var visual = window.tinymce && window.tinymce.get('content');
            return {title:editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('title') || '' : (title ? title.value : ''), content:editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('content') || '' : (visual && !visual.isHidden() ? visual.getContent() : (body ? body.value : '')), language:root.querySelector('#rlic-language').value, dismissed:dismissed};
        }
        function preview() {
            clearTimeout(timer); cancel(); var data = draft();
            if (new TextEncoder().encode(data.content).length > 65536) { announce(__('Preview supports up to 64 KiB of content. Saved articles can still be indexed normally.', 'related-links-inside-content'), true); return; }
            load('/rlic/v1/preview/' + encodeURIComponent(root.dataset.post), data);
        }
        suggest.addEventListener('click', preview);
        root.querySelector('#rlic-reset-dismissed').addEventListener('click', function () { setUndo(null); dismissed = []; reviewFields(); preview(); });
        undo.addEventListener('click', function () { if (undoAction) { var action = undoAction; setUndo(null); action(); } });
        var lastDraft = '', live = root.querySelector('#rlic-live');
        function watch() {
            if (!live.checked) { return; }
            var data = draft(), signature = data.title + '\n' + data.content + '\n' + data.language;
            if (signature === lastDraft) { return; }
            lastDraft = signature; cancel(); clearTimeout(timer); timer = setTimeout(preview, 1200);
        }
        document.addEventListener('input', watch); live.addEventListener('change', function () { clearTimeout(timer); if (live.checked) { watch(); } });
        if (wp.data && wp.data.subscribe) { wp.data.subscribe(watch); }
        var mode = root.querySelector('#rlic-post-mode'), count = root.querySelector('#rlic-post-count');
        function options() {
            var selectedMode = mode.value || root.dataset.defaultMode, selectedCount = Number(count.value) || Number(root.dataset.defaultCount);
            var labels = {manual:__('Manual', 'related-links-inside-content'), automatic:__('Automatic', 'related-links-inside-content'), hybrid:__('Hybrid', 'related-links-inside-content')};
            /* translators: 1: selection mode, 2: number of displayed links. */
            root.querySelector('#rlic-mode-summary').textContent = sprintf(__('%1$s · %2$s', 'related-links-inside-content'), labels[selectedMode], sprintf(_n('%d link', '%d links', selectedCount, 'related-links-inside-content'), selectedCount));
            root.querySelector('#rlic-selection-help').textContent = selectedMode === 'automatic' ? __('Automatic mode uses content matches. Choose Hybrid to include your manual selections.', 'related-links-inside-content') : (selectedMode === 'manual' ? __('Only these manual links will appear. Use the arrows to change their order.', 'related-links-inside-content') : __('Manual choices appear first, followed by relevant matches. Use the arrows to change their order.', 'related-links-inside-content'));
        }
        [mode, count].forEach(function (control) { control.addEventListener('change', function () { options(); }); });
        var copy = root.querySelector('#rlic-copy'), code = root.querySelector('#rlic-shortcode'), copyStatus = root.querySelector('#rlic-copy-status'); copy.hidden = false;
        copy.addEventListener('click', function () {
            function fallback() { code.focus(); code.select(); copyStatus.textContent = __('Shortcode selected. Use your copy shortcut to copy it.', 'related-links-inside-content'); }
            if (!navigator.clipboard || !navigator.clipboard.writeText) { fallback(); return; }
            navigator.clipboard.writeText(code.value).then(function () { copyStatus.textContent = __('Shortcode copied.', 'related-links-inside-content'); }).catch(fallback);
        });
        code.addEventListener('click', function () { code.select(); });
        document.querySelectorAll('.rlic-classic-insert').forEach(function (control) {
            control.addEventListener('click', function () {
                var id = control.dataset.editor, visual = window.tinymce && window.tinymce.get(id), text = document.getElementById(id);
                if (visual && !visual.isHidden()) { visual.execCommand('mceInsertContent', false, '[rlic]'); visual.fire('change'); }
                else if (text) { text.setRangeText('[rlic]', text.selectionStart, text.selectionEnd, 'end'); text.dispatchEvent(new Event('input', {bubbles:true})); text.focus(); }
            });
        });
        render(false); reviewCount(); options(); root.dataset.ready = '1';
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', setup); } else { setup(); }
}(window.wp));
