<?php
/** Run only on the explicitly isolated quality fixture sites. */
global $wpdb;
if ('1' !== getenv('RLIC_QUALITY') || 'Related Links Quality' !== get_option('blogname') || !in_array($wpdb->prefix, ['rlic_qold_', 'rlic_qnew_'], true)) { throw new RuntimeException('Wrong quality fixture destination'); }
$output = getenv('RLIC_QUALITY_OUTPUT');
if (!$output || file_exists($output)) { throw new RuntimeException('Choose a new quality output file'); }
$corpus = json_decode(file_get_contents(__DIR__ . '/corpus.json'), true);
foreach ((array) get_option('rlic_quality_ids', []) as $id) { wp_delete_post((int) $id, true); }
$owned = $cases = [];
foreach ($corpus['queries'] as $query) {
    $source = wp_insert_post(['post_title' => $query['title'], 'post_content' => $query['body'], 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => $query['language']]]);
    $owned[] = $source; $grades = $keys = [];
    foreach ($query['candidates'] as $candidate) {
        $id = wp_insert_post(['post_title' => $candidate['title'], 'post_content' => $candidate['body'], 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => $candidate['language']]]);
        $owned[] = $id; $grades[$id] = $candidate['grade']; $keys[$id] = $candidate['key'];
    }
    $cases[] = ['key' => $query['key'], 'source' => $source, 'grades' => $grades, 'keys' => $keys];
}
update_option('rlic_quality_ids', $owned, false);
$new = defined('RLIC_SCHEMA');
if ($new) {
    $queue = new RLIC\Queue($wpdb, 'time'); $store = new RLIC\Store($wpdb);
    $index = new RLIC\Index($wpdb, new RLIC\Tokenizer(), $queue, $store);
    $recommendations = new RLIC\Recommendations($index, new RLIC\Ranker(), $store, $queue);
    $worker = new RLIC\Worker($index, $recommendations, $queue);
    for ($pass = 0; $pass < 100; $pass++) { $worker->run(500, 30); if (!get_option('rlic_index_running') && !$queue->hasReady()) { break; } }
} else {
    $index = new RLIC\Index($wpdb, new RLIC\Tokenizer());
    $recommendations = new RLIC\Recommendations($index, new RLIC\Ranker());
    require_once dirname(__DIR__, 2) . '/includes/Evaluator.php';
}
$evaluator = new RLIC\Evaluator(); $metrics = [];
foreach ($cases as $case) {
    $ids = wp_list_pluck($recommendations->get($case['source'], 'automatic', 3), 'ID');
    $metrics[] = ['case' => $case['key'], 'ranked' => array_map(static function ($id) use ($case) { return $case['keys'][$id] ?? 'other-corpus-post'; }, $ids)] + $evaluator->evaluate($ids, $case['grades']);
}
$result = ['version' => RLIC_VERSION, 'fixture_sha256' => hash_file('sha256', __DIR__ . '/corpus.json'), 'label_author' => $corpus['label_author'], 'queries' => count($metrics), 'mean_ndcg_at_3' => array_sum(array_column($metrics, 'ndcg')) / count($metrics), 'mean_precision_at_3' => array_sum(array_column($metrics, 'precision')) / count($metrics), 'cases' => $metrics];
file_put_contents($output, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL);
file_put_contents(dirname($output) . '/labels-' . RLIC_VERSION . '.json', json_encode(['queries' => array_map(static function ($case) { return ['source' => $case['source'], 'grades' => $case['grades']]; }, $cases)], JSON_PRETTY_PRINT) . PHP_EOL);
echo json_encode($result) . PHP_EOL;
