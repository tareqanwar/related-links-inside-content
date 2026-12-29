<?php
/** Actual paragraph-context preparation and delivery on the dedicated full-graph corpus. */
global $wpdb;
if ('1' !== getenv('RLIC_BENCHMARK') || 'rlic_after_' !== $wpdb->prefix || 'Related Links Benchmark' !== get_option('blogname')) { throw new RuntimeException('Wrong benchmark destination'); }
$output = getenv('RLIC_BENCHMARK_OUTPUT');
if (!$output || file_exists($output)) { throw new RuntimeException('Choose a new output file'); }
if (100000 !== (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rlic_documents")) { throw new RuntimeException('The 100k capacity fixture is required'); }
$source = get_post(1000); $original = $source->post_content;
$topics = get_posts(['post__in' => range(1000, 1011), 'post_type' => 'post', 'posts_per_page' => 12, 'orderby' => 'post__in']);
$html = '';
foreach ($topics as $i => $topic) { $html .= '<h2>' . esc_html($topic->post_title) . '</h2><p>' . esc_html($topic->post_content) . ' First passage.</p><p>' . esc_html($topic->post_content) . ' Second passage.</p>'; }
$settings = ['automatic' => 1, 'mode' => 'automatic', 'count' => 12, 'placement' => 'inline', 'gap' => 2, 'inline_max' => 12, 'label' => 'Read next'];
$configuration = static function () use ($settings) { return $settings; };
$queue = new RLIC\Queue($wpdb, 'time'); $store = new RLIC\Store($wpdb);
$index = new RLIC\Index($wpdb, new RLIC\Tokenizer(), $queue, $store);
$recs = new RLIC\Recommendations($index, new RLIC\Ranker(), $store, $queue);
try {
    add_filter('pre_option_rlic_settings', $configuration);
    wp_update_post(['ID' => 1000, 'post_content' => $html]);
    if (!$index->update(1000, true)) { throw new RuntimeException('Source indexing failed'); }
    $start = hrtime(true);
    if (!$recs->refresh(1000)) { throw new RuntimeException('Context preparation failed'); }
    $background = (hrtime(true) - $start) / 1e6;
    $times = $queries = $links = [];
    for ($sample = 0; $sample < 20; $sample++) {
        wp_cache_flush();
        $before = $wpdb->num_queries; $start = hrtime(true);
        $rendered = $recs->inline(1000, $html, RLIC\Plugin::effective(1000));
        $times[] = (hrtime(true) - $start) / 1e6; $queries[] = $wpdb->num_queries - $before; $links[] = substr_count($rendered, 'rlic-inline');
    }
    sort($times); sort($queries);
    $result = ['version' => RLIC_VERSION, 'corpus_posts' => 100000, 'paragraphs' => 24, 'topics' => 12, 'slots' => 12, 'prepared_contexts' => count($store->get(1000)['contexts']['slots']), 'background_refresh_ms' => round($background, 3), 'reader_p50_ms' => round($times[9], 3), 'reader_p95_ms' => round($times[18], 3), 'median_queries' => $queries[9], 'max_queries' => $queries[19], 'links_min' => min($links), 'links_max' => max($links), 'peak_php_bytes' => memory_get_peak_usage(true), 'scope' => 'Plugin inline call with actual durable context lists, cold PHP object cache each call; 512MiB container,64MiB buffer. Excludes bootstrap/HTTP/theme; DB buffer not flushed. Source restored afterward.'];
    file_put_contents($output, json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL);
    echo json_encode($result) . PHP_EOL;
} finally {
    remove_filter('pre_option_rlic_settings', $configuration);
    wp_update_post(['ID' => 1000, 'post_content' => $original]);
    $index->update(1000, true); $recs->refresh(1000);
}
