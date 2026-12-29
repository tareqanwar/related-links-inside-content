Related Links 2.4 makes settings, editorial curation and reader links clearer and easier to use.

- Settings now group recommendations, automatic placement and index health into separate cards. An illustrative layout preview follows your heading and placement choices; irrelevant fields collapse without losing saved values. Status refresh keeps the last known counts on connection failure and offers a retry.
- The post editor separates selected links from discovery. Explicit Add/Added buttons, a selection count, public destination previews, loading feedback and undo for removal/dismissal make curation easier. Undo remains safe after a new draft query. Post overrides are grouped with clear site-default options.
- Classic Editor and Gutenberg retain their existing save and placement flows. Copy `[rlic]` directly, with a selectable fallback when clipboard access is unavailable. Gutenberg has useful empty/error preview states.
- Reader links use restrained cards, underlined titles, keyboard focus, theme-inherited colors and reduced-motion support. Mobile forms stack with larger touch controls. No frontend JavaScript or external service is added.

Verified locally: 37 PHP tests /422 assertions, 24 browser flows, zero known Composer/npm advisories and zero Plugin Check errors (eight reviewed existing warnings). Measured PHP line coverage is95.28%; the100% target remains unmet and CLI/bootstrap, branch and JavaScript coverage gaps are documented. The release workflow requires all four compatibility jobs to pass on the exact source commit before publication.

Requirements remain WordPress6.6+ /PHP7.4+. No schema or ranking change in2.4. Existing links, shortcodes, blocks and editor selections remain compatible. See docs/UI.md for the interface guide and docs/EDITORS.md for supported placement contracts and builder verification limits. GitHub publication is separate from WordPress.org, whose SVN publication remains pending credentials.
