# Agent Addendum - 2026-11-24 - Mobile Scroll And History

## Session boundary

- Branch `codex/legacy-workflow-attestations` is clean and synchronized with
  `origin/codex/legacy-workflow-attestations` at `b9a914e03e`.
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
  The affected physical phone still needs an operator scroll check, and a
  representative production-sized History request still needs timing before
  release acceptance.

## Serial legacy-intake clarification

- The owner clarified that cabinet assets will still be registered one by one,
  but operators will not enter repetitive notes. The source note is now
  optional, as is the historical date.
- The create form retains granular evidence but adds a master checkbox for all
  workflow items applicable to the selected model/model number. Individual
  items can still be cleared for exceptions.
- Focused legacy and adjacent asset-form coverage passes 33 tests / 180
  assertions. This remains branch-only work; production was not deployed.
