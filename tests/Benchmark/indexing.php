<?php
/** Supplement reader evidence with actual full-reindex adapter throughput. */
global $wpdb;
if ('1' !== getenv('RLIC_BENCHMARK') || 'Related Links Benchmark' !== get_option('blogname') || !in_array($wpdb->prefix, ['rlic_bench_', 'rlic_after_'], true)) { throw new RuntimeException('Wrong benchmark destination'); }
$output = getenv('RLIC_BENCHMARK_OUTPUT');
if (!$output || file_exists($output)) { throw new RuntimeException('Output must be new'); }
$tokenizer = new RLIC\Tokenizer();
$new = defined('RLIC_SCHEMA');
$queue = $new ? new RLIC\Queue($wpdb, 'time') : null;
$store = $new ? new RLIC\Store($wpdb) : null;
$index = $new ? new RLIC\Index($wpdb, $tokenizer, $queue, $store) : new RLIC\Index($wpdb, $tokenizer);
$sample = max(1, min(1000, (int) getenv('RLIC_INDEX_SAMPLE') ?: 100));
$start = hrtime(true); $queries = $wpdb->num_queries;
for ($id = 1000; $id < 1000 + $sample; $id++) {
    $ok = $new ? $index->update($id, true) : $index->update($id);
    if (false === $ok) { throw new RuntimeException('Index write failed'); }
}
$seconds = (hrtime(true) - $start) / 1e9;
$result = ['version' => RLIC_VERSION, 'corpus_posts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rlic_documents"), 'sample_documents' => $sample, 'seconds' => round($seconds, 3), 'documents_per_second' => round($sample / $seconds, 2), 'queries' => $wpdb->num_queries - $queries, 'peak_php_bytes' => memory_get_peak_usage(true), 'scope' => 'actual synchronous index adapter, forced full reindex of the declared sample of existing synthetic documents; includes invalidation/fanout, excludes processing queued recommendation refreshes and WordPress bootstrap'];
file_put_contents($output, json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL);
echo json_encode($result) . PHP_EOL;
