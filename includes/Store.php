<?php

namespace RLIC;

/** Durable ranked IDs, independent of disposable WordPress cache entries. */
final class Store
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public static function install($db): void
    {
        $charset = $db->get_charset_collate();
        dbDelta("CREATE TABLE {$db->prefix}rlic_results (
            post_id bigint(20) unsigned NOT NULL,
            source_hash varchar(64) NOT NULL,
            updated_at bigint(20) unsigned NOT NULL,
            scores longtext NOT NULL,
            details longtext NOT NULL,
            contexts longtext NOT NULL,
            source_language varchar(32) NOT NULL DEFAULT '',
            PRIMARY KEY  (post_id),
            KEY updated_at (updated_at)
        ) $charset;");
        dbDelta("CREATE TABLE {$db->prefix}rlic_edges (
            source_id bigint(20) unsigned NOT NULL,
            target_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (source_id,target_id),
            KEY target_id (target_id)
        ) $charset;");
    }

    public function get(int $id): ?array
    {
        $found = false;
        $row = wp_cache_get($id, 'rlic_results', false, $found);
        if ($found) {
            return $row ?: null;
        }
        $row = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->prefix}rlic_results WHERE post_id=%d", $id), ARRAY_A);
        if ($row) {
            $row['scores'] = json_decode($row['scores'], true) ?: [];
            $row['contexts'] = json_decode($row['contexts'] ?? '', true) ?: [];
            $row['details'] = json_decode($row['details'] ?? '', true) ?: [];
        }
        wp_cache_set($id, $row ?: false, 'rlic_results', 300);
        return $row ?: null;
    }

    public function put(int $id, string $sourceHash, array $scores, int $revision, array $details = [], array $contexts = []): bool
    {
        if (false === $this->db->query('START TRANSACTION')) {
            return false;
        }
        $currentRevision = (int) $this->db->get_var("SELECT revision FROM {$this->db->prefix}rlic_corpus WHERE id=1 FOR UPDATE");
        $current = $this->db->get_row($this->db->prepare("SELECT content_hash,language FROM {$this->db->prefix}rlic_documents WHERE post_id=%d FOR UPDATE", $id), ARRAY_A);
        if (!$current || $current['content_hash'] !== $sourceHash || $currentRevision !== $revision) {
            $this->db->query('ROLLBACK');
            return false;
        }
        arsort($scores, SORT_NUMERIC);
        $scores = array_slice(array_filter($scores, static function ($score) {
            return $score > 0;
        }), 0, 60, true);
        $ok = false !== $this->db->replace($this->db->prefix . 'rlic_results', ['post_id' => $id, 'source_hash' => $sourceHash, 'updated_at' => time(), 'scores' => wp_json_encode($scores), 'details' => wp_json_encode(array_intersect_key($details, $scores)), 'source_language' => $current['language'], 'contexts' => wp_json_encode($contexts)], ['%d', '%s', '%d', '%s', '%s', '%s', '%s']);
        $ok = false !== $this->db->delete($this->db->prefix . 'rlic_edges', ['source_id' => $id], ['%d']) && $ok;
        $edges = $scores;
        foreach ($contexts['slots'] ?? [] as $context) { $edges += $context; }
        if ($edges) {
            $values = [];
            $args = [];
            foreach ($edges as $target => $score) {
                $values[] = '(%d,%d)';
                array_push($args, $id, (int) $target);
            }
            $ok = false !== $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_edges (source_id,target_id) VALUES " . implode(',', $values), $args)) && $ok;
        }
        $ok = $ok && false !== $this->db->query('COMMIT');
        if (!$ok) {
            $this->db->query('ROLLBACK');
        }
        wp_cache_delete($id, 'rlic_results');
        return $ok;
    }

    public function remove(int $id): void
    {
        $this->db->delete($this->db->prefix . 'rlic_results', ['post_id' => $id], ['%d']);
        $this->db->delete($this->db->prefix . 'rlic_edges', ['source_id' => $id], ['%d']);
        wp_cache_delete($id, 'rlic_results');
    }
}
