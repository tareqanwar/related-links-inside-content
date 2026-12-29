# Related Links — current handoff

Owner, sole writer and publisher: this Codex session. No subagents or other writers. Active branch: master. The isolated phase3 checkout has been merged, preserving both parents' assertions. User authorized all eight improvements, push/publication, discovery metadata and popular-editor support, specifically Classic Editor.

Current state: all four phases accepted and published on GitHub, latest **v2.4.0** at **14661d29dd50b00382f5819cfc8ddabe31eb8407**. Exact-candidate CI **52633307231** passes all four jobs and24 browser flows; release **52633604528** succeeds. The downloaded public ZIP, local/CI packages and staged SVN trees byte-match. WordPress.org remains blocked by missing SVN authentication (E215004); its API last reported1.01 on2026-12-29. Do not retry authentication without new access. No beta/live user-site deployment is claimed.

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

## Current acceptance evidence — P4 local and CI

- WordPress7.2 /PHP8.5.9 /MariaDB10.11: **37 PHP tests /422 assertions pass**. Measured PHP line coverage **95.28% (990/1039)**, below100%. CLI/bootstrap, branches and JavaScript statements remain uninstrumented; no coverage exclusions added. Extracted view rendering is exercised with real WordPress and escaping/private-target assertions.
- All **24 browser flows pass with zero page errors**, including U1–U3, Gutenberg and actual Classic Editor1.7.0. Native save/reload, privacy/nonce and background/inline assertions remain. Settings status failure/recovery, hidden-value persistence, Add/Added/count/loading, undo across query/default changes, clipboard success/fallback, mobile geometry and empty block previews are covered.
- PHP/JS syntax, Composer/npm audits (zero known advisories), deterministic23-file runtime archive and official Plugin Check2.2.0 pass locally. Plugin Check has zero errors/eight reviewed existing warnings; no rules suppressed.
- Raw evidence: output/phpunit-2.4.0-accepted.txt, output/browser-2.4.0-accepted.log, output/playwright/result.json and screenshots, output/plugin-check-2.4.0-final.json. UI.md describes the workflows and actual screenshots; EDITORS.md records builder limits.
- Browser phases retain the real bounded CLI worker and original37.5s budget. Native registered Cron dispatch has separate integration proof. No shipped Cron behavior is disabled or replaced.
- Ranking/index SQL/schema/reader query paths are unchanged this phase. Prior2.3 synthetic performance measurements remain in PERFORMANCE.md, with their original environments and limits; no fresh2.4 benchmark claim. No beta/live user-site acceptance is claimed.
- Local2.4 ZIP SHA256: `420702664cd64a5f6014f9e70f35716dc616aac56c250187c5595a8c5c9c9416`. CI/public ZIP and staged SVN trunk/tags/2.4.0 match this digest. Directory publication remains blocked separately.

## Release receipts

| Release | Commit | Exact-candidate verification | GitHub publication |
|---|---|---|---|
|2.0.0|a1cf435b9e4e08d20aebd82d20983b5b8ec2e8f3|52600416282 passed|Published; ZIP d82c45e547fe2e7b6e00bcbf73ed31ec6041453dd859e4e642e3e737135c7e8e|
|2.1.0|125f2454bc12230954cf1d0027ddd6b11c19ae85|52610835190 all4jobs passed|Release52611342663; ZIP d62d9ce673dc8f5b78c09cdc7ed40cf04a4c20c9869a9ee6b9f0377412469464|
|2.2.0|ae5d4b7c96ac353a888c808ef6147620ddab00dd|52616892463 all4jobs passed|Release52617435897; ZIP b40fb40aa3ed2a82fca7d2acdad2f78605ce860cf5e3902009bede36dd445bfe|
|2.3.0|79589a7f6ea83661df9eb3ef0673dbeec68035c8|52624869742 all 4 jobs /18 browser flows passed|Release52625212730; public ZIP 5439cdcf0c56bf7d279e53dfcef34ae69aa8cb9d307930efd5b3b396469a554f byte-verified; directory blocked|
|2.4.0|14661d29dd50b00382f5819cfc8ddabe31eb8407|52633307231 all4 jobs /24 browser flows passed|Release52633604528; public ZIP420702664cd64a5f6014f9e70f35716dc616aac56c250187c5595a8c5c9c9416 byte-verified; directory blocked|

