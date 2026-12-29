# Performance evidence

Local WordPress 7.2 / PHP 8.5.9 / MariaDB 10.11; 64 MiB InnoDB buffer, 256 MiB container limit. A shared development host, not a production capacity guarantee. Twenty distinct sources spanning twenty synthetic domains per size; 150 body tokens and 16 indexed terms per post, with deliberately dense overlapping posting lists. At 100,000 posts there are 1,600,000 postings. No taxonomies in this workload; taxonomy behavior has separate integration tests.

The measured operation is `get(source, automatic, 3)`, excluding WordPress bootstrap, HTTP, theme rendering and full-page caching. PHP object caches are cleared between calls. Database buffers/OS caches are not flushed. In 2.0 the cold score transient is removed; in 2.1 published recommendation lists have already been computed by background work and persist in a dedicated table. Both versions return three public destinations. Cache eviction and initially missing lists are tested separately: 2.1 queues a refresh without reader-side scoring and can serve manual links immediately.

| Posts | 2.0 cold p50 / p95 | 2.1 cold p50 / p95 | 2.0 / 2.1 queries | 2.1 background refresh p95 |
|---:|---:|---:|---:|---:|
| 1,000 | 397.07 / 455.01 ms | 7.24 / 10.13 ms | 613 / 7 | 30.75 ms |
| 10,000 | 377.33 / 408.78 ms | 6.99 / 9.36 ms | 613 / 7 | 84.86 ms |
| 100,000 | 553.54 / 736.09 ms | 6.34 / 9.56 ms | 613 / 7 | 1428.60 ms |

The 100k reader p95 improved from 736.09 ms to 9.56 ms in this workload, with 613 → 7 queries. PHP peak allocation was approximately 56 MiB, including the benchmark seeder and WordPress; it is not an isolated per-request RSS measurement.

**Remaining cost:** 2.1 background retrieval still scans broad common-term posting lists; its 100k refresh p95 is 1.43 seconds. P2 explicitly addresses rarity-aware retrieval and field-normalized relevance. Moving work into a queue does not make that work free. Initial large-site warmup can be lengthy; use the bounded CLI worker and monitor pending/failed work.

Raw local files (ignored generated artifacts): `output/benchmarks/before-2.0.0-diverse.json`, `after-2.1.0.json`, and the separate actual full-reindex samples `indexing-before-2.0.0.json` / `indexing-after-2.1.0.json`. The first exploratory baseline sampled too few domains; it is retained as `before-2.0.0.json` and is not used in this comparison. The original baseline field named `cumulative_seed_seconds` includes measurement time and must be read as total elapsed time, not indexing throughput.

Bulk fixture seeding is not production indexing throughput. The separate indexing probe forces the actual index adapter to reindex 100 existing documents; it includes invalidation/fanout and excludes subsequent recommendation jobs. Reader and indexing measurements are serialized. Raw results retain workload and scope metadata.

Forced full reindex at 100k: 2.0 reindexed the 100-document sample at 180.46 documents/s; 2.1 at 52.62 documents/s, with additional transactional statistics, durable invalidation and fencing. This is a measured write-throughput tradeoff, not an across-the-board speedup. Unchanged ordinary saves now skip indexing entirely. Earlier 2.1 probes exposed repeated mass updates to already-pending refresh jobs; coalescing pending work and targeting stored result sources reduced the same probe from 15.43s to 1.90s. Those diagnostic artifacts are retained separately. The indexing fixture has 100k indexed documents but only 60 precomputed recommendation lists; a fully populated reverse-dependency graph can cost more.

The checked-in raw reader/indexing results are in [benchmarks](benchmarks). This corpus is intentionally synthetic and low-vocabulary: it establishes the query-count improvement and dense-posting-list limit, not general relevance or a production SLA. Background computation is timed separately from delivery; precomputed lists are required for the fast path. The next increments add a larger stored-list fixture, stronger candidate retrieval and a separate labelled relevance rubric.
