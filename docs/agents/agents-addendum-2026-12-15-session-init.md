# 2026-12-15 - Serial Search And OCR Branch Review

The owner requested a status check before continuing development. The active
production release is `e614545d1b`. Remote `master` and the guide checkpoint
both point to `5425442fc9`, which adds the deployment record.

## Development starting point

- `origin/claude/serial-search-label-ocr` at `d77e52ea2b` is six commits
  ahead of remote master and includes the initial OCR work. Its plan and
  December 12 addendum describe several stages. Read the later entries for
  the completed push, phone review and subsequent serial wording changes.
- The workstation's port 8011 still uses `codex/device-label-ocr-dev` at
  `8a67ceb7c8`. Preserve its ignored OCR Dockerfile. The separate local
  master has uncommitted changes. Use an isolated checkout of the newer
  branch to test its rebuilt frontend and OCR service.

## Findings and next checks

- Ran the branch's PHP extractor with synthetic lines in a disposable
  read-only container without network access. The single-field control
  worked. For `SN: TEST123 Product ID: DEMO8EA#ABH`, both proposals were
  `DEMO8EA#ABH`. Reversing the fields made both proposals `TEST123`.
  A trailing MAC was also proposed as the serial. Add regression cases for
  multiple fields on a line and keep multilingual qualifiers working.
- The review JavaScript preselects the first enabled option even for an
  ambiguous model. Require an explicit choice, allow skipping fields, and
  check rapid rescans and delayed model-field responses before acceptance.
  Replace real device identifiers in the branch's public test examples.
- Navigation still submits to the tag-only route. The branch proposes a
  shared lookup, partial suggestions and an existing-device warning in OCR.
  Preserve the printed QR route and filter matches by visibility before
  deciding whether to open a record or show choices.
- OCR is optional and wired into development Compose only. Test real phone
  labels, large photos, mobile identifiers, manual fallback and shared-host
  capacity before enabling it in production. No schema change on this branch.
- Reviewed source and release status only. No checkout switch, merge,
  deployment or print. Full suites and physical acceptance were not rerun.

## PX13 development and release access

- Prepared a [second-laptop handoff](secondary-development.md) and a private
  transfer kit outside Git on the primary laptop.
  The kit contains a read-only local check, these notes, the handoff,
  instructions, the public Inbit CA, the pinned NUC host public key and a
  separate SSH configuration. PX13 must keep its own development credentials
  and generate or reuse its own dedicated SSH key.
- Confirmed the primary workstation's existing deployment login and the
  NUC host fingerprint over pinned SSH. The current release resolved to
  `e614545d1b` and the production unit was active. The dated backup, resume
  and cutover helpers are on the server under that release's incoming
  directory. Read the December 10 recovery note before adapting any helper.
- Verified the TLS hostname and issuer with OpenSSL. Windows curl reported
  unknown revocation status. A TLS client using only the exported public CA
  verified the live chain and returned HTTP 200 on health and login.
  The old checkout's development certificates were excluded.
- The preflight passed seven simulated cases and identified expected
  differences in this Windows checkout. The six command examples passed
  Bash syntax checks. No application changes or PHPUnit runs.
- The older Windows tree has draft onboarding, printer settings and print
  node work outside the OCR branch. Reconcile separately if needed. No
  copying of whole worktrees, private keys, data or production configuration.
- Pending after access point work and private file transfer are the actual
  PX13 inventory, local login and OCR checks, SSH public key enrolment,
  production browser trust and release rehearsal. No network, server, access
  or PX13 configuration changed.

## Push preparation

- The November onboarding drafts describe superseded releases and machine
  paths. Folded their source map and environment checks into the new handoff.
  The original transfer kit retains the initial handoff snapshot.
- Compared all 47 source files under the old local `scripts/print-node`
  folder with the standalone print-node repository at `8033701`. Every file
  has a counterpart. Eight differ after line-ending normalization, including
  the collector, agent, enrollment and image builder. The standalone checkout
  has a local handoff update and no configured remote. Preserve it separately.
- The legacy application worktree also contains a printer settings panel.
  Recover the printer changes separately against current master, retaining
  the newer location labels, password rules and QR script. Keep the existing
  development mounts, access point work and private files undisturbed.

## Printer settings recovery

- Recovered only the application settings panel, discovery, migration and
  tests. Retained Office and Storage display labels, current password rules
  and the shared print script. Added an explicit return to server defaults.
  No printer calibration or node code changed.
- The isolated SQLite selection passed 42 tests with 265 assertions. Focused
  PHPStan and PSR-12 checks passed after formatting corrections. The current
  app vendor volume and generated frontend manifest were read-only inputs.
  No browser, physical output, live discovery, full suite or deployment checks.
- Simulated a merge with the remote OCR tip `d77e52ea2b` using Git's
  merge-tree. There were no conflicts. Ran the resulting PHP sources in
  an isolated, network-disabled container with a read-only development
  vendor volume and the existing OCR frontend manifest. The expanded
  SQLite selection passed 80 tests with 345 assertions, including asset,
  component, settings, PDF and OCR tests. This did not build the new OCR
  frontend or test a live OCR engine. The OCR review findings above remain.
- Prepared a separate private Git bundle from the print-node repository
  plus the uncommitted handoff as a patch. An offline clone reproduced the
  expected commit and the exact working handoff hash. No card images,
  private provisioning inputs or node repository files entered this branch.
