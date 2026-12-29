Related Links 2.2 improves local recommendations with field-normalized BM25F, informative title and rare-term retrieval, same-language selection and duplicate suppression. Manual choices remain immediate and may intentionally cross language/topic boundaries. Public destination validation and durable background scoring remain in place.

The fixed eight-query multilingual development rubric improved mean NDCG@3 from 0.9471 to 1.0000. This is synthetic acceptance evidence, not a production quality guarantee. Use `wp rlic evaluate --file=labels.json` with your own editorial labels; see docs/QUALITY.md. Language detection is heuristic; integrations and explicit language metadata take precedence.

Schema migration queues a background rebuild, preserving existing manual choices and usable lists. Requirements: WordPress 6.6+ and PHP 7.4+. See docs/PERFORMANCE.md for measured performance and limits.

WordPress.org publication remains pending SVN authentication. GitHub release publication is separate.
