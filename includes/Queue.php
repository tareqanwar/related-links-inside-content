<?php

namespace RLIC;

/** Durable, coalescing jobs. Revision and owner fences preserve newer requests. */
final class Queue
{
    private $db;
    private $clock;

    public function __construct($db, callable $clock)
    {
        $this->db = $db;
        $this->clock = $clock;
    }

    public static function install($db): void
    {
        $charset = $db->get_charset_collate();
        dbDelta("CREATE TABLE {$db->prefix}rlic_jobs (
            post_id bigint(20) unsigned NOT NULL,
            kind varchar(16) NOT NULL,
            revision bigint(20) unsigned NOT NULL DEFAULT 1,
            status varchar(12) NOT NULL DEFAULT 'pending',
            attempts smallint unsigned NOT NULL DEFAULT 0,
            not_before bigint(20) unsigned NOT NULL DEFAULT 0,
            locked_until bigint(20) unsigned NOT NULL DEFAULT 0,
            owner varchar(36) NOT NULL DEFAULT '',
            error varchar(191) NOT NULL DEFAULT '',
            payload longtext NOT NULL,
            PRIMARY KEY  (post_id,kind),
            KEY due (status,not_before,locked_until)
        ) $charset;");
    }

    public function enqueue(int $id, string $kind = 'index', array $payload = [], bool $replace = true): void
    {
        if ($id < 1 || !in_array($kind, ['index', 'refresh'], true)) {
            return;
        }
        $now = (int) call_user_func($this->clock);
        $sql = $this->db->prepare("INSERT " . ($replace ? '' : 'IGNORE ') . "INTO {$this->db->prefix}rlic_jobs
            (post_id,kind,revision,status,attempts,not_before,locked_until,owner,error,payload)
            VALUES (%d,%s,1,'pending',0,%d,0,'','',%s)", $id, $kind, $now, wp_json_encode($payload));
        if ($replace) {
            $sql .= $this->db->prepare(" ON DUPLICATE KEY UPDATE revision=revision+1,
                status=IF(owner='' OR locked_until<%d,'pending',status),
                attempts=0,not_before=%d,error='',payload=VALUES(payload)", $now, $now);
        }
        if (false === $this->db->query($sql)) {
            throw new \RuntimeException('Unable to persist a background task.');
        }
        update_option('rlic_work_pending', 1, false);
        $this->schedule();
    }

    /** Bulk enqueue affected sources without materializing posting lists in PHP. */
    public function affected(int $id, array $terms): void
    {
        $jobs = $this->db->prefix . 'rlic_jobs';
        $now = (int) call_user_func($this->clock);
        $tail = $this->db->prepare(" ON DUPLICATE KEY UPDATE
            attempts=IF(status='failed',0,attempts),error=IF(status='failed','',error),
            not_before=IF(status='failed',%d,not_before),
            revision=IF(status IN ('running','failed'),revision+1,revision),
            status=IF(status='failed','pending',status)", $now);
        if (
            false === $this->db->query($this->db->prepare("INSERT INTO $jobs (post_id,kind,revision,status,attempts,not_before,locked_until,owner,error,payload)
            SELECT source_id,'refresh',1,'pending',0,%d,0,'','','{}' FROM {$this->db->prefix}rlic_edges WHERE target_id=%d", $now, $id) . $tail)
        ) {
            throw new \RuntimeException('Unable to queue affected recommendations.');
        }
        if ($terms) {
            $terms = array_slice(array_values($terms), 0, 24);
            $in = implode(',', array_fill(0, count($terms), '%s'));
            if (
                false === $this->db->query($this->db->prepare("INSERT INTO $jobs (post_id,kind,revision,status,attempts,not_before,locked_until,owner,error,payload)
                SELECT t.post_id,'refresh',1,'pending',0,%d,0,'','','{}' FROM {$this->db->prefix}rlic_results r JOIN {$this->db->prefix}rlic_terms t ON t.post_id=r.post_id
                WHERE t.term IN ($in) AND t.post_id<>%d GROUP BY t.post_id HAVING COUNT(*) >= %d", array_merge([$now], $terms, [$id, 1])) . $tail)
            ) {
                throw new \RuntimeException('Unable to queue related sources.');
            }
        }
        update_option('rlic_work_pending', 1, false);
        $this->schedule();
    }

    public function schedule(): void
    {
        $now = (int) call_user_func($this->clock);
        $scheduled = wp_next_scheduled('rlic_index_batch');
        if ($scheduled && $scheduled <= $now + 5) {
            return;
        }
        $due = $this->db->get_var("SELECT MIN(IF(status='running',locked_until,not_before)) FROM {$this->db->prefix}rlic_jobs WHERE status IN ('pending','running')");
        if (null === $due && !get_option('rlic_index_running') && !get_option('rlic_rebuild_reconcile')) {
            update_option('rlic_work_pending', 0, false);
            return;
        }
        $when = get_option('rlic_index_running') || get_option('rlic_rebuild_reconcile') ? $now + 1 : max($now + 1, (int) $due);
        if (!$scheduled || $when < $scheduled) {
            if ($scheduled) {
                wp_unschedule_event($scheduled, 'rlic_index_batch');
            }
            wp_schedule_single_event($when, 'rlic_index_batch');
        }
    }

    public function refreshStored(): void
    {
        $now = (int) call_user_func($this->clock);
        $ok = $this->db->query($this->db->prepare("INSERT INTO {$this->db->prefix}rlic_jobs (post_id,kind,revision,status,attempts,not_before,locked_until,owner,error,payload)
            SELECT post_id,'refresh',1,'pending',0,%d,0,'','','{}' FROM {$this->db->prefix}rlic_results
            ON DUPLICATE KEY UPDATE revision=revision+1,status=IF(owner='' OR locked_until<%d,'pending',status),attempts=0,not_before=%d,error=''", $now, $now, $now));
        if (false === $ok) {
            throw new \RuntimeException('Unable to refresh stored recommendations.');
        }
        $this->schedule();
    }

    public function process(callable $handler, int $limit = 20, float $seconds = 8.0): array
    {
        $deadline = microtime(true) + max(0.1, $seconds);
        $result = ['completed' => 0, 'failed' => 0, 'superseded' => 0];
        for ($i = 0; $i < max(1, min(5000, $limit)) && microtime(true) < $deadline; $i++) {
            $now = (int) call_user_func($this->clock);
            $owner = wp_generate_uuid4();
            $candidate = $this->db->get_row($this->db->prepare("SELECT * FROM {$this->db->prefix}rlic_jobs
                WHERE (status='pending' AND not_before<=%d) OR (status='running' AND locked_until<%d)
                ORDER BY kind ASC,not_before ASC,post_id ASC LIMIT 1", $now, $now), ARRAY_A);
            if (!$candidate) {
                break;
            }
            $claimed = $this->db->query($this->db->prepare(
                "UPDATE {$this->db->prefix}rlic_jobs SET status='running',owner=%s,locked_until=%d
                WHERE post_id=%d AND kind=%s AND revision=%d AND ((status='pending' AND not_before<=%d) OR (status='running' AND locked_until<%d))",
                $owner,
                $now + 120,
                $candidate['post_id'],
                $candidate['kind'],
                $candidate['revision'],
                $now,
                $now
            ));
            if (1 !== $claimed) {
                continue;
            }
            try {
                if (false === $handler((int) $candidate['post_id'], $candidate['kind'], json_decode($candidate['payload'], true) ?: [])) {
                    throw new \RuntimeException('Background handler requested a retry.');
                }
                $removed = $this->db->query($this->db->prepare("DELETE FROM {$this->db->prefix}rlic_jobs WHERE post_id=%d AND kind=%s AND revision=%d AND owner=%s", $candidate['post_id'], $candidate['kind'], $candidate['revision'], $owner));
                $result[1 === $removed ? 'completed' : 'superseded']++;
            } catch (\Throwable $error) {
                $attempts = (int) $candidate['attempts'] + 1;
                $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_jobs SET status=%s,attempts=%d,not_before=%d,locked_until=0,owner='',error=%s
                    WHERE post_id=%d AND kind=%s AND revision=%d AND owner=%s", $attempts >= 5 ? 'failed' : 'pending', $attempts, $now + min(900, 15 * (2 ** $attempts)), 'Background task failed; retry or inspect server diagnostics.', $candidate['post_id'], $candidate['kind'], $candidate['revision'], $owner));
                $result['failed']++;
            }
            // A changed revision remains queued; never acknowledge a newer request.
            $this->db->query($this->db->prepare("UPDATE {$this->db->prefix}rlic_jobs SET owner='',locked_until=0,status='pending'
                WHERE post_id=%d AND kind=%s AND owner=%s", $candidate['post_id'], $candidate['kind'], $owner));
        }
        $this->schedule();
        return $result;
    }

    public function hasReady(): bool
    {
        $now = (int) call_user_func($this->clock);
        return (bool) $this->db->get_var($this->db->prepare("SELECT 1 FROM {$this->db->prefix}rlic_jobs WHERE (status='pending' AND not_before<=%d) OR (status='running' AND locked_until<%d) LIMIT 1", $now, $now));
    }

    public function status(): array
    {
        $counts = ['pending' => 0, 'running' => 0, 'failed' => 0];
        foreach ($this->db->get_results("SELECT status,COUNT(*) AS total FROM {$this->db->prefix}rlic_jobs GROUP BY status", ARRAY_A) as $row) {
            $counts[$row['status']] = (int) $row['total'];
        }
        $counts['last_run'] = (int) get_option('rlic_worker_heartbeat', 0);
        $next = wp_next_scheduled('rlic_index_batch');
        $counts['stalled'] = ($counts['pending'] || get_option('rlic_index_running')) && $counts['last_run'] < time() - 300 && (!$next || $next < time() - 300);
        $counts['errors'] = $this->db->get_results("SELECT post_id,kind,attempts,error FROM {$this->db->prefix}rlic_jobs WHERE status='failed' ORDER BY post_id LIMIT 10", ARRAY_A);
        return $counts;
    }

    public function retry(): int
    {
        $count = $this->db->query("UPDATE {$this->db->prefix}rlic_jobs SET status='pending',attempts=0,not_before=0,locked_until=0,owner='',error='' WHERE status='failed'");
        $this->schedule();
        return (int) $count;
    }
}
