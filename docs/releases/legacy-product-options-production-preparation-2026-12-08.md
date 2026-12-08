# Legacy Product Options - Production Preparation

Date: 2026-12-08

## Decision

The legacy product behavior is regression-tested and the production contracts
pass, but this candidate is **not ready to deploy**. Current dependency feeds
introduced blocking Composer and npm findings after the previous production
qualification. No production image was built or promoted, and production was
not changed.

## Exact Candidate

- Branch: `codex/guide-checkpoint-rebased`
- Application commit: `1b15a9c442d9682c02481a48c26c5989fb16e9e9`
- Remote branch commit: `1b15a9c442d9682c02481a48c26c5989fb16e9e9`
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
- Complete `tests/Feature/Assets` suite: 397 tests / 2,247 assertions.
- Clean-LF production contracts: 36 tests / 1,740 assertions covering Composer
  patch provenance, production containers, data rehearsal, host overlay,
  request-key budget, SVG sanitization, and the operational role matrix.
- Composer 2.11.3: `composer validate --strict` passed.
- Node 20 production-only audit: passed the HIGH threshold; three moderate
  findings remain in Bootstrap/Terser, with the maintained Bootstrap security
  backport tests passing.
- Node security tests: 4 passed.
- Laravel Mix production asset build: passed.

The first Windows-checkout production-contract run had five line-ending
failures. Rerunning from a `git archive` LF export made all five pass. The
ignored `.env.testing` and generated Mix manifest were supplied to the
disposable export for the feature test, matching the CI preparation/build
boundary.

## Blocking Evidence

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

## Required Sequence Before Production

1. Move to a supported Laravel release that contains the fixes (prefer
   Laravel 12.74.0 or newer after compatibility review), or document and test a
   complete temporary backport strategy. A single-advisory ignore is not
   sufficient for this 21-finding set.
2. Remediate the npm development/build dependency findings without accepting
   npm's breaking forced downgrade suggestion.
3. Repeat strict Composer validation/audit, both npm audits, Node tests, the
   production asset build, the guarded application suites, and clean-LF
   production contracts.
4. Build exact immutable app/web images, verify their contents, and run current
   HIGH/CRITICAL vulnerability and secret scans.
5. Promote the exact digests into the populated production clone, run the
   stop/start and data-retention rehearsal, and complete existing-account
   browser acceptance.
6. Only then open an explicitly authorized production window with a fresh,
   verified recovery backup.
