Related Links 2.1 makes reader recommendations independent of cache eviction: ranked IDs are persisted and scoring runs in deduplicated background jobs. Destination and taxonomy reads are batched, corpus/term statistics update incrementally, and unchanged saves/revisions no longer invalidate unrelated results.

Manual selections and original shortcodes remain supported. Private, password-protected, deleted, and excluded destinations are revalidated when rendered. New index health/rebuild/retry controls and `wp rlic status`, `reindex`, `process`, and `retry` commands support recovery and large sites.

A schema upgrade queues an initial rebuild without deleting manual choices. Automatic recommendations become available as background jobs finish. Requirements remain WordPress 6.6+ / PHP 7.4+. Back up and test on staging before upgrading.

See docs/PERFORMANCE.md for the synthetic 1k/10k/100k comparison and its limits. In this workload the 100k reader p95 fell from 736.09 ms to 9.56 ms and queries from 613 to 7. Background retrieval remains expensive and is addressed in the next relevance increment. These are local plugin-call measurements, not production/full-page latency guarantees.

WordPress.org directory publication remains pending SVN authentication. GitHub publication is separate from the directory release.
