# Prioritized Product Backlog

## Manual Work Checkpoint - 2026-11-17

The manual source/delivery checkpoint is now committed locally. All25
PDF/native pairs /68 pages are prepared; the owner reports the NAS copy.
Use [the current handoff](docs/manuals/operator-guides/HANDOFF.md) and
[exact delivered register](docs/manuals/operator-guides/registry.md).
These tasks supersede earlier per-version manual queues in this file;
older decisions and rejected artifacts remain in the manual history.

- [ ] **START-05 - Align daily operator manuals with the release and record decisions.**
  Native production and packaging are complete:25 PDF/.af pairs,68 A4 pages,
  full embedded images and an offline Handleidingen index. The owner confirms
  copying the set to the NAS. Use the [handoff](docs/manuals/operator-guides/HANDOFF.md)
  and [exact delivered register](docs/manuals/operator-guides/registry.md);
  compare actual shared files before edits because the local snapshot may be
  older. No conversion or Computer Use task remains scheduled.
  Remaining: check the selected daily route against the actual chosen application release,
  including AST-03 optional-note validation and workflow/QA/status handoffs;
  record exact-version review and coordinate real operator/A4/label trials
  with the staff-journey trial below. Fresh-device/fonts remain unqualified. Done when the chosen
  staff-route versions match the named target and have explicit decisions.
  Technical conversion or NAS distribution does not transfer older acceptance.
  Keep the bounded AC-01 export variation and all historical artifacts recorded.
- [ ] **START-06 - Observe and accept the complete staff journey.**
  Owner/intended users: sign in as each operational role; verify permitted and
  forbidden actions, workflow search/reordering, saving/evidence/private files,
  interruption/recovery, QA and the final device identity. Prepare every work
  phone's translation/camera settings; physically print and scan the intended
  stock and test the guides on A4. Done when actual users' results, wrong turns,
  fixes and remaining exceptions are recorded against exact app/guide versions.

- [ ] **NEXT-08 - Validate the delivered admin/catalogue manuals against the release.**
  Administrative/catalogue PDF/native production and packaging are complete
  within the same25-manual NAS delivery as START-05. Follow the same
  [handoff](docs/manuals/operator-guides/HANDOFF.md) and exact register; this
  is not a second conversion queue. Remaining: fresh USR-02 open-choice/UI
  evidence for clipped status labels, risky/interrupted routes on disposable
  data, the owner's source-recording policy, reader/fresh-device checks and exact
  version decisions. Preserve login-disable versus deletion/restoration scope,
  field-to-result support, newer NAS edits and all historical acceptance.
  Legacy generator/runtime metadata must not select or accept a newer native
  artifact by implication. The old package checker also finds three historical
  CAT PDFs absent from its draft manifest; reconcile that drift without deleting
  evidence or rewriting frozen acceptance. Do not reconnect the cleaned NUC.

The unrelated sections below retain their previous committed contents.
The newer global backlog/onboarding reconciliation remains in the shared
working tree for its owning task; this manual commit does not publish it.

## Production Host Migration - 2026-09-17

- [ ] Prepare and execute the approved Snipe-IT and CUPS relocation from
  `10.10.10.33` to `10.10.10.249` using
  `docs/plans/production-host-migration-2026-09-17.md`. Complete the stable-IP,
  Docker/Compose, firewall, backup, isolated restore, Snipe-only edge, and DYMO
  gates before cutover; leave Frigate on `.33` and do not combine the move with
  application/schema/catalogue changes.

## Refurbisher Review Backlog - 2026-09-17

- [x] Implement the approved application portion of the consolidated
  refurbisher review backlog in
  `docs/plans/refurbisher-review-followups-2026-09-17.md`.
- [x] Record the product decisions for status rights, workflow completion,
  dashboard actions, quality edit, password baseline, and Remember Me.
- [ ] Use the document's Manual Administration Work section for approved system
  configuration and its Guide Updates section for newly versioned guides. The
  application handoff is in `docs/refurbisher-follow-up-configuration.md`.
- [ ] Before production cutover, configure the production status matrix: QA
  Hold requires a note; Supervisor/Admin can view and choose Afgevoerd;
  ordinary Refurbisher/Senior cannot; and Supervisor has explicit View plus
  Choose/use for Broken/Parts if that remains the approved matrix. Recheck the
  Admin-only locked-status exit with a non-production test asset.
- [ ] Restore a reliable single-command full PHPUnit gate: remove or recreate
  the stale `tests/Feature/Maintenances/Api` suite entry, ensure an isolated
  `.env.testing` supplies the example APP_KEY, and identify what recreates
  `bootstrap/cache/config.php` during broad shared-container runs.
- [x] Fix the confirmed attribute lifecycle gap: existing hidden/deprecated
  component/model assignments remain editable/removable, while new assignments
  require current attributes. Foundation workflow reseeding no longer
  overwrites administrator-managed content/order.
- [ ] Investigate the reported asset/component specification mismatch where an
  asset shows 6400 MHz instead of the expected 3200 MHz. Trace and expose value
  provenance in the affected live record before correcting any source data; no
  matching 6400 MHz repository source was found. See AT-07 in the consolidated
  backlog.
