# HP ProBook 450 G8 Variant Catalogue - Production - 2026-12-08

## Scope

This was a catalogue-only production update. It added three exact product IDs
under the existing `HP ProBook 450 G8` base model and added reusable cellular
identifier fields. It did not deploy application code, run a migration or
seeder, restart a service, create a physical asset, or change an existing
asset's product ID.

The product IDs are peer records. The existing model's internal
`primary_model_number_id` remained model-number ID 1 for compatibility; normal
selection and lookup use each exact model-number record independently.

## Recovery Point

- Name: `pre-hp-probook-450-g8-variants-20261208T111732Z`
- On-host directory:
  `/srv/snipeit-v1/backups/pre-hp-probook-450-g8-variants-20261208T111732Z`
- Off-host directory:
  `C:\dev\snipeit-production-backups\pre-hp-probook-450-g8-variants-20261208T111732Z`
- Database dump size: 196,826 bytes
- Database dump SHA-256:
  `1433c5aaa1ecd0f294ae197a30a1707da9cfb1e58fa521b105001827b2b779e3`

The gzip stream and on-host checksum passed after the update. The off-host file
hash matches the same checksum. Restoring this database would discard valid
writes made after the snapshot and therefore requires a separate data-loss
decision.

## Rehearsal

The complete change was applied first to the isolated populated rehearsal
database `snipeit_rehearsal_asset_workflow`.

- All three product IDs resolved by exact code.
- RAM totals resolved to 8 GB at 3200 MHz for both 1x8 GB and 2x4 GB layouts.
- LTE variants resolved `Mobiele generatie` to `4G LTE` through an expected
  Intel XMM 7360 LTE-Advanced component.
- Keyboard layout resolved to QWERTY US International and backlight state
  resolved independently for every variant.
- Actual asset saves accepted valid distinct IMEI/EID values, rejected a
  duplicate IMEI, rejected incorrect 4-digit IMEI/EID values, and retained no
  test values after transaction rollback.
- Existing asset count and existing G8 model-number assignments remained
  unchanged.

## Applied Catalogue Data

All three records belong to base model ID 1, `HP ProBook 450 G8`.

| ID | Product ID | Visible label | Variant details |
| --- | --- | --- | --- |
| 19 | `2E9F9EA#ABH` | `HP ProBook 450 G8 - i5-1135G7 - 8GB - 256GB` | 1x8 GB DDR4 SO-DIMM 3200; non-backlit US International keyboard; no LTE component |
| 20 | `2X8A5EA#ABH` | `HP ProBook 450 G8 - i5-1135G7 - 8GB - 256GB - LTE` | 2x4 GB DDR4 SO-DIMM 3200; non-backlit US International keyboard; Intel XMM 7360 LTE |
| 21 | `27J13EA#ABH` | `HP ProBook 450 G8 - i5-1135G7 - 8GB - 256GB - LTE - Backlit` | 2x4 GB DDR4 SO-DIMM 3200; backlit US International keyboard; Intel XMM 7360 LTE |

Each new model number inherits the existing G8 release year, weight,
programmable-key, operating-system and color attributes plus the common
motherboard, storage, display, battery, touchpad, webcam, speaker, microphone
and wireless expected components.

Reusable catalogue additions:

- Attribute definition ID 50: `keyboard_backlit` / `Toetsenbordverlichting`.
- Component definition ID 125: `RAM - 4GB DDR4 - SO-DIMM - 3200`.
- Component definition ID 126: `Keyboard US International - Non-backlit`.
- Component definition ID 127: `Keyboard US International - Backlit`.
- Component definition ID 128: `Intel XMM 7360 LTE-Advanced`, resolving the
  existing `cellular_generation_max` definition to `4g_lte`.

## Cellular Identifier Fields

The existing G8 base model had no custom fieldset. It now uses fieldset ID 2,
`Mobiele netwerkidentificatie`:

- Custom field ID 2, `IMEI`: optional, unique, exactly 15 digits.
- Custom field ID 3, `EID`: optional, unique, exactly 32 digits.

Because standard Snipe-IT fieldsets attach to the base model rather than an
individual model number, both fields appear for all G8 variants. Operators
enter IMEI for an LTE unit, enter EID only when an eSIM/eUICC is present, and
leave both blank for non-LTE units. This keeps the configuration data-driven
and avoids product-code checks in application logic.

## Production Verification

- All three exact codes return one independently selectable composite result:
  `1:19`, `1:20`, and `1:21`.
- Production retained 20 physical assets. All five existing G8 assets retained
  model-number ID 1.
- The existing primary pointer remained ID 1.
- Duplicate new product-code, component-name and expected-template checks are
  all zero.
- Both custom-field columns exist with the intended unique and format rules.
- Pending migrations, failed jobs and default/mail/reports queue sizes are all
  zero.
- App, web, edge, queue, scheduler, MariaDB and Redis are healthy.
- HTTPS health and login return 200; health reports `{"status":"ok"}`.
- A fresh app/web/queue/scheduler/edge log scan after 11:20:50 UTC is clean.

Several read-only inspection attempts used an incorrect schema column,
relationship, or an API authorization context and emitted diagnostics before
the final clean scan. They made no database change. Corrected model/schema
queries and exact-code lookup checks succeeded.
