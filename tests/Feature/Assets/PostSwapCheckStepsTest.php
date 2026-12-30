<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\Category;
use App\Models\ComponentDefinition;
use App\Models\ComponentDefinitionSubcomponentTemplate;
use App\Models\ComponentInstance;
use App\Models\ComponentStorageLocation;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\TestResult;
use App\Models\TestRun;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PlaysWorkflowsInARow;
use Tests\TestCase;

/**
 * Which steps are asked again when a component is taken out or placed.
 */
class PostSwapCheckStepsTest extends TestCase
{
    use PlaysWorkflowsInARow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkflows();
    }

    // Which steps belong to a component --------------------------------------

    public function test_a_step_in_several_finished_workflows_is_asked_once(): void
    {
        $this->addExistingStep($this->workflows['presale'], $this->steps['battery']->item);
        $runs = $this->finishUpTo('presale');
        $before = $this->recordedWork($runs);
        $this->swapOriginal('battery');

        $check = $this->startCheck();
        $this->assertSame(['Batterij'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame($before, $this->recordedWork($runs));
        $this->assertListSaysReady(true);
    }

    public function test_a_step_of_a_workflow_that_is_not_started_yet_is_done_there(): void
    {
        $this->addExistingStep($this->workflows['presale'], $this->steps['battery']->item);
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);

        $presale = $this->finishWorkflow($this->workflows['presale']);

        $this->assertSame(['Sticker', 'Eindcontrole', 'Batterij'], $this->linesIn($presale));
        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);
    }

    public function test_an_optional_step_holds_nothing_up(): void
    {
        $this->steps['battery']->update(['is_required' => false]);
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[4]);
    }

    public function test_an_optional_step_comes_along_with_a_required_one(): void
    {
        $this->addComponentStep($this->workflows['diagnostics'], 'Accuklem', $this->categories['battery'], false);
        $this->finishUpTo('presale');
        $this->swapOriginal('battery');

        $check = $this->startCheck();
        $this->assertSame('Post-Swap Component Check: Batterij', $check->display_name);
        $this->assertSame(['Batterij', 'Accuklem'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);
        // The optional line can still be filled in afterwards.
        $this->openList($check)->assertOk()->assertSee('Accuklem');
        $this->answerStep($check, 'Accuklem', TestResult::STATUS_PASS);
    }

    public function test_a_component_that_nobody_linked_to_a_step_asks_for_nothing(): void
    {
        $this->finishUpTo('presale');
        $this->steps['battery']->item->componentCategories()->sync([]);
        $this->takeOriginalOut($this->originals['battery']);

        $this->place($this->newComponent($this->categories['battery']))
            ->assertSessionMissing('component_check.asset_id');

        $this->assertNull($this->overview()['open_check']);
        $this->refreshList();
        $this->assertListSaysReady(true);
    }

    public function test_a_component_the_device_did_not_have_before_is_checked_too(): void
    {
        $category = Category::factory()->forComponents()->create(['name' => 'Modem']);
        $this->addComponentStep($this->workflows['diagnostics'], 'Modem', $category);
        $runs = $this->finishUpTo('cleaning');
        $this->assertSame(['Batterij', 'Scherm', 'Toetsenbord', 'Opslag'], $this->linesIn($runs['diagnostics']));

        $this->placeNew($category);

        $this->assertSame(
            [trans('tests.component_check_placed', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $check = $this->startCheck();
        $this->assertSame(['Modem'], $this->linesIn($check));
        $this->answerStep($check, 'Modem', TestResult::STATUS_PASS);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[5]);
    }

    public function test_one_of_two_memory_modules_can_be_checked_without_a_new_one(): void
    {
        $category = $this->addOriginal('memory', 'Memory', 2);
        $this->addComponentStep($this->workflows['diagnostics'], 'Geheugen', $category);
        $this->finishUpTo('cleaning');

        $this->takeOriginalOut($this->originals['memory']);

        $check = $this->overview()['open_check'];
        $this->assertSame('Post-Swap Component Check: Geheugen', $check['title']);
        $this->assertTrue($check['can_be_done']);
        $this->assertSame(
            [trans('tests.component_check_removed', ['date' => $this->movedAt()])],
            $check['details']->all()
        );

        $this->placeNew($category);
        $this->assertSame(
            [trans('tests.component_check_replaced', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->answerStep($this->startCheck(), 'Geheugen', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_what_is_built_into_a_component_is_checked_with_it(): void
    {
        $webcams = Category::factory()->forComponents()->create(['name' => 'Webcam']);
        $this->addComponentStep($this->workflows['diagnostics'], 'Webcam', $webcams);
        $withWebcam = function (int $displayId) use ($webcams): void {
            ComponentDefinitionSubcomponentTemplate::factory()->create([
                'parent_component_definition_id' => $displayId,
                'child_component_definition_id' => ComponentDefinition::factory()
                    ->create(['category_id' => $webcams->id])->id,
            ]);
        };
        $withWebcam($this->originals['display']->component_definition_id);
        $this->finishUpTo('cleaning');

        $this->takeOriginalOut($this->originals['display']);
        $display = $this->newComponent($this->categories['display']);
        $withWebcam($display->component_definition_id);
        $this->place($display);

        $check = $this->startCheck();
        $this->assertSame(['Scherm', 'Webcam'], $this->linesIn($check));
        $this->assertSame('Post-Swap Component Check: Scherm, Webcam', $check->display_name);
    }

    public function test_the_same_step_in_a_later_workflow_under_way_is_done_there_as_well(): void
    {
        $presaleBattery = $this->addExistingStep($this->workflows['presale'], $this->steps['battery']->item);
        $this->finishUpTo('cleaning');
        $presale = $this->startWorkflow($this->workflows['presale']);
        $this->answer($presale, $presaleBattery, TestResult::STATUS_PASS);

        $this->swapOriginal('battery');

        // The finished workflow gets its check, the list under way a new line.
        $this->assertSame('Post-Swap Component Check: Batterij: not_started', $this->listOnScreen()[4]);
        $this->openList($presale)->assertOk();
        $this->assertSame(['Sticker', 'Eindcontrole', 'Batterij', 'Batterij'], $this->linesIn($presale));
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        foreach (['Sticker', 'Eindcontrole', 'Batterij'] as $step) {
            $this->answerStep($presale, $step, TestResult::STATUS_PASS);
        }

        $this->assertNull($this->overview()['open_check']);
        $this->assertListSaysReady(true);
    }

    public function test_a_component_that_turned_out_bad_afterwards_is_replaced_where_that_was_recorded(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $diagnostics = $runs['diagnostics'];
        // Someone corrects the finished list: this battery is not good after all.
        $this->answer($diagnostics, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->assertSame('Standard Diagnostics: completed_with_issues', $this->listOnScreen()[2]);

        $this->takeOriginalOut($this->originals['battery']);
        $this->place($this->newComponent($this->categories['battery']))->assertSessionHas('component_check', [
            'asset_id' => $this->asset->id,
            'run_id' => $diagnostics->id,
        ]);

        $this->assertNull($this->overview()['open_check']);
        $this->openList($diagnostics)
            ->assertOk()
            ->assertViewHas('progress', fn (array $progress): bool => $progress['remaining'] === 1);
        $this->answer($diagnostics, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[4]);
    }

    public function test_a_workflow_that_is_done_again_needs_no_check_of_its_own(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->swapOriginal('display');
        $this->assertCount(2, $this->overview()['component_checks']);

        $this->travel(1)->minutes();
        $this->actingAs($this->supervisor)
            ->post(route('test-runs.store', $this->asset), [
                'workflow_profile_id' => $this->workflows['diagnostics']->id,
                'confirm_workflow_override' => '1',
                'workflow_override_reason' => 'Alles opnieuw',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // The new list is about everything that is in the device now.
        $this->assertSame([
            'Laptop wipen: completed_successfully',
            'Windows installeren en updaten: completed_successfully',
            'Standard Diagnostics: in_progress',
            'Cleaning: completed_successfully',
            'Pre-Sale Check: not_started, waits for Cleaning',
            'Shipping Laptop: not_started, waits for Pre-Sale Check',
        ], $this->listOnScreen());
        // The check that was done stays readable among the recorded work.
        $this->assertSame(1, TestRun::query()->componentChecks()->count());
    }

    public function test_a_check_that_a_supervisor_deletes_has_to_be_done_again(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->actingAs($this->refurbisher)
            ->delete(route('test-runs.destroy', [$this->asset, $check]))
            ->assertForbidden();
        $this->actingAs($this->supervisor)
            ->delete(route('test-runs.destroy', [$this->asset, $check]))
            ->assertRedirect();

        $this->assertModelMissing($check);
        $this->assertSame('Post-Swap Component Check: Batterij: not_started', $this->listOnScreen()[4]);
    }

    public function test_a_workflow_that_does_not_count_for_sale_only_holds_up_what_comes_after_it(): void
    {
        foreach (['wipe', 'windows', 'diagnostics', 'cleaning', 'presale'] as $workflow) {
            $this->workflows[$workflow]->update(['blocks_sale_readiness' => $workflow === 'cleaning']);
        }
        // Then the device is ready without Pre-Sale Check, but not without what Cleaning builds on.
        $this->workflows['cleaning']->prerequisites()->sync([]);
        $this->finishUpTo('cleaning');
        $this->assertListSaysReady(true);

        $this->swapOriginal('battery');
        $this->refreshList();

        $this->assertListSaysReady(true);
        $this->assertNotNull($this->overview()['open_check']);
    }

    // Components that the catalogue does not link to a step -------------------------

    #[DataProvider('answersFromBeforeAndAfterThisVersion')]
    public function test_a_component_without_a_definition_can_be_checked_as_the_replacement(bool $isOldAnswer): void
    {
        $this->finishUpTo('cleaning');
        if ($isOldAnswer) {
            $this->forgetWhatAnswersWereAbout();
        }
        $this->takeOriginalOut($this->originals['battery']);
        $removedAt = $this->movedAt();
        $this->assertFalse($this->overview()['open_check']['can_be_done']);

        $battery = $this->placeCustom('Accu zonder merk');

        $this->assertSame(['asset_id' => $this->asset->id, 'run_id' => null], session('component_check'));
        // The app can't know what it is, so it says what it does know.
        $this->assertSame(
            [trans('tests.component_check_maybe_replaced', ['date' => $removedAt, 'names' => 'Accu zonder merk'])],
            $this->overview()['open_check']['details']->all()
        );
        $this->assertNotReadyFor(['Post-Swap Component Check: Batterij'], ['Pre-Sale Check']);

        $check = $this->startCheck();
        $this->assertSame(['Batterij'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame('Pre-Sale Check: not_started', $this->listOnScreen()[5]);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function answersFromBeforeAndAfterThisVersion(): array
    {
        return ['answered before this version' => [true], 'answered since' => [false]];
    }

    #[DataProvider('answersFromBeforeAndAfterThisVersion')]
    public function test_the_new_component_can_be_registered_before_the_old_one_is_taken_out(bool $isOldAnswer): void
    {
        $this->finishUpTo('windows');
        $battery = $this->placeCustom('Accu zonder merk');
        $this->finishWorkflow($this->workflows['diagnostics']);
        $this->finishWorkflow($this->workflows['cleaning']);
        if ($isOldAnswer) {
            $this->forgetWhatAnswersWereAbout();
        }

        $this->takeOriginalOut($this->originals['battery']);

        $this->assertSame(
            [trans('tests.component_check_maybe_replaced', [
                'date' => $this->movedAt(),
                'names' => 'Accu zonder merk',
            ])],
            $this->overview()['open_check']['details']->all()
        );
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);

        $this->takeOut($battery);
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
    }

    public function test_a_component_that_was_registered_early_gets_a_new_line_in_the_list_under_way(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->placeCustom('Accu zonder merk');
        foreach (['display', 'keyboard', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->takeOriginalOut($this->originals['battery']);

        $this->openList($run)->assertOk()->assertDontSee(trans('tests.line_component_missing'));
        $this->assertSame(['Batterij', 'Batterij', 'Scherm', 'Toetsenbord', 'Opslag'], $this->linesIn($run));
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);

        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
    }

    public function test_a_step_that_was_done_while_its_component_was_out_is_asked_again(): void
    {
        $this->steps['battery']->item->update(['applies_to_all' => true]);
        $this->finishUpTo('windows');
        $this->takeOriginalOut($this->originals['battery']);
        $this->finishWorkflow($this->workflows['diagnostics']);
        $this->finishWorkflow($this->workflows['cleaning']);
        $this->assertNull($this->overview()['open_check']);

        $this->placeCustom('Accu zonder merk');

        $this->assertSame(
            [trans('tests.component_check_placed', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
    }

    #[DataProvider('answersFromBeforeAndAfterThisVersion')]
    public function test_something_unknown_does_not_reopen_a_step_about_what_is_still_inside(bool $isOldAnswer): void
    {
        $category = $this->addOriginal('memory', 'Memory', 2);
        $this->addComponentStep($this->workflows['diagnostics'], 'Geheugen', $category);
        $this->finishUpTo('windows');
        $this->takeOriginalOut($this->originals['memory']);
        $this->finishWorkflow($this->workflows['diagnostics']);
        $this->finishWorkflow($this->workflows['cleaning']);
        if ($isOldAnswer) {
            $this->forgetWhatAnswersWereAbout();
        }

        $this->placeCustom('Lader 65W');

        $this->assertNull(session('component_check'));
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_a_component_that_is_known_as_the_battery_does_not_replace_the_display(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $this->placeCustom('Accu zonder merk');
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);

        $this->takeOriginalOut($this->originals['display']);

        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
    }

    public function test_a_component_without_a_definition_gets_every_step_of_the_one_it_replaced(): void
    {
        $this->addComponentStep($this->workflows['diagnostics'], 'Accuduur', $this->categories['battery']);
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();
        $this->assertSame(['Batterij', 'Accuduur'], $this->linesIn($check));

        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->answerStep($check, 'Accuduur', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);

        // So does the one after it.
        $this->takeOut($battery);
        $second = $this->placeCustom('Tweede accu');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $second->fresh()->condition_code);
        $this->answerStep($check, 'Accuduur', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $second->fresh()->condition_code);
    }

    public function test_one_new_component_can_replace_several(): void
    {
        foreach (['webcam' => 'Webcam', 'microphone' => 'Microfoon'] as $key => $name) {
            $this->addComponentStep($this->workflows['diagnostics'], $name, $this->addOriginal($key, $name));
        }
        $this->finishUpTo('cleaning');
        foreach (['display', 'webcam', 'microphone'] as $key) {
            $this->takeOriginalOut($this->originals[$key]);
        }
        $lid = $this->placeCustom('Compleet deksel');
        $check = $this->startCheck();
        $this->assertSame(['Scherm', 'Webcam', 'Microfoon'], $this->linesIn($check));

        $this->answerStep($check, 'Scherm', TestResult::STATUS_PASS);
        $this->answerStep($check, 'Webcam', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $lid->fresh()->condition_code);
        $this->answerStep($check, 'Microfoon', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $lid->fresh()->condition_code);

        $this->takeOut($lid);
        $open = $this->overview()['open_check'];
        $this->assertSame('Post-Swap Component Check: Scherm, Webcam, Microfoon', $open['title']);
        $this->assertFalse($open['can_be_done']);
    }

    public function test_the_next_unknown_component_is_the_one_that_was_not_checked_yet(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $this->takeOriginalOut($this->originals['display']);
        $removedAt = $this->movedAt();
        $battery = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $display = $this->placeCustom('Scherm zonder merk');

        $this->assertSame(
            ['Scherm: '.trans('tests.component_check_maybe_replaced', [
                'date' => $removedAt,
                'names' => 'Scherm zonder merk',
            ])],
            $this->overview()['open_check']['details']->all()
        );
        $this->answerStep($check, 'Scherm', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $display->fresh()->condition_code);
    }

    public function test_a_component_that_two_steps_can_be_about_is_good_when_both_passed(): void
    {
        $category = $this->addOriginal('memory', 'Memory', 2);
        $this->addComponentStep($this->workflows['diagnostics'], 'Geheugen', $category);
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['memory']);
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();

        $this->answerStep($check, 'Geheugen', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
    }

    public function test_a_known_component_with_a_step_of_its_own_replaces_nothing_else(): void
    {
        $input = Category::factory()->forComponents()->create(['name' => 'Input']);
        foreach (['keys' => 'Toetsen', 'touchpad' => 'Touchpad'] as $key => $name) {
            $this->addOriginal($key, $name, 1, $input);
            $this->addStep($this->workflows['diagnostics'], $name, ['applies_to_all' => false])
                ->item->componentDefinitions()->sync([$this->originals[$key]->component_definition_id]);
        }
        $this->takeOriginalOut($this->originals['touchpad']);
        $this->place($this->newComponent($input, [
            'component_definition_id' => $this->originals['touchpad']->component_definition_id,
        ]));
        $this->finishUpTo('cleaning');

        $this->takeOriginalOut($this->originals['keys']);
        $removedAt = $this->movedAt();
        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $removedAt])],
            $this->overview()['open_check']['details']->all()
        );

        $keys = $this->placeCustom('Toetsenbord zonder merk');
        $this->assertSame(
            [trans('tests.component_check_maybe_replaced', [
                'date' => $removedAt,
                'names' => 'Toetsenbord zonder merk',
            ])],
            $this->overview()['open_check']['details']->all()
        );
        $this->answerStep($this->startCheck(), 'Toetsen', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $keys->fresh()->condition_code);
    }

    public function test_a_component_without_a_definition_stays_known_when_the_specification_changes(): void
    {
        $category = $this->addOriginal('storage', 'Storage');
        $this->steps['storage']->item->componentCategories()->sync([$category->id]);
        $this->finishUpTo('windows');
        $this->takeOriginalOut($this->originals['storage']);
        $drive = $this->placeCustom('SSD zonder merk');
        $this->finishWorkflow($this->workflows['diagnostics']);
        $this->finishWorkflow($this->workflows['cleaning']);

        ModelNumberAttribute::query()
            ->where('attribute_definition_id', $this->storage->id)
            ->sole()
            ->update(['value' => '1 TB']);
        $this->answerStep($this->startCheck(), 'Opslag', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);

        $this->takeOut($drive);
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
    }

    public function test_something_unknown_that_is_not_the_replacement_does_no_harm(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $charger = $this->placeCustom('Lader 65W');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_FAIL);

        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($battery);

        $this->assertSame(
            [trans('tests.component_check_replaced', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->openList($check)->assertOk();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $charger->fresh()->condition_code);
    }

    public function test_a_checked_component_without_a_definition_is_asked_again_only_when_it_leaves(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        // Something else that nobody can place has nothing to do with it.
        $this->placeCustom('Lader 65W');
        $this->assertNull($this->overview()['open_check']);

        $this->takeOut($battery);
        $this->placeCustom('Tweede accu');
        $this->assertSame(
            'Post-Swap Component Check: Batterij: not_started',
            $this->listOnScreen()[5]
        );
    }

    public function test_a_component_without_a_definition_that_fails_makes_room_for_the_next_one(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $first = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_FAIL);

        $this->takeOut($first);
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
        $this->placeCustom('Tweede accu');

        $this->openList($check)->assertOk();
        $this->assertSame(['Batterij', 'Batterij'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_a_component_without_a_definition_is_checked_in_the_list_under_way(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        foreach (['display', 'keyboard', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->takeOriginalOut($this->originals['battery']);

        $battery = $this->placeCustom('Accu zonder merk');

        $this->assertSame(['asset_id' => $this->asset->id, 'run_id' => $run->id], session('component_check'));
        $this->openList($run)->assertOk();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);
        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
    }

    public function test_a_component_of_the_same_kind_can_be_checked_when_only_the_old_one_was_linked(): void
    {
        $this->steps['battery']->item->componentCategories()->sync([]);
        $this->steps['battery']->item->componentDefinitions()->sync([
            $this->originals['battery']->component_definition_id,
        ]);
        $this->finishUpTo('cleaning');

        $this->swapOriginal('battery');

        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_a_known_component_of_another_kind_replaces_nothing(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $missing = trans('tests.component_check_missing', ['date' => $this->movedAt()]);

        $this->placeNew(Category::factory()->forComponents()->create(['name' => 'Modem']));

        $this->assertSame([$missing], $this->overview()['open_check']['details']->all());
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
    }

    // Components that are out without a replacement ----------------------------------

    public function test_a_component_that_the_model_does_not_list_is_missing_as_well(): void
    {
        $modems = Category::factory()->forComponents()->create(['name' => 'Modem']);
        $this->addComponentStep($this->workflows['diagnostics'], 'Modem', $modems);
        $modem = $this->placeNew($modems);
        $this->finishUpTo('presale');
        $this->assertListSaysReady(true);

        $this->takeOut($modem);

        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->assertNotReadyFor([
            trans('tests.component_missing_label', ['check' => 'Post-Swap Component Check: Modem']),
        ]);

        $this->place($modem);
        $this->assertNull($this->overview()['open_check']);
        $this->refreshList();
        $this->assertListSaysReady(true);

        $this->takeOut($modem);
        $this->placeCustom('Modem zonder merk');
        $this->answerStep($this->startCheck(), 'Modem', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
    }

    public function test_what_replaced_a_component_that_the_model_does_not_list_is_missing_as_well(): void
    {
        $modems = Category::factory()->forComponents()->create(['name' => 'Modem']);
        $this->addComponentStep($this->workflows['diagnostics'], 'Modem', $modems);
        $modem = $this->placeNew($modems);
        $this->finishUpTo('presale');
        $this->takeOut($modem);
        $second = $this->placeCustom('Modem zonder merk');
        $this->answerStep($this->startCheck(), 'Modem', TestResult::STATUS_PASS);

        $this->takeOut($second);

        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->assertNotReadyFor([
            trans('tests.component_missing_label', ['check' => 'Post-Swap Component Check: Modem']),
        ]);

        // The next one fails, and the one after that gets a line of its own.
        $third = $this->placeCustom('Derde modem');
        $check = $this->startCheck();
        $this->answerStep($check, 'Modem', TestResult::STATUS_FAIL);
        $this->takeOut($third);
        $this->placeCustom('Vierde modem');
        $this->openList($check)->assertOk();
        $this->assertSame(['Modem', 'Modem'], $this->linesIn($check));
        $this->answerStep($check, 'Modem', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
    }

    public function test_a_loose_component_that_was_registered_as_extracted_is_missed_when_it_leaves(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $definition = ComponentDefinition::factory()->create(['category_id' => $this->categories['battery']->id]);
        $this->actingAs($this->supervisor)
            ->post(route('components.store'), [
                'component_definition_id' => $definition->id,
                'source_type' => ComponentInstance::SOURCE_EXTRACTED,
                'condition_code' => ComponentInstance::CONDITION_GOOD,
                'storage_location_id' => ComponentStorageLocation::factory()->create()->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
        $battery = ComponentInstance::query()->where('component_definition_id', $definition->id)->sole();
        $this->place($battery);
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);

        $this->takeOut($battery);
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );

        $this->place($battery);
        $this->assertNull($this->overview()['open_check']);
    }

    public function test_a_list_under_way_does_not_forget_a_component_that_was_taken_out(): void
    {
        $modems = Category::factory()->forComponents()->create(['name' => 'Modem']);
        $modemStep = $this->addComponentStep($this->workflows['diagnostics'], 'Modem', $modems);
        $modem = $this->placeNew($modems);
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->answer($run, $modemStep, TestResult::STATUS_PASS);

        $this->takeOut($modem);
        foreach (['battery', 'display', 'keyboard', 'storage'] as $step) {
            $this->answer($run, $this->steps[$step], TestResult::STATUS_PASS);
        }

        $this->assertSame('Standard Diagnostics: in_progress', $this->listOnScreen()[2]);
        $this->openList($run)->assertOk()->assertSee(trans('tests.line_component_missing'));
        $this->place($modem);
        $this->refreshList();
        $this->assertSame('Standard Diagnostics: completed_successfully', $this->listOnScreen()[2]);
    }

    public function test_something_that_was_taken_out_of_a_component_is_missing_as_well(): void
    {
        ['board' => $board, 'port' => $port] = $this->placeBoardWithPort();
        $runs = $this->finishUpTo('presale');
        $this->assertContains('HDMI', $this->linesIn($runs['diagnostics']));
        $this->assertListSaysReady(true);

        $this->registerPort($board, $port);
        $this->assertNull($this->overview()['open_check']);
        $this->takeOut(ComponentInstance::query()->where('parent_component_instance_id', $board->id)->sole());

        $this->assertSame(
            [trans('tests.component_check_missing', ['date' => $this->movedAt()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->assertNotReadyFor([
            trans('tests.component_missing_label', ['check' => 'Post-Swap Component Check: HDMI']),
        ]);

        // The board is known to have such a port, but not any more.
        $custom = $this->placeCustom('Losse HDMI-poort');
        $this->answerStep($this->startCheck(), 'HDMI', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
        $this->takeOut($custom);
        $this->assertFalse($this->overview()['open_check']['can_be_done']);
    }

    public function test_what_is_done_to_the_old_component_in_another_device_changes_nothing_here(): void
    {
        ['board' => $board, 'port' => $port] = $this->placeBoardWithPort();
        $this->finishUpTo('cleaning');
        $this->takeOut($board);
        $this->placeCustom('Moederbord zonder merk');
        $this->assertSame('Post-Swap Component Check: HDMI', $this->overview()['open_check']['title']);

        $here = $this->asset;
        $this->asset = Asset::factory()->create([
            'model_id' => $here->model_id,
            'model_number_id' => $here->model_number_id,
        ]);
        $this->place($board);
        $this->travel(1)->minutes();
        $this->registerPort($board, $port);
        $this->asset = $here;

        $this->assertSame('Post-Swap Component Check: HDMI', $this->overview()['open_check']['title']);
    }

    /**
     * A board that the model does not list, with an HDMI port built in.
     *
     * @return array{board: ComponentInstance, port: ComponentDefinitionSubcomponentTemplate}
     */
    private function placeBoardWithPort(): array
    {
        $ports = Category::factory()->forComponents()->create(['name' => 'Ports']);
        $this->addComponentStep($this->workflows['diagnostics'], 'HDMI', $ports);
        $board = $this->placeNew(Category::factory()->forComponents()->create(['name' => 'Logic Board']));

        return [
            'board' => $board,
            'port' => ComponentDefinitionSubcomponentTemplate::factory()->create([
                'parent_component_definition_id' => $board->component_definition_id,
                'child_component_definition_id' => ComponentDefinition::factory()->create([
                    'category_id' => $ports->id,
                    'placement_mode' => ComponentDefinition::PLACEMENT_SUBCOMPONENT_ONLY,
                ])->id,
            ]),
        ];
    }

    /**
     * Give the port of a board a record of its own.
     */
    private function registerPort(ComponentInstance $board, ComponentDefinitionSubcomponentTemplate $port): void
    {
        $this->actingAs($this->refurbisher)
            ->post(route('components.expected_subcomponents.materialize', [$board, $port]), [
                'condition_warning_confirmed' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    /**
     * A component that every device of this model number comes with.
     */
    private function addOriginal(string $key, string $name, int $quantity = 1, ?Category $category = null): Category
    {
        $this->categories[$key] = $category
            ?? Category::factory()->forComponents()->create(['name' => $name]);
        $this->originals[$key] = ModelNumberComponentTemplate::factory()->create([
            'model_number_id' => $this->asset->model_number_id,
            'component_definition_id' => ComponentDefinition::factory()
                ->create(['category_id' => $this->categories[$key]->id])->id,
            'expected_name' => $name,
            'expected_qty' => $quantity,
        ]);

        return $this->categories[$key];
    }

    /**
     * As if every answer until now was given in the previous version.
     */
    private function forgetWhatAnswersWereAbout(): void
    {
        DB::table('workflow_results')->update(['component_snapshot' => null, 'stand_in_components' => null]);
    }
}
