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

## 2.2 field-normalized retrieval

Same deterministic corpus, real field lengths/frequencies and language/signatures populated through the tokenizer. Reader p95 / background refresh p95:

| Posts | Reader p95 | Background p95 | Queries |
|---:|---:|---:|---:|
| 1000 | 6.15 ms | 27.865 ms | 8 |
| 10000 | 8.645 ms | 57.212 ms | 8 |
| 100000 | 10.297 ms | 1135.147 ms | 8 |

At 100k the reader is still fast and returns three results; the additional batched language lookup accounts for query eight. Background p95 decreases from 1428.60 to 1135.15 ms, but dense informative posting lists still cost about a second. Candidate limits bound ranking/hydration, not all SQL posting reads. Peak PHP allocation including seeding is 58 MiB. Only 60 stored lists are populated in this comparable fixture; final operational testing adds a fully populated reverse graph. No claim of production capacity or general semantic quality follows from this corpus.

The actual forced index adapter probe at 100k is 46.49 documents/s for 100 documents (2.151 s), compared with 52.62 in 2.1 and 180.46 in 2.0. Field statistics, signatures and race fences add write work; unchanged ordinary saves still skip it. Refresh jobs are excluded from this adapter throughput measurement.

Full-graph capacity setup diagnostic: the original 256 MiB container was OOM-killed at roughly 91,100 result rows / 5.4 million reverse edges during bulk fixture creation. The final capacity rerun raises only this disposable container limit to 512 MiB, retaining the 64 MiB InnoDB buffer and connection limits. Earlier sparse-list measurements retain their original 256 MiB environment and are not presented as an identical-capacity comparison. The failed setup is not a passed 100k run or a measured indexing rate. No unrelated container or infrastructure changed.

## 2.3 fully populated result graph

512 MiB container / 64 MiB InnoDB buffer; same indexed text corpus, with every source given a synthetic same-domain capacity list (up to 60). The 20 measured sources are recomputed with the actual engine before timing. Bulk filling the remaining lists is fixture preparation, not production recommendation throughput. Lists omit full editorial details/context payloads; inline delivery is measured separately.

| Posts / stored lists | Reverse edges | Reader cold p50 / p95 | Queries | Background p95 |
|---:|---:|---:|---:|---:|
| 1000 | 49,062 | 5.277 / 6.004 ms | 8 | 26.256 ms |
| 10000 | 600,000 | 6.487 / 12.112 ms | 8 | 77.25 ms |
| 100000 | 6,000,000 | 7.002 / 10.664 ms | 8 | 1699.795 ms |

At 100k the durable reader returns three public results with p95 10.664ms and eight queries. The full reverse graph increases background p95 to 1699.795ms; this is more expensive than the sparse-list fixture. Peak PHP allocation including seeding is 58 MiB. Setup took 198.63s including measurements; it is not index or recommendation throughput. The 256 MiB setup failure above is retained as a capacity limitation. No production SLA is implied.

The full-graph forced reindex probe exposed a second cost: joining each matching posting to a result row before grouping repeats result lookups for a source's many terms. EXPLAIN confirmed the posting-first range with per-posting result PK lookups. The final query materializes distinct affected source IDs, then joins each stored result once, preserving the same invalidation set and ownership/revision behavior. Old/new full-graph write measurements below use this concrete query change; no cache/consistency rule was removed.

Final full-graph write probe (100 documents): **9.890s / 10.11 documents/s**, versus **220.475s / 0.45 documents/s** before materializing affected source IDs. Both include durable invalidation/fanout and exclude queued refresh processing; this is not the sparse graph's 46.49 documents/s. A 10-document diagnostic established the cheaper reproduction before rerunning100. Read-only query plans showed optimizer-selected covering-index traversal at56ms versus274ms with a forced PK-lookup order; final SQL permits optimizer choice after DISTINCT materialization. No job revision, lease or public-visibility check was removed.

Maximum inline setting at100k:24 paragraphs /12 topic contexts, actual worker preparation21,405ms, reader p50/p95 **23.982/27.023ms**, **29 queries**, **12 links** in every sample. The source is restored after the probe. PHP object caches are cleared between samples; HTTP/bootstrap/theme are excluded. Context preparation is background work and can materially lengthen initial warmup. The default3-link end list's8-query cost must not be applied to this12-link path. Disabled or explicit-placement sources skip unnecessary context computation.
