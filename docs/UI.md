# Interface guide — 2.4

Settings → Related Links contains three clear groups: recommendation defaults, optional automatic placement, and content index status. Choose Manual, Automatic or Hybrid; the mode description explains what will appear. The example is illustrative, not a claim that the shown articles exist. Changing placement reveals only relevant controls; hidden values still save. Save Changes persists preferences. Refresh status retries a failed status request without discarding the last known counts. Index maintenance contains the separate rebuild/retry actions and preserves editorial choices.

![Settings on desktop](screenshots/settings-desktop.png)

The post editor separates Selected links from Find relevant content. Add link explicitly selects a result, Added identifies an existing selection, and the counter shows the manual limit. Preview public destinations in a new tab, change order, remove or dismiss with one undo action, then save/update the post. Undoing a dismissal after a new query restores the review/exclusion without inserting an obsolete search result. Post settings groups source overrides and opens automatically for customized values. Place links anywhere provides a copyable shortcode with a selectable fallback.

![Classic Editor selections on mobile](screenshots/editor-mobile-selections.png)

The interface uses WordPress fonts, native controls and the admin accent color. At narrow widths the cards stack, form controls use larger text and touch targets, and labels wrap. Keyboard focus is visible; status/loading/error messages describe the next useful action. Gutenberg has helpful empty/error preview states; its preview uses saved public recommendations. Reader cards inherit theme colors, keep underlined link titles and support reduced motion without adding frontend JavaScript.

![Reader links in the default theme](screenshots/reader-desktop.png)

Acceptance used the actual WordPress7.2 default theme, Gutenberg and Classic Editor1.7.0 on Chromium at1280×900 and390×844. Screenshots show owned disposable fixture content. No external design was supplied; these are implemented interface captures. Other themes/proprietary builder UIs are not visually certified; their standard shortcode contract and limits are documented in EDITORS.md. PHP and browser evidence, coverage gaps and publication status are in VALIDATION.md and HANDOFF.md.
