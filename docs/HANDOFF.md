# Related Links — current handoff

Owner, sole writer and publisher: this Codex session. No subagents or other writers. Active branch: master. The isolated phase3 checkout has been merged, preserving both parents' assertions. User authorized all eight improvements, push/publication, discovery metadata and popular-editor support, specifically Classic Editor.

Current state: all three phases accepted and published on GitHub, latest v2.3.0 at 79589a7f6ea83661df9eb3ef0673dbeec68035c8. Exact-candidate CI 52624869742 passed all four jobs and 18 browser flows; release 52625212730 succeeded. Downloaded public ZIP matches both local/CI packages and staged SVN trees. WordPress.org remains blocked by missing SVN authentication (E215004). Its public API still reports 1.01 as of 2026-12-29. Do not repeat authentication attempts without new access.

## Plan and delivered outcomes

Each phase's release destination is GitHub plus WordPress.org; directory publication stays a separate blocked state. Local acceptance, CI acceptance and publication are recorded separately. No beta/user-site installation is claimed.

- P1.1: Immutable original 2.0 before/after reader benchmarks at 1k/10k/100k, separate real index-write probe, cache/query/memory/workload limits. Evidence: PERFORMANCE.md and benchmarks/.
- P1.2: Durable ranked IDs; reader cache misses queue background work without scoring. Bounded bulk public hydration; manual selections remain immediate after object-cache eviction.
- P1.3: Persistent deduplicated jobs, targeted affected-source invalidation, unchanged-save/revision skipping, incremental vocabulary/corpus totals, owner/revision/commit fences, retry/backoff, leases and rebuild reconciliation.
- P1.4: Settings health/rebuild/retry and bounded WP-CLI status/reindex/process/retry. Privacy, compatibility, persistence, worker and browser regressions; matrix CI and GitHub release accepted.
- P2.1: Field-normalized BM25F with informative title/rare-term retrieval, bounded candidate pools and duplicate suppression.
- P2.2: Language-aware features, same-language automatic results, explicit metadata/integration/filter precedence; fixed multilingual relevance rubric and NDCG/precision evaluation. Manual curation can intentionally cross language/diversity limits; public eligibility always applies.
- P2.3: P1 regressions preserved, sparse-list benchmark/write evidence and all matrix/browser gates accepted; GitHub release published.
- P3.1: Authorized size-bounded unsaved previews without draft persistence; explanations, dismiss/reset, local review grades and post-specific mode/count/language controls, with actual save/reload and permission checks.
- P3.2: Background heading/paragraph context lists; spacing/max controls; conservative HTML scanner; existing-anchor/destination deduplication; explicit-placement protection; static frontend with public/language revalidation.
- P3.3: Overdue-worker diagnostics, label export/evaluation, actual Cron-hook dispatch test, full result-graph and maximum-inline benchmarks, editor/mobile/browser acceptance and documented recovery. Directory metadata uses related posts, inline related posts, internal linking, seo and gutenberg. GitHub description/topics updated. Gutenberg/Classic browser journeys and standard builder shortcode contracts documented in EDITORS.md.

## Current acceptance evidence

