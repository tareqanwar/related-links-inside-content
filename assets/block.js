(function (wp) {
    'use strict';
    var el = wp.element.createElement, __ = wp.i18n.__;
    wp.blocks.registerBlockType('rlic/related-posts', {
        edit: function (props) {
            var attributes = props.attributes;
            var controls = el(wp.blockEditor.InspectorControls, {}, el(wp.components.PanelBody, { title: __('Related Links', 'related-links-inside-content') },
                el(wp.components.SelectControl, { label: __('Mode', 'related-links-inside-content'), value: attributes.mode, help: attributes.mode === 'automatic' ? __('Uses content matches from the saved public article.', 'related-links-inside-content') : (attributes.mode === 'manual' ? __('Uses only the links selected in the Related Links panel.', 'related-links-inside-content') : __('Keeps your selected links first, then fills remaining places with relevant matches.', 'related-links-inside-content')), options: [
                    { label: __('Hybrid', 'related-links-inside-content'), value: 'hybrid' },
                    { label: __('Manual', 'related-links-inside-content'), value: 'manual' },
                    { label: __('Automatic', 'related-links-inside-content'), value: 'automatic' }
                ], onChange: function (value) { props.setAttributes({ mode: value }); } }),
                el(wp.components.RangeControl, { label: __('Number of links', 'related-links-inside-content'), value: attributes.count, min: 1, max: 12, help: __('Fewer links appear when there are no useful matches.', 'related-links-inside-content'), onChange: function (value) { props.setAttributes({ count: value }); } }),
                el(wp.components.TextControl, { label: __('Heading (blank uses settings)', 'related-links-inside-content'), value: attributes.label, onChange: function (value) { props.setAttributes({ label: value }); } })
            ));
            return el('div', wp.blockEditor.useBlockProps(), controls,
                el(wp.serverSideRender.ServerSideRender || wp.serverSideRender, { block: 'rlic/related-posts', attributes: attributes,
                    EmptyResponsePlaceholder: function () { return el(wp.components.Placeholder, {icon:'admin-links', label:__('Related Links', 'related-links-inside-content'), instructions:__('No public links to show yet. Choose manual links or find draft suggestions in the Related Links panel.', 'related-links-inside-content')}); },
                    ErrorResponsePlaceholder: function () { return el(wp.components.Placeholder, {label:__('Preview unavailable', 'related-links-inside-content'), instructions:__('Check your connection, then save or reload the post to try again.', 'related-links-inside-content')}); }
                }),
                el('p', {className:'rlic-block-help'}, __('Preview shows saved public recommendations. Use the Related Links panel to explore your unsaved draft.', 'related-links-inside-content'))
            );
        },
        save: function () { return null; }
    });
}(window.wp));
