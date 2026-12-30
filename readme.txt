=== Related Links Inside Content ===
Contributors: trqnwr
Tags: related posts, related content, internal linking, inline related posts, seo
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add related posts and contextual internal links with automatic matching, manual curation, Gutenberg, Classic Editor and shortcodes.

== Description ==

Connect each article to useful related content. Related Links Inside Content adds related posts, related pages and contextual internal links using automatic content matching, manual selections or a combination of both. Choose an end-of-article list, paragraph-aware links, a Gutenberg block or a shortcode.

= Internal linking with editorial control =

Help visitors discover the next useful article and build clear paths between related pages. Links are ordinary server-rendered HTML anchors with descriptive post titles, available to readers and crawlers without frontend JavaScript. The plugin complements your existing SEO setup; it does not replace canonical, sitemap or metadata tools, and no search-ranking improvement is guaranteed.

* **Manual**: search published posts/pages, choose up to 12 links, and control their order.
* **Automatic**: rank local content using field-normalized BM25F text relevance and shared categories/tags.
* **Hybrid**: show your manual selections first, then fill remaining places with automatic matches.
* **Block editor**: insert the Related Links block and choose its mode, heading, and link count.
* **Shortcodes**: use `[rlic]` or `[rlic_related_posts]` in Classic Editor and shortcode-capable builder widgets. Classic Editor has an Insert Related Links button in Visual and Text modes.
* **Automatic placement**: optionally append a list or place context-matched links between paragraphs with spacing and count controls. Off by default.
* **Editorial controls**: preview unsaved drafts, inspect matching terms, dismiss suggestions, record useful/not-useful feedback, override mode/count/language per post, exclude a destination or disable placement.
* **Private by design**: no external requests, tracking, API keys, or remote AI service.
* **Safe destinations**: drafts, private posts, password-protected posts, trashed posts, and excluded posts never appear as recommendations, even from cached results.

= Relevant content matching =

BM25F normalizes title, excerpt, and body lengths separately, then combines their evidence with weights 4:2:1 before term saturation. Informative title terms and rare terms receive priority during candidate retrieval. Same-language matching and near-duplicate suppression improve the final list. A small shared-taxonomy signal supplements text relevance. The default Uncategorized category is ignored. This is lexical matching, not semantic AI: synonyms and languages without word boundaries may need manual curation. There is no universal best ranking algorithm; evaluate suggestions against your own content.

= Built for WordPress performance and privacy =

Indexing and recommendation refreshes run in recoverable, deduplicated WordPress Cron jobs with retries and bounded work budgets. Reader requests load durable ranked IDs and never run the scoring engine. Changed published content queues an incremental index update. Unchanged saves and revisions do not invalidate unrelated results. Queries use at most 24 distinctive source terms, 300 text candidates, and 100 taxonomy candidates. These deliberate bounds suit typical hosting; very large sites should benchmark their workload. No full content scan runs on ordinary reader page views. No frontend JavaScript, external API, tracking request or font download is added.

= Editors and placement =

Use the native Gutenberg block, Classic Editor Visual/Text insert button, or shortcode-capable widgets in Elementor, Divi, Beaver Builder, Bricks and WPBakery. Manual curation and draft review remain in the standard WordPress post editor. Proprietary builder UIs are not individually browser-certified; their shortcode placement contracts and content-storage limits are explained below.

== Installation ==

1. Back up your database and test on a staging site before upgrading.
2. Upload the plugin folder to `/wp-content/plugins/`, or install the ZIP through Plugins > Add New.
3. Activate Related Links Inside Content.
4. Open Settings > Related Links to configure the default mode, heading, and link count.
5. Wait for the initial background index to finish. Use your existing system scheduler if WP-Cron is disabled.
6. Edit a post/page to choose manual links, insert the Related Links block or shortcode, or enable automatic placement in settings.

== Frequently asked questions ==

= How do I place related links inside content? =
Insert the Related Links block, or use `[rlic_related_posts mode="hybrid" count="3"]`. Modes are `manual`, `automatic`, and `hybrid`. The optional `label` attribute overrides the heading. The shortcode defaults to your site/post settings; each block has its own mode/count controls. `[rlic]` is a shorter alias. Use `post_id="123"` to select a public source explicitly in a builder template. All original formats remain supported.

= What happens to my existing links? =
All three original shortcodes remain supported: `[rlic_related_post_one]`, `[rlic_related_post_two]`, and `[rlic_related_post_three]`. Existing saved IDs and the old heading option are read without a destructive migration. When you save manual choices in 2.0, the first three are also written to the original meta keys for rollback compatibility. Clearing all choices really clears the links.

= Does this add links automatically after an upgrade? =
No. Automatic placement is off by default. Enable it in Settings > Related Links. A directly inserted Related Links block or supported shortcode prevents duplicate automatic placement. Posts can individually disable automatic placement.

= Where do I choose manual links? =
Use the Related Links panel in the editor. Search for a published post/page, add results, and use Move up, Move down, or Remove. Save or update the post to persist your choices. Refresh automatic suggestions to preview your current unsaved title/body against public destinations. Draft text is queried only for your authorized editor session and is never saved to the public index. Optional live refresh debounces requests; preview content is limited to 64 KiB. Save/update to persist dismissals, ratings and per-post controls.

