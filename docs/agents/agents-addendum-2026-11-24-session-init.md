# Agent Addendum - 2026-11-24 - Mobile Scroll And History

## Session boundary

- This session began on the then-clean `codex/legacy-workflow-attestations`
  branch at `b9a914e03e`; the reconciled work now lives on
  `codex/guide-checkpoint-rebased`.
- Scope is the reported intermittent mobile scroll lock on hardware detail
  pages and the slow History tab with insufficient progress feedback.
- Investigate and test the two paths independently. Do not infer a shared cause
  without browser and request/query evidence.
- No production host, database, CUPS node, printer, NAS, or operator device is
  selected for this work.

## Intended evidence

- Reproduce mobile-width tab/detail interactions and capture body overflow,
  modal/backdrop, viewport, and tab state when scrolling fails.
- Trace History initialization, API timing/query shape, loading/error feedback,
  and pagination behavior.
- Add focused regressions for the confirmed causes, then run the proportionate
  PHP, Blade/JavaScript, and browser checks in an isolated test environment.

## Outcome

- Framework inspection confirmed that Bootstrap 3 applies `overflow: hidden`
  to the body while dialogs are open. The asset component dialogs were nested
  under tab content instead of using the fork's established body-level modal
  pattern. They are now hoisted, and a narrowly scoped recovery clears stale
  modal locks only after every asset-page dialog is closed.
- The History Bootstrap table now receives its API URL only when History is
  first shown. It presents loading/error/retry feedback, honors direct hashes,
  and avoids a repeat request merely from switching back to the tab.
- Action-log transformation now batches only referenced lookup IDs, retains
  soft-deleted names, delays custom-field loading until custom metadata occurs,
  and removes the unused eager `user` relation.

## Verification and remaining acceptance

- Portable PHP 8.3.36, explicit `testing`/SQLite `:memory:` boundaries, and the
  executable test guard: 28 focused tests / 153 assertions passed.
- Blade cache compilation, changed-PHP lint, `git diff --check`, and all four
  Node security/backport tests passed. Focused PHPStan is clean for the report
  controller and reports only two unchanged pre-existing transformer findings.
- No production host, database, device, printer, CUPS node, or NAS changed.
  The affected physical phone was subsequently accepted by the owner. No
  production asset has a representative large History timeline, so synthetic
  scale coverage is recorded below and live timing becomes post-rollout
  observation.

## Serial legacy-intake clarification

- The owner clarified that cabinet assets will still be registered one by one,
  but operators will not enter repetitive notes. The source note is now
  optional, as is the historical date.
- The initial create-form iteration added a master checkbox for every
  overarching workflow. Owner testing subsequently removed that broad control;
  the current form offers only explicit complete-workflow choices and never
  exposes internal tests as exceptions.
- Focused legacy and adjacent asset-form coverage passes 33 tests / 180
  assertions. This remains branch-only work; production was not deployed.

## Asset workflow repair continuation

- Asset History now uses asset-policy authorization through a dedicated API
  endpoint, so operational roles can inspect one visible asset without global
  report permission. A status-history side drawer provides immediate audit
  context from the detail status row.
- Status-note fields are conditional on a newly selected `requires_note`
  status. General asset notes remain separate activity/history content.
- Create-form float clearing and field ordering were repaired. Asset-specific
  primary product-image upload was retired; model-number/model/category images
  own product presentation, while asset images remain an evidence gallery.
- Asset-list workflow state uses the maintained readiness flag and existing
  aggregate counts instead of rebuilding complete workflow definitions for
  every row. The representative 14-row dev call now uses 38 queries and about
  0.2 seconds instead of 14,293 queries and about 10 seconds.
- Each legacy workflow is one selectable unit; its required and optional
  internal steps stay hidden and are expanded into audit evidence on the
  server. The temporary master selector described during development was
  removed in the final pre-production continuation below.
- Focused repair, adjacent workflow/status/image, and final legacy suites pass;
  PHP lint, Blade compilation, and whitespace checks pass. Authenticated Senior
  Refurbisher HTTP checks pass. Browser visual automation stopped because URL
  policy enforcement is unavailable for the selected Windows browser, so the
  physical-phone and operator visual checks remain open. Nothing was deployed.
- The owner's physical mobile check then found the legacy master disabled and
  no choices visible. The endpoint itself returned 3 profiles / 22 internal
  items; client state was one defect, and the exposed level was also wrong. The
  master now accepts an early tap, model selection is read from Select2 metadata
  and hidden values, and the final UI shows only the 3 overarching workflows.
  Checkbox rows meet a 44 px mobile target; internal steps are never submitted
  by the browser. The corrected legacy/create/API suite passes 63 tests / 336
  assertions, with PHP lint, Blade compilation, and whitespace checks green.

## Pre-production audit continuation

- Owner acceptance closes the affected-phone scrolling check. A new synthetic
  1,000-row asset timeline verifies server pagination at offset 500, a 50-row
  response, and bounded query work; there is no equivalent production-sized
  asset available for timing.
- Removed the historical `All` selector. Only complete applicable workflows
  are offered, so cabinet devices do not accidentally attest the Shipping
  workflow. Internal steps remain server-expanded and the optional note/date
  behavior is unchanged.
- Reproduced the tag-only model assignment failure from request logs: the form
  called model-detail and specification endpoints that require `models.view`.
  Asset editors now receive candidate specification markup through their
  asset permission, and category/manufacturer synchronization uses authorized
  select-list metadata. Asset name remains nullable.
- Replaced the internal asset-images API's ambiguous flat response with
  explicit product-image and evidence-gallery collections. No external clients
  use the former shape.
- Readiness list caches now persist verification timestamp/evidence basis,
  fail closed when stale, identify `cached`/`stale`/`live` API sources, and are
  invalidated by workflow/catalogue/model/component context changes. The
  migration invalidates older flags and the release runbook requires a quiet
  maintenance-mode rebuild before traffic returns.
- Deletion invalidation runs before foreign-key actions, so a model-number
  `nullOnDelete` cannot hide the affected assets before their readiness cache
  is cleared.
- The final changed-area suite passes 69 tests / 403 assertions. Locked Node
  dependencies install cleanly, the four Node security/compatibility tests
  pass, and the production asset build compiles successfully without changing
  tracked bundles.
- The supported non-LDAP suite executed 2,308 tests / 11,397 assertions with
  four expected skips. Its only seven failures are pre-existing production
  configuration assertions reading CRLF bytes from this stale Windows
  checkout despite LF rules in `.gitattributes`; no application or changed
  feature test failed. A fresh LF checkout remains the release-CI authority.
- The refreshed production npm audit has no critical finding but still has two
  HIGH findings (`probe-image-size` and `source-map-js`), so dependency
  remediation remains a production-build blocker. The complete lock includes
  development tooling and reports 35 findings (2 critical / 11 high /
  16 moderate / 6 low).
