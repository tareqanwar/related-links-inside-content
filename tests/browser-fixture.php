<?php

// Invoke with wp eval-file only in the disposable acceptance installation.
if ('Related Links Acceptance' !== get_option('blogname')) {
    throw new RuntimeException('Wrong fixture destination');
}
$fixtures = [
 'source' => ['Solar panel battery storage guide', '<!-- wp:paragraph --><p>Solar panels convert sunlight into electricity. Solar battery storage powers your home overnight.</p><!-- /wp:paragraph -->'],
 'related' => ['Solar battery installation checklist', '<p>Solar panels battery storage electricity home energy installation.</p>'],
 'manual' => ['Editor selection: sustainable home design', '<p>Insulation ventilation windows sustainable architecture.</p>'],
];
$result = [];
foreach ($fixtures as $key => $row) {
    $slug = 'rlic-browser-' . $key;
    $existing = get_page_by_path($slug, OBJECT, 'post');
    $result[$key] = wp_insert_post(['ID' => $existing ? $existing->ID : 0, 'post_name' => $slug, 'post_title' => $row[0], 'post_content' => $row[1], 'post_status' => 'publish']);
}
foreach (['_rlic_dismissed', '_rlic_feedback', '_rlic_mode', '_rlic_count', '_rlic_language', 'classic-editor-remember', '_rlic_manual', '_rlic_exclude', '_rlic_disable_auto', 'rlic_tareqanwar_post_link_one', 'rlic_tareqanwar_post_link_two', 'rlic_tareqanwar_post_link_three'] as $key) {
    delete_post_meta($result['source'], $key);
}
echo wp_json_encode($result);
