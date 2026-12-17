# Snipe-IT on a second development laptop

Use this page to pick up work on PX13 without the original chat. The paths
below refer to the repository root. Read `AGENTS.md`, the latest entries in
`PROGRESS.md` and `docs/fork-notes.md`, then `TODO.md`. Check the current
branch and running containers before changing anything.

## What goes where

| Need | Source and handling |
| --- | --- |
| Application, tests, Docker definitions and runbooks | Use Git. Keep one task owner per branch and hand over the commit, tests, outstanding changes and next check. |
| Local development | Keep each laptop's own Compose override, database, app key, Passport keys, OCR token, dev TLS keys and local accounts. Rebuild dependencies and frontend assets locally. |
| Production HTTPS | Verify the issuer of the live site. Use the verified public internal CA for this site. Check the hostname, validity and trust chain on the second laptop. |
| Production SSH | Verify the NUC host public key independently. Use a distinct passphrase-protected client key on PX13. Enrol only its public half for the agreed deployment account. Record its fingerprint and removal procedure. |
| Release work | Build from clean committed source. Keep the protected runtime, application secrets, TLS private key, uploads and database on the server. Store recovery copies in the designated protected backup location. |

Keep Git credentials in each machine's own credential store. Exclude secrets,
real label photos, backups, chat attachments and IDE state from file exchange.
Use a private staging directory outside checkouts and Docker build contexts.
Verify the archive hash against the sender's copy before opening it.

## Resume local work

The 2026-12-13 PX13 record is in
`docs/agents/agents-addendum-2026-12-12-session-init.md` on
`claude/serial-search-label-ocr`. Read the later entries for the final state.
The branch at `d77e52ea2b` includes the earlier OCR implementation. Use it
or a reviewed successor for OCR. Preserve unrelated work and local branches.
The release record for production is independent of the feature branch.

The local Python preflight in the private PX13 kit checks that specific
development setup. It requires the OCR branch and reports differences on a
plain master checkout. Run it from the trusted repository root. Read its
results alongside the live Docker mounts. It cannot verify a running stack.

1. Inspect `git status --short --branch`, `git worktree list` and
   `git rev-parse HEAD`. Check the repository remote without printing embedded
   credentials. Verify read access with `git ls-remote --exit-code origin HEAD`.
2. Confirm the local Docker context and the existing `snipeit-dev` project.
   Check its app bind mount against this checkout. PX13 used a local
   `docker-compose.override.yml` for loopback HTTPS on port 8443. The base
   Compose file publishes 80 and 443 and sets a different URL. Stop if the
   override is missing or the project or published addresses differ. Fixed
   container names make parallel copies conflict.
3. Keep the existing `.env`, `.env.testing`, local credentials and
   `docker/certs/dev.inbit.crt` plus `docker/certs/dev.inbit-key.pem` private.
   Check that the dev certificate covers localhost. Keep mail local and real
   print queues disconnected. For a **fresh disposable instance only**, see
   `README.md` and `docs/demo-guide.md`. Never rerun first-install key generation
   or data resets on an existing instance.
4. On the confirmed local stack, check `https://localhost:8443/login`, sign in
   with a local account, open Add Asset and try a synthetic label without
   saving. Check `public/mix-manifest.json` and the OCR bundle. Use
   `npm run production` in the node service for a rebuild. Follow
   `docs/device-label-ocr.md` for the optional service. Its models download
   at build time. Test its internal health from the app container.
5. For PHPUnit follow the Testing section in `README.md`. Clear cached
   configuration first and verify `testing`, `sqlite`, `:memory:` with the
   three explicit environment overrides on every Docker invocation. Keep
   `tests/Support/TestEnvironmentGuard.php` enabled. Run the focused
   `--filter=DeviceLabel` tests for OCR. Record skipped checks.

## Find the right project

| Symptom | Start here |
| --- | --- |
| Add Asset or model lookup | `resources/views/hardware/edit.blade.php`, `app/Http/Controllers/Assets/AssetsController.php`, `tests/Feature/Assets/Ui/` |
| Wrong label text proposal | On the OCR branch compare the recognized text, `app/Services/Ocr/DeviceLabelCandidateExtractor.php` and `resources/js/device-label-ocr/index.js`. Use synthetic test labels. |
| Wrong QR content or printer selection | Check `config/qr_templates.php`, the shared `resources/views/hardware/partials/qr-label-widget.blade.php` and `app/Services/QrLabelPrintService.php`. Compare the generated PDF with the selected queue and roll. |
| Missing physical output | Check central CUPS and the separate Olimex print-node repository. Start with its `AGENTS.md`, `docs/HANDOFF.md` and `docs/OPERATIONS.md`. A completed spool job still needs physical confirmation. |

The print-node repository has a separate release history. Obtain its
reviewed sources privately if maintaining the devices. The old application
checkout's print-node copies predate the current recovery logic. Keep card
images, credentials and live node inventory out of the application repository.
For operator manuals start at `docs/manuals/operator-guides/README.md`.

## Verify production access separately

Start with read-only checks from the company network. Confirm the expected
DNS destination, HTTPS health and login, pinned SSH host key, remote user,
active release path and service status. A successful development login says
nothing about SSH access. A successful SSH login alone leaves deployment
permissions and backup access unverified.

The separate `px13-agent` Linux account was created on 2026-12-17 with the
owner-approved full non-interactive sudo policy. Its password is locked and the
dedicated PX13 ED25519 public key is enrolled with fingerprint
`SHA256:Zw9gSrlVFiZVXI9mEParW36KJ7SswiE60gTiaj2v9lM`. Do not copy the existing
`codex-agent` private key. The verified production ED25519 host-key fingerprint
is recorded in the dated agent addendum; compare it before accepting the host
on PX13.

| Task | Read first |
| --- | --- |
| Build and qualify app and web targets | `docs/production-deployment.md`, `docker/production/Dockerfile`, `scripts/ci/verify-production-image.sh` |
| Understand the shared edge and exact site overlays | `docs/operations/production-host-recovery.md`, `docker/production/site/snipeit-v1-production.service` |
| Compare release, backups and preservation checks | `docs/releases/asset-intake-order-production-2026-12-10.md`, `scripts/production/validate-config.sh` |
| Investigate identifiers, labels or the printer path | `docs/sequential-identifiers.md`, `docs/plans/qr-printer-alignment-calibration-2026-12-10.md`, `docs/agents/cups-setup-guide.md` |

Before any authorized deployment, verify the live baseline, reviewed commit,
tested image digests, site overrides, recovery space and restore procedure.
Verify a fresh on-host and protected off-host recovery set. Account for the
Redis secret path documented in the December release. Compare entity counts,
identifier sequences and locks, migrations, queues and endpoint health after
cutover. Check Frigate and CUPS on the shared host. A deployment needs its own
decision. A laptop setup check ends before any cutover.

## First instruction for a new agent

> Read this handoff and the repository instructions. Report the branch and
> commit, pending local work, the checkout serving the local app, missing
> prerequisites and the next focused test. Distinguish observed state from
> historical notes. Omit secrets and record any checks you could not run.
> Leave services, data, access rights and network settings unchanged.
