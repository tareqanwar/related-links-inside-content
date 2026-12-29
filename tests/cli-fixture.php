<?php
/** Real CLI acceptance data; never run on user content. */
if ('1' !== getenv('RLIC_TEST_DISPOSABLE') || !in_array(get_option('blogname'), ['Related Links Acceptance', 'Related Links Test'], true)) { throw new RuntimeException('Wrong CLI fixture destination'); }
foreach ((array) get_option('rlic_cli_fixture', []) as $id) { wp_delete_post((int) $id, true); }
$source = wp_insert_post(['post_title' => 'Volcano basalt caldera formation', 'post_content' => 'Volcano basalt caldera lava magma eruption geology rocks formation.', 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => 'en']]);
$target = wp_insert_post(['post_title' => 'Volcano caldera basalt exploration', 'post_content' => 'Basalt geology explores volcano caldera magma lava rocks after eruption.', 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => 'en']]);
update_post_meta($source, '_rlic_feedback', [$target => 3]);
update_option('rlic_cli_fixture', [$source, $target], false);
echo wp_json_encode(['source' => $source, 'target' => $target]);
