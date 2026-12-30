Related Links2.4.1 improves the WordPress.org plugin page: clearer benefits, setup and editor guidance; focused tags; an original banner/icon; and five fresh screenshots of the working interface.

The directory tags are related posts, related content, internal linking, inline related posts and seo. The description explains automatic/manual/hybrid linking, crawlable server-rendered anchors, background matching, privacy and honest builder limits. It makes no search-ranking promises and leaves canonical tags, robots directives, schema and sitemaps to existing SEO tools.

New directory artwork is exported at WordPress’s banner/icon dimensions. Screenshots show the actual settings, populated Classic Editor curation, Gutenberg block configuration, public reader output and mobile controls on an owned disposable site. These marketing assets live in SVN assets and are excluded from the installed runtime ZIP. See docs/DIRECTORY.md for previews and docs/branding-prompts.json for the original artwork prompts.

No recommendation, database, placement, privacy or editor behavior changes in this patch. Requirements remain WordPress6.6+/PHP7.4+. Existing37 PHP tests/422 assertions and24 browser flows pass locally. PHP line coverage remains95.28%, below the100% target; CLI/bootstrap, branch and JavaScript coverage gaps remain documented. Audits have no known advisories; Plugin Check reports zero errors/eight reviewed existing warnings. Publication requires the existing four-job exact-candidate matrix to pass.

Previous2.4.0 is published on GitHub and WordPress.org at SVN r3901910, with its public payload verified. This2.4.1 candidate is preparing CI/publication; provider review/caching delays are separate from a successful upload.
