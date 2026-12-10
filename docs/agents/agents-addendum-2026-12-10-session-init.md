# Agent Addendum - 2026-12-10 - Production Recovery Hardening

## Session scope

- Investigate why Snipe-IT and Frigate did not recover after the NUC reboot.
- Restore service without changing application data.
- Version and test host-level recovery changes so Frigate cannot take down
  Snipe-IT and both services retry safely after delayed network availability.
- Return to the product-entry visual review after the host recovery path is
  stable.

## Initial findings

- The active deployment account is `codex-agent` with the workstation's normal
  ED25519 key. The historical migration account/key is retired.
- Frigate failed at boot because Docker tried to bind `10.10.10.249:8554`
  before that address was available.
- The shared Nginx edge then restart-looped because its Frigate upstream was
  resolved eagerly at startup.
- The Snipe-IT systemd unit also restart-looped because the active release's
  directly invoked validator had mode `0644`; Docker restart policies masked
  that host-unit failure by keeping the containers running.

## Outcome

- Restored both services and repaired the active validator mode without
  changing application data.
- Installed versioned systemd and edge inputs with a recoverable configuration
  backup at `/srv/frigate/backups/recovery-20261210T094500Z`.
- Verified Snipe-IT remained HTTP 200 throughout a controlled Frigate stop and
  start; Frigate returned healthy and the edge container was not recreated.
- Focused isolated coverage passed 7 tests / 90 assertions. The remaining
  acceptance item is a complete NUC reboot during an explicit maintenance
  window, followed by Snipe-IT, Frigate, CUPS and printer-route verification.

## Asset intake follow-up

- Added the owner-requested OCR-assisted multi-field label intake to the
  maintained backlog and expanded the existing serial-OCR plan. One photo may
  propose serial, product ID/model number, manufacturer and model/type values,
  but each remains operator-confirmed and subject to normal duplicate/catalogue
  validation.
- Simplified asset intake to the combined model/product-ID search by removing
  the redundant category filter. Moved Legacy product options above model
  specification attributes.
- Repaired mobile duplicate-warning containment and replaced the horizontally
  scrolling post-create results table on phones with an immediate two-action
  Print QR / Open asset row. Model and model number now appear directly after
  tag/serial on asset detail.
- Focused isolated asset UI coverage passed 44 tests / 265 assertions.
  Production was not changed; physical-phone visual acceptance remains open.
- Moved Status, Location/custom location, and Available for webshop directly
  below Model on asset creation, before Legacy product options and model
  specification attributes. The create/edit rendering regression passes with
  19 tests / 112 assertions; this follow-up is not yet deployed.
- A read-only printer-alignment check found separate, healthy 330, Twin-left,
  Twin-right, and 400 queue defaults but no PPD X/Y offset control. Added a
  bounded per-queue/per-template renderer-calibration backlog item instead of
  changing the shared 25x25 layout or an Olimex image.
- Identified the photographed asset as 330 job `dymo330-133` and sent one
  temporary adjusted 330-only render as `dymo330-134`. Transport completed,
  queue/node/storage checks are clean, but owner comparison found shrinkage
  rather than translation. The values were rejected and no persistent
  alignment setting was changed.
- Added serial-number matching in the primary asset search to the deferred
  scanning/OCR backlog, including explicit handling of duplicate matches.