- Local WordPress 7.2/PHP 8.5.9/MariaDB 10.11: **36 PHP tests /405 assertions pass**. Measured class line coverage **95.21% (935/982)**, below the 100% target. CLI/bootstrap, branches and JS statements are not instrumented; actual limits and per-class rates are in VALIDATION.md.
- Full browser journey passes on the same concurrent PHP server configuration as CI, including Gutenberg, actual Classic Editor 1.7.0 Text/Visual insertion, unsaved reviews/overrides, REST nonce denial and inline spacing/mobile output.
- Browser editor and reader phases are separated by the documented real CLI worker, within the original 37.5s budget (37s readiness +500ms static reader assertion). No WordPress Cron behavior is disabled. Native registered Cron dispatch is tested separately. Built-in-server loopback timing is not an HTTP-cron SLA.
- CLI labels/export/evaluate/invalid-grade rejection and clean queue completion pass and run in every matrix job. Relevance fixture: 8 synthetic queries, NDCG@3=1.0000; not production editorial ratings.
- Composer/npm audits: zero known advisories. PHP/JS syntax and deterministic 21-file runtime archive pass. Official Plugin Check 2.2.0: zero errors/eight reviewed warnings; no rules suppressed.
- Full graph: 100k stored lists /six million reverse edges; reader p95 **10.664ms /8queries**. Background refresh p95 **1699.795ms**. Final forced 100-document write probe **9.890s /10.11docs/s**, versus 220.475s/.45 before materializing distinct affected sources. Maximum 12-inline-link delivery p95 **27.023ms /29queries**, with 21.405s background preparation. See PERFORMANCE.md for environments and limits.
- Final local ZIP SHA256: `5439cdcf0c56bf7d279e53dfcef34ae69aa8cb9d307930efd5b3b396469a554f`. SVN trunk and tags/2.3.0 are staged locally and byte-match this archive; no SVN commit was retried. Superseded uncommitted 2.0 SVN staging is archived locally.

## Release receipts

| Release | Commit | Exact-candidate verification | GitHub publication |
|---|---|---|---|
|2.0.0|a1cf435b9e4e08d20aebd82d20983b5b8ec2e8f3|52600416282 passed|Published; ZIP d82c45e547fe2e7b6e00bcbf73ed31ec6041453dd859e4e642e3e737135c7e8e|
|2.1.0|125f2454bc12230954cf1d0027ddd6b11c19ae85|52610835190 all4jobs passed|Release52611342663; ZIP d62d9ce673dc8f5b78c09cdc7ed40cf04a4c20c9869a9ee6b9f0377412469464|
|2.2.0|ae5d4b7c96ac353a888c808ef6147620ddab00dd|52616892463 all4jobs passed|Release52617435897; ZIP b40fb40aa3ed2a82fca7d2acdad2f78605ce860cf5e3902009bede36dd445bfe|
|2.3.0|79589a7f6ea83661df9eb3ef0673dbeec68035c8|52624869742 all 4 jobs /18 browser flows passed|Release52625212730; public ZIP 5439cdcf0c56bf7d279e53dfcef34ae69aa8cb9d307930efd5b3b396469a554f byte-verified; directory blocked|

P3 runs 52621677799/52622601036 passed all PHP/operator checks but exposed browser synchronization assumptions: static reader responses cannot mutate after background completion, and admin scripts must hydrate before API globals are read. Concurrent local reproduction replaced loopback-clock assumptions with the real bounded worker between phases, retaining link/count/spacing/privacy assertions and timing bounds. A stale-layout recovery regression covers subsequent reader requests. The Cron bridge explicitly accepts zero arguments; both Core-style empty-array dispatch and ordinary action dispatch pass. User-owned engineering-quality/Playwright skills record verified lessons and validate.

## Environment and next action

Only task-owned local resources were changed: MariaDB container rlic-acceptance-db-20261229, loopback 19326, final 512MiB limit /64MiB InnoDB buffer; PHP server 18892 with PHP_CLI_SERVER_WORKERS=4. Earlier sparse benchmarks used 256MiB. The original 256MiB full-graph setup OOM-killed near 91k lists; final capacity evidence reran from an empty owned fixture with the changed limit disclosed. All task-owned PHP server processes and the MariaDB container were stopped after verifying an empty ready-work queue; fixtures/storage are retained. Other containers remain untouched. Restart only the owned container with `docker start rlic-acceptance-db-20261229` for local reproduction. Browser, integration, benchmark and quality fixtures have separate owned prefixes; no live user data is involved.

GitHub publication and byte verification are complete. `.local/release-state.json` contains the current receipt; the prior 2.0 receipt is retained separately. WordPress.org requires valid SVN authentication: commit only the verified trunk/tags/2.3.0 staging, complete release confirmation if required, then verify directory version and downloaded bytes. Do not claim directory tags or update are live until then.

This receipt-only documentation update adds no executable behavior. The exact released runtime already passed all required integration/browser gates; no no-op integration test was added. The ordinary verification workflow still runs on the receipt commit.
