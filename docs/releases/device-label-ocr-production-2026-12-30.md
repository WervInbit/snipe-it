# Device-Label OCR Production Release - 2026-12-30

## Release identity

- Commit: `da88b9d3057d5d9d627a46e562feb3abb0e3ac38` on `claude/release-candidate`.
- Production release directory: `/srv/snipeit-v1/releases/da88b9d305`. It holds the
  Compose files, `docker/`, the production scripts and the release documents, not the
  whole source.
- Previous release, kept: `/srv/snipeit-v1/releases/e614545d1b`.

| Image | Registry digest |
| --- | --- |
| app, queue, scheduler | `sha256:6f3eb0430d320bf44d1f68fa57c76deffe882711b7e03dab8740add0ac889abb` |
| web, edge | `sha256:1a53a5680a107f8d31cd2958dba1a4ce7fcc03868e9f167d375e11829be1f8b1` |
| device-label-ocr | `sha256:2f2b9c02047205d856c3e351586d0e3ee9e3d34199616ce3226e9588497956c2` |

What the release adds is listed in the
[preparation document](device-label-ocr-production-preparation-2026-12-21.md#state-and-release-boundary).

## Qualification

- 2,625 tests on SQLite and on MariaDB, three browser tests, and a rehearsal of the
  images on production's own data, including the way back; see the
  [fifth rehearsal](device-label-ocr-production-preparation-2026-12-21.md#fifth-rehearsal-the-finished-images-2026-12-30).
- The final app and web images were built from the pushed commit and pass
  `scripts/ci/verify-production-image.sh`. Since the rehearsed commit only Markdown files
  changed; the web image has the same layers. The OCR image is the rehearsed one.
- On the host the layers and settings of all three images were compared with the build
  computer before they went into the loopback registry.
- **Not done:** the vulnerability scan of the images. The owner decided on 2026-12-30 to do
  security as a separate block later.

## Recovery point

`/srv/snipeit-v1/backups/pre-label-scan-20261230T140021Z`, made in maintenance with the
queue and scheduler stopped: application backup, database dump, public and private uploads,
Redis snapshot, runtime settings with secrets and TLS, release state, and the fingerprint of
all 95 tables. All hashes and archives were checked before the first change. There is no
copy outside the host.

## Cutover

Times are local. Nobody had used the site in the hour before.

1. 14:57, site running: images in the registry, a new key for the OCR service (owner UID
   10001, mode `0400`), new settings beside the old ones. `validate-config.sh` with
   `--managed-dependencies --edge --ocr` accepts them, and the site's own edge
   configuration passes `nginx -t` in the new web image.
2. 14:58, site running: OCR service started, healthy in 31 seconds. The new app read four
   label photos through it and looked them up in production's catalogue.
3. 15:00:21 to 15:01:53: maintenance, 92 seconds. Backup, then the three migrations (22, 61
   and 145 ms), then the list state of 36 devices. Only the table `migrations` differs
   between the fingerprints before and after.
4. 15:02:55: all services healthy.

No seeder ran, and no account, permission, printer or status was changed.

## Checks afterwards

- Sign-in page, scripts and styles, the redirect from HTTP and the other site behind the
  same edge answer as before. The logs of all services are free of errors.
- 17 users, 36 devices, 25 workflow runs with 216 answers, 128 component definitions. Every
  device has the list state the rehearsal predicted: one is ready again, the others are
  unchanged. No device has an open Post-Swap Component Check.
- Label photos through the live app: the serial was right on every sharp photo, a blurred
  one was offered as a choice with a warning, and the photo without a serial gave none.
  A photo takes 3 to 18 seconds, depending on how much text it shows. The service uses
  2.1 GB.
- The planned refresh of the device list runs every minute.
- Of the four label printers in the settings the containers see one. The print server does
  not share the other three. That is the same for the previous version.

## Remaining acceptance

- [ ] Sign in on a phone and a computer, scan real labels, answer a check, print one label.
- [ ] The three settings in Admin; see the end of the
  [release runbook](device-label-ocr-production-preparation-2026-12-21.md#release-runbook-deploy-from-px13).
- [ ] The guides that changed: WF-01, CMP-01, CMP-02 and CMP-04.

## Rollback

The database stays as it is. On the host, as root:

```bash
bash /srv/snipeit-v1/incoming/da88b9d3057d5d9d627a46e562feb3abb0e3ac38/back.sh
```

It switches maintenance on, puts the previous settings and release back, recreates the
containers, works out the list state with the previous version, stops the OCR service and
ends maintenance. The steps were rehearsed one by one on the copy; the script as a whole
has not run. For going forward again, see
[Which Finished Checks Still Count](../workflow-migration-upgrade.md#migrations).

To switch off only the label scan, see
[Device-label OCR service](../production-deployment.md#device-label-ocr-service).
