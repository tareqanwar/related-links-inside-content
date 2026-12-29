<?php

namespace RLIC;

/** Operational commands; WordPress CLI supplies authentication and site selection. */
final class Commands
{
    private $index;
    private $queue;
    private $worker;
    private $recommendations;

    public function __construct(Index $index, Queue $queue, Worker $worker, Recommendations $recommendations)
    {
        $this->index = $index;
        $this->queue = $queue;
        $this->worker = $worker;
        $this->recommendations = $recommendations;
    }

    /** Show index and durable job health as JSON. */
    public function status(): void
    {
        \WP_CLI::line(wp_json_encode(['index' => $this->index->statistics(), 'jobs' => $this->queue->status(), 'scanning' => (bool) get_option('rlic_index_running'), 'scanned' => (int) get_option('rlic_rebuild_scanned', 0)]));
    }

    /** Queue a complete rebuild without deleting usable recommendations. */
    public function reindex(): void
    {
        Index::rebuild();
        \WP_CLI::success('Rebuild queued. Run wp rlic process to advance it immediately.');
    }

    /** Retry terminal failures while preserving in-flight job ownership. */
    public function retry(): void
    {
        \WP_CLI::success(sprintf('Queued %d failed tasks.', $this->queue->retry()));
    }

    /** Export local editorial labels as JSON, without article text or visitor data. */
    public function labels(): void
    {
        $posts = get_posts(['post_type' => Index::types(), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 1001, 'meta_key' => '_rlic_feedback', 'orderby' => 'ID', 'order' => 'ASC']);
        if (count($posts) > 1000) { \WP_CLI::error('Label export is limited to 1000 source posts; export a smaller editorial set.'); }
        $queries = [];
        foreach ($posts as $post) {
            if (!Index::eligible($post)) { continue; }
            $feedback = array_slice((array) get_post_meta($post->ID, '_rlic_feedback', true), 0, 200, true);
            $ids = array_values(array_filter(array_map('absint', array_keys($feedback))));
            $targets = $ids ? get_posts(['post__in' => $ids, 'post_type' => Index::types(), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => count($ids), 'update_post_term_cache' => false]) : [];
            $eligible = array_fill_keys(wp_list_pluck(array_filter($targets, ['RLIC\\Index', 'eligible']), 'ID'), true);
            $grades = [];
            foreach ($feedback as $target => $grade) {
                if (isset($eligible[(int) $target]) && is_int($grade) && $grade >= 0 && $grade <= 3) { $grades[(int) $target] = $grade; }
            }
            if ($grades) { $queries[] = ['source' => $post->ID, 'grades' => (object) $grades]; }
        }
        \WP_CLI::line(wp_json_encode(['queries' => $queries]));
    }

    /**
     * Evaluate stored public recommendations against local editor labels.
     *
     * ## OPTIONS
     *
     * --file=<path>
     * : JSON with queries containing source (post ID) and grades (target ID => 0..3).
     */
    public function evaluate(array $args, array $options): void
    {
        $path = $options['file'] ?? '';
        if (!is_string($path) || !is_readable($path) || filesize($path) > 1048576) { \WP_CLI::error('Provide a readable labels JSON file no larger than 1 MiB.'); }
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data) || empty($data['queries']) || count($data['queries']) > 1000) { \WP_CLI::error('Expected 1–1000 labelled queries.'); }
        $evaluator = new Evaluator(); $metrics = [];
        foreach ($data['queries'] as $query) {
            if (!is_array($query)) { \WP_CLI::error('Each query must be an object.'); }
            $source = absint($query['source'] ?? 0);
            if (!Index::eligible(get_post($source)) || !is_array($query['grades'] ?? null)) { \WP_CLI::error('Each query needs a public source and grades map.'); }
            foreach ($query['grades'] as $target => $grade) { if (!ctype_digit((string) $target) || (int) $target < 1 || !is_int($grade) || $grade < 0 || $grade > 3) { \WP_CLI::error('Grades must map positive post IDs to integers 0 through 3.'); } }
            $metrics[] = $evaluator->evaluate(wp_list_pluck($this->recommendations->get($source, 'automatic', 3), 'ID'), $query['grades']);
        }
        \WP_CLI::line(wp_json_encode(['queries' => count($metrics), 'mean_ndcg_at_3' => array_sum(array_column($metrics, 'ndcg')) / count($metrics), 'mean_precision_at_3' => array_sum(array_column($metrics, 'precision')) / count($metrics), 'results' => $metrics]));
    }

    /**
     * Process a bounded amount of ready work. Future retries remain scheduled.
     *
     * ## OPTIONS
     *
     * [--limit=<number>]
     * : Maximum completed/failed tasks. Default 1000, maximum 100000.
     *
     * [--seconds=<number>]
     * : Total time budget. Default 30, maximum 300 seconds.
     */
    public function process(array $args, array $options): void
    {
        $limit = max(1, min(100000, (int) ($options['limit'] ?? 1000)));
        $deadline = microtime(true) + max(1, min(300, (int) ($options['seconds'] ?? 30)));
        $total = ['completed' => 0, 'failed' => 0, 'superseded' => 0];
        $count = 0;
        while ($count < $limit && microtime(true) < $deadline) {
            $result = $this->worker->run(min(100, $limit - $count), min(8, max(0.1, $deadline - microtime(true))));
            foreach ($result as $key => $value) {
                $total[$key] += $value;
            }
            $count += array_sum($result);
            if (!array_sum($result) && !get_option('rlic_index_running') && !$this->queue->hasReady()) {
                break;
            }
        }
        \WP_CLI::line(wp_json_encode(['processed' => $total, 'jobs' => $this->queue->status(), 'scanning' => (bool) get_option('rlic_index_running')]));
    }
}
