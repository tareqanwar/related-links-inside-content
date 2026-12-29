(function (wp) {
    'use strict';
    var el = wp.element.createElement, __ = wp.i18n.__;
    wp.blocks.registerBlockType('rlic/related-posts', {
        edit: function (props) {
            var attributes = props.attributes;
            var controls = el(wp.blockEditor.InspectorControls, {}, el(wp.components.PanelBody, { title: __('Related Links', 'related-links-inside-content') },
                el(wp.components.SelectControl, { label: __('Mode', 'related-links-inside-content'), value: attributes.mode, options: [
                    { label: __('Hybrid', 'related-links-inside-content'), value: 'hybrid' },
                    { label: __('Manual', 'related-links-inside-content'), value: 'manual' },
                    { label: __('Automatic', 'related-links-inside-content'), value: 'automatic' }
                ], onChange: function (value) { props.setAttributes({ mode: value }); } }),
                el(wp.components.RangeControl, { label: __('Number of links', 'related-links-inside-content'), value: attributes.count, min: 1, max: 12, onChange: function (value) { props.setAttributes({ count: value }); } }),
                el(wp.components.TextControl, { label: __('Heading (blank uses settings)', 'related-links-inside-content'), value: attributes.label, onChange: function (value) { props.setAttributes({ label: value }); } })
            ));
            return el('div', wp.blockEditor.useBlockProps(), controls,
                el(wp.components.Notice, { status: 'info', isDismissible: false }, __('Choose manual links or preview your unsaved draft in the Related Links panel below. This block preview displays saved public recommendations.', 'related-links-inside-content')),
                el(wp.serverSideRender, { block: 'rlic/related-posts', attributes: attributes })
            );
        },
        save: function () { return null; }
    });
}(window.wp));
