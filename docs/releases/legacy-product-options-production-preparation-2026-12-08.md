# Legacy Product Options - Production Preparation

Date: 2026-12-08

## Decision

The legacy product behavior and exact runtime images are operationally
qualified for a controlled production deployment. The owner explicitly
accepted deferring the supported-Laravel and development build-stack security
upgrade so laptop intake can begin on the internal company network. The
security gates therefore remain visibly red rather than being suppressed.

Production has not yet been changed. A fresh verified recovery point and host
access are still required before the exact digests below can be promoted.

## Exact Candidate

- Branch: `codex/guide-checkpoint-rebased`
- Runtime commit: `24faaa86f3c346ad8d9476bc24c2119a15aa77c3`
- LF source archive: `C:\dev\snipeit-release-24faaa86f3-lf.tar`
- LF source archive size: `385699840` bytes
- LF source archive SHA-256:
  `a63aa35d6328a4a062bdc639ffd492a77750b341208a944be7c099554029577b`
- App image digest:
  `sha256:6e18bf4f4fdcffab311e0ad32569e6a476b2d799663692edf73ceeda24ad4220`
- Web image digest:
  `sha256:40dbbb20ba3f4f3ed5f34d2eb42968de314a5232dd0861036496ec9594cdf320`
- `composer.json` SHA-256:
  `0ddc9fce23081b01bcc6c864f1aceefcfc81cdf59217d6bc288fde3e96ebd2ba`
- `composer.lock` SHA-256:
  `8acfee59d267df198647542d2c2ab5d66e92751f618acc864d59d1754664bf7c`
- `package.json` SHA-256:
  `0535706ec6449cd7b3b0f0eeb7bfde62b884a8a9c5d4e4f02abe59b35c1c0036`
- `package-lock.json` SHA-256:
  `7f170564726c8ff45fcff6eb80c1649a75b2d9c1f35e311d5c108eaead3aa8c3`

## Passing Evidence

- Dev health endpoint returned HTTP 200 from the current worktree.
- Focused legacy intake tests: 28 tests / 173 assertions.
- Complete `tests/Feature/Assets` suite: 397 tests / 2,249 assertions.
- Clean-LF production contracts: 36 tests / 1,740 assertions covering Composer
  patch provenance, production containers, data rehearsal, host overlay,
  request-key budget, SVG sanitization, and the operational role matrix.
- Composer 2.11.3: `composer validate --strict` passed.
- Node 20 production-only audit: passed the HIGH threshold; three moderate
  findings remain in Bootstrap/Terser, with the maintained Bootstrap security
  backport tests passing.
- Node security tests: 4 passed.
- Laravel Mix production asset build: passed.
- Both exact images passed the repository production-content verifier.
- Trivy 0.77.0 found zero HIGH/CRITICAL vulnerabilities and zero secrets in
  the web image. The app OS packages and secret scan are clean; its one
  unsuppressed HIGH result is the explicitly deferred Laravel
  `CVE-2026-142610` finding described below.

The first Windows-checkout production-contract run had five line-ending
failures. Rerunning from a `git archive` LF export made all five pass. The
ignored `.env.testing` and generated Mix manifest were supplied to the
disposable export for the feature test, matching the CI preparation/build
boundary.

## Explicitly Deferred Security Debt

### Composer

`composer audit --locked --abandoned=fail` reports 21 unignored advisories for
the locked Laravel 11.57.2 framework: 1 high, 18 medium, and 2 low. It also
reports the six previously reviewed/ignored Laravel advisories and no abandoned
packages.

The high finding is `CVE-2026-142610` / `PKSA-7567-ypy7-f3yn`, numeric
validation resource exhaustion. The published fixed versions are Laravel
12.74.0 and 13.44.1. The repository directly constrains
`laravel/framework` to `^11.56.1`, and Laravel 11 security support ended on
2026-03-12. The remaining new findings also target the unsupported Laravel 11
line and include validation bypasses, denial of service, XSS, signed URL, file
validation, proxy, and mass-assignment issues.

### npm

The full `npm audit --audit-level=high` gate reports 22 findings: 1 critical,
5 high, 11 moderate, and 5 low. The high/critical findings are in the
development/build chain, including `websocket-driver`,
`webpack-dev-middleware`, `http-proxy-middleware`, and `ws`. The
production-only audit passes the configured HIGH threshold, but the release
workflow intentionally requires both audit commands, so the quality gate is
red.

Do not run `npm audit fix --force` blindly: npm proposes breaking changes,
including an unsuitable Laravel Mix version change. Resolve and test the build
tool graph deliberately.

## Development Acceptance

Authenticated side-browser acceptance completed with the controlled
Supervisor account after the original capture tool failed. The form showed
`Legacy product options`, exposed and saved quality B, and created dev asset
`INBIT-AA0020` directly as Ready for Sale after Standard Diagnostics and
Pre-Sale Check were selected. Shipping remained unselected. Database readback
found 19 active attestations across exactly those two profiles and no
fabricated workflow execution.

Automated coverage still verifies that partial evidence warns and rolls back
the attempted Ready for Sale asset instead of silently bypassing readiness.
The authenticated acceptance must be repeated against the exact production
image after cutover.

## Populated Clone Rehearsal

The clone completed a full stop/start without volume removal on the exact
digests above. It retained 486 migrations, 19 assets (18 active), 52 action
logs, 19 users, zero legacy attestations, zero failed jobs, and empty default,
mail, and reports queues. The upload aggregate remained
`cca260abb0a47960a7b22d46bb4b6fbe1e87e2cbbe218c236a2caf9209cc6cdf`.
All seven services are healthy with zero restarts; health and login return 200,
and the fresh app/web/edge/queue/scheduler log scan is clean.

The in-app browser cannot route to the rehearsal's intentionally loopback-only
ports. The authenticated development acceptance above therefore remains the
UI evidence until the same check is repeated against the reachable production
URL after cutover.

## Remaining Production Sequence

1. Restore authenticated SSH access to the production host and run a fresh
   read-only preflight.
2. Enter maintenance, quiesce queue/scheduler writers, and create a complete,
   verified on-host and off-host recovery point.
3. Promote the exact app/web digests above. This follow-up has no migration or
   seeder and must not run unrelated seeders.
4. Recreate app/web/edge, reopen traffic, and recreate queue/scheduler on the
   same app digest.
5. Verify counts, identifiers, uploads, queues, failed jobs, migrations,
   service health/restarts, logs, health/login, and the G8 catalogue records.
6. Use the side browser with an existing production account to verify the
   `Legacy product options` form, quality selection, and a real intended laptop
   intake; do not create a disposable production asset.
7. Upgrade to a supported Laravel release and replace the vulnerable
   development build stack in the explicitly deferred security follow-up.
