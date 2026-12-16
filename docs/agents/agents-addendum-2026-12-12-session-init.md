# Agent Addendum - 2026-12-12 - Repository Branch Reconciliation

## Session scope

- Bring the stale PX13 checkout up to date, inventory every branch, and merge
  and clean up with the owner's confirmation. No application code, runtime,
  database, or production state was changed.

## Findings

- `WervInbit/snipe-it` is a public fork of `grokability/snipe-it`; default
  branch `master`; zero open pull requests.
- The production line is `codex/guide-checkpoint-rebased` (release
  `e614545d1b`, deployed 2026-12-10). It was 33 commits ahead of
  `origin/master` and 0 behind, so `master` fast-forwards with no conflicts.
- `codex/device-label-ocr-dev` (1 commit on top of the production line minus
  its last two commits) merges cleanly apart from `PROGRESS.md` and
  `docs/fork-notes.md`. Kept: interactive OCR acceptance is still pending.
- `codex/lilly-workspace-provider` exists only locally (worktree under
  `~/projects/snipe-it-worktrees/`), 3 commits from 2026-11-08; code merges
  cleanly apart from the same two documents. Kept and not pushed.

## Owner-approved actions

Done on PX13:

- Local `master` fast-forwarded to `5425442fc` (tracks `origin/master`).
- Local archive tags created for the three superseded branches below.
- `feature/public-guide-catalog` rebuilt on the new `master` with the
  2026-09-16 plan carried forward.

Pending, because PX13 has no GitHub credentials (HTTPS prompts fail and no
GitHub SSH key is configured). Run from any checkout that can push, after
`git fetch origin`:

```bash
# 1. Fast-forward master to the production line (refuses if not a fast-forward)
git push origin 5425442fc9416561740e3b0bc1a1c7368c1199ab:refs/heads/master

# 2. Preserve superseded branches as tags
git push origin \
  b9a914e03e87ab491dfb894cab99b17169ce1b55:refs/tags/archive/codex/legacy-workflow-attestations \
  0c5ea2dc16d080d4f2af24d16a2c974cda719007:refs/tags/archive/codex/production-workflows-2026-09-15 \
  a583a0db87ef48a8c279cf3671e3b037e87a0c46:refs/tags/archive/codex/implement-role-based-start-dashboard-oup55w

# 3. Delete stale branches; each lease refuses if the branch moved since the audit
git push origin \
  --force-with-lease=refs/heads/codex/add-api-endpoint-for-test-results:c810ebcf0afe95b168567cc6c25bda0b02315e84 :refs/heads/codex/add-api-endpoint-for-test-results \
  --force-with-lease=refs/heads/codex/add-sku-management-interface-for-admins:aefa6ba9ccae9e6ffa697cf690dde1d2019fa4af :refs/heads/codex/add-sku-management-interface-for-admins \
  --force-with-lease=refs/heads/codex/allow-optional-fields-in-asset-creation-c1pc6g:aa643d83f3e0afaa238ce3a465bbcffe3af4dd07 :refs/heads/codex/allow-optional-fields-in-asset-creation-c1pc6g \
  --force-with-lease=refs/heads/codex/fix-foreign-key-constraint-error:a2a2359302baa6ca8ffa568cda16e156a635ba33 :refs/heads/codex/fix-foreign-key-constraint-error \
  --force-with-lease=refs/heads/codex/implement-eloquent-models-and-relationships:aab4b353f132897d8b00cde3128db463f59c52a7 :refs/heads/codex/implement-eloquent-models-and-relationships \
  --force-with-lease=refs/heads/codex/implement-eloquent-models-and-relationships-thus42:6275e422f7730639a7f3100f11afd01f7f17568e :refs/heads/codex/implement-eloquent-models-and-relationships-thus42 \
  --force-with-lease=refs/heads/codex/implement-hierarchical-location-structure:23c26e81284a5bc449032efa10fadf7b48a25bcc :refs/heads/codex/implement-hierarchical-location-structure \
  --force-with-lease=refs/heads/codex/implement-mobile-scan-feature:6f380304eb8a2be64064c723d5ed1bfbb90cfea3 :refs/heads/codex/implement-mobile-scan-feature \
  --force-with-lease=refs/heads/codex/implement-role-based-start-dashboard:6cefc4b4654ab1582ab40e0e95d89ff653b8aa2d :refs/heads/codex/implement-role-based-start-dashboard \
  --force-with-lease=refs/heads/codex/restrict-image-add/delete-permissions:82abfee44412ad7b618462486f6c41d2f37a2b2c :refs/heads/codex/restrict-image-add/delete-permissions \
  --force-with-lease=refs/heads/codex/components-traceability-foundation:b4b6de2069e0eec79787ca864f7db3754f8c8391 :refs/heads/codex/components-traceability-foundation \
  --force-with-lease=refs/heads/codex/component-hierarchy-sprints:7bf1affcb30b9cf79028c553c89d771a116305bf :refs/heads/codex/component-hierarchy-sprints \
  --force-with-lease=refs/heads/codex/inactivity-timeout-serial-ocr-plan:c4a5f81288bafaac036480f80ae36dd9a42aebc1 :refs/heads/codex/inactivity-timeout-serial-ocr-plan \
  --force-with-lease=refs/heads/codex/v1-release-candidate-2026-08-27:1c9131f4c92a02ba75a230cf57ede3b58c5a19ac :refs/heads/codex/v1-release-candidate-2026-08-27 \
  --force-with-lease=refs/heads/codex/refurbisher-followups-2026-09-22:c539b9cd18ed064d91f416cbb2fc5e1bf844fa23 :refs/heads/codex/refurbisher-followups-2026-09-22 \
  --force-with-lease=refs/heads/codex/legacy-workflow-attestations:b9a914e03e87ab491dfb894cab99b17169ce1b55 :refs/heads/codex/legacy-workflow-attestations \
  --force-with-lease=refs/heads/codex/production-workflows-2026-09-15:0c5ea2dc16d080d4f2af24d16a2c974cda719007 :refs/heads/codex/production-workflows-2026-09-15 \
  --force-with-lease=refs/heads/codex/implement-role-based-start-dashboard-oup55w:a583a0db87ef48a8c279cf3671e3b037e87a0c46 :refs/heads/codex/implement-role-based-start-dashboard-oup55w
```

