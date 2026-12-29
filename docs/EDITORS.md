# Editor and builder support

The stable shared API is `[rlic mode="hybrid" count="3" label="Read next"]`. The original `[rlic_related_posts]` and three 1.x shortcodes continue to work. `post_id="123"` supplies a public source for a reusable builder template; omitted, the current WordPress post is used. Private sources and destinations produce no output. Counts are bounded to 12. Avoid a generic `[related_posts]` alias because other plugins commonly own it.

| Editor | Placement | Verification |
|---|---|---|
| Gutenberg | Related Links dynamic block or core Shortcode block | Browser insert/configure/save/render and core integration |
| Classic Editor | Insert Related Links button in Visual/Text modes, or paste `[rlic]` | Actual Classic Editor 1.7.0 browser save/render, unsaved preview and controls |
| Elementor | [Shortcode widget](https://elementor.com/help/shortcode-widget/) | Standard WordPress shortcode contract; proprietary UI not browser-tested |
| Divi | [Code module](https://help.elegantthemes.com/en/articles/8608209-the-divi-code-module) | Same contract; proprietary UI not browser-tested |
| Beaver Builder | [HTML module](https://docs.wpbeaverbuilder.com/beaver-builder/layouts/modules/html/) | Same contract; proprietary UI not browser-tested |
| Bricks | [Shortcode element](https://academy.bricksbuilder.io/builder/elements/wordpress/shortcode/) | Same contract; proprietary UI not browser-tested |
| WPBakery | [Text Block](https://kb.wpbakery.com/docs/faq/can-i-insert-3rd-party-shortcodes/) or [Shortcode Mapper](https://kb.wpbakery.com/docs/features-and-tools/shortcode-mapper/) | Same contract; proprietary UI not browser-tested |

Manual selections, exclusions, overrides and draft previews live in the standard WordPress post editor. A shortcode integration does not add a native side panel inside each proprietary builder. Indexing reads saved title/excerpt/post_content; content stored solely in a builder's private metadata is not scraped or executed. Use manual/hybrid choices when no meaningful article text is saved there. Inline placement conservatively skips nested builder layouts. Explicit widgets provide reliable positioning. Duplicate suppression detects explicit blocks/shortcodes in post_content; builder templates stored elsewhere should disable automatic placement for that source.

## Curation interface

The Related Links panel separates selected links from content discovery. Add link selects a destination; Added marks an existing choice. The counter shows the12-link manual-selection limit. Preview links open public destinations in a new tab. Remove and Dismiss offer one undo action; changing mode/count or refreshing a draft does not erase that recovery action. Undoing an older dismissal restores its saved review/exclusion state without inserting an obsolete result into the new query. A subsequent link/review mutation replaces or clears the prior undo. Save/update persists choices; undo does not cross a page reload.

Post settings contains mode, count and language overrides plus exclusion/placement controls. Use site default is explicit; customized settings open on reload. Place links anywhere contains `[rlic]` and a copy button. If clipboard access fails, the field is selected for the normal copy shortcut. Neither copying nor the example preview saves the post. Mobile layouts stack the curation cards. The Gutenberg block explains empty/error previews and still displays saved public recommendations rather than unsaved draft results. See [interface screenshots](UI.md).

## Draft review and editorial controls

Refresh automatic suggestions uses the current unsaved title/body, or enable the optional debounced live preview. The authenticated POST endpoint requires edit_post authority and the WordPress REST cookie nonce. It bounds body text to 64 KiB, returns only eligible public destinations, and persists no submitted draft text. Matching terms/title counts explain lexical evidence, not semantic certainty. Dismiss excludes a target from automatic suggestions for that source; manual pins intentionally override it. Reset restores dismissed results. Useful/Dismiss records local grades 3/0 for evaluation; it does not silently retrain global weights or track visitors. Save/update to persist these controls. Mode/count overrides affect automatic placement and default shortcode attributes; explicit block/shortcode attributes remain explicit.

## Inline placement

Enable automatic placement, choose Between relevant paragraphs, set spacing (2–20 eligible paragraphs) and maximum links (1–12). For sources that allow automatic insertion, the worker scores nearby heading+paragraph text and saves up to 12 candidate IDs per selected slot. The reader never runs retrieval/scoring. It validates current language/privacy, skips existing internal anchors and repeated targets, and inserts one small native link between eligible top-level paragraphs. Original HTML bytes are preserved outside additions. Lists, quotes, tables, figures, code, nested wrappers, short paragraphs, malformed HTML and documents over 1 MiB are skipped. At most 120 eligible paragraphs, 10,000 tags and 64 nesting levels are considered. Existing explicit blocks/shortcodes suppress automatic insertion. During content/settings changes, a durable context refresh is queued; missing contexts fall back to the normal end list, while unmatched paragraphs receive no forced link. Cached paragraph keys can fail to match theme-transformed text; use an explicit block/shortcode when exact editorial placement matters.
