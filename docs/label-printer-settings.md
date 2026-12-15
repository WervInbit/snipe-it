# Label printers for assets and components

Superusers can open **Admin > Label Printers** at `/admin/printers`. This
feature needs the migration adding `settings.label_printers`. The selection
affects both QR label screens on the current installation.

1. Check the active source at the top of the panel. Until the first save,
   the server supplies the list and default. Opening the panel changes nothing.
2. Refresh the list before editing. Check the actual CUPS queue ID next to
   the location and confirm the intended printer, roll and stock. A discovered
   queue requires an explicit selection. An idle queue can still be offline
   at the printer.
3. Select the printers operators may use. If CUPS is unavailable, the panel
   keeps saved selections visible. Enter an existing queue ID on each line
   to add it manually. Verify IDs on CUPS before use.
4. Choose an enabled default or **First selected printer**, then save.
   The next asset or component page load uses the new list. Reload older
   tabs before printing. Both print endpoints reject an unlisted queue.

## Disable or restore

- To disable server printing, clear every checkbox, empty the extra names
  and choose **First selected printer**. Save the empty list. QR downloads
  remain available.
- **Restore server settings** clears the override and immediately uses
  `LABEL_PRINTER_QUEUES` and `LABEL_PRINTER_QUEUE` again. Check these values
  first since restoring can re-enable printing. A configured default is also
  available when the server supplies only one queue.

## Routing and release checks

`LABEL_PRINTER_QUEUE_LABELS` maps queue IDs to operator-facing names. Keep
Office and Storage names distinct, including the two Twin rolls. Discovery
uses `lpstat` on the configured `CUPS_SERVER`. Only the admin page performs
discovery. Saving leaves CUPS, the driver, media, relay and roll settings
unchanged. For physical alignment see the
[calibration plan](plans/qr-printer-alignment-calibration-2026-12-10.md).

Before deploying, inspect the migration history for
`2026_10_06_120000_add_label_printers_to_settings` and check for the column
in any older development copy. Resolve any mismatch before migrating.
A new nullable column preserves the existing environment behavior. No seed
is needed. A previous app build ignores the column, so check the environment
list before a rollback. Retain the column to preserve saved selections.
For server checks see [production deployment](production-deployment.md).