## Superseded branches (archived, not merged)

- `codex/legacy-workflow-attestations`: pre-rebase copy of commits already on
  the production line; code is identical, only `PROGRESS.md`, `TODO.md`, and
  three agent addenda differ in wording.
- `codex/production-workflows-2026-09-15`: older release line; its work was
  re-applied on `master` with later revisions.
- `codex/implement-role-based-start-dashboard-oup55w`: PR #59, closed unmerged
  in 2025; the alternative PR #58 was merged.

## Follow-up for agents

- Once `master` is pushed, start new work from `master`. Remove
  `codex/guide-checkpoint-rebased` after active agents have moved off it.

## Device-label OCR: reproducible image and first test

- Working branch `claude/serial-search-label-ocr` (from `master`, uncommitted):
  the `codex/device-label-ocr-dev` commit applied, with the `PROGRESS.md` and
  `docs/fork-notes.md` conflicts resolved by keeping both sides.
- Wrote `services/device-label-ocr/Dockerfile` from the committed service code
  (the original was never committed because `.gitignore` ignores every
  `Dockerfile`; an exception is added). Nothing in it is secret or site
  specific. Built and tested on PX13:
  - models (`PP-OCRv6_small_det`, `PP-OCRv6_medium_rec`) downloaded, converted
    to ONNX and warmed at build time; OpenVINO backend confirmed;
  - runs read-only as UID 10001, all capabilities dropped, no-new-privileges,
    `/tmp` tmpfs; the model volume is gone;
  - internal-only `ocr` network: internet, DNS, docker0 and LAN unreachable
    from the container; missing or wrong bearer token returns 401;
  - telemetry: no telemetry package installed; HF hub telemetry off and
    offline at runtime; PaddleX source check off; the network isolation is the
    guarantee;
  - supply chain: `ultra-infer-python 1.2.0` (CPU plugin) and the models come
    from Baidu's PaddleX download hosts, not PyPI; resolved packages are in
    `/opt/device-label-ocr-pip-freeze.txt` in the image. Versions: paddleocr
    3.7.0, paddlex 3.7.2, paddlepaddle 3.2.2, paddle2onnx 2.0.2rc3, onnx
    1.17.0, opencv-contrib-python 4.10.0.84.
- Synthetic smoke test (12 generated HP/Cisco/Lenovo labels, not real
  photos): upright, small/blurred and 7-degree-angled labels were read
  character-exact in 85-390 ms. Two gaps:
  - Cisco `SN:` is read but not extracted as a serial (extractor wording);
  - upside-down labels fail entirely, because orientation classification is
    off in the engine. Fixing it means baking an orientation model into the
    image.
- End to end through Snipe-IT (login, Add Asset, `POST
  /hardware/device-label-ocr`): serial `5CD1234XYZ` proposed and product code
  `2E9F8EA#ABH` matched to its catalogue entry, 134 ms.
