<?php

namespace RLIC;

/** Local text index and incremental corpus statistics. Only workers mutate it. */
final class Index
{
    private $db;
    private $tokenizer;
    private $queue;
    private $store;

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
            PRIMARY KEY  (post_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_terms (
            term varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            frequency int unsigned NOT NULL,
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

    private function fingerprint($post): string
    {
        $taxonomies = array_values(array_intersect(['category', 'post_tag'], get_object_taxonomies($post->post_type)));
        $terms = $taxonomies ? wp_get_object_terms($post->ID, $taxonomies, ['fields' => 'tt_ids']) : [];
        $terms = is_wp_error($terms) ? [] : array_map('intval', $terms);
        sort($terms, SORT_NUMERIC);
        return hash('sha256', wp_json_encode([$post->post_title, $post->post_excerpt, $post->post_content, $post->post_type, $terms]));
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
            $ok = false !== $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_corpus SET documents=documents-1,total_length=total_length-%d,revision=revision+1 WHERE id=1", $old['length'])) && $ok;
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
        $clean = static function ($text) {
            $text = preg_replace('~</(?:p|div|li|h[1-6]|section)>|<br\s*/?>~i', ' ', $text);
            return html_entity_decode(wp_strip_all_tags(strip_shortcodes($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $terms = $this->tokenizer->document($clean($post->post_title), $clean($post->post_excerpt), $clean($post->post_content));
        if (false === $this->db->query('START TRANSACTION')) {
            return false;
        }
        $this->db->get_var("SELECT revision FROM {$this->db->prefix}rlic_corpus WHERE id=1 FOR UPDATE");
        // Fence a content edit that arrived while tokenization was in progress.
        $fresh = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->posts} WHERE ID=%d FOR UPDATE", $id));
        if (!$fresh || $hash !== $this->fingerprint(new \WP_Post($fresh))) {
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
                $values[] = '(%s,%d,%d)';
                array_push($args, $term, $id, $frequency);
            }
            $ok = false !== $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_terms (term,post_id,frequency) VALUES " . implode(',', $values), $args)) && $ok;
        }
        $length = max(1, array_sum($terms));
        $ok = false !== $this->db->replace($this->db->prefix . 'rlic_documents', ['post_id' => $id, 'length' => $length, 'content_hash' => $hash, 'dirty' => 1], ['%d', '%d', '%s', '%d']) && $ok;
        $ok = false !== $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_corpus SET documents=documents+%d,total_length=total_length+%d,revision=revision+1 WHERE id=1", $old && $old['content_hash'] ? 0 : 1, $length - ($old && $old['content_hash'] ? (int) $old['length'] : 0))) && $ok;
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
        $ok = false !== $this->db->query("UPDATE {$this->db->prefix}rlic_corpus SET documents=(SELECT COUNT(*) FROM {$this->db->prefix}rlic_documents WHERE content_hash<>''),total_length=(SELECT COALESCE(SUM(length),0) FROM {$this->db->prefix}rlic_documents WHERE content_hash<>''),revision=revision+1 WHERE id=1") && $ok;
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
        $stats = $this->db->get_row("SELECT documents AS count,total_length,revision FROM {$this->db->prefix}rlic_corpus WHERE id=1", ARRAY_A) ?: ['count' => 0, 'total_length' => 0];
        $stats['average'] = $stats['count'] ? max(1, $stats['total_length'] / $stats['count']) : 1;
        return $stats;
    }

    public function matches(int $id): array
    {
        $query = $this->db->get_results($this->db->prepare("SELECT term,frequency FROM {$this->db->prefix}rlic_terms WHERE post_id=%d ORDER BY frequency DESC,term ASC LIMIT 48", $id), ARRAY_A);
        return $this->retrieve(array_column($query, 'frequency', 'term'), $id);
    }

    public function retrieve(array $weights, int $exclude = 0): array
    {
        if (!$weights) {
            return ['query' => [], 'df' => [], 'documents' => []];
        }
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $df = array_column($this->db->get_results($this->db->prepare("SELECT term,documents FROM {$this->db->prefix}rlic_vocabulary WHERE term IN ($in)", array_keys($weights)), ARRAY_A), 'documents', 'term');
        uksort($weights, static function ($a, $b) use ($weights, $df) {
            return $weights[$b] / max(1, $df[$b] ?? 1) <=> $weights[$a] / max(1, $df[$a] ?? 1) ?: strcmp($a, $b);
        });
        $weights = array_slice($weights, 0, 24, true);
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $candidates = $this->db->get_col($this->db->prepare("SELECT t.post_id FROM {$this->db->prefix}rlic_terms t JOIN {$this->db->prefix}rlic_documents d ON d.post_id=t.post_id WHERE d.content_hash<>'' AND t.term IN ($in) AND t.post_id<>%d GROUP BY t.post_id ORDER BY SUM(LEAST(frequency,8)) DESC,t.post_id ASC LIMIT 300", array_merge(array_keys($weights), [$exclude])));
        if (!$candidates) {
            return ['query' => $weights, 'df' => $df, 'documents' => []];
        }
        $ids = implode(',', array_map('absint', $candidates));
        $rows = $this->db->get_results($this->db->prepare("SELECT t.post_id,t.term,t.frequency,d.length FROM {$this->db->prefix}rlic_terms t JOIN {$this->db->prefix}rlic_documents d ON d.post_id=t.post_id WHERE t.post_id IN ($ids) AND term IN ($in)", array_keys($weights)), ARRAY_A);
        $documents = [];
        foreach ($rows as $row) {
            $documents[$row['post_id']]['terms'][$row['term']] = (int) $row['frequency'];
            $documents[$row['post_id']]['length'] = (int) $row['length'];
        }
        return ['query' => $weights, 'df' => $df, 'documents' => $documents];
    }
}
