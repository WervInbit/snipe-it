# Follow-Up Check For A Swapped Part

Date: 2026-12-26

Status: agreed with the owner on 2026-12-26, not built. The owner parked it the
same day because other services go first; start when the owner picks it up again.

This branch must not be released before this is built. Commit `9c8ac0878` still
opens finished checks again after a part swap, and the owner rejected that.

## The Rule

What was done stays done. A new part gets its own new step, at the point where the
device is now, so nobody has to go back to an earlier workflow.

On screen the step is called "Post-Swap Component Check", followed by the part. The
owner named this and "Post-Repair" on 2026-12-26; this one also fits an upgrade,
where nothing was broken. "Nacontrole" and "Component Check" were rejected. When
only a specification changed, the line under the name says what changed.

## The Flow

1. Someone takes the part out and places a new one, the same way as today.
2. The message after placing it gets a button to check the new part straight away.
3. The follow-up check appears in the workflow list, after the last finished
   workflow. It holds only the steps that belong to that part.
4. Workflows that have not started wait for it, when they are set to wait for each
   other. The device is not ready for sale until it is done.
5. "Goed" opens the next workflow. With "Niet goed" the device stays not ready, and
   the next part gets a new line.
6. The result of the old part stays in its workflow, with a note that this part was
   replaced.

The list right after a battery was swapped:

| Step | Shows |
| --- | --- |
| 1 Laptop wipen | done |
| 2 Windows installeren en updaten | done |
| 3 Standard Diagnostics | done |
| 4 Cleaning | done |
| Post-Swap Component Check: Batterij | when it was replaced, and Start |
| 5 Pre-Sale Check | waits for the follow-up check |
| 6 Shipping Laptop | waits for Pre-Sale Check |

## Who Notices What

- Refurbisher: does the swap and the check without a supervisor, when they may do
  the workflow the step comes from.
- Supervisor: the sale window names the open follow-up check instead of saying that
  a whole workflow is missing. Selling anyway with a reason stays possible.
- Admin: a step must be linked to its part or to the specification that part
  determines. Without that link nothing appears after a swap.

## Other Moments

| Moment | Agreed |
| --- | --- |
| The part fails halfway its workflow and is replaced | The old answer stays, marked as replaced. The new part gets a line in the same list |
| A later workflow is already under way | It can go on, with the follow-up check above it |
| Two parts are swapped | One follow-up check with both parts |
| The part is out and there is no new one yet | Everything stays done. The follow-up check says that the part is missing, and the device is not ready |
| The same part goes back in | The follow-up check disappears |
| A specification changes after its check | A follow-up check with only that check |
| A required step is added to a workflow | Only devices that have not finished that workflow get the step |
| Another model number | All workflows again, started by a supervisor, as in production (V1-05) |

When a follow-up check passes, the condition of the new part becomes "Good". Today
the sale window keeps warning about a part that was registered as "Unknown", also
after its check passed.

## Ask The Owner First

The owner wants to know every flow before it is built. Not discussed yet:

- an optional step that is added to a workflow. On this branch it also appears in
  lists that are already finished, as an open optional check. The workflow stays
  finished.

## What To Build On

- `WorkflowItemEvidenceService::forProfile()` opens finished checks again
  (`REOPENED_SOURCES`). That goes, together with the "Opnieuw controleren" texts on
  the device page, the Tests page and the checklist.
- `WorkflowCheckValidity` already knows which steps a moved part or a changed
  specification concerns, also for accepted work from before Snipe-IT. Use it to
  fill the follow-up check.
- Keep from the same commit: editing a step or a part's condition cancels nothing,
  and answers for one device are saved one after the other.
- Every screen and the API place a part through
  `ComponentLifecycleService::installIntoAsset()`. After placing one you land on the
  device page; after taking out an original part, on the page of that part.
- `workflow_runs.workflow_profile_id` can be empty and a result keeps its own
  `workflow_profile_item_id`, so a follow-up check could be a run without a workflow.
- These have to know about an open follow-up check: the workflow list
  (`WorkflowProgressionService`), ready for sale (`WorkflowReadinessService`), the
  sale window, the stored state in the device list, and the message that all
  workflows are done.

## Done When

- Every row above was played with six workflows in a row, as refurbisher and as
  supervisor, at phone size. No swap, changed specification or added step changes a
  finished check or workflow.
- The owner has seen the screens for each role.
- The full suite and the browser tests pass, and the release rehearsal is repeated
  when the database changes.
- In the copy of the production database: the steps are linked to their part or
  specification, and it is known which workflows wait for each other.
- Updated: `docs/fork-notes.md`, "Which Finished Checks Still Count" in
  `docs/workflow-migration-upgrade.md`, the release document, and new versions of
  the user guides WF-01, CMP-01, CMP-02 and CMP-04.
