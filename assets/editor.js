(function (wp) {
    'use strict';
    var __ = wp.i18n.__;
    function setup() {
        var root = document.querySelector('.rlic-editor');
        if (!root || root.dataset.ready) { return; }
        root.dataset.ready = '1';
        var field = root.querySelector('#rlic-manual'), list = root.querySelector('#rlic-pins');
        var status = root.querySelector('#rlic-status'), results = root.querySelector('#rlic-results');
        var search = root.querySelector('#rlic-search'), timer, sequence = 0;
        var dismissedField = root.querySelector('#rlic-dismissed'), feedbackField = root.querySelector('#rlic-feedback');
        var dismissed = dismissedField.value.split(',').map(Number).filter(Boolean), feedback = {};
        try { feedback = JSON.parse(feedbackField.value) || {}; } catch (ignore) {}
        var controller;
        var pins = Array.from(list.children).map(function (row) { return { id: Number(row.dataset.id), title: row.dataset.title }; });
        function button(text, action, disabled) {
            var item = document.createElement('button');
            item.type = 'button'; item.className = 'button'; item.textContent = text; item.disabled = !!disabled;
            item.addEventListener('click', action); return item;
        }
        function render(focusId, focusAction) {
            list.replaceChildren();
            pins.forEach(function (pin, index) {
                var row = document.createElement('li'), title = document.createElement('span');
                title.textContent = pin.title; row.dataset.id = pin.id; row.append(title);
                row.append(button(__('Move up', 'related-links-inside-content'), function () { var previous = pins[index - 1]; pins[index - 1] = pin; pins[index] = previous; render(pin.id, 0); }, index === 0));
                row.append(button(__('Move down', 'related-links-inside-content'), function () { var next = pins[index + 1]; pins[index + 1] = pin; pins[index] = next; render(pin.id, 1); }, index === pins.length - 1));
                row.append(button(__('Remove', 'related-links-inside-content'), function () { pins.splice(index, 1); render(pins[index] ? pins[index].id : (pins[index - 1] ? pins[index - 1].id : 0), 2); }));
                list.append(row);
            });
            field.value = pins.map(function (pin) { return pin.id; }).join(',');
            // Native changes mark the classic form dirty; Gutenberg persists the compatible meta box on Update.
            field.dispatchEvent(new Event('change', { bubbles: true }));
            if (focusId !== undefined) {
                var target = list.querySelector('[data-id="' + focusId + '"]');
                var control = target ? target.querySelectorAll('button')[focusAction] : search;
                if (control && control.disabled) { control = target.querySelectorAll('button')[2]; }
                if (control) { control.focus(); }
            }
        }
        function changed(field) { field.dispatchEvent(new Event('change', {bubbles:true})); }
        function review(id, grade) {
            feedback[id] = grade; feedbackField.value = JSON.stringify(feedback); changed(feedbackField);
            if (grade === 0 && dismissed.indexOf(id) === -1 && dismissed.length < 200) { dismissed.push(id); dismissedField.value = dismissed.join(','); changed(dismissedField); }
            status.textContent = __('Review recorded. Save the post to keep it.', 'related-links-inside-content');
        }
        function show(items) {
            results.replaceChildren();
            status.textContent = items.length ? __('Select a link to add it. Save the post to keep your choices.', 'related-links-inside-content') : __('No matching public posts found.', 'related-links-inside-content');
            items.forEach(function (item) {
                var row = document.createElement('li');
                row.append(button(item.title || __('Untitled', 'related-links-inside-content'), function () {
                    if (pins.length >= 12 || pins.some(function (pin) { return pin.id === item.id; })) { return; }
                    pins.push(item); render(); row.remove();
                    status.textContent = __('Link added. Save the post to keep your choices.', 'related-links-inside-content');
                }, pins.length >= 12 || pins.some(function (pin) { return pin.id === item.id; })));
                if (item.reason) {
                    var reason = document.createElement('p'); reason.className = 'rlic-reason';
                    reason.textContent = __('Matching terms: ', 'related-links-inside-content') + (item.reason.terms || []).join(', ') + '. ' + __('Title matches: ', 'related-links-inside-content') + (item.reason.title || 0);
                    row.append(reason);
                    row.append(button(__('Useful', 'related-links-inside-content'), function () { review(item.id, 3); }));
                    row.append(button(__('Dismiss', 'related-links-inside-content'), function () { review(item.id, 0); row.remove(); }));
                }
                results.append(row);
            });
        }
        function load(path, data) {
            if (controller) { controller.abort(); }
            controller = new AbortController();
            var current = ++sequence;
            status.textContent = __('Finding relevant content…', 'related-links-inside-content');
            wp.apiFetch({ path: path, method: data ? 'POST' : 'GET', data: data, signal: controller.signal }).then(function (items) { if (current === sequence) { show(items); } }).catch(function () {
                if (current === sequence) { results.replaceChildren(); status.textContent = __('Could not load links. Check your connection and permissions, then try again.', 'related-links-inside-content'); }
            });
        }
        search.addEventListener('input', function () {
            clearTimeout(timer); ++sequence; results.replaceChildren();
            if (search.value.trim().length < 2) { status.textContent = __('Type at least two characters.', 'related-links-inside-content'); return; }
            timer = setTimeout(function () { load('/rlic/v1/search?post=' + encodeURIComponent(root.dataset.post) + '&search=' + encodeURIComponent(search.value)); }, 250);
        });
        function draft() {
            var title = document.querySelector('#title'), body = document.querySelector('#content'), editor = wp.data && wp.data.select('core/editor');
            var visual = window.tinymce && window.tinymce.get('content');
            return {title: editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('title') || '' : (title ? title.value : ''), content: editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('content') || '' : (visual && !visual.isHidden() ? visual.getContent() : (body ? body.value : '')), language: root.querySelector('#rlic-language').value, dismissed: dismissed};
        }
        function preview() {
            clearTimeout(timer);
            var data = draft();
            if (new TextEncoder().encode(data.content).length > 65536) { status.textContent = __('Preview supports up to 64 KiB of content. Saved articles can still be indexed normally.', 'related-links-inside-content'); return; }
            load('/rlic/v1/preview/' + encodeURIComponent(root.dataset.post), data);
        }
        root.querySelector('#rlic-suggest').addEventListener('click', preview);
        root.querySelector('#rlic-reset-dismissed').addEventListener('click', function () { dismissed = []; dismissedField.value = ''; changed(dismissedField); preview(); });
        var lastDraft = '', live = root.querySelector('#rlic-live');
        function watch() {
            if (!live.checked) { return; }
            var data = draft(), signature = data.title + '\n' + data.content + '\n' + data.language;
            if (signature === lastDraft) { return; }
            lastDraft = signature; ++sequence; clearTimeout(timer); timer = setTimeout(preview, 1200);
        }
        document.addEventListener('input', watch);
        live.addEventListener('change', watch);
        if (wp.data && wp.data.subscribe) { wp.data.subscribe(watch); }
        document.querySelectorAll('.rlic-classic-insert').forEach(function (control) {
            control.addEventListener('click', function () {
                var id = control.dataset.editor, visual = window.tinymce && window.tinymce.get(id), text = document.getElementById(id);
                if (visual && !visual.isHidden()) { visual.execCommand('mceInsertContent', false, '[rlic]'); visual.fire('change'); }
                else if (text) { text.setRangeText('[rlic]', text.selectionStart, text.selectionEnd, 'end'); text.dispatchEvent(new Event('input', {bubbles:true})); text.focus(); }
            });
        });
        render();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', setup); } else { setup(); }
}(window.wp));
