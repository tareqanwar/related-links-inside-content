<?php
/** Real database benchmark; only run against the named disposable benchmark installation. */
global $wpdb;
if ('1' !== getenv('RLIC_BENCHMARK') || 'Related Links Benchmark' !== get_option('blogname') || !in_array($wpdb->prefix, ['rlic_bench_', 'rlic_after_'], true)) {
    throw new RuntimeException('Refusing benchmark writes outside the dedicated disposable database prefix.');
}
$destination = getenv('RLIC_BENCHMARK_OUTPUT');
if (!$destination || file_exists($destination)) { throw new RuntimeException('Choose a new output file; completed benchmark evidence is immutable.'); }
$topics = [
    'solar battery panel electricity storage inverter sunlight renewable installation voltage',
    'garden compost soil planting seed vegetables irrigation harvest organic mulch',
    'bread flour yeast dough baking sourdough kneading fermentation crust oven',
    'camera portrait lens photography aperture shutter exposure tripod lighting focus',
    'running marathon training endurance recovery pace distance hydration muscles warmup',
    'database query index transaction replication schema tables rows caching optimization',
    'guitar chords rhythm practice strings tuning fretboard acoustic picking harmony',
    'hiking trail mountain backpack shelter navigation weather boots camping wilderness',
    'budget savings retirement expenses income investment household planning emergency insurance',
    'knitting yarn stitch needles pattern wool sweater tension crochet fabric',
    'coffee beans roasting grinder espresso brewing filter extraction water flavour',
    'painting canvas pigment brushes watercolor acrylic palette shading landscape texture',
    'bicycle cycling chain brakes gears saddle tires frame commute maintenance',
    'aquarium fish tank filtration plants freshwater feeding lighting oxygen habitat',
    'astronomy telescope planets galaxy stars nebula orbit observation lunar meteor',
    'sewing machine thread needle garment pattern fabric seam zipper cotton',
    'pottery clay kiln glaze ceramic wheel sculpting firing stoneware shaping',
    'woodworking timber saw joinery chisel sanding cabinet workshop finish grain',
    'language vocabulary pronunciation grammar conversation listening reading writing fluency lessons',
    'cooking soup broth onions garlic spices vegetables simmer stock seasoning'
];
$tokenizer = new RLIC\Tokenizer();
$newEngine = defined('RLIC_SCHEMA');
$fieldEngine = $newEngine && (int) RLIC_SCHEMA >= 3;
$queue = $newEngine ? new RLIC\Queue($wpdb, 'time') : null;
$store = $newEngine ? new RLIC\Store($wpdb) : null;
$documentsTable = $wpdb->prefix . 'rlic_documents';
$termsTable = $wpdb->prefix . 'rlic_terms';
$initial = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE ID < 1000");
foreach ($initial as $id) { wp_delete_post((int) $id, true); }
$result = ['database_container_limit_mib' => (int) getenv('RLIC_BENCHMARK_DB_MEMORY_MIB') ?: null, 'innodb_buffer_mib' => 64, 'version' => RLIC_VERSION, 'php' => PHP_VERSION, 'wordpress' => get_bloginfo('version'), 'database' => $wpdb->db_version(), 'fixture' => 'deterministic-v1: 20 domains × 5 subtopics, 150 body tokens, title/excerpt weights, unique case IDs; no taxonomy terms', 'workload' => '20 distinct sources; plugin get(automatic,3), cold PHP object/result cache then warm result; excludes HTTP/bootstrap/page cache; database buffer not flushed', 'sizes' => []];
$seeded = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID >= 1000");
if ($seeded) { throw new RuntimeException('Use an empty dedicated benchmark corpus for all three size tiers.'); }
$seedStart = microtime(true);
foreach ([1000, 10000, 100000] as $size) {
    for ($offset = $seeded; $offset < $size; $offset += 100) {
        $postValues = $postArgs = $docValues = $docArgs = $termValues = $termArgs = [];
        for ($i = $offset; $i < min($size, $offset + 100); $i++) {
            $id = $i + 1000; $domain = $i % 20; $subtopic = intdiv($i, 20) % 5;
            $words = explode(' ', $topics[$domain]);
            $title = ucfirst($words[0]) . ' ' . $words[1] . ' ' . $words[2] . ' variant' . $subtopic . ' case' . $id;
            $excerpt = 'Practical ' . $words[0] . ' ' . $words[1] . ' variant' . $subtopic;
            $body = str_repeat($topics[$domain] . ' variant' . $subtopic . ' practical example guidance methods case' . $id . ' ', 10);
            $terms = $tokenizer->document($title, $excerpt, $body);
            $postValues[] = '(%d,1,%s,%s,%s,%s,%s,\'publish\',\'closed\',\'closed\',\'\',%s,\'\',\'\',%s,%s,\'\',0,%s,0,\'post\',\'\',0)';
            array_push($postArgs, $id, '2026-01-01 00:00:00', '2026-01-01 00:00:00', $body, $title, $excerpt, 'rlic-bench-' . $id, '2026-01-01 00:00:00', '2026-01-01 00:00:00', 'https://example.test/?p=' . $id);
            $features = $fieldEngine ? $tokenizer->fields($title, $excerpt, $body, 'en') : [];
            $docValues[] = $fieldEngine ? '(%d,%d,%s,0,%d,%d,%d,\'en\',%s)' : ($newEngine ? '(%d,%d,%s,0)' : '(%d,%d)');
            array_push($docArgs, $id, array_sum($terms));
            if ($newEngine) { $docArgs[] = hash('sha256', $title . $body); }
            if ($fieldEngine) { array_push($docArgs, $features['lengths']['title'], $features['lengths']['excerpt'], $features['lengths']['body'], wp_json_encode($features['signature'])); }
            foreach ($terms as $term => $frequency) { $termValues[] = $fieldEngine ? '(%s,%d,%d,%d,%d,%d)' : '(%s,%d,%d)'; array_push($termArgs, $term, $id, $frequency); if ($fieldEngine) { foreach (['title', 'excerpt', 'body'] as $field) { $termArgs[] = $features['fields'][$field][$term] ?? 0; } } }
        }
        $wpdb->query('START TRANSACTION');
        $queries = [
            $wpdb->prepare("INSERT INTO {$wpdb->posts} (ID,post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count) VALUES " . implode(',', $postValues), $postArgs),
            $wpdb->prepare("INSERT INTO $documentsTable (" . ($newEngine ? ($fieldEngine ? "post_id,length,content_hash,dirty,title_length,excerpt_length,body_length,language,signature" : "post_id,length,content_hash,dirty") : "post_id,length") . ") VALUES " . implode(',', $docValues), $docArgs),
            $wpdb->prepare("INSERT INTO $termsTable (" . ($fieldEngine ? "term,post_id,frequency,title_frequency,excerpt_frequency,body_frequency" : "term,post_id,frequency") . ") VALUES " . implode(',', $termValues), $termArgs)
        ];
        foreach ($queries as $query) { if (false === $wpdb->query($query)) { $wpdb->query('ROLLBACK'); throw new RuntimeException('Benchmark seeding failed'); } }
        $wpdb->query('COMMIT');
    }
    $seeded = $size;
    wp_cache_flush();
    if ($newEngine) {
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}rlic_vocabulary");
        $wpdb->query("INSERT INTO {$wpdb->prefix}rlic_vocabulary (term,documents) SELECT term,COUNT(*) FROM $termsTable GROUP BY term");
        $wpdb->query("UPDATE {$wpdb->prefix}rlic_corpus SET documents=$size,total_length=(SELECT SUM(length) FROM $documentsTable),revision=revision+1 WHERE id=1");
    }
    if ($fieldEngine) { $wpdb->query("UPDATE {$wpdb->prefix}rlic_corpus SET field_documents=$size,total_title=(SELECT SUM(title_length) FROM $documentsTable),total_excerpt=(SELECT SUM(excerpt_length) FROM $documentsTable),total_body=(SELECT SUM(body_length) FROM $documentsTable) WHERE id=1"); }
    // Capacity fixture only: populate every result row and its reverse graph, then replace measured sources with real rankings.
    if ($newEngine && '1' === getenv('RLIC_BENCHMARK_FULL_GRAPH')) {
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}rlic_results");
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}rlic_edges");
        for ($offset = 0; $offset < $size; $offset += 100) {
            $rows = $args = $edges = $edgeArgs = [];
            $documents = $wpdb->get_results($wpdb->prepare("SELECT post_id,content_hash FROM $documentsTable ORDER BY post_id LIMIT %d,100", $offset), ARRAY_A);
            foreach ($documents as $document) {
                $source = (int) $document['post_id']; $domain = ($source - 1000) % 20; $scores = [];
                for ($target = 1000 + $domain; $target < 1000 + $size && count($scores) < 60; $target += 20) {
                    if ($source === $target) { continue; }
                    $scores[$target] = 1.0; $edges[] = '(%d,%d)'; array_push($edgeArgs, $source, $target);
                }
                $rows[] = '(%d,%s,%d,%s,\'{}\',\'en\',\'{}\')';
                array_push($args, $source, $document['content_hash'], time(), wp_json_encode($scores));
            }
            if (false === $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}rlic_results (post_id,source_hash,updated_at,scores,details,source_language,contexts) VALUES " . implode(',', $rows), $args)) || false === $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}rlic_edges (source_id,target_id) VALUES " . implode(',', $edges), $edgeArgs))) { throw new RuntimeException('Full graph fixture failed'); }
        }
        $result['stored_graph_fixture'] = 'Every indexed source has a synthetic same-domain list capped at60 (49 at1k); capacity fixture only, not production ranking throughput. The20 timed sources are recomputed by the actual scorer.';
    }
    $index = $newEngine ? new RLIC\Index($wpdb, $tokenizer, $queue, $store) : new RLIC\Index($wpdb, $tokenizer);
    $recommendations = $newEngine ? new RLIC\Recommendations($index, new RLIC\Ranker(), $store, $queue) : new RLIC\Recommendations($index, new RLIC\Ranker());
    $background = [];
    if ($newEngine) {
        for ($sample = 0; $sample < 20; $sample++) {
            $source = 1000 + $sample * max(1, intdiv($size, 20)) + $sample;
            $start = hrtime(true);
            if (!$recommendations->refresh($source)) { throw new RuntimeException('Background result preparation failed'); }
            $background[] = (hrtime(true) - $start) / 1e6;
        }
        sort($background);
    }
    $measure = static function ($warm) use ($wpdb, $recommendations, $size) {
        $times = $queries = $counts = [];
        for ($sample = 0; $sample < 20; $sample++) {
            $id = 1000 + $sample * max(1, intdiv($size, 20)) + $sample;
            wp_cache_flush();
            if (!$warm) { delete_transient('rlic_scores_' . $id); }
            $before = $wpdb->num_queries; $start = hrtime(true);
            $posts = $recommendations->get($id, 'automatic', 3);
            $times[] = (hrtime(true) - $start) / 1e6; $queries[] = $wpdb->num_queries - $before; $counts[] = count($posts);
        }
        sort($times); sort($queries);
        return ['p50_ms' => round($times[9], 3), 'p95_ms' => round($times[18], 3), 'min_ms' => round($times[0], 3), 'max_ms' => round($times[19], 3), 'median_queries' => $queries[9], 'max_queries' => $queries[19], 'results_min' => min($counts), 'results_max' => max($counts)];
    };
    $result['sizes'][$size] = ['stored_lists' => $newEngine ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rlic_results") : null, 'reverse_edges' => $newEngine ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rlic_edges") : null, 'rows' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $documentsTable"), 'postings' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $termsTable"), 'cold' => $measure(false), 'warm' => $measure(true), 'peak_php_bytes' => memory_get_peak_usage(true), 'elapsed_seconds' => round(microtime(true) - $seedStart, 2), 'background_refresh_p50_ms' => $background ? round($background[9], 3) : null, 'background_refresh_p95_ms' => $background ? round($background[18], 3) : null];
    file_put_contents($destination . '.partial', json_encode(['state' => 'in progress', 'result' => $result], JSON_PRETTY_PRINT) . PHP_EOL);
    fwrite(STDERR, 'Measured ' . $size . ' posts: ' . json_encode($result['sizes'][$size]) . PHP_EOL);
}
file_put_contents($destination, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
echo 'Saved immutable benchmark to ' . $destination . PHP_EOL;