- Real accuracy is still unmeasured: it needs the label/camera qualification
  set from real photos (plan, Part E).
- **Work laptop:** before pulling a branch that contains
  `services/device-label-ocr/Dockerfile`, copy the local, ignored original to
  another name. Git treats ignored files as disposable and can overwrite it
  silently. Then compare and commit only generic improvements; site-specific
  settings go in an uncommitted Compose override.

## PX13 dev environment (`snipeit-dev`)

- One Compose project for this fork on PX13. The fixed `container_name`
  values in `docker-compose.yml` make a second copy fail instead of piling up.
- Local-only files: `.env`, `.env.px13-dev-credentials` (dev admin; git- and
  docker-ignored), `docker-compose.override.yml` (excluded through
  `.git/info/exclude`: project name, loopback-only ports, `restart: "no"`), and
  `docker/certs/` (90-day local CA limited by name constraints to `dev.inbit`,
  `localhost`, 127/8, 10/8 and 192.168/16).
- URL: `https://localhost:8443`. Production-like settings: CSP on, secure
  cookies, forced TLS, mail to the log, no label printer queues configured.
- Data: migrations, the production foundation seeders, one dev admin, and
  `DevelopmentDeviceScenarioSeeder` (4 assets, 14 model numbers).
- Front-end assets: build with `npm run production` in the `node` service
  (`--profile tools`), then `git checkout -- public/css/dist`. The committed
  CSS has Windows line endings and is otherwise identical.
- Start and stop: `sudo docker compose --profile ocr up -d --no-build`, then
  `sudo docker compose --profile ocr stop`. Remove everything:
  `sudo docker compose --profile ocr --profile tools down -v --rmi local`,
  then `sudo docker rmi snipeit/device-label-ocr:local`. Never use
  `docker system prune`: Docker on PX13 is shared with other projects.
- Recorded in the PX13 machine notes (outside this repository).

## Orientation and phone access (later on 2026-12-12)

- The OCR engine now runs two orientation classifiers before recognition:
  `PP-LCNet_x1_0_doc_ori` (whole photo, 0/90/180/270) and
  `PP-LCNet_x1_0_textline_ori` (per line, 0/180), each 6.7 MB, baked into the
  image. They are build arguments
  (`DEVICE_LABEL_OCR_DOC_ORIENTATION_MODEL`,
  `DEVICE_LABEL_OCR_TEXTLINE_ORIENTATION_MODEL`); an empty value leaves one out.
- `engine.py` also applies the EXIF rotation tag (phone photos are often
  stored sideways) and passes BGR arrays, as PaddleOCR expects.
- Synthetic test, 21 labels (clean, small/blurred, angled, 90 degrees,
  180 degrees, upside down and angled, EXIF sideways): every label read
  character-exact, in 83-202 ms. HP and Lenovo serials were the top candidate
  14/14; Cisco 0/7, because the extractor doesn't take the `SN:` wording yet
  (OCR text is correct).
- Phone test: `snipeit-dev` was published on PX13's Wi-Fi address, port 8443
  (HTTPS only; HTTP 8081 no longer published, which also removes the redirect
  that dropped the port). `APP_URL` pointed there because
  `AppServiceProvider` forces the root URL. Certificate reissued with that IP;
  the phone taps through the warning. Chrome's "insecure origins treated as
  secure" flag was tried by the owner earlier and doesn't work for this. The
  port was closed again on 2026-12-13; the phone test of the review passed.
- `docker/nginx.conf` (tracked): a plain `http://` request on the HTTPS port
  now gets a redirect to `https://` on the same host and port
  (`error_page 497`) instead of nginx's "plain HTTP request was sent to HTTPS
  port" 400 page. Phones open a typed address over `http://` first.
