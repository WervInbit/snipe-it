# QR Printer Alignment Calibration Plan

Status: investigated and specified on 2026-12-10; implementation and physical
qualification remain open.

## Problem and evidence

The 25x25 QR content can be correctly laid out inside its PDF while the physical
print origin differs between rolls. The production paths are independent CUPS
queues: `dymo330`, `dymo_twin_left`, `dymo_twin_right`, and `dymo99010`.
Twin left and right share one printer identity but select different physical
rolls, so they must not share calibration implicitly.

A read-only production check found all four queues idle and job-free. The 330
and Twin queues use the DYMO 30332 1-inch-square default, the 400 uses 99010,
and the Twin queues retain distinct Left/Right input slots. Snipe-IT currently
passes only `-o print-scaling=none`. The installed DYMO PPD exposes media,
resolution, density, quality, and Twin input-slot controls, but no X/Y origin
option. No live setting or printer was changed and no test job was sent.

## Ownership decision

- Central CUPS continues to own queue identity, driver, media, Twin input slot,
  route, pause/review state, and jobs.
- Olimex nodes continue to own USB identity and transport only. Alignment must
  not be written into an SD-card image.
- Snipe-IT owns the rendered label content, so it applies a bounded calibration
  after both the allowed queue and label template are known.
- Do not shift the shared 25x25 template to compensate for one physical roll.

## Operator surface

Add a **Printer alignment** section to the existing
**Admin > Settings > Labels/QR** page under the existing
`config.qr_tooltips` permission. Show one row per configured queue/template:

- operator-facing printer/location label and stable queue ID;
- template/stock name;
- horizontal and vertical adjustment in millimetres;
- clipping-aware preview of the adjusted printable content;
- Reset to zero; and
- **Print one calibration label**, which always submits exactly one job and
  returns the CUPS job ID for physical confirmation.

The ordinary asset/component print picker may show the active calibration, but
must not let an ordinary print action silently change it.

## Data and runtime contract

Persist one calibration record per `queue + template`, with horizontal and
vertical decimal-millimetre offsets, updater, timestamps, and a revision/audit
record. Reject unknown queues/templates, non-numeric values, offsets outside a
small reviewed range, and any translation that would move required QR/text
content outside the label canvas.

The asset and component print controllers resolve the allowed queue first,
load its calibration for the selected template, and pass that calibration to
the PDF renderer. Downloads and previews remain uncalibrated unless the admin
calibration preview explicitly supplies a queue. Log queue, template, offset,
calibration revision, user, target item, and CUPS job ID for every print.

## Verification and rollout

1. Unit-test validation, queue/template isolation, zero fallback, clipping
   rejection, and render translation.
2. Feature-test permission boundaries, persistence/reset, one-job semantics,
   asset/component parity, audit logging, and unchanged ordinary downloads.
3. Rehearse on the development environment without a physical job.
4. Identify the exact photographed queue/roll before live calibration.
5. Confirm CUPS is job-free, print one labelled calibration grid, record the
   job ID and photographed result, adjust once, then print one final QR label.
6. Repeat only for each distinct queue/stock/template combination that staff
   will use. CUPS success is not physical acceptance.

## Open physical evidence

The supplied photograph was correlated by asset creation time to production
job `dymo330-133`; it is the 330, not a Twin side. A one-off adjusted render was
submitted as `dymo330-134`. Side-by-side owner review rejected it: the content
looked smaller rather than translated. Those temporary values are not a
production default. A future calibration must preserve the accepted QR/text
size and translate the complete rendered group. The 400 job 107 physical result
and the earlier missing Twin-side observation remain separate open checks in
the standalone print-node handoff.
