<?php

namespace Tests\Feature\Assets;

use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentDefinitionAttribute;
use App\Models\ComponentInstance;
use App\Models\ModelNumber;
use App\Models\ModelNumberAttribute;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Services\LegacyWorkflowAttestationService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PlaysWorkflowsInARow;
use Tests\TestCase;

/**
 * What was done stays done; a component that is replaced afterwards gets a check
 * of its own at the point where the device is now.
 */
class PostSwapComponentCheckTest extends TestCase
{
    use PlaysWorkflowsInARow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkflows();
    }

    // The agreed flow -------------------------------------------------------

    public function test_a_swapped_battery_gets_its_own_step_where_the_device_is_now(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $before = $this->recordedWork($runs);
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());

        // The message after placing it leads straight to the check.
        $this->place($battery)->assertSessionHas('component_check', [
            'asset_id' => $this->asset->id,
            'run_id' => null,
        ]);

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Post-Swap Component Check: Batterij: not_started',
            'Pre-Sale Check: not_started, waits for Post-Swap Component Check: Batterij',
            'Shipping Laptop: not_started, waits for Pre-Sale Check',
        ], $this->listOnScreen());
        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertNotReadyFor(['Post-Swap Component Check: Batterij'], ['Pre-Sale Check']);

        // Nobody has to go back, and nobody can go on without it.
        $this->tryToStart('presale')->assertSessionHasErrors('workflow_profile_id');

        $check = $this->startCheck();
        $this->assertSame(['Batterij'], $this->linesIn($check));
        $this->openList($check)
            ->assertOk()
            ->assertSee('Post-Swap Component Check: Batterij')
            ->assertDontSee('Toetsenbord');

        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Post-Swap Component Check: Batterij: completed_successfully',
            'Pre-Sale Check: not_started',
            'Shipping Laptop: not_started, waits for Pre-Sale Check',
        ], $this->listOnScreen());
        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);

        $this->finishWorkflow($this->workflows['presale']);
        $this->finishWorkflow($this->workflows['shipping']);
        $this->assertListSaysReady(true);
        $this->assertSame([], $this->changeStatus(Statuslabel::LIFECYCLE_READY_FOR_SALE, $this->supervisor));
        // The check stays where it was done, between Cleaning and Pre-Sale Check.
        $this->assertSame(
            'Post-Swap Component Check: Batterij: completed_successfully',
            $this->listOnScreen()[4]
        );
    }

    public function test_the_same_swap_after_all_work_is_done_changes_nothing_that_was_done(): void
    {
        $runs = $this->finishUpTo('shipping');
        $before = $this->recordedWork($runs);
        $this->assertListSaysReady(true);

        $this->swapOriginal('battery');

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Pre-Sale Check: completed_successfully',
            'Shipping Laptop: completed_successfully',
            'Post-Swap Component Check: Batterij: not_started',
        ], $this->listOnScreen());
        $this->assertNotReadyFor(['Post-Swap Component Check: Batterij']);

        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);

        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertListSaysReady(true);
        $this->assertSame([], $this->changeStatus(Statuslabel::LIFECYCLE_READY_FOR_SALE, $this->supervisor));
    }

    public function test_the_answer_about_the_old_component_stays_with_a_note(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $line = $this->lineOf($runs['diagnostics'], $this->steps['battery']);
        $this->saveLine($runs['diagnostics'], $line, ['note' => 'Accu op 81 procent'])->assertOk();
        $this->swapOriginal('battery');

        $this->openList($runs['diagnostics'])
            ->assertOk()
            ->assertSee('Accu op 81 procent')
            ->assertSee(trans('tests.line_component_replaced', ['date' => $this->movedAt()]))
            ->assertViewHas('progress', fn (array $progress): bool => $progress['remaining'] === 0);
        $this->get(route('test-runs.index', $this->asset))
            ->assertOk()
            ->assertSee('Accu op 81 procent')
            ->assertSee(trans('tests.line_component_replaced', ['date' => $this->movedAt()]));

        // It is about a component that is gone, so it can't be changed any more.
        $this->saveLine($runs['diagnostics'], $line, ['status' => TestResult::STATUS_FAIL])
            ->assertStatus(409)
            ->assertJsonPath('message', trans('tests.line_locked'));
        $this->actingAs($this->refurbisher)
            ->put(route('test-results.update', [$this->asset, $runs['diagnostics']]), [
                'status' => [$line->id => TestResult::STATUS_FAIL],
                'note' => [$line->id => 'Overschreven'],
            ])
            ->assertRedirect();
        $this->assertSame(TestResult::STATUS_PASS, $line->fresh()->status);
        $this->assertSame('Accu op 81 procent', $line->fresh()->note);
    }

    public function test_a_component_that_is_not_good_keeps_the_device_back_until_the_next_one_passes(): void
    {
        $this->finishUpTo('cleaning');
        $first = $this->swapOriginal('battery');
        $check = $this->startCheck();
        $failed = $check->results()->sole();

        $this->answerStep($check, 'Batterij', TestResult::STATUS_FAIL);

        $this->assertSame(
            'Post-Swap Component Check: Batterij: completed_with_issues',
            $this->listOnScreen()[4]
        );
        $this->assertNotReadyFor(['Post-Swap Component Check: Batterij'], ['Pre-Sale Check']);
        $this->tryToStart('presale')->assertSessionHasErrors('workflow_profile_id');

        // The next battery gets a new line in the same check.
        $this->takeOut($first);
        $second = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($second)->assertSessionHas('component_check', [
            'asset_id' => $this->asset->id,
            'run_id' => null,
        ]);
        $this->assertTrue($check->is($this->startCheck()));
        $this->assertSame(['Batterij', 'Batterij'], $this->linesIn($check));
        $this->assertNotNull($failed->fresh()->replaced_at);
        $this->assertSame(TestResult::STATUS_FAIL, $failed->fresh()->status);

        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertSame(
            'Post-Swap Component Check: Batterij: completed_successfully',
            $this->listOnScreen()[4]
        );
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $second->fresh()->condition_code);
        $this->finishWorkflow($this->workflows['presale']);
        $this->assertListSaysReady(true);
    }

    // Other moments ---------------------------------------------------------

    public function test_a_component_that_fails_halfway_its_workflow_gets_a_new_line_in_the_same_list(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_PASS);
        $failed = $this->lineOf($run, $this->steps['battery']);

        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($battery)->assertSessionHas('component_check', [
            'asset_id' => $this->asset->id,
            'run_id' => $run->id,
        ]);

        $this->assertNull($this->overview()['open_check']);
        $this->openList($run)
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['total'] === 4
                && $progress['remaining'] === 3
                && $progress['failures'] === 0);
        $this->assertNotNull($failed->fresh()->replaced_at);
        $this->assertSame(TestResult::STATUS_FAIL, $failed->fresh()->status);
        $this->assertFalse($failed->is($this->lineOf($run, $this->steps['battery'])));

        foreach (['battery', 'display', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }

        $this->assertNotNull($run->fresh()->finished_at);
        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(0, TestRun::query()->componentChecks()->count());
    }

    public function test_a_component_that_failed_in_a_filled_in_list_is_replaced_in_that_list(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        foreach (['display', 'keyboard', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->assertSame('Standard Diagnostics: completed_with_issues', $this->listOnScreen()[2]);

        $this->takeOriginalOut($this->originals['battery']);
        $this->place($this->newComponent($this->categories['battery']))
            ->assertSessionHas('component_check.run_id', $run->id);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Standard Diagnostics: in_progress', $this->listOnScreen()[2]);
        $this->openList($run)->assertOk();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
        $this->assertSame('Cleaning: not_started', $this->listOnScreen()[3]);
    }

    public function test_a_component_that_is_put_back_and_passes_after_all_finishes_its_check(): void
    {
        $this->finishUpTo('cleaning');
        $first = $this->swapOriginal('battery');
        $check = $this->startCheck();
        $line = $check->results()->sole();
        $this->answerLine($check, $line, TestResult::STATUS_FAIL);

        foreach ([null, TestResult::STATUS_FAIL] as $answerAboutTheOther) {
            $this->takeOut($first);
            $other = $this->placeNew($this->categories['battery']);
            $this->openList($check)->assertOk();
            if ($answerAboutTheOther) {
                $this->answerStep($check, 'Batterij', $answerAboutTheOther);
            }
            $this->takeOut($other);
            $this->place($first);
            $this->assertSame(
                'Post-Swap Component Check: Batterij: completed_with_issues',
                $this->listOnScreen()[4]
            );

            // It only sat loose.
            $this->answerLine($check, $line, TestResult::STATUS_PASS);

            $this->assertNull($line->fresh()->replaced_at);
            $this->assertNotNull($check->fresh()->finished_at);
            $this->assertSame(
                'Post-Swap Component Check: Batterij: completed_successfully',
                $this->listOnScreen()[4]
            );
            // The answer can still be corrected.
            $this->answerLine($check, $line, TestResult::STATUS_FAIL);
        }
    }

    public function test_a_later_workflow_that_is_under_way_can_go_on(): void
    {
        $this->finishUpTo('cleaning');
        $presale = $this->startWorkflow($this->workflows['presale']);
        $this->answer($presale, $this->steps['sticker'], TestResult::STATUS_PASS);
        $this->swapOriginal('battery');

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Post-Swap Component Check: Batterij: not_started',
            'Pre-Sale Check: in_progress',
            'Shipping Laptop: not_started, waits for Pre-Sale Check',
        ], $this->listOnScreen());

        $this->answer($presale, $this->steps['final'], TestResult::STATUS_PASS);

        // Whatever comes after it still waits for the check.
        $this->assertSame(
            'Shipping Laptop: not_started, waits for Post-Swap Component Check: Batterij',
            collect($this->listOnScreen())->last()
        );
        $this->tryToStart('shipping')->assertSessionHasErrors('workflow_profile_id');
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame('Shipping Laptop: not_started', collect($this->listOnScreen())->last());
        $this->assertListSaysReady(true);
    }

    public function test_two_swapped_components_share_one_check(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $this->swapOriginal('display');

        $this->assertSame(
            'Post-Swap Component Check: Batterij, Scherm: not_started',
            $this->listOnScreen()[4]
        );
        // Both on one day: the title names them, so one line says it.
        $this->assertSame(
            [trans('tests.component_check_replaced', ['date' => $this->movedOn()])],
            $this->overview()['open_check']['details']->all()
        );

        $check = $this->startCheck();
        $this->assertSame(['Batterij', 'Scherm'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(
            'Post-Swap Component Check: Batterij, Scherm: in_progress',
            $this->listOnScreen()[4]
        );
        $this->assertSame(
            ['Scherm: ' . trans('tests.component_check_step_replaced', ['date' => $this->movedOn()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->assertNotReadyFor(['Post-Swap Component Check: Scherm'], ['Pre-Sale Check']);
        $this->answerStep($check, 'Scherm', TestResult::STATUS_PASS);
        $this->assertSame(
            'Post-Swap Component Check: Batterij, Scherm: completed_successfully',
            $this->listOnScreen()[4]
        );
        $this->assertSame(1, TestRun::query()->componentChecks()->count());
    }

    public function test_swaps_on_different_days_have_a_short_line_each(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $firstDay = $this->movedOn();
        $this->travel(1)->days();
        $this->takeOriginalOut($this->originals['display']);
        $secondDay = $this->movedOn();
        $battery = 'Batterij: ' . trans('tests.component_check_step_replaced', ['date' => $firstDay]);

        $this->assertNotSame($firstDay, $secondDay);
        $this->assertSame(
            [$battery, 'Scherm: ' . trans('tests.component_check_step_missing', ['date' => $secondDay])],
            $this->overview()['open_check']['details']->all()
        );

        $this->placeNew($this->categories['display']);

        $this->assertSame(
            [$battery, 'Scherm: ' . trans('tests.component_check_step_replaced', ['date' => $secondDay])],
            $this->overview()['open_check']['details']->all()
        );
    }

    public function test_a_second_swap_while_the_check_is_under_way_joins_it(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $check = $this->startCheck();
        $this->swapOriginal('display');

        $this->openList($check)->assertOk()->assertSee('Post-Swap Component Check: Batterij, Scherm');
        $this->assertSame(['Batterij', 'Scherm'], $this->linesIn($check));
        $this->assertSame('Post-Swap Component Check: Batterij, Scherm', $check->fresh()->display_name);
    }

    public function test_a_component_that_is_out_leaves_the_work_done_and_says_that_it_is_missing(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $before = $this->recordedWork($runs);
        $this->takeOriginalOut($this->originals['battery']);

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Post-Swap Component Check: Batterij: not_started',
            'Pre-Sale Check: not_started, waits for Post-Swap Component Check: Batterij',
            'Shipping Laptop: not_started, waits for Pre-Sale Check',
        ], $this->listOnScreen());
        $missing = trans('tests.component_check_missing', ['date' => $this->movedOn()]);
        $this->assertSame([$missing], $this->overview()['open_check']['details']->all());
        $this->assertNotReadyFor(
            [trans('tests.component_missing_label', ['check' => 'Post-Swap Component Check: Batterij'])],
            ['Pre-Sale Check']
        );

        // There is nothing to fill in yet, so there is no Start button either.
        $this->devicePage($this->refurbisher)
            ->assertSee($missing)
            ->assertDontSee(route('test-runs.component-check', $this->asset), false);
        $this->actingAs($this->refurbisher)
            ->followingRedirects()
            ->post(route('test-runs.component-check', $this->asset))
            ->assertOk()
            ->assertSee(trans('tests.component_check_place_first'));
        $this->assertSame(0, TestRun::query()->componentChecks()->count());

        $this->placeNew($this->categories['battery']);
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[5]);
    }

    public function test_the_check_disappears_when_the_same_component_goes_back_in(): void
    {
        $this->finishUpTo('cleaning');
        $battery = $this->takeOriginalOut($this->originals['battery']);
        $this->assertNotNull($this->overview()['open_check']);

        $this->place($battery)->assertSessionMissing('component_check.asset_id');

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[4]);
        // Someone still has the old page open.
        $this->actingAs($this->refurbisher)
            ->followingRedirects()
            ->post(route('test-runs.component-check', $this->asset))
            ->assertOk()
            ->assertSee(trans('tests.component_check_not_needed'));
    }

    public function test_a_check_that_was_only_started_goes_away_when_the_same_component_is_back(): void
    {
        $this->finishUpTo('presale');
        $original = $this->takeOriginalOut($this->originals['battery']);
        $other = $this->placeNew($this->categories['battery']);
        $check = $this->startCheck();
        $this->takeOut($other);
        $this->place($original);

        $this->assertNull($this->overview()['open_check']);
        $this->refreshList();

        $this->assertModelMissing($check);
        $this->assertListSaysReady(true);
        $this->openList($check)->assertNotFound();
    }

    public function test_opening_a_check_that_is_no_longer_needed_leads_back_to_the_device(): void
    {
        $this->finishUpTo('cleaning');
        $original = $this->takeOriginalOut($this->originals['battery']);
        $other = $this->placeNew($this->categories['battery']);
        $check = $this->startCheck();
        $this->takeOut($other);
        $this->place($original);

        $this->openList($check)
            ->assertRedirect(route('hardware.show', $this->asset).'#tests')
            ->assertSessionHas('info', trans('tests.component_check_not_needed'));
        $this->assertModelMissing($check);
    }

    public function test_a_check_passes_without_a_component_that_failed_and_left_again(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $original = $this->takeOriginalOut($this->originals['display']);
        $other = $this->placeNew($this->categories['display']);
        $check = $this->startCheck();
        $this->answerStep($check, 'Scherm', TestResult::STATUS_FAIL);
        $this->takeOut($other);
        $this->place($original);
        $replacedAt = $this->movedAt();

        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertSame(
            'Post-Swap Component Check: Batterij: completed_successfully',
            $this->listOnScreen()[4]
        );
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[5]);
        // What was found out about that display stays readable.
        $this->openList($check)
            ->assertOk()
            ->assertSee(trans('tests.line_component_replaced', ['date' => $replacedAt]));
    }

    public function test_notes_of_a_check_that_is_no_longer_needed_are_kept(): void
    {
        $this->finishUpTo('presale');
        $original = $this->takeOriginalOut($this->originals['battery']);
        $other = $this->placeNew($this->categories['battery']);
        $check = $this->startCheck();
        $line = $check->results()->sole();
        $this->saveLine($check, $line, ['note' => 'Zit los'])->assertOk();
        $this->takeOut($other);
        $this->place($original);
        $this->refreshList();

        $this->assertSame('Zit los', $line->fresh()->note);
        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);
        $this->actingAs($this->refurbisher)
            ->get(route('test-runs.index', $this->asset))
            ->assertOk()
            ->assertSee('Zit los');
    }

    public function test_a_changed_specification_asks_only_for_the_step_about_it(): void
    {
        $runs = $this->finishUpTo('presale');
        $before = $this->recordedWork($runs);
        ModelNumberAttribute::query()
            ->where('attribute_definition_id', $this->storage->id)
            ->sole()
            ->update(['value' => '1 TB']);

        $check = $this->overview()['open_check'];
        $this->assertSame('Post-Swap Component Check: Opslag', $check['title']);
        $this->assertSame(
            [trans('tests.component_check_value', ['before' => '512 GB', 'after' => '1 TB'])],
            $check['details']->all()
        );
        $this->assertNotReadyFor(['Post-Swap Component Check: Opslag']);

        $run = $this->startCheck();
        $this->assertSame(['Opslag'], $this->linesIn($run));
        $this->assertSame('1 TB', $run->results()->sole()->expected_value);
        $this->answerStep($run, 'Opslag', TestResult::STATUS_PASS);

        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertListSaysReady(true);
    }

    public function test_an_upgrade_names_the_component_and_the_new_value(): void
    {
        $this->finishUpTo('cleaning');
        $category = Category::factory()->forComponents()->create(['name' => 'Storage']);
        $drive = ComponentDefinition::factory()->create(['category_id' => $category->id]);
        ComponentDefinitionAttribute::create([
            'component_definition_id' => $drive->id,
            'attribute_definition_id' => $this->storage->id,
            'value' => '1 TB',
            'raw_value' => '1 TB',
            'resolves_to_spec' => true,
        ]);
        $this->place(ComponentInstance::factory()->inTray($this->refurbisher)->create([
            'component_definition_id' => $drive->id,
        ]))->assertSessionHas('component_check', ['asset_id' => $this->asset->id, 'run_id' => null]);

        $check = $this->overview()['open_check'];
        $this->assertSame('Post-Swap Component Check: Opslag', $check['title']);
        $this->assertCount(1, $check['details']);
        $this->assertStringContainsString(
            trans('tests.component_check_placed', ['date' => $this->movedOn()]),
            $check['details']->first()
        );
    }

    public function test_a_step_that_is_added_later_is_only_for_devices_that_were_not_there_yet(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $before = $this->recordedWork($runs);
        $this->travel(5)->minutes();

        $this->addStep($this->workflows['diagnostics'], 'Webcam');
        $this->addStep($this->workflows['cleaning'], 'Toetsen glanzen', [], false);
        $this->addStep($this->workflows['presale'], 'Garantiekaart');

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[4]);
        $this->assertSame($before, $this->recordedWork($runs));
        $presale = $this->startWorkflow($this->workflows['presale']);
        $this->assertSame(['Sticker', 'Eindcontrole', 'Garantiekaart'], $this->linesIn($presale));
    }

    public function test_another_model_number_needs_all_workflows_again_by_a_supervisor(): void
    {
        $this->finishUpTo('cleaning');
        $asset = $this->asset->fresh();
        $asset->model_number_id = ModelNumber::factory()->create(['model_id' => $asset->model_id])->id;
        $asset->save();

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Laptop wipen: stale', $this->listOnScreen()[0]);
        $this->assertStringStartsWith('Cleaning: stale', $this->listOnScreen()[3]);
        $this->tryToStart('wipe')->assertSessionHasErrors('workflow_profile_id');
        $this->actingAs($this->supervisor)
            ->post(route('test-runs.store', $this->asset), [
                'workflow_profile_id' => $this->workflows['wipe']->id,
                'confirm_workflow_override' => '1',
                'workflow_override_reason' => 'Ander modelnummer',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('Laptop wipen: in_progress', $this->listOnScreen()[0]);
    }

    public function test_a_swap_after_a_passed_check_starts_a_new_one(): void
    {
        $this->finishUpTo('cleaning');
        $first = $this->swapOriginal('battery');
        $passed = $this->startCheck();
        $this->answerStep($passed, 'Batterij', TestResult::STATUS_PASS);
        $this->finishWorkflow($this->workflows['presale']);
        $this->assertListSaysReady(true);

        $this->takeOut($first);
        $this->placeNew($this->categories['battery']);

        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: completed_successfully',
            'Cleaning: completed_successfully',
            'Post-Swap Component Check: Batterij: completed_successfully',
            'Pre-Sale Check: completed_successfully',
            'Post-Swap Component Check: Batterij: not_started',
            'Shipping Laptop: not_started, waits for Post-Swap Component Check: Batterij',
        ], $this->listOnScreen());
        // The answer in the first check is about a battery that is gone.
        $this->saveLine($passed, $passed->results()->sole(), ['status' => TestResult::STATUS_FAIL])->assertStatus(409);

        $second = $this->startCheck();
        $this->assertFalse($second->is($passed));
        $this->answerStep($second, 'Batterij', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
        $this->assertSame('Shipping Laptop: not_started', collect($this->listOnScreen())->last());
    }

    public function test_a_component_that_passed_an_earlier_check_does_not_have_to_be_checked_again(): void
    {
        $this->finishUpTo('presale');
        $first = $this->swapOriginal('battery');
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->takeOut($first);
        $second = $this->placeNew($this->categories['battery']);
        $this->assertNotNull($this->overview()['open_check']);

        $this->takeOut($second);
        $this->place($first);

        $this->assertNull($this->overview()['open_check']);
        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    // Work from before ----------------------------------------------------------

    public function test_accepted_earlier_work_stays_accepted_and_only_the_new_component_is_checked(): void
    {
        DB::transaction(fn () => app(LegacyWorkflowAttestationService::class)->createForNewAssetProfiles(
            $this->asset,
            collect($this->workflows)->pluck('id')->all(),
            'Op papier getest',
            null,
            $this->supervisor
        ));
        $this->assertListSaysReady(true);

        $this->swapOriginal('battery');

        $this->assertSame([
            'Laptop wipen: completed_with_legacy_evidence',
            'Windows installeren en updaten: completed_with_legacy_evidence',
            'Standard Diagnostics: completed_with_legacy_evidence',
            'Cleaning: completed_with_legacy_evidence',
            'Pre-Sale Check: completed_with_legacy_evidence',
            'Shipping Laptop: completed_with_legacy_evidence',
            'Post-Swap Component Check: Batterij: not_started',
        ], $this->listOnScreen());
        $this->actingAs($this->supervisor)
            ->get(route('test-runs.index', $this->asset))
            ->assertOk()
            ->assertSee(trans('tests.line_component_replaced', ['date' => $this->movedAt()]));

        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
        $this->assertStringContainsString('completed_with_legacy_evidence', $this->listOnScreen()[2]);
    }

    public function test_work_that_was_finished_before_this_update_is_treated_the_same(): void
    {
        $runs = $this->finishUpTo('presale');
        DB::table('workflow_runs')->update(['finished_steps' => null, 'passed_at' => null]);
        DB::table('workflow_results')->update(['component_snapshot' => null, 'stand_in_components' => null]);

        (require database_path('migrations/2026_12_28_120000_add_post_swap_component_checks.php'))->up();

        foreach ($runs as $run) {
            $this->assertNotNull($run->fresh()->passed_at);
            $this->assertTrue($run->fresh()->passed_at->equalTo($run->fresh()->finished_at));
            $this->assertCount($run->results()->count(), $run->fresh()->finished_steps);
        }

        $before = $this->recordedWork($runs);
        $this->addStep($this->workflows['diagnostics'], 'Webcam');
        $this->swapOriginal('battery');
        $this->assertSame('Post-Swap Component Check: Batterij', $this->overview()['open_check']['title']);
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertListSaysReady(true);
    }

    public function test_what_the_previous_version_finished_in_between_is_treated_the_same(): void
    {
        $runs = $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->swapOriginal('battery');
        $this->openList($run)->assertOk();
        foreach (['Batterij', 'Scherm', 'Opslag', 'Toetsenbord'] as $step) {
            $this->answerStep($run, $step, TestResult::STATUS_PASS);
        }
        $before = $this->recordedWork([...$runs, $run]);
        // The previous version knows neither of these when it finishes a list.
        DB::table('workflow_runs')->where('id', $run->id)->update(['finished_steps' => null, 'passed_at' => null]);

        (require database_path('migrations/2026_12_28_120000_add_post_swap_component_checks.php'))->up();

        $this->assertSame($before, $this->recordedWork([...$runs, $run]));
        $this->assertNotNull($run->fresh()->passed_at);
        $this->swapOriginal('display');
        $this->assertSame('Post-Swap Component Check: Scherm', $this->overview()['open_check']['title']);
        $this->assertSame($before, $this->recordedWork([...$runs, $run]));
    }

    public function test_a_list_with_a_failure_from_before_this_update_did_not_pass(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        foreach (['battery', 'display', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_FAIL);
        DB::table('workflow_runs')->update(['finished_steps' => null, 'passed_at' => null]);

        (require database_path('migrations/2026_12_28_120000_add_post_swap_component_checks.php'))->up();

        $this->assertNull($run->fresh()->passed_at);
        $this->assertNull($run->fresh()->finished_steps);
    }

    public function test_a_list_that_an_older_version_called_finished_too_early_still_gets_a_new_step(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        // That version set the time with the first answer.
        DB::table('workflow_runs')->where('id', $run->id)->update(['finished_at' => now()]);

        (require database_path('migrations/2026_12_28_120000_add_post_swap_component_checks.php'))->up();
        $this->addStep($this->workflows['diagnostics'], 'Webcam');

        $this->assertSame('Standard Diagnostics: in_progress', $this->listOnScreen()[2]);
        $this->openList($run)->assertOk()->assertSee('Webcam');
    }

    // Devices that left ----------------------------------------------------------

    public function test_a_check_that_was_open_when_the_device_was_sold_stays_visible(): void
    {
        $this->finishUpTo('presale');
        $this->swapOriginal('battery');
        $this->changeStatus(Statuslabel::LIFECYCLE_SOLD, $this->supervisor);

        $this->refreshList();
        $this->assertListSaysReady(false);
        $this->assertSame('Post-Swap Component Check: Batterij', $this->overview()['open_check']['title']);

        // Back in the workshop it is simply done. Only an Admin can take a device out of Sold.
        $this->changeStatus(Statuslabel::LIFECYCLE_RETURNED);
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
    }

    public function test_a_step_that_is_added_later_does_not_reopen_a_list_of_a_sold_device(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        foreach (['battery', 'display', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }
        $this->answer($run, $this->steps['keyboard'], TestResult::STATUS_FAIL);
        $this->changeStatus(Statuslabel::LIFECYCLE_SOLD, $this->supervisor);

        $this->addStep($this->workflows['diagnostics'], 'Luidspreker');
        $this->assertSame('Standard Diagnostics: completed_with_issues', $this->listOnScreen()[2]);

        // Back in the workshop the list follows its workflow again.
        $this->changeStatus(Statuslabel::LIFECYCLE_RETURNED);
        $this->assertSame('Standard Diagnostics: in_progress', $this->listOnScreen()[2]);
    }
}
