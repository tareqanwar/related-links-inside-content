# Related Links Inside Content

WordPress internal links with **manual**, **automatic**, and **hybrid** modes. No content is sent to external services.

Insert the **Related Links** Gutenberg block or `[rlic_related_posts mode="hybrid" count="3"]`. Choose and order manual links in the editor's Related Links panel. Settings → Related Links controls defaults, optional end-of-content insertion, and index rebuilding. The first three manual links retain the original 1.x shortcode contracts.

## Architecture and ranking

`Tokenizer` and `Ranker` are pure PHP domain components. `Index` adapts WordPress/MySQL persistence; `Recommendations` combines ranking, editorial choices, eligibility and escaped rendering. `Plugin` wires dependencies at the application boundary and owns editor, REST and settings permissions. Runtime dependencies are WordPress core only; Composer is for development.

Text fields use title/excerpt/body weights 4/2/1. A local inverted index supplies BM25 corpus statistics (k1=1.2, b=.75). Retrieval chooses up to 24 distinctive terms from 48 high-frequency source terms, then scores up to 300 candidates. Shared built-in taxonomy terms add a bounded 1.5× Jaccard signal over up to 100 candidates. Uncategorized contributes no signal. Tie-breaking uses ascending post ID. Text matches require at least two distinct query terms (one when the source query contains only one term), avoiding single-word coincidences. Manual links precede automatic links in hybrid mode, with deduplication and a 1–12 output bound.

These retrieval bounds limit PHP work but do not establish a performance SLA: term posting-list and corpus-statistics queries still grow with site size. No semantic embedding model, stemming, click tracking, or external service is included. Unicode letter/number segmentation supports whitespace-delimited languages; languages without word boundaries, synonyms and topic subtleties benefit from manual curation. Evaluate recommendation quality on your own editorial corpus.

The index uses `{$wpdb->prefix}rlic_documents` and `rlic_terms`. Incremental writes are transactional on InnoDB, failed writes preserve previous rows and schedule a retry, and a recoverable five-minute lock prevents overlapping background rebuilds. Indexing is bounded per document (12,000 tokens per field; 2,000 indexed terms) and runs in batches of 20. WP-Cron must run. Score transients persist across page requests on standard WordPress installations, last five minutes, use one stable key per source and use the index generation; every returned destination is independently revalidated against current WordPress visibility. No score or content is publicly exposed through REST. Editor endpoints require `edit_post` on the source, and WordPress cookie authentication supplies nonce checks. Editor metadata saves require a separate nonce plus capability check; settings and rebuild require `manage_options`.

Changing `rlic_stopwords` or `rlic_post_types` requires a rebuild. Membership/paywall plugins may impose access rules beyond WordPress public/password status; integrate those rules before using recommendations for restricted content. Only built-in post/page types are enabled by default.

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

Back up the database and stage-test before upgrading. WordPress 6.6+/PHP 7.4+ are required. The main entrypoint remains `rlic.php`, so activation identity is stable. Upgrades create the two index tables, retain the old label and link IDs, and schedule initial indexing. Automatic placement stays off by default. Saving pins synchronizes the original three meta keys, so a rollback to 1.01 retains those selections; links 4–12 and automatic results require 2.0. The historic release has known output/AJAX security weaknesses; prefer fixing forward instead of returning it to production.

Release ZIPs contain `rlic.php`, `includes/`, `assets/`, `readme.txt`, and the license. Development dependencies, tests and local WordPress data are excluded. Publish matching `trunk/` and `tags/2.0.0/` to WordPress.org SVN only after the tagged candidate passes CI, then complete the directory's release confirmation if required. GitHub publication alone does not publish a WordPress.org update. Verify the directory API version and download bytes afterward.

Deactivation clears scheduled `rlic_index_batch` events. Data is intentionally retained on removal. For permanent deletion after backup, an administrator can drop the two `rlic_*` tables, delete options prefixed `rlic_`, the historic `rlic-tareqanwar-releted-story-text` option, and post meta keys `_rlic_manual`, `_rlic_exclude`, `_rlic_disable_auto`, plus the three historic `rlic_tareqanwar_post_link_*` keys. Remove shortcodes/blocks from content first. In multisite, each visited site's tables initialize independently; network-wide pre-indexing is not provided.
