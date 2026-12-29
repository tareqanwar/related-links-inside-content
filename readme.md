# Related Links Inside Content

WordPress internal links with **manual**, **automatic**, and **hybrid** modes. No content is sent to external services.

Insert the **Related Links** Gutenberg block or `[rlic_related_posts mode="hybrid" count="3"]`. Choose and order manual links in the editor's Related Links panel. Settings → Related Links controls defaults, optional end-of-content insertion, and index rebuilding. The first three manual links retain the original 1.x shortcode contracts.

## Architecture and performance

`Tokenizer` and `Ranker` contain pure scoring rules. `Index` maintains local postings and incremental corpus/term frequencies. `Queue` coalesces persistent jobs with owner/revision fencing, recoverable leases, five-attempt retries and exponential backoff. `Worker` connects indexing and scoring. `Store` atomically persists compact ranked IDs and reverse dependencies. Dependencies are wired explicitly at the WordPress boundary.

Reader requests load a durable list and fetch public destinations in batches. They never tokenize, scan posting lists, or calculate scores. A missing list queues background work; manual links remain immediately available. Cached objects/transients can disappear without losing the durable list. Eligibility is rechecked at output. Scores older than a day trigger background refresh while usable public results remain available.

Content/title/excerpt and built-in taxonomy fingerprints skip unchanged saves and revisions. Changed targets refresh prior incoming recommendations and sources sharing distinctive indexed terms; unrelated caches are retained. Corpus counts/lengths and document frequencies update transactionally. A corpus revision prevents an in-flight worker from publishing results against changed index data. Explicit rebuilds reconcile statistics and refresh stored lists; previous usable lists stay available during work.

The default index remains bounded to 12,000 tokens per field / 2,000 terms per document; retrieval uses 24 query terms, up to 300 text candidates and 100 taxonomy candidates. Background work is budgeted; a large initial rebuild can take time. Current lexical ranking uses weighted BM25 (title/excerpt/body 4/2/1) and a small category/tag signal, excluding Uncategorized. No remote AI provider, tracking or frontend JavaScript dependency is used.

See [measured performance and limits](docs/PERFORMANCE.md). Membership/paywall integrations can use `rlic_is_eligible`; `rlic_post_types` chooses public content types and `rlic_stopwords` customizes segmentation. Rebuild after changing index configuration. Multisite initializes per site; network-wide pre-indexing is not provided.

## Index operations

Settings → Related Links shows indexed/scanned/pending/running/failed work and safe error summaries, with nonce/capability-protected rebuild and retry actions. Keep WordPress Cron functioning or invoke the existing scheduler/CLI:

```sh
wp rlic status
wp rlic reindex
wp rlic process --limit=5000 --seconds=60
wp rlic retry
```

`process` has explicit task/time bounds and does not wait for future retry deadlines. Re-run it to advance large imports. Retries never acknowledge a newer edit, and expired worker leases can be reclaimed. Rebuilds preserve editorial choices and reconcile corpus statistics.

## Development and verification

```sh
composer install
composer lint
composer audit
composer test -- --testsuite unit
RLIC_WP_PATH=/absolute/path/to/disposable/wordpress RLIC_TEST_DISPOSABLE=1 composer test
```

Integration tests require an activated plugin in an explicitly disposable WordPress installation with a real MySQL/MariaDB database. Never run them against a live site. Coverage includes all runtime PHP sources; unit coverage of the tokenizer/ranker and whole-plugin integration coverage are reported separately. PHP's PCOV measures lines/methods, not branches; JavaScript coverage is not implied by browser acceptance.

The GitHub workflow runs the same unit/integration entrypoint against real WordPress with database persistence and security assertions. The release workflow packages only runtime files and requires the verification workflow to succeed on the tagged commit. Browser smoke instructions and release status live in [docs/HANDOFF.md](docs/HANDOFF.md).

## Upgrade, release and rollback

Back up the database and stage-test before upgrading. WordPress 6.6+/PHP 7.4+ are required. The main entrypoint remains `rlic.php`, so activation identity is stable. Upgrades create the derived index/job/result tables, retain the old label and link IDs, and schedule initial indexing. Automatic placement stays off by default. Saving pins synchronizes the original three meta keys, so a rollback to 1.01 retains those selections; links 4–12 and automatic results require 2.0. The historic release has known output/AJAX security weaknesses; prefer fixing forward instead of returning it to production.

Release ZIPs contain `rlic.php`, `includes/`, `assets/`, `readme.txt`, and the license. Development dependencies, tests and local WordPress data are excluded. Publish matching `trunk/` and `tags/2.0.0/` to WordPress.org SVN only after the tagged candidate passes CI, then complete the directory's release confirmation if required. GitHub publication alone does not publish a WordPress.org update. Verify the directory API version and download bytes afterward.

Deactivation clears scheduled `rlic_index_batch` events. Data is intentionally retained on removal. For permanent deletion after backup, an administrator can drop the `rlic_documents`, `rlic_terms`, `rlic_vocabulary`, `rlic_corpus`, `rlic_jobs`, `rlic_results`, and `rlic_edges` tables, delete options prefixed `rlic_`, the historic `rlic-tareqanwar-releted-story-text` option, and post meta keys `_rlic_manual`, `_rlic_exclude`, `_rlic_disable_auto`, plus the three historic `rlic_tareqanwar_post_link_*` keys. Remove shortcodes/blocks from content first. In multisite, each visited site's tables initialize independently; network-wide pre-indexing is not provided.
