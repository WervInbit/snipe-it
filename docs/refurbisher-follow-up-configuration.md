# Refurbisher Follow-Up Configuration

This change ships the application behavior for the September 2026 refurbisher
review. It deliberately leaves business names, status assignments, and local
work instructions editable instead of fixing them in seed data.

## After Deploying

1. Run the normal additive migrations. They create per-user recent-device
   activity and status access rules, and add the `requires_note` status flag.
2. Run `ProductionPermissionGroupSeeder` to apply the role floor:
   - Refurbisher: no asset creation and no quality edit.
   - Senior Refurbisher: asset creation and quality edit.
   - Supervisor and Admin: asset creation and quality edit.
3. For the programmable-key and optical-drive catalogue additions, run these
   idempotent seeders in order:
   - `DeviceAttributeSeeder`;
   - `DevicePresetSeeder`;
   - `DeviceComponentCatalogSeeder`.
   This corrects the visible programmable-key label, assigns the existing
   boolean to the G8 and existing G9 catalogue rows, and adds unassigned
   optical-drive choices. It does not alter workflow configuration.
4. Review every status under **Settings > Status Labels**:
   - set the desired Dutch name;
   - set group/user **View** and **Choose/use** values;
   - enable **Require a note when changing to this status** for QA or other
     statuses where an explanation is mandatory.
5. Add **Afgevoerd** manually and assign its lifecycle stage to
   `Destroyed`. Grant Supervisor both **View** and **Choose/use**; Admin keeps
   its policy bypass, while Refurbisher and Senior Refurbisher remain denied
   unless the local matrix deliberately says otherwise. Leaving Sold,
   Broken/Parts, or Destroyed is then Admin-only and requires a reason plus the
   exact asset tag/QR confirmation.

Until any explicit access rule exists for a status/capability, legacy access is
kept. Once rules exist, direct user overrides take precedence and group Allows
are additive. A user must be able to view a status before it can be selected.

## Workflow Content Owned by Administrators

Create and write the instructions for these local steps rather than adding them
to the foundation seeder:

- Programmeerbare toets.
- Geschiedenis wissen.
- iGPU/CPU checks.
- External cleaning.
- Internal cleaning.

The catalogue retains the existing internal key `programeerbare_toets` but
shows the corrected label `Programmeerbare toets`. The boolean is enabled for
HP ProBook 450 G8 `2E9F8EA#ABH` and, when present, HP ProBook 450 G9
`6A140EA#ABH`. Administrators continue to own the workflow item and its
applicability; this rollout does not rewrite it.

To show the programmable-key step on the right laptops, open it in **Workflow
Items** and choose `Programmeerbare toets` as its **Attribute**. It then shows
on every device whose model number has that attribute, within any asset
categories chosen for the step. It also shows when the value is No, so leave the
attribute off models without the key. A step tied only to a component shows only
on devices with that component, and no model number expects the old
programmable-key component (checked 2026-12-17). One step can be in several
workflows, for example Standard Diagnostics and the driver install.

The component catalogue also provides `Optical Drive - DVD-ROM` and
`Optical Drive - DVD+/-RW` under `Optical Drives`. These choices are not
assigned to any model automatically. Add the matching expected component only
to a model number that physically includes the drive; do not add one to the HP
ProBook 450 G8.

Workflow profiles and their items can be reordered in Settings. Rerunning
`AttributeTestSeeder` now creates missing foundation rows only; it preserves
administrator-edited item text, order, requiredness, button mode, profile
names, and profile order.

Workflow Items and both lists on the workflow-profile Items page have a live
quick search. Clear an active search before drag-reordering; drag handles are
disabled while rows are filtered to prevent saving a partial-list order.

On an active workflow, **Klaar** stays at the bottom and is disabled with an
explanation until all required results are saved and complete. Finishing it
returns to the same asset's Workflows tab. When every available workflow is
complete, the asset page says so below the final editable workflow.

## Account, Dashboard, and Scan Behavior

- Refurbishers have a compact account menu containing the signed-in display
  name/username, password change, and logout actions. Standard account menus
  show the same identity details. Local passwords require at least eight
  characters, one uppercase character, and one number.
- **Remember me remains available on desktop and mobile**, including
  non-shared Supervisor phones that are expected to stay signed in.
- The dashboard action is named **Scan QR**. The browser scanner already asks
  for camera permission through `getUserMedia`, offers retry/camera-selection
  controls, and retains manual lookup. Camera permission must be allowed for
  the application origin in the phone/browser/OS settings, and production must
  use a secure HTTPS origin. This feature does not perform serial-number OCR.
- Authorized users see **New Asset**. The five most recent permitted devices
  that the current user viewed or changed appear as one-line links below the
  action/status blocks.

### Work Phone Preparation

Before handing an assigned phone to an operator:

1. Disable automatic page translation and translation prompts for the
   production Snipe-IT site.
2. Allow camera access for the production Snipe-IT site in the browser and OS
   settings in advance where supported. If the platform requires an in-page
   request, open **Scan QR** and accept the one-time camera prompt.
3. Reload **Scan QR** and verify that the rear camera opens without another
   permission prompt and can scan a known device label.

Camera approval is tied to the exact HTTPS origin, so repeat this preparation
if the production hostname changes.

## Creation, Asset Detail, and Attributes

Successful creation opens a focused result page with **Print QR** and
**Open device** actions. Print QR sends the generated label directly to the
configured server-side QR printer queue; it does not open a PDF or depend on a
public-storage symlink. Configure `LABEL_PRINTER_QUEUE` (and optionally
`LABEL_PRINTER_QUEUES`, `LABEL_PRINTER_QUEUE_LABELS`, `LABEL_PRINT_COMMAND`,
`LABEL_PRINT_OPTIONS`, and `CUPS_SERVER`) before deployment.
`LABEL_PRINTER_QUEUE_LABELS` is a JSON object whose keys stay equal to the
stable CUPS queue IDs and whose values are operator-facing names. For the
current site:

```dotenv
LABEL_PRINTER_QUEUE_LABELS='{"dymo99010":"Office - LabelWriter 400 Turbo","dymo330":"Storage - LabelWriter 330 Turbo","dymo_twin_left":"Storage - Twin Turbo (left)","dymo_twin_right":"Storage - Twin Turbo (right)"}'
```

Changing a display label must not rename or reroute its CUPS queue.
Multi-create uses one summary and reports
partial failures there instead of stacking messages on the asset list. The
Serial row appears immediately below the asset tag on asset detail.

Hidden or deprecated attributes already assigned to a component/model remain
editable and removable there, but cannot be newly assigned. New assignments
must use a current attribute. This closes the lifecycle gap that made some
existing component specifications impossible to edit.

No repository seed or application source identifies a 6400 MHz value that
should be changed to 3200 MHz. Verify the affected live model number, component
contribution, and effective-spec provenance before correcting data; do not
silently replace the value during deployment.
