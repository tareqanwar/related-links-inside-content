<?php

namespace RLIC;

/** Local text index and incremental corpus statistics. Only workers mutate it. */
final class Index
{
    private $db;
    private $tokenizer;
    private $queue;
    private $store;
    private $retrievalCache = [];

    public function __construct($db, Tokenizer $tokenizer, Queue $queue, Store $store)
    {
        $this->db = $db;
        $this->tokenizer = $tokenizer;
        $this->queue = $queue;
        $this->store = $store;
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_documents (
            post_id bigint(20) unsigned NOT NULL,
            length int unsigned NOT NULL,
            content_hash varchar(64) NOT NULL DEFAULT '',
            dirty tinyint unsigned NOT NULL DEFAULT 1,
            title_length int unsigned NOT NULL DEFAULT 0,
            excerpt_length int unsigned NOT NULL DEFAULT 0,
            body_length int unsigned NOT NULL DEFAULT 0,
            language varchar(32) NOT NULL DEFAULT '',
            signature longtext NOT NULL,
            PRIMARY KEY  (post_id),
            KEY language (language)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_terms (
            term varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            frequency int unsigned NOT NULL,
            title_frequency int unsigned NOT NULL DEFAULT 0,
            excerpt_frequency int unsigned NOT NULL DEFAULT 0,
            body_frequency int unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (term,post_id),
            KEY post_id (post_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_vocabulary (
            term varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            documents bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (term)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_corpus (
            id tinyint unsigned NOT NULL,
            documents bigint(20) NOT NULL DEFAULT 0,
            total_length bigint(20) NOT NULL DEFAULT 0,
            revision bigint(20) unsigned NOT NULL DEFAULT 1,
            field_documents bigint(20) NOT NULL DEFAULT 0,
            total_title bigint(20) NOT NULL DEFAULT 0,
            total_excerpt bigint(20) NOT NULL DEFAULT 0,
            total_body bigint(20) NOT NULL DEFAULT 0,
            PRIMARY KEY  (id)
        ) $charset;");
        $wpdb->query("INSERT IGNORE INTO {$wpdb->prefix}rlic_corpus (id,documents,total_length) VALUES (1,0,0)");
        Queue::install($wpdb);
        Store::install($wpdb);
        update_option('rlic_schema', RLIC_SCHEMA, false);
        self::rebuild();
    }

    public static function rebuild(): void
    {
        update_option('rlic_index_cursor', 0, false);
        update_option('rlic_rebuild_scanned', 0, false);
        update_option('rlic_rebuild_reconcile', 1, false);
        delete_option('rlic_rebuild_error');
        update_option('rlic_index_running', 1, false);
        if (!wp_next_scheduled('rlic_index_batch')) {
            wp_schedule_single_event(time() + 1, 'rlic_index_batch');
        }
    }

    public static function types(): array
    {
        return array_values(array_filter((array) apply_filters('rlic_post_types', ['post', 'page']), static function ($type) {
            $object = get_post_type_object($type);
            return $object && $object->public && is_post_type_viewable($object);
        }));
    }

    public static function eligible($post): bool
    {
        return $post instanceof \WP_Post && 'publish' === $post->post_status && '' === $post->post_password
            && in_array($post->post_type, self::types(), true) && is_post_publicly_viewable($post)
            && !get_post_meta($post->ID, '_rlic_exclude', true)
            && (bool) apply_filters('rlic_is_eligible', true, $post);
    }

    public static function language($post, ?string $indexed = null): string
    {
        $code = get_post_meta($post->ID, '_rlic_language', true);
        $code = is_string($code) ? $code : '';
        if (!$code && function_exists('pll_get_post_language')) { $code = (string) pll_get_post_language($post->ID, 'slug'); }
        if (!$code && has_filter('wpml_element_language_code')) { $code = (string) apply_filters('wpml_element_language_code', null, ['element_id' => $post->ID, 'element_type' => $post->post_type]); }
        $code = apply_filters('rlic_post_language', $code, $post->ID);
        $code = is_string($code) ? Language::normalize($code) : '';
        return $code ?: ($indexed ?: Language::infer($post->post_title . ' ' . $post->post_excerpt . ' ' . $post->post_content, get_locale()));
    }

    public function languages(array $ids): array
    {
        if (!$ids) { return []; }
        $in = implode(',', array_map('absint', $ids));
        return array_column($this->db->get_results("SELECT post_id,language FROM {$this->db->prefix}rlic_documents WHERE post_id IN ($in)", ARRAY_A), 'language', 'post_id');
    }

    public function signatures(array $ids): array
    {
        if (!$ids) { return []; }
        $in = implode(',', array_map('absint', $ids));
        $result = [];
        foreach ($this->db->get_results("SELECT post_id,signature FROM {$this->db->prefix}rlic_documents WHERE post_id IN ($in)", ARRAY_A) as $row) { $result[$row['post_id']] = json_decode($row['signature'], true) ?: []; }
        return $result;
    }

    public function features(string $title, string $excerpt, string $body, string $language): array
    {
        $clean = static function ($text) {
            $text = preg_replace('~</(?:p|div|li|h[1-6]|section)>|<br\s*/?>~i', ' ', $text);
            return html_entity_decode(wp_strip_all_tags(strip_shortcodes($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        return $this->tokenizer->fields($clean($title), $clean($excerpt), $clean($body), $language);
    }

    private function fingerprint($post): string
    {
        $taxonomies = array_values(array_intersect(['category', 'post_tag'], get_object_taxonomies($post->post_type)));
        $terms = $taxonomies ? wp_get_object_terms($post->ID, $taxonomies, ['fields' => 'tt_ids']) : [];
        $terms = is_wp_error($terms) ? [] : array_map('intval', $terms);
        sort($terms, SORT_NUMERIC);
        return hash('sha256', wp_json_encode([$post->post_title, $post->post_excerpt, $post->post_content, $post->post_type, $post->post_status, $post->post_password, $terms, self::language($post), $this->tokenizer->signature()]));
    }

    public function request(int $id): void
    {
        if ($id < 1 || wp_is_post_revision($id) || wp_is_post_autosave($id)) {
            return;
        }
        $post = get_post($id);
        $document = $this->document($id);
        if (!self::eligible($post)) {
            if ($document) {
                $this->queue->enqueue($id);
            }
            return;
        }
        if (!$document || $document['content_hash'] !== $this->fingerprint($post) || $document['dirty']) {
            $this->queue->enqueue($id);
        }
    }

    public function document(int $id): ?array
    {
        return $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->prefix}rlic_documents WHERE post_id=%d", $id), ARRAY_A) ?: null;
    }

    private function frequencies(array $terms, int $delta): bool
    {
        if (!$terms) {
            return true;
        }
        if ($delta > 0) {
            $values = implode(',', array_fill(0, count($terms), '(%s,1)'));
            return false !== $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_vocabulary (term,documents) VALUES $values ON DUPLICATE KEY UPDATE documents=documents+1", $terms));
        }
        $in = implode(',', array_fill(0, count($terms), '%s'));
        $ok = false !== $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_vocabulary SET documents=documents-1 WHERE term IN ($in) AND documents>0", $terms));
        $ok = false !== $this->db->query($this->db->prepare("DELETE FROM {$this->db->prefix}rlic_vocabulary WHERE term IN ($in) AND documents=0", $terms)) && $ok;
        return $ok;
    }

    public function remove(int $id): bool
    {
        if (false === $this->db->query('START TRANSACTION')) {
            return false;
        }
        $this->db->get_var("SELECT revision FROM {$this->db->prefix}rlic_corpus WHERE id=1 FOR UPDATE");
        $old = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->prefix}rlic_documents WHERE post_id=%d FOR UPDATE", $id), ARRAY_A);
        $oldTerms = $this->db->get_col($this->db->prepare("SELECT term FROM {$this->db->prefix}rlic_terms WHERE post_id=%d", $id));
        $ok = !$old || !$old['content_hash'] || $this->frequencies($oldTerms, -1);
        $ok = false !== $this->db->delete($this->db->prefix . 'rlic_terms', ['post_id' => $id], ['%d']) && $ok;
        $ok = false !== $this->db->delete($this->db->prefix . 'rlic_documents', ['post_id' => $id], ['%d']) && $ok;
        if ($old && $old['content_hash']) {
            $ok = false !== $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_corpus SET documents=documents-1,total_length=total_length-%d,revision=revision+1,field_documents=field_documents-%d,total_title=total_title-%d,total_excerpt=total_excerpt-%d,total_body=total_body-%d WHERE id=1", $old['length'], empty($old['language']) ? 0 : 1, $old['title_length'] ?? 0, $old['excerpt_length'] ?? 0, $old['body_length'] ?? 0)) && $ok;
        }
        $ok = $ok && false !== $this->db->query('COMMIT');
        if (!$ok) {
            $this->db->query('ROLLBACK');
        }
        if ($ok) {
            $this->queue->affected($id, []);
            $this->store->remove($id);
        }
        return $ok;
    }

    public function update(int $id, bool $force = false): bool
    {
        $row = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->posts} WHERE ID=%d", $id));
        $post = $row ? new \WP_Post($row) : null;
        if (!self::eligible($post)) {
            return $this->remove($id);
        }
        $hash = $this->fingerprint($post);
        $previous = $this->document($id);
        if (!$force && $previous && $previous['content_hash'] === $hash) {
            return !$previous['dirty'] || $this->propagate($id);
        }
        $language = self::language($post);
        $features = $this->features($post->post_title, $post->post_excerpt, $post->post_content, $language);
        $terms = $features['terms'];
        if (false === $this->db->query('START TRANSACTION')) {
            return false;
        }
        $this->db->get_var("SELECT revision FROM {$this->db->prefix}rlic_corpus WHERE id=1 FOR UPDATE");
        // Fence a content edit that arrived while tokenization was in progress.
        $fresh = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->posts} WHERE ID=%d FOR UPDATE", $id));
        if (!$fresh || 'publish' !== $fresh->post_status || '' !== $fresh->post_password || $this->db->get_var($this->db->prepare("SELECT meta_value FROM {$this->db->postmeta} WHERE post_id=%d AND meta_key='_rlic_exclude' LIMIT 1", $id)) || $hash !== $this->fingerprint(new \WP_Post($fresh))) {
            $this->db->query('ROLLBACK');
            return false;
        }
        $old = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->prefix}rlic_documents WHERE post_id=%d FOR UPDATE", $id), ARRAY_A);
        $oldTerms = $old && $old['content_hash'] ? $this->db->get_col($this->db->prepare("SELECT term FROM {$this->db->prefix}rlic_terms WHERE post_id=%d", $id)) : [];
        $ok = $this->frequencies(array_values(array_diff(array_keys($terms), $oldTerms)), 1);
        $ok = $this->frequencies(array_values(array_diff($oldTerms, array_keys($terms))), -1) && $ok;
        $ok = false !== $this->db->delete($this->db->prefix . 'rlic_terms', ['post_id' => $id], ['%d']) && $ok;
        foreach (array_chunk($terms, 200, true) as $chunk) {
            $values = $args = [];
            foreach ($chunk as $term => $frequency) {
                $values[] = '(%s,%d,%d,%d,%d,%d)';
                array_push($args, $term, $id, $frequency, $features['fields']['title'][$term] ?? 0, $features['fields']['excerpt'][$term] ?? 0, $features['fields']['body'][$term] ?? 0);
            }
            $ok = false !== $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_terms (term,post_id,frequency,title_frequency,excerpt_frequency,body_frequency) VALUES " . implode(',', $values), $args)) && $ok;
        }
        $length = max(1, array_sum($terms));
        $ok = false !== $this->db->replace($this->db->prefix . 'rlic_documents', ['post_id' => $id, 'length' => $length, 'content_hash' => $hash, 'dirty' => 1, 'title_length' => $features['lengths']['title'], 'excerpt_length' => $features['lengths']['excerpt'], 'body_length' => $features['lengths']['body'], 'language' => $language, 'signature' => wp_json_encode($features['signature'])], ['%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s']) && $ok;
        $ok = false !== $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_corpus SET documents=documents+%d,total_length=total_length+%d,revision=revision+1,field_documents=field_documents+%d,total_title=total_title+%d,total_excerpt=total_excerpt+%d,total_body=total_body+%d WHERE id=1", $old && $old['content_hash'] ? 0 : 1, $length - ($old && $old['content_hash'] ? (int) $old['length'] : 0), $old && !empty($old['language']) ? 0 : 1, $features['lengths']['title'] - (int) ($old['title_length'] ?? 0), $features['lengths']['excerpt'] - (int) ($old['excerpt_length'] ?? 0), $features['lengths']['body'] - (int) ($old['body_length'] ?? 0))) && $ok;
        $ok = $ok && false !== $this->db->query('COMMIT');
        if (!$ok) {
            $this->db->query('ROLLBACK');
        }
        return $ok && $this->propagate($id);
    }

    private function propagate(int $id): bool
    {
        $terms = $this->db->get_col($this->db->prepare("SELECT t.term FROM {$this->db->prefix}rlic_terms t JOIN {$this->db->prefix}rlic_vocabulary v ON v.term=t.term JOIN {$this->db->prefix}rlic_corpus c ON c.id=1 WHERE post_id=%d AND v.documents<=GREATEST(2,c.documents/10) ORDER BY frequency/v.documents DESC,t.term ASC LIMIT 24", $id));
        $this->queue->affected($id, $terms);
        $this->queue->enqueue($id, 'refresh');
        return false !== $this->db->update($this->db->prefix . 'rlic_documents', ['dirty' => 0], ['post_id' => $id], ['%d'], ['%d']);
    }

    public function batch(): void
    {
        if (!get_option('rlic_index_running')) {
            return;
        }
        // A rebuild is a bounded scan feeding the same deduplicated durable queue.
        $types = self::types();
        if (!$types) {
            update_option('rlic_index_running', 0, false);
            return;
        }
        $cursor = (int) get_option('rlic_index_cursor', 0);
        $in = implode(',', array_fill(0, count($types), '%s'));
        $ids = $this->db->get_col($this->db->prepare("SELECT ID FROM {$this->db->posts} WHERE ID>%d AND post_type IN ($in) ORDER BY ID LIMIT 100", array_merge([$cursor], $types)));
        foreach ($ids as $id) {
            $this->queue->enqueue((int) $id, 'index', ['force' => true], false);
        }
        if ($ids) {
            update_option('rlic_index_cursor', (int) end($ids), false);
            update_option('rlic_rebuild_scanned', (int) get_option('rlic_rebuild_scanned', 0) + count($ids), false);
        } else {
            update_option('rlic_index_running', 0, false);
        }
        $this->queue->schedule();
    }

    public function reconcile(): void
    {
        if (!get_option('rlic_rebuild_reconcile') || get_option('rlic_index_running')) {
            return;
        }
        $pending = (int) $this->db->get_var("SELECT COUNT(*) FROM {$this->db->prefix}rlic_jobs WHERE kind='index'");
        if ($pending) {
            return;
        }
        $this->db->query('START TRANSACTION');
        $this->db->get_var("SELECT revision FROM {$this->db->prefix}rlic_corpus WHERE id=1 FOR UPDATE");
        $temporary = $this->db->prefix . 'rlic_recount';
        $this->db->query("DROP TEMPORARY TABLE IF EXISTS $temporary");
        $ok = false !== $this->db->query("CREATE TEMPORARY TABLE $temporary LIKE {$this->db->prefix}rlic_vocabulary");
        $ok = false !== $this->db->query("INSERT INTO $temporary (term,documents) SELECT t.term,COUNT(*) FROM {$this->db->prefix}rlic_terms t JOIN {$this->db->prefix}rlic_documents d ON d.post_id=t.post_id WHERE d.content_hash<>'' GROUP BY t.term") && $ok;
        $ok = false !== $this->db->query("DELETE FROM {$this->db->prefix}rlic_vocabulary") && $ok;
        $ok = false !== $this->db->query("INSERT INTO {$this->db->prefix}rlic_vocabulary SELECT * FROM $temporary") && $ok;
        $ok = false !== $this->db->query("UPDATE {$this->db->prefix}rlic_corpus SET documents=(SELECT COUNT(*) FROM {$this->db->prefix}rlic_documents WHERE content_hash<>''),total_length=(SELECT COALESCE(SUM(length),0) FROM {$this->db->prefix}rlic_documents WHERE content_hash<>''),revision=revision+1,field_documents=(SELECT COUNT(*) FROM {$this->db->prefix}rlic_documents WHERE language<>''),total_title=(SELECT COALESCE(SUM(title_length),0) FROM {$this->db->prefix}rlic_documents),total_excerpt=(SELECT COALESCE(SUM(excerpt_length),0) FROM {$this->db->prefix}rlic_documents),total_body=(SELECT COALESCE(SUM(body_length),0) FROM {$this->db->prefix}rlic_documents) WHERE id=1") && $ok;
        $ok = $ok && false !== $this->db->query('COMMIT');
        if (!$ok) {
            $this->db->query('ROLLBACK');
        }
        $this->db->query("DROP TEMPORARY TABLE IF EXISTS $temporary");
        if ($ok) {
            $this->queue->refreshStored();
            update_option('rlic_rebuild_reconcile', 0, false);
            delete_option('rlic_rebuild_error');
        } else {
            update_option('rlic_rebuild_error', 'Corpus reconciliation failed; retry the rebuild.', false);
        }
    }

    public function statistics(): array
    {
        $stats = $this->db->get_row("SELECT documents AS count,total_length,revision,field_documents,total_title,total_excerpt,total_body FROM {$this->db->prefix}rlic_corpus WHERE id=1", ARRAY_A) ?: ['count' => 0, 'total_length' => 0];
        $stats['average'] = $stats['count'] ? max(1, $stats['total_length'] / $stats['count']) : 1;
        $stats['averages'] = [];
        foreach (['title','excerpt','body'] as $field) { $stats['averages'][$field] = max(1, ($stats['total_' . $field] ?? 0) / max(1, $stats['field_documents'] ?? 0)); }
        return $stats;
    }

    public function matches(int $id, ?array $document = null): array
    {
        $document = $document ?: $this->document($id);
        $rows = $this->db->get_results($this->db->prepare("SELECT term,frequency,title_frequency FROM {$this->db->prefix}rlic_terms WHERE post_id=%d ORDER BY (title_frequency>0) DESC,frequency DESC,term ASC LIMIT 64", $id), ARRAY_A);
        return $this->retrieve(array_column($rows, 'frequency', 'term'), $id, $document['language'] ?? 'en', array_column(array_filter($rows, static function ($row) { return $row['title_frequency'] > 0; }), 'title_frequency', 'term'));
    }

    public function textMatches(string $title, string $excerpt, string $body, string $language, int $exclude = 0): array
    {
        $features = $this->features($title, $excerpt, $body, $language);
        $weights = array_slice($features['terms'], 0, 64, true);
        $weights = array_replace($weights, array_intersect_key($features['terms'], $features['fields']['title']));
        return $this->retrieve($weights, $exclude, $language, $features['fields']['title'], true);
    }

    public function retrieve(array $weights, int $exclude = 0, string $language = 'en', array $titles = [], bool $externalQuery = false): array
    {
        $empty = ['query' => [], 'df' => [], 'documents' => [], 'titles' => $titles, 'language' => $language];
        if (!$weights) { return $empty; }
        $stats = $this->statistics();
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $df = array_column($this->db->get_results($this->db->prepare("SELECT term,documents FROM {$this->db->prefix}rlic_vocabulary WHERE term IN ($in)", array_keys($weights)), ARRAY_A), 'documents', 'term');
        $weights = array_filter($weights, static function ($term) use ($df, $stats, $externalQuery) { return ($df[$term] ?? 0) >= ($externalQuery ? 1 : 2) && (($df[$term] ?? 0) < $stats['count'] * 0.9 || $stats['count'] <= 10); }, ARRAY_FILTER_USE_KEY);
        if (!$weights) { return $empty; }
        uksort($weights, static function ($a, $b) use ($weights, $df) { return $weights[$b] / max(1, $df[$b]) <=> $weights[$a] / max(1, $df[$a]) ?: strcmp($a, $b); });
        $protected = array_slice(array_intersect_key($weights, $titles), 0, 12, true);
        $weights = array_slice($protected + $weights, 0, 24, true);
        $titles = array_intersect_key($titles, $weights);
        $anchors = array_keys($weights);
        usort($anchors, static function ($a, $b) use ($df, $titles) { return $df[$a] <=> $df[$b] ?: (isset($titles[$b]) <=> isset($titles[$a])) ?: strcmp($a, $b); });
        $informative = array_values(array_filter($anchors, static function ($term) use ($df, $stats) { return $df[$term] <= max(20, $stats['count'] / 10); }));
        $anchors = $informative ? array_slice(array_values(array_unique(array_merge(array_keys(array_intersect_key($protected, array_fill_keys($informative, true))), $informative))), 0, 12) : array_slice($anchors, 0, 3);
        $signature = hash('sha256', wp_json_encode([$weights, $titles, $language, $stats['revision']]));
        if (!isset($this->retrievalCache[$signature])) {
            $cases = []; $args = [];
            foreach ($weights as $term => $weight) {
                $cases[] = 'WHEN %s THEN %f';
                array_push($args, $term, log(1 + ($stats['count'] - min($stats['count'], $df[$term]) + 0.5) / (min($stats['count'], $df[$term]) + 0.5)) * (1 + log(1 + $weight)));
            }
            $tf = [];
            foreach (Ranker::fields() as $field => $parameters) {
                $tf[] = $this->db->prepare("(%f*t.{$field}_frequency/(%f+%f*d.{$field}_length/%f))", $parameters['weight'], 1 - $parameters['b'], $parameters['b'], $stats['averages'][$field]);
            }
            $tf = '(' . implode('+', $tf) . ')';
            $anchorIn = implode(',', array_fill(0, count($anchors), '%s'));
            $in = implode(',', array_fill(0, count($weights), '%s'));
            $sql = "SELECT t.post_id FROM (SELECT DISTINCT post_id FROM {$this->db->prefix}rlic_terms WHERE term IN ($anchorIn)) a
                JOIN {$this->db->prefix}rlic_documents d ON d.post_id=a.post_id JOIN {$this->db->prefix}rlic_terms t ON t.post_id=a.post_id
                WHERE d.language=%s AND t.term IN ($in) GROUP BY t.post_id ORDER BY SUM((CASE t.term " . implode(' ', $cases) . " ELSE 0 END)*2.2*$tf/(1.2+$tf)) DESC,t.post_id ASC LIMIT 320";
            $this->retrievalCache[$signature] = $this->db->get_col($this->db->prepare($sql, array_merge($anchors, [$language], array_keys($weights), $args)));
            if (count($this->retrievalCache) > 128) { array_shift($this->retrievalCache); }
        }
        $candidates = array_slice(array_values(array_filter($this->retrievalCache[$signature], static function ($id) use ($exclude) { return (int) $id !== $exclude; })), 0, 300);
        if (!$candidates) { return $empty; }
        $ids = implode(',', array_map('absint', $candidates));
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $rows = $this->db->get_results($this->db->prepare("SELECT t.post_id,t.term,t.title_frequency,t.excerpt_frequency,t.body_frequency,d.title_length,d.excerpt_length,d.body_length
            FROM {$this->db->prefix}rlic_terms t JOIN {$this->db->prefix}rlic_documents d ON d.post_id=t.post_id WHERE t.post_id IN ($ids) AND t.term IN ($in)", array_keys($weights)), ARRAY_A);
        $documents = [];
        foreach ($rows as $row) {
            foreach (['title','excerpt','body'] as $field) {
                $documents[$row['post_id']]['fields'][$field][$row['term']] = (int) $row[$field . '_frequency'];
                $documents[$row['post_id']]['lengths'][$field] = (int) $row[$field . '_length'];
            }
        }
        return ['query' => $weights, 'df' => $df, 'documents' => $documents, 'titles' => $titles, 'language' => $language];
    }
}
