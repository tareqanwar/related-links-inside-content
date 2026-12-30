# Related Links Inside Content

WordPress internal links with **manual**, **automatic**, and **hybrid** modes. No content is sent to external services.

Insert the **Related Links** Gutenberg block or `[rlic_related_posts mode="hybrid" count="3"]`. Choose and order manual links in the editor's Related Links panel. Settings → Related Links controls defaults, optional end-of-content or paragraph-aware insertion, and index rebuilding. The first three manual links retain the original 1.x shortcode contracts.

## Using the interface

Settings → Related Links groups recommendation defaults, optional placement and index health. The example preview illustrates the layout; actual matches depend on each article. Hidden placement fields retain their values. Refresh status retries a failed status request; index maintenance is separate from saving preferences.

In the post editor, selected links appear beside search and draft suggestions. Add, reorder, remove or undo a choice, then save/update the post. Post settings show site-default choices and open automatically when customized. Copy `[rlic]` from Place links anywhere, or use the Classic Editor insert button. See the [interface guide](docs/UI.md) and [editor compatibility](docs/EDITORS.md).

## Architecture and performance

`Tokenizer` and `Ranker` contain pure scoring rules. `Index` maintains local postings and incremental corpus/term frequencies. `Queue` coalesces persistent jobs with owner/revision fencing, recoverable leases, five-attempt retries and exponential backoff. `Worker` connects indexing and scoring. `Store` atomically persists compact ranked IDs and reverse dependencies. Dependencies are wired explicitly at the WordPress boundary.

Reader requests load a durable list and fetch public destinations in batches. They never tokenize, scan posting lists, or calculate scores. A missing list queues background work; manual links remain immediately available. Cached objects/transients can disappear without losing the durable list. Eligibility is rechecked at output. Scores older than a day trigger background refresh while usable public results remain available.

Content/title/excerpt and built-in taxonomy fingerprints skip unchanged saves and revisions. Changed targets refresh prior incoming recommendations and sources sharing distinctive indexed terms; unrelated caches are retained. Corpus counts/lengths and document frequencies update transactionally. A corpus revision prevents an in-flight worker from publishing results against changed index data. Explicit rebuilds reconcile statistics and refresh stored lists; previous usable lists stay available during work.

The default index remains bounded to 12,000 tokens per field / 2,000 terms per document; retrieval uses 24 query terms, up to 300 text candidates and 100 taxonomy candidates. Background work is budgeted; a large initial rebuild can take time. Current lexical ranking uses field-normalized BM25F (title/excerpt/body 4/2/1) and a small category/tag signal, excluding Uncategorized. No remote AI provider, tracking or frontend JavaScript dependency is used.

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

Integration tests require an activated plugin in an explicitly disposable WordPress installation with a real MySQL/MariaDB database. Never run them against a live site. Coverage is configured for runtime PHP sources; the actual measured class lines and uninstrumented CLI/bootstrap boundaries are reported in docs/VALIDATION.md. PHP's PCOV measures lines/methods, not branches; JavaScript coverage is not implied by browser acceptance.

The GitHub workflow runs the same unit/integration entrypoint against real WordPress with database persistence and security assertions. The release workflow packages only runtime files and requires the verification workflow to succeed on the tagged commit. Browser smoke instructions and release status live in [docs/HANDOFF.md](docs/HANDOFF.md).

## Upgrade, release and rollback

Back up the database and stage-test before upgrading. WordPress 6.6+/PHP 7.4+ are required. The main entrypoint remains `rlic.php`, so activation identity is stable. Upgrades create the derived index/job/result tables, retain the old label and link IDs, and schedule initial indexing. Automatic placement stays off by default. Saving pins synchronizes the original three meta keys, so a rollback to 1.01 retains those selections; links 4–12 and automatic results require 2.0. The historic release has known output/AJAX security weaknesses; prefer fixing forward instead of returning it to production.

Release ZIPs contain `rlic.php`, `includes/`, `assets/`, `readme.txt`, and the license. Development dependencies, tests and local WordPress data are excluded. Publish matching `trunk/` and `tags/VERSION/` to WordPress.org SVN only after the tagged candidate passes CI, then complete the directory's release confirmation if required. GitHub publication alone does not publish a WordPress.org update. Verify the directory API version and download bytes afterward.

Deactivation clears scheduled `rlic_index_batch` events. Data is intentionally retained on removal. For permanent deletion after backup, an administrator can drop the `rlic_documents`, `rlic_terms`, `rlic_vocabulary`, `rlic_corpus`, `rlic_jobs`, `rlic_results`, and `rlic_edges` tables, delete options prefixed `rlic_`, the historic `rlic-tareqanwar-releted-story-text` option, and post meta keys `_rlic_manual`, `_rlic_exclude`, `_rlic_disable_auto`, plus the three historic `rlic_tareqanwar_post_link_*` keys. Remove shortcodes/blocks from content first. In multisite, each visited site's tables initialize independently; network-wide pre-indexing is not provided.

## Editorial previews and editor compatibility

Use `[rlic]` or the original shortcode in shortcode-capable widgets. Classic Editor includes a Visual/Text insert button. Gutenberg retains its dynamic block. [Editor/builder guide](docs/EDITORS.md) covers Elementor, Divi, Beaver Builder, Bricks and WPBakery, with verification limits. Draft previews query unsaved text without persisting it. Dismiss/reset, local feedback and source mode/count/language controls persist on save. Inline contexts are computed by background work; no reader request invokes ranking.

Export local public-source labels with `wp rlic labels > /private/path/labels.json`, then evaluate with `wp rlic evaluate --file=/private/path/labels.json`. Labels contain IDs and grades only. [Quality rubric](docs/QUALITY.md) separates synthetic acceptance from production editorial evidence. Overdue work is flagged after five minutes without a worker heartbeat and an overdue/missing schedule; use the existing scheduler or bounded CLI worker.

For permanent removal, also delete `_rlic_dismissed`, `_rlic_feedback`, `_rlic_mode`, `_rlic_count`, and `_rlic_language` metadata after backing up. No visitor analytics or external model dependencies are added.

## Plugin directory presentation

The2.4.1 listing uses focused related-content/internal-linking tags, a clearer setup/SEO/performance description, original banner/icon artwork and real desktop/mobile screenshots. See the [directory preview and asset provenance](docs/DIRECTORY.md). Directory assets are kept separate from the installed plugin package; they add no reader requests or runtime weight. Internal links remain ordinary server-rendered anchors. Canonical tags, robots directives, schema and sitemaps stay with existing SEO tools.
