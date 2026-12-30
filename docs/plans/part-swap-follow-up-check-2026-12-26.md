# Follow-Up Check For A Swapped Part

Date: 2026-12-26

Status: agreed with the owner on 2026-12-26 and built on 2026-12-28 and 29, not
released. The owner saw the screens on 2026-12-30 and agreed. The two
[choices made while building](#choices-made-while-building) that needed an answer were
settled that day too. How it works now is in
[Which Finished Checks Still Count](../workflow-migration-upgrade.md#which-finished-checks-still-count).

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
5. "Geslaagd" opens the next workflow. With "Mislukt" the device stays not ready, and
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

## Choices Made While Building

The table above does not settle these. They follow its rule.

The owner answered two on 2026-12-30. Both stay as built:

- An optional step that is added to a workflow: lists that are finished do not get
  it, the same as a required step. This may still change after the owner has tested it.
- A component that was placed before its workflow started keeps the condition
  "Unknown" after its check passes there, as in production. Only a component from a
  swap becomes "Good".

Also on 2026-12-30 the owner asked what the list does after several swaps, and to keep
every replacement on one line:

- There is never more than one open check. What is swapped while it is open joins it, and
  what already passed stays passed. A check that passed stays in the list, at the point
  where the device was then, and the next swap gets its own.
- Below the name stands only the date. Swaps on one day share one line; otherwise every
  component has a line that fits on a phone. The time is in the component history.

The others, not confirmed one by one:

- A workflow is done from the first time all its required steps passed. Correcting
  one answer later opens only that step.
- A list that is complete but has a failure is not done. A component that is replaced
  there gets a new line in that list, also when someone marks it "Mislukt"
  afterwards. A step that is added to the workflow is asked there too.
- Only required steps cause a check. Optional steps of the same component are in it
  as optional. A step that is in several finished workflows is asked once, of someone
  who may do the strictest one that requires it. An optional step from a workflow that
  asks for more rights is left out. When a second swap adds a required step for a
  supervisor, the whole check is for a supervisor and says so.
- The catalogue knows nothing about a "Custom Component". When a checked component
  went out and no known one came in, it counts as the possible replacement: the check
  names it and can be done, also when it was registered before the old one was taken
  out. After it passed as the battery it is not named as the replacement of a display
  that is taken out later. One that is placed afterwards, such as a charger, opens
  nothing again.
- One new component can replace several: a complete lid gets the steps of the display,
  the webcam and the microphone, and becomes "Good" when all of them passed.
- A component that the catalogue does know is never named for something else: a touchpad
  does not replace a keyboard.
- What is built into a component is checked with it, and so is a kind of component
  that the device did not have before.
- One of two memory modules taken out is not "missing": the rest can be checked. A
  component that the model number does not list, or that was taken out of another
  component, is missing like any other.
- As in production, a step that nobody answered yet leaves a list that is not finished
  when its component is taken out, or replaced by a "Custom Component".
- Answers about a component that was replaced can't be changed any more. On a page
  that was open during the swap, changing one is refused with the advice to reload.
- A component that passed an earlier check does not have to be checked again when it
  comes back.
- A check that passed stays in the list until its workflows are started again. A
  supervisor who starts the workflow again makes an open check disappear. A check
  that is deleted has to be done again.
- Checks from workflows that do not count for sale do not block the sale.
- A sold device is not asked for changed specifications or added steps. A component
  that was swapped before the sale still shows its open check.
- "Good" is only set when the condition was "Unknown", and undone when the answer is
  changed back. A condition that someone chose stays. When a check can be about two
  "Custom Components", both stay "Unknown".
- When the same component goes back in, an open check that nobody filled in is
  cleaned up within a minute. Notes and photos are never removed.

## Done When

- Every row above was played with six workflows in a row, as refurbisher and as
  supervisor, at phone size. No swap, changed specification or added step changes a
  finished check or workflow.
- The owner has seen the screens for each role.
- The full suite and the browser tests pass, and the release rehearsal is repeated
  when the database changes.
- In the copy of the production database: the steps are linked to their part or
  specification, and it is known which workflows wait for each other. Looked at on
  2026-12-30: two keyboards are not linked yet, and Pre-Sale Check waits for nothing.
  Both are settings to change right after the release, see "What production's data
  shows" in the release document.
- Updated: `docs/fork-notes.md`, "Which Finished Checks Still Count" in
  `docs/workflow-migration-upgrade.md`, the release document, and new versions of
  the user guides WF-01, CMP-01, CMP-02 and CMP-04.