P3 runs 52621677799/52622601036 passed all PHP/operator checks but exposed browser synchronization assumptions: static reader responses cannot mutate after background completion, and admin scripts must hydrate before API globals are read. Concurrent local reproduction replaced loopback-clock assumptions with the real bounded worker between phases, retaining link/count/spacing/privacy assertions and timing bounds. A stale-layout recovery regression covers subsequent reader requests. The Cron bridge explicitly accepts zero arguments; both Core-style empty-array dispatch and ordinary action dispatch pass. User-owned engineering-quality/Playwright skills record verified lessons and validate.

## Environment and next action

Only task-owned resources were used: MariaDB container rlic-acceptance-db-20261229, loopback19326,512MiB/64MiB InnoDB, and PHP server18892 with PHP_CLI_SERVER_WORKERS=4. After final acceptance and an empty pending/running/failed queue, all five owned PHP server processes and the database container were stopped. Other containers are untouched. Disposable fixtures/storage remain, with separate browser/integration/benchmark/quality prefixes. Restart only the owned container/server for reproduction.

GitHub publication and downloaded-asset byte verification are complete. `.local/release-state.json` records2.4; the2.3 receipt and superseded uncommitted SVN tag are archived locally. SVN trunk/tags/2.4.0 contain exactly the23 released runtime files; obsolete editor.css and1.x files are absent. No SVN commit was retried. Next external action requires WordPress.org repository authentication, then commit only the verified trunk/tags/2.4.0, complete release confirmation if required, and verify directory version/download bytes. Do not claim directory tags/update are live before that verification.

This receipt-only documentation commit changes no runtime bytes. The ordinary verification workflow still runs on the receipt commit; release acceptance belongs to the exact source/artifact above.

## P4 / 2.4 UI and UX phase — accepted and published on GitHub

Owner/writer/publisher: this session, UI/assets, owning PHP render methods, affected browser/integration tests and release documentation. Starts from562fb0b. Existing push/GitHub publication authorization persists; WordPress.org remains authentication-blocked. One sequential functional release, no agents.

- U1 Settings journey: grouped recommendation/placement cards, meaningful mode help and example preview, conditional placement controls preserving hidden values, clear health/error/retry states and maintenance separation. Verify save/reload, placement toggling, status request failure/recovery, keyboard and mobile.
- U2 Editorial journey: selected-link count/empty state, explicit Add actions and selected states, loading/error feedback, undo for remove/dismiss, grouped post options and accessible copyable shortcode. Preserve native post saves, pins/order, draft privacy/nonce and Classic/Gutenberg support. Verify current workflows plus undo, clipboard fallback/copy, collapsed-control persistence, request recovery and responsive geometry.
- U3 Reader journey: accessible link cards and restrained inline styling that inherit the site theme, visible keyboard focus and no frontend JS/network/dependency increase. Preserve titles, escaping, public filtering and markup contracts. Verify desktop/mobile, long titles and unchanged source HTML outside inserts.

Acceptance/release: use existing PHP/real-WordPress suite with meaningful affected regressions, existing browser/CLI/Plugin Check/matrix CI and deterministic package. Local and CI evidence separate; publish GitHub2.4 only on its passing exact candidate, stage matching SVN payload without reattempting auth. No algorithm/database/API contract redesign. Before screenshots retained in output/ui-before-2.3; no external design reference was supplied. Existing coverage gap remains explicit, target100%. U1–U3 are implemented, locally/CI accepted and published on GitHub. Removed editor.css after migrating callers to shared admin.css; native save/API authority and domain ranking remain intact. Directory publication is credential-blocked.

P4 CI run52632752351: all four PHP/DB/operator jobs reached passing affected checks; the modern job then failed the new empty-block assertion because it searched the parent document while Gutenberg rendered inside editor-canvas. The uploaded screenshot shows the actual empty message. Scope the same exact-text assertion to the real canvas iframe when present, preserving support for the non-iframe editor. No runtime/gate change; rerun local browser and the required exact-candidate matrix on the corrected test commit.

Corrected candidate14661d2 passes the full matrix in52633307231, including24 browser flows and the same exact empty-state/save/render assertions. The CI screenshots also confirm that waiting for WordPress’s navigation transition produces a clean settings capture. The user-owned Playwright skill records the verified canvas/transition lesson and passes skill validation. Release52633604528 published v2.4.0; its downloaded asset byte-matches CI/local/SVN. No later executable change was made.
