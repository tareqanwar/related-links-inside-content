<?php

use PHPUnit\Framework\TestCase;
use RLIC\{Index, Tokenizer, Queue, Store, Ranker, Recommendations, Worker, Evaluator};

/** The fixed multilingual rubric runs at the actual WordPress/database boundary in every CI job. */
final class QualityTest extends TestCase
{
    public function testCuratedRelevanceLanguageAndDiversity(): void
    {
        $path = getenv('RLIC_WP_PATH');
        if (!$path) { $this->markTestSkipped('Disposable WordPress required.'); }
        if ('1' !== getenv('RLIC_TEST_DISPOSABLE')) { throw new RuntimeException('Disposable opt-in required.'); }
        require_once $path . '/wp-load.php';
        global $wpdb;
        $queue = new Queue($wpdb, 'time'); $store = new Store($wpdb);
        $index = new Index($wpdb, new Tokenizer(), $queue, $store);
        $recs = new Recommendations($index, new Ranker(), $store, $queue);
        $worker = new Worker($index, $recs, $queue);
        $fixture = json_decode(file_get_contents(__DIR__ . '/../Quality/corpus.json'), true);
        $owned = $cases = [];
        try {
            foreach ($fixture['queries'] as $query) {
                $source = wp_insert_post(['post_title' => $query['title'], 'post_content' => $query['body'], 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => $query['language']]]);
                $owned[] = $source; $grades = []; $direct = 0;
                foreach ($query['candidates'] as $candidate) {
                    $id = wp_insert_post(['post_title' => $candidate['title'], 'post_content' => $candidate['body'], 'post_status' => 'publish', 'meta_input' => ['_rlic_language' => $candidate['language']]]);
                    $owned[] = $id; $grades[$id] = $candidate['grade'];
                    if ('direct' === $candidate['key']) { $direct = $id; }
                }
                $cases[] = [$source, $grades, $direct, $query['key']];
            }
            for ($pass = 0; $pass < 50; $pass++) { $worker->run(500, 30); if (!get_option('rlic_index_running') && !$queue->hasReady()) { break; } }
            foreach ($cases as [$source, $grades, $direct, $key]) {
                $ids = wp_list_pluck($recs->get($source, 'automatic', 3), 'ID');
                $this->assertSame($direct, $ids[0] ?? 0, $key);
                $this->assertEqualsWithDelta(1, (new Evaluator())->evaluate($ids, $grades)['ndcg'], 0.00001, $key);
                foreach ($ids as $id) { $this->assertNotSame(0, $grades[$id] ?? -1, $key . ': rejected candidate'); }
            }
        } finally {
            foreach ($owned as $id) { wp_delete_post($id, true); }
        }
    }
}
