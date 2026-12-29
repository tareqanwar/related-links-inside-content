<?php

namespace RLIC;

/** WordPress/MySQL adapter. Indexes public content only; no content leaves the site. */
final class Index
{
    private $db;
    private $tokenizer;

    public function __construct($db, Tokenizer $tokenizer)
    {
        $this->db = $db;
        $this->tokenizer = $tokenizer;
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_documents (
            post_id bigint(20) unsigned NOT NULL,
            length int unsigned NOT NULL,
            PRIMARY KEY  (post_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}rlic_terms (
            term varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
            post_id bigint(20) unsigned NOT NULL,
            frequency int unsigned NOT NULL,
            PRIMARY KEY  (term,post_id),
            KEY post_id (post_id)
        ) $charset;");
        update_option('rlic_schema', RLIC_VERSION, false);
        update_option('rlic_index_cursor', 0, false);
        update_option('rlic_index_running', 1, false);
        self::schedule();
    }

    public static function schedule(): void
    {
        if (!wp_next_scheduled('rlic_index_batch')) {
            wp_schedule_single_event(time() + 5, 'rlic_index_batch');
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
            && !get_post_meta($post->ID, '_rlic_exclude', true);
    }

    public function remove(int $id): void
    {
        $this->db->delete($this->db->prefix . 'rlic_terms', ['post_id' => $id], ['%d']);
        $this->db->delete($this->db->prefix . 'rlic_documents', ['post_id' => $id], ['%d']);
        $this->invalidate();
    }

    public function invalidate(): void
    {
        update_option('rlic_generation', wp_generate_uuid4(), false);
    }

    public function update(int $id): bool
    {
        $post = get_post($id);
        if (!self::eligible($post)) {
            $this->remove($id);
            return true;
        }
        $clean = static function ($text) {
            $text = preg_replace('~</(?:p|div|li|h[1-6]|section)>|<br\s*/?>~i', ' ', $text);
            return html_entity_decode(wp_strip_all_tags(strip_shortcodes($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $terms = $this->tokenizer->document($clean($post->post_title), $clean($post->post_excerpt), $clean($post->post_content));
        // A transaction prevents partially replaced term sets from becoming visible on InnoDB.
        $this->db->query('START TRANSACTION');
        $success = false !== $this->db->delete($this->db->prefix . 'rlic_terms', ['post_id' => $id], ['%d']);
        foreach (array_chunk($terms, 200, true) as $chunk) {
            $values = [];
            $args = [];
            foreach ($chunk as $term => $frequency) {
                $values[] = '(%s,%d,%d)';
                array_push($args, $term, $id, $frequency);
            }
            $success = false !== $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_terms (term,post_id,frequency) VALUES " . implode(',', $values), $args)) && $success;
        }
        $success = false !== $this->db->replace($this->db->prefix . 'rlic_documents', ['post_id' => $id, 'length' => max(1, array_sum($terms))], ['%d', '%d']) && $success;
        $this->db->query($success ? 'COMMIT' : 'ROLLBACK');
        if (!$success) {
            // Preserve the previous index and retry through the background rebuild.
            update_option('rlic_index_running', 1, false);
            update_option('rlic_index_cursor', 0, false);
            self::schedule();
        }
        $this->invalidate();
        return $success;
    }

    public function batch(): void
    {
        // An expiring option lock prevents overlapping WP-Cron workers; stale workers recover.
        $lock = (int) get_option('rlic_index_lock', 0);
        if ($lock && $lock < time() - 300) {
            delete_option('rlic_index_lock');
        }
        if (!add_option('rlic_index_lock', time(), '', false)) {
            self::schedule();
            return;
        }
        try {
            $cursor = (int) get_option('rlic_index_cursor', 0);
            $types = self::types();
            if (!$types) {
                update_option('rlic_index_running', 0, false);
                return;
            }
            $placeholders = implode(',', array_fill(0, count($types), '%s'));
            $ids = $this->db->get_col($this->db->prepare("SELECT ID FROM {$this->db->posts} WHERE ID > %d AND post_type IN ($placeholders) ORDER BY ID ASC LIMIT 20", array_merge([$cursor], $types)));
            foreach ($ids as $id) {
                if (!$this->update((int) $id)) {
                    return;
                }
            }
            if ($ids) {
                update_option('rlic_index_cursor', (int) end($ids), false);
                self::schedule();
            } else {
                update_option('rlic_index_running', 0, false);
            }
        } finally {
            delete_option('rlic_index_lock');
        }
    }

    public function statistics(): array
    {
        return (array) $this->db->get_row("SELECT COUNT(*) AS count, COALESCE(AVG(length), 1) AS average FROM {$this->db->prefix}rlic_documents", ARRAY_A);
    }

    public function matches(int $id): array
    {
        $termsTable = $this->db->prefix . 'rlic_terms';
        $query = $this->db->get_results($this->db->prepare("SELECT term, frequency FROM $termsTable WHERE post_id = %d ORDER BY frequency DESC, term ASC LIMIT 48", $id), ARRAY_A);
        if (!$query) {
            return ['query' => [], 'df' => [], 'documents' => []];
        }
        $weights = array_column($query, 'frequency', 'term');
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $df = array_column($this->db->get_results($this->db->prepare("SELECT term, COUNT(*) AS total FROM $termsTable WHERE term IN ($in) GROUP BY term", array_keys($weights)), ARRAY_A), 'total', 'term');
        // Prefer distinctive source terms so boilerplate does not dominate retrieval.
        uksort($weights, static function ($a, $b) use ($weights, $df) {
            return ($weights[$b] / max(1, $df[$b] ?? 1)) <=> ($weights[$a] / max(1, $df[$a] ?? 1)) ?: strcmp($a, $b);
        });
        $weights = array_slice($weights, 0, 24, true);
        $in = implode(',', array_fill(0, count($weights), '%s'));
        $candidates = $this->db->get_col($this->db->prepare("SELECT post_id FROM $termsTable WHERE term IN ($in) AND post_id <> %d GROUP BY post_id ORDER BY SUM(LEAST(frequency,8)) DESC, post_id ASC LIMIT 300", array_merge(array_keys($weights), [$id])));
        if (!$candidates) {
            return ['query' => $weights, 'df' => $df, 'documents' => []];
        }
        $ids = implode(',', array_map('absint', $candidates));
        $rows = $this->db->get_results($this->db->prepare("SELECT t.post_id,t.term,t.frequency,d.length FROM $termsTable t JOIN {$this->db->prefix}rlic_documents d ON d.post_id=t.post_id WHERE t.post_id IN ($ids) AND t.term IN ($in)", array_keys($weights)), ARRAY_A);
        $documents = [];
        foreach ($rows as $row) {
            $documents[$row['post_id']]['terms'][$row['term']] = (int) $row['frequency'];
            $documents[$row['post_id']]['length'] = (int) $row['length'];
        }
        return ['query' => $weights, 'df' => $df, 'documents' => $documents];
    }
}