- Demo accounts (2026-12-13, owner's request): ran `ProductionDemoUserSeeder`
  in `snipeit-dev` (`SNIPEIT_ALLOW_DISPOSABLE_DATA_SEEDING=true`). Accounts
  `admin` (superuser), `demo_admin`, `demo_supervisor`,
  `demo_senior_refurbisher`, `demo_refurbisher`, all with password `password`;
  `dev-admin` is kept. Login checked for each; `demo_refurbisher` gets 403 on
  Add Asset (role permissions), the others reach it.

## Lens-style review (Part F2, built 2026-12-13, uncommitted)

- Service: `recognize()` returns `{lines, image: {width, height, rotation}}`;
  boxes are mapped back from the straightened image onto the uploaded photo
  (`PaddleOcrEngine.to_upload_coordinates`). Checked against independently
  rotated masks for 0/90/180/270: within 1 px. Service tests: 4 pass.
- Laravel: `DeviceLabelOcrClient` sanitizes boxes (up to 8 numeric points)
  and the image size; the endpoint now also returns `lines` and `image`.
  `--filter=DeviceLabel` tests: 16 pass (in-memory SQLite via a local,
  git-ignored `.env.testing` copied from the example).
- Review dialog: photo with a tappable box per line, the lines as a list, an
  editable selected-text box, actions copy / use as serial / add to notes /
  put in a text custom field (and asset name on the edit form; the create form
  has no name field, so that button is hidden there). "Show last label"
  reopens it. The photo is a `data:` image: the CSP blocks `blob:` images,
  which is why the old preview never showed.
- `hardware/edit.blade.php`: the mobile floating Save button (z-index 1060)
  sat above every Bootstrap modal; it is now hidden while a modal is open.
- Checked in the built-in browser on a local copy of the real Add Asset page
  with a recorded OCR answer (the browser pane refuses the dev certificate):
  sideways photo, boxes aligned, tap selection, all actions, copy with a real
  click, reopen, phone-width layout. Not yet checked on the owner's phone.

## Commits and push status (2026-12-13)

- PX13 commits as `jlap_px13` (repository-local identity; the address is a
  placeholder on the reserved `.invalid` domain). The original device-label
  OCR commit keeps its author (`wervinbit_lap`).
- Pushed on 2026-12-13 from PX13 with the owner's GitHub account as a
  collaborator (repository-local git credential setting; the token stays in
  a git- and docker-ignored file and is never printed): `master`
  fast-forwarded `c539b9cd1..5425442fc`, the three archive tags, the branch
  `claude/serial-search-label-ocr`, and the 18 stale branches deleted with
  leases (all unchanged since the audit; 15 contained in `master`, 3 kept as
  archive tags). Remaining on GitHub: `master`,
  `claude/serial-search-label-ocr`, `codex/device-label-ocr-dev` (its commit
  is in the Claude branch) and `codex/guide-checkpoint-rebased` (equal to
  `master` now; remove once agents have moved off it).
- Work laptop: its local OCR Dockerfile is older; the committed one replaces
  it. Copy the local file aside before pulling anyway, then rebuild the OCR
  image (the build needs internet once, for the models) and the front end.

## Hand-off check from the work laptop (2026-12-15)

- Codex sent a private kit (kept outside the repo on PX13): notes, the
  internal CA, the production host key and an SSH config, no secrets. Its
  review of this branch found an extractor bug (several fields on one line
  give every field the last value; a trailing MAC can become the serial), a
  pre-selected choice for ambiguous products, and real-looking identifiers in
  public tests. These are the next fixes.
- Read-only checks on PX13: the kit's preflight passes except Buildx (absent;
  the production image build in `docs/production-deployment.md` uses
  `docker buildx`). Docker was off, so the dev stack wasn't running and was
  left off. From the company network, production DNS, HTTPS health and login
  return 200 and the certificate chain verifies against the internal CA.
- Not done: SSH access to production (needs a PX13 key and the
  administrator's approval of the account; the kit's config names an account
  with elevated rights).

## PX13 check of `codex/ocr-serial-search` (2026-12-16)

- PX13 now tracks `origin/codex/ocr-serial-search` at `0ba16f5f9`; the
  private bundle copy was dropped after confirming GitHub has its commits.
- Backed up the local dev database (private, outside the repo), then ran
  only `2026_10_06_120000_add_label_printers_to_settings`: 486 to 487
  migrations, counts unchanged. Rebuilt the OCR image and the production
  front end (no dependency changes; rebuilt CSS that differed only in line
  endings was restored).
- Focused PHP tests on in-memory SQLite: 93 passed (OCR, identifier lookup,
  duplicates, scan, printer settings, CUPS discovery, QR labels). Printer
  settings tests need a writable `public/uploads/labels`; on a fresh checkout
  create it for the app user. OCR service tests: 5 passed.
- End to end through the local site with synthetic labels: serial and
  product stay separate on one line in either order, the trailing MAC is not
  a serial, a 90° rotated label reads the same, a 4032×3024 photo took about
  0.7 s in the service, and a known serial is flagged as existing. Product
  `2E9F8EA#ABH` matched the local HP ProBook 450 G8. Navigation suggestions
  found tags and serials from partial text. OCR service memory: 2 GiB of 4.
- Not checked here: the review dialog's behaviour in a browser (default
  skip, explicit choices) because the built-in browser rejects the dev
  certificate; physical phone and real labels remain with the user.
