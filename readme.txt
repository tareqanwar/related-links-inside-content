=== Related Links Inside Content ===
Contributors: trqnwr
Tags: related posts, inline related posts, internal linking, seo, gutenberg
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add related posts and inline internal links with automatic content matching or manual choices. Supports Gutenberg, Classic Editor and shortcode widgets.

== Description ==

Help readers discover relevant posts and pages through contextual internal linking. Add useful navigation for readers and support your internal-linking SEO workflow, with content kept on your own server. No search-ranking improvement is guaranteed.

* **Manual**: search published posts/pages, choose up to 12 links, and control their order.
* **Automatic**: rank local content using field-normalized BM25F text relevance and shared categories/tags.
* **Hybrid**: show your manual selections first, then fill remaining places with automatic matches.
* **Block editor**: insert the Related Links block and choose its mode, heading, and link count.
* **Shortcodes**: place recommendations exactly where you want them.
* **Automatic placement**: optionally append links to posts/pages. Off by default, including after upgrades.
* **Editorial controls**: exclude a post from recommendations or disable automatic placement for that post.
* **Private by design**: no external requests, tracking, API keys, or remote AI service.
* **Safe destinations**: drafts, private posts, password-protected posts, trashed posts, and excluded posts never appear as recommendations, even from cached results.

BM25F normalizes title, excerpt, and body lengths separately, then combines their evidence with weights 4:2:1 before term saturation. Informative title terms and rare terms receive priority during candidate retrieval. Same-language matching and near-duplicate suppression improve the final list. A small shared-taxonomy signal supplements text relevance. The default Uncategorized category is ignored. This is lexical matching, not semantic AI: synonyms and languages without word boundaries may need manual curation. There is no universal best ranking algorithm; evaluate suggestions against your own content.

Indexing and recommendation refreshes run in recoverable, deduplicated WordPress Cron jobs with retries and bounded work budgets. Reader requests load durable ranked IDs and never run the scoring engine. Changed published content queues an incremental index update. Unchanged saves and revisions do not invalidate unrelated results. Queries use at most 24 distinctive source terms, 300 text candidates, and 100 taxonomy candidates. These deliberate bounds suit typical hosting; very large sites should benchmark their workload. No full content scan runs on ordinary reader page views.

== Installation ==

1. Back up your database and test on a staging site before upgrading.
2. Upload the plugin folder to `/wp-content/plugins/`, or install the ZIP through Plugins > Add New.
3. Activate Related Links Inside Content.
4. Open Settings > Related Links to configure the default mode, heading, and link count.
5. Wait for the initial background index to finish. Use your existing system scheduler if WP-Cron is disabled.
6. Edit a post/page to choose manual links, insert the Related Links block or shortcode, or enable automatic placement in settings.

== Frequently asked questions ==

= How do I place related links inside content? =
Insert the Related Links block, or use `[rlic_related_posts mode="hybrid" count="3"]`. Modes are `manual`, `automatic`, and `hybrid`. The optional `label` attribute overrides the heading. The shortcode defaults to your settings; each block has its own mode/count controls.

= What happens to my existing links? =
All three original shortcodes remain supported: `[rlic_related_post_one]`, `[rlic_related_post_two]`, and `[rlic_related_post_three]`. Existing saved IDs and the old heading option are read without a destructive migration. When you save manual choices in 2.0, the first three are also written to the original meta keys for rollback compatibility. Clearing all choices really clears the links.

= Does this add links automatically after an upgrade? =
No. Automatic placement is off by default. Enable it in Settings > Related Links. A directly inserted Related Links block or supported shortcode prevents duplicate automatic placement. Posts can individually disable automatic placement.

= Where do I choose manual links? =
Use the Related Links panel in the editor. Search for a published post/page, add results, and use Move up, Move down, or Remove. Save or update the post to persist your choices. Automatic suggestions reflect the last saved published content. Drafts do not have a public recommendation preview.

= Does this send data to AI providers? =
No. All indexing and scoring happen on your WordPress server. No API key or third-party account is required.

= Why do suggestions sometimes show nothing? =
The initial index may still be building, WP-Cron may not be running, or your site may not have matching public content. Candidates with no matching evidence are omitted. Use manual links when editorial judgment provides a better connection.

= Can I extend this? =
Use `rlic_post_types` to select public post types and `rlic_stopwords` to add language-specific or site-specific stopwords. Rebuild the index after changing these filters. Category/tag scoring currently uses the built-in taxonomies. The block is dynamic, so private or deleted destinations disappear without rewriting articles.

= What data remains after deactivation or deletion? =
Deactivation stops the background index jobs. The plugin retains its local index, settings, and editorial choices so reinstalling or rolling back does not destroy your work. Removal instructions for administrators are in the repository README.

== Changelog ==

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