= Does it work outside Gutenberg? =
Yes. Classic Editor has a Visual/Text Insert Related Links button. Use `[rlic mode="hybrid" count="3"]` in Elementor Shortcode widgets, Divi Code modules, Beaver Builder HTML modules, Bricks Shortcode elements, or WPBakery Text Blocks/Shortcode Mapper. Configure manual selections and draft controls in the standard WordPress post editor. Proprietary builder editing sessions do not get a separate native suggestion panel. Builders storing article text outside post_content may require manual curation or an integration to index that text. Nested builder layouts are intentionally skipped by automatic inline placement; explicit shortcodes give precise control. Disable automatic placement on posts using builder-owned templates if the template would otherwise add another list. Automated browser acceptance covers Gutenberg and Classic Editor; proprietary builder UIs have not been individually browser-certified.

= How does this help internal-linking SEO? =
It creates contextual, descriptive links between eligible public posts and pages. Links are rendered on the server and retain standard crawlable anchors. Choose destinations and placement that help readers; search engines decide how links affect discovery or rankings. The plugin adds no canonical tags, robots directives, schema markup or sitemaps, so those remain with your existing theme or SEO plugin.

= Will it slow down my WordPress site? =
Content matching runs in bounded background jobs. Readers load stored recommendation IDs; they do not run ranking or scan your full content library. Public destinations are fetched in batches and checked again before display. Keep WP-Cron or your existing scheduler working, and benchmark unusually large sites using your own hosting and content. No visitor analytics or external requests are added.

= Does this send data to AI providers? =
No. All indexing and scoring happen on your WordPress server. No API key or third-party account is required.

= Why do suggestions sometimes show nothing? =
The initial index may still be building, WP-Cron may not be running, or your site may not have matching public content. Candidates with no matching evidence are omitted. Use manual links when editorial judgment provides a better connection.

= Can I extend this? =
Use `rlic_post_types` to select public post types and `rlic_stopwords` to add language-specific or site-specific stopwords. Rebuild the index after changing these filters. Category/tag scoring currently uses the built-in taxonomies. The block is dynamic, so private or deleted destinations disappear without rewriting articles.

= What data remains after deactivation or deletion? =
Deactivation stops the background index jobs. The plugin retains its local index, settings, and editorial choices so reinstalling or rolling back does not destroy your work. Removal instructions for administrators are in the repository README.

== Screenshots ==

1. Recommendation defaults, placement preview and content-index status in the redesigned settings page.
2. Classic Editor curation with selected links, matching explanations and grouped post controls.
3. Native Gutenberg block preview with mode, link-count and heading controls.
4. Theme-inheriting related links shown on an actual article, with descriptive crawlable links.
5. Responsive editorial controls on a narrow mobile screen.

== Changelog ==

= 2.4.1 =
* Focused directory tags, clearer internal-linking and performance documentation, and updated interface screenshots.
* Preserve server-rendered internal links, privacy checks and all existing placement/editor contracts.

= 2.4.0 =
* Clearer settings and editorial panels with live examples, contextual controls and actionable index status.
* Explicit Add link actions, selection counts, undo for removal/dismissal and shortcode copying.
* Accessible reader link cards and calmer block previews, with no frontend JavaScript added.


= 2.3.0 =
* Authorized unsaved-draft previews, matching explanations, dismiss/reset and local editorial feedback.
* Post-specific mode, count and language controls with persistent editor save/reload.
* Background paragraph-context recommendations, spacing/max controls and existing-link deduplication.
* Classic Editor Visual/Text insert button and `[rlic]` alias with optional `post_id` for builder templates.
* WordPress/Gutenberg, Classic, Elementor, Divi, Beaver Builder, Bricks and WPBakery shortcode placement documentation.
* Five relevant directory tags, clearer internal-linking description and overdue-worker diagnostics.


= 2.2.0 =
* Field-normalized BM25F, informative title/rare-term retrieval, language isolation and duplicate suppression.
* Stored matching explanations and local NDCG/precision evaluation through WP-CLI.
* Multilingual real-WordPress quality regressions run in every CI matrix job.

= 2.1.0 =
* Persist recommendation IDs and refresh in the background; cache misses never trigger reader-side scoring.
* Batch destination and taxonomy reads and maintain corpus/term statistics incrementally.
* Add deduplicated durable jobs, version/lease fences, retries, progress/errors, and WP-CLI operations.
* Preserve manual selections, public visibility checks, and historic shortcodes.

= 2.0.0 =
* Add manual, automatic, and hybrid recommendation modes.
* Add a private local weighted BM25 content index and taxonomy relevance signal.
* Add a dynamic Gutenberg block, configurable shortcode, and opt-in automatic placement.
* Add ordered manual selections, working removal, per-post exclusions, and index rebuild controls.
* Preserve original shortcodes, meta keys, and heading settings.
* Replace insecure legacy AJAX markup with permission-checked REST search and escaped rendering.
* Add real WordPress database integration tests and reproducible CI checks.

= 1.01 =
* Added a settings page with a configurable related-story label.

= 1.0 =
* Initial release.

== Upgrade notice ==

= 2.0.0 =
Requires WordPress 6.6+ and PHP 7.4+. Back up and test on staging. Existing shortcodes remain supported. Automatic placement is opt-in; initial matching waits for WP-Cron indexing.
