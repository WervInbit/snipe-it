<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\ComponentDefinition;
use App\Models\ComponentInstance;
use App\Models\Statuslabel;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\User;
use App\Models\WorkflowProfile;
use Illuminate\Testing\TestView;
use Tests\Support\PlaysWorkflowsInARow;
use Tests\TestCase;

/**
 * Who may do a Post-Swap Component Check, what the screens say about it and
 * what it does to the condition of the component.
 */
class PostSwapCheckScreensTest extends TestCase
{
    use PlaysWorkflowsInARow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkflows();
        // These checks read the English words on the screen.
        $this->refurbisher->update(['locale' => 'en-US']);
        $this->supervisor->update(['locale' => 'en-US']);
    }

    // Who may do it ----------------------------------------------------------

    public function test_a_supervisor_sees_the_open_check_and_can_still_sell_with_a_reason(): void
    {
        $this->finishUpTo('presale');
        $this->swapOriginal('battery');

        $issues = $this->changeStatus(Statuslabel::LIFECYCLE_READY_FOR_SALE, $this->supervisor);

        $this->assertSame(
            [trans('tests.incomplete_list', ['tests' => 'Post-Swap Component Check: Batterij'])],
            $issues
        );
    }

    public function test_a_refurbisher_cannot_do_the_check_of_a_supervisor_workflow(): void
    {
        $this->finishUpTo('presale');
        $this->workflows['diagnostics']->update(['execution_level' => WorkflowProfile::EXECUTION_SUPERVISOR]);
        $this->takeOriginalOut($this->originals['battery']);

        $this->place($this->newComponent($this->categories['battery']))
            ->assertSessionMissing('component_check.asset_id');

        $this->devicePage($this->refurbisher)
            ->assertSee('Post-Swap Component Check: Batterij')
            ->assertDontSee(route('test-runs.component-check', $this->asset), false);
        $this->actingAs($this->refurbisher)
            ->post(route('test-runs.component-check', $this->asset))
            ->assertForbidden();

        $this->devicePage($this->supervisor)->assertSee(route('test-runs.component-check', $this->asset), false);
        $check = $this->startCheck($this->supervisor);
        $line = $check->results()->sole();
        $this->saveLine($check, $line, ['status' => TestResult::STATUS_PASS])->assertForbidden();
        $this->actingAs($this->supervisor)
            ->postJson(route('test-results.partial-update', [$this->asset, $check, $line]), [
                'status' => TestResult::STATUS_PASS,
            ])
            ->assertOk();
        $this->assertListSaysReady(true);
    }

    public function test_a_step_of_two_workflows_is_for_someone_who_may_do_both(): void
    {
        $this->addExistingStep($this->workflows['presale'], $this->steps['battery']->item);
        $this->finishUpTo('presale');
        $this->workflows['presale']->update(['execution_level' => WorkflowProfile::EXECUTION_SUPERVISOR]);
        $this->swapOriginal('battery');

        $this->actingAs($this->refurbisher)
            ->post(route('test-runs.component-check', $this->asset))
            ->assertForbidden();
        $check = $this->startCheck($this->supervisor);

        $this->saveLine($check, $check->results()->sole(), ['status' => TestResult::STATUS_PASS])->assertForbidden();
        $this->devicePage($this->refurbisher)->assertSee('Restricted to Supervisor users.');
    }

    public function test_an_optional_step_of_a_supervisor_workflow_does_not_take_the_check_away(): void
    {
        $this->addComponentStep($this->workflows['presale'], 'Accuklem', $this->categories['battery'], false);
        $this->finishUpTo('presale');
        $this->workflows['presale']->update(['execution_level' => WorkflowProfile::EXECUTION_SUPERVISOR]);
        $this->swapOriginal('battery');

        $check = $this->startCheck();

        $this->assertSame(['Batterij'], $this->linesIn($check));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertListSaysReady(true);
    }

    public function test_a_check_that_gets_a_step_for_a_supervisor_says_so(): void
    {
        ['check' => $check] = $this->checkThatGetsAStepForASupervisor();

        $this->stepOnScreen($this->refurbisher)
            ->assertSee('Restricted to Supervisor users.')
            ->assertDontSee('Continue');
        $this->openList($check)
            ->assertOk()
            ->assertViewHas('canUpdate', false)
            ->assertSee('Restricted to Supervisor users.');
        $this->assertSame(['Batterij'], $this->linesIn($check));
        // A page that was open already says why it can't be saved.
        $this->saveLine($check, $check->results()->sole(), ['status' => TestResult::STATUS_PASS])
            ->assertStatus(409)
            ->assertJsonPath('message', trans('tests.check_restricted', ['level' => 'Supervisor']));
        $this->assertSame(TestResult::STATUS_NVT, $check->results()->sole()->status);

        $this->openList($check, $this->supervisor)->assertOk()->assertViewHas('canUpdate', true);
        $this->assertSame(['Batterij', 'Scherm', 'Kleurtest'], $this->linesIn($check));
    }

    public function test_a_refurbisher_goes_on_when_the_step_for_a_supervisor_is_not_needed_any_more(): void
    {
        ['check' => $check, 'original' => $original, 'other' => $other] = $this->checkThatGetsAStepForASupervisor();
        $this->openList($check, $this->supervisor)->assertOk();
        $line = $check->results()->whereHas('type', fn ($query) => $query->where('name', 'Kleurtest'))->sole();
        $this->actingAs($this->supervisor)
            ->postJson(route('test-results.partial-update', [$this->asset, $check, $line]), [
                'status' => TestResult::STATUS_PASS,
            ])
            ->assertOk();
        $this->takeOut($other);
        $this->place($original);

        // Until the server tidied the check, it says why there is no button.
        $this->stepOnScreen($this->refurbisher)->assertSee('Restricted to Supervisor users.');
        $this->refreshList();

        $this->stepOnScreen($this->refurbisher)
            ->assertSee('Post-Swap Component Check: Batterij')
            ->assertSee('Continue')
            ->assertDontSee('Restricted to Supervisor users.');
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame('Post-Swap Component Check: Batterij', $check->fresh()->display_name);
        $this->assertSame(TestResult::STATUS_PASS, $line->fresh()->status);
        $this->assertListSaysReady(true);
    }

    public function test_a_supervisor_may_start_the_next_workflow_without_waiting(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');

        $this->actingAs($this->supervisor)
            ->post(route('test-runs.store', $this->asset), [
                'workflow_profile_id' => $this->workflows['presale']->id,
                'confirm_workflow_override' => '1',
                'workflow_override_reason' => 'Klant wacht',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $run = TestRun::query()->where('workflow_profile_id', $this->workflows['presale']->id)->sole();
        $this->assertSame(
            'Post-Swap Component Check: Batterij',
            collect($run->guard_override_details['blockers'])->sole()['profile_name']
        );
        $this->assertSame('Pre-Sale Check: in_progress', $this->listOnScreen()[5]);
        $this->assertNotNull($this->overview()['open_check']);
    }

    public function test_two_people_who_press_start_get_the_same_check(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');

        $this->assertTrue($this->startCheck()->is($this->startCheck($this->supervisor)));
        $this->assertSame(1, TestRun::query()->componentChecks()->count());
        $this->assertSame(1, TestRun::query()->componentChecks()->sole()->results()->count());
    }

    // What the screens say ----------------------------------------------------

    public function test_the_device_page_and_the_tests_page_show_the_step_in_its_place(): void
    {
        $this->finishUpTo('cleaning');
        $this->swapOriginal('battery');
        $order = ['Cleaning', 'Post-Swap Component Check: Batterij', 'Pre-Sale Check'];
        $details = trans('tests.component_check_replaced', ['date' => $this->movedOn()]);

        foreach ([$this->refurbisher, $this->supervisor] as $user) {
            $this->devicePage($user)
                ->assertSeeInOrder($order)
                ->assertSee($details)
                ->assertDontSee('data-testid="all-workflows-completed"', false);
            $this->actingAs($user)
                ->get(route('test-runs.index', $this->asset))
                ->assertOk()
                ->assertSeeInOrder($order)
                ->assertSee($details);
        }
    }

    public function test_the_message_after_placing_shows_the_button(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $component = $this->newComponent($this->categories['battery']);

        $this->travel(1)->minutes();
        $this->actingAs($this->refurbisher)
            ->followingRedirects()
            ->post(route('hardware.components.install', $this->asset), ['component_id' => $component->id])
            ->assertOk()
            ->assertSee('data-testid="component-check-button"', false)
            ->assertSee(trans('tests.component_check_start'));

        // Only right after placing it.
        $this->devicePage($this->refurbisher)->assertDontSee('data-testid="component-check-button"', false);
    }

    public function test_every_way_to_place_a_component_leads_to_the_check(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $donor = Asset::factory()->create([
            'model_id' => $this->asset->model_id,
            'model_number_id' => $this->asset->model_number_id,
        ]);
        $battery = fn (): array => [
            'component_definition_id' => ComponentDefinition::factory()
                ->create(['category_id' => $this->categories['battery']->id])->id,
        ];
        $confirmed = ['condition_warning_confirmed' => '1', 'lifecycle_warning_confirmed' => '1'];
        $toThisDevice = ['destination_asset_id' => $this->asset->id] + $confirmed;
        $ways = [
            'on the page of the component' => [
                route('components.install', $this->newComponent($this->categories['battery'])),
                ['asset_id' => $this->asset->id] + $confirmed,
            ],
            'registered while placing it' => [
                route('hardware.components.register', $this->asset),
                ['creation_mode' => 'definition', 'condition_code' => ComponentInstance::CONDITION_GOOD]
                    + $battery() + $confirmed,
            ],
            'moved from another device' => [
                route('hardware.components.transfer.store', [
                    $donor,
                    ComponentInstance::factory()->installed($donor->id)->create($battery()),
                ]),
                $toThisDevice,
            ],
            'an original component of another device' => [
                route('hardware.components.expected.transfer.store', [$donor, $this->originals['battery']]),
                $toThisDevice,
            ],
        ];

        foreach ($ways as $way => [$url, $fields]) {
            $this->travel(1)->minutes();
            $this->actingAs($this->refurbisher)->post($url, $fields)->assertSessionHas('success');
            $this->assertSame(
                ['asset_id' => $this->asset->id, 'run_id' => null],
                session('component_check'),
                $way
            );
        }
    }

    public function test_something_else_that_is_placed_shows_no_button(): void
    {
        $this->finishUpTo('windows');
        $run = $this->startWorkflow($this->workflows['diagnostics']);
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_FAIL);
        $this->takeOriginalOut($this->originals['battery']);
        $this->placeCustom('Accu zonder merk');
        $this->assertSame(['asset_id' => $this->asset->id, 'run_id' => $run->id], session('component_check'));
        $this->openList($run)->assertOk();
        $this->answer($run, $this->steps['battery'], TestResult::STATUS_PASS);

        $this->placeCustom('Lader 65W');

        $this->assertNull(session('component_check'));
    }

    public function test_the_summary_for_other_programs_names_the_check(): void
    {
        $this->finishUpTo('presale');
        $this->swapOriginal('battery');

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.assets.latest-test-summary', $this->asset))
            ->assertOk()
            ->assertJsonPath('missing_count', 1)
            ->assertJsonPath('missing.0.label', 'Post-Swap Component Check: Batterij')
            ->assertJsonPath('missing.0.type', 'component_check')
            ->assertJsonPath('missing_run', false);
    }

    public function test_every_replaced_component_keeps_the_moment_it_was_replaced(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $second = $this->swapOriginal('battery');
        $firstSwap = $this->movedAt();
        $firstDay = $this->movedOn();
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_FAIL);
        $this->travel(1)->days();
        $this->takeOut($second);
        $this->placeNew($this->categories['battery']);
        $secondSwap = $this->movedAt();

        $this->assertNotSame($firstSwap, $secondSwap);
        $this->openList($runs['diagnostics'])
            ->assertOk()
            ->assertSee(trans('tests.line_component_replaced', ['date' => $firstSwap]))
            ->assertDontSee(trans('tests.line_component_replaced', ['date' => $secondSwap]));
        $this->openList($check)
            ->assertOk()
            ->assertSee(trans('tests.component_check_replaced', ['date' => $this->movedOn()]))
            ->assertDontSee(trans('tests.component_check_replaced', ['date' => $firstDay]))
            ->assertSee(trans('tests.line_component_replaced', ['date' => $secondSwap]))
            ->assertDontSee(trans('tests.line_component_replaced', ['date' => $firstSwap]));
    }

    public function test_a_component_that_was_already_in_counts_as_the_replacement_when_the_old_one_leaves(): void
    {
        $runs = $this->finishUpTo('cleaning');
        $this->placeNew($this->categories['battery']);
        $placedOn = $this->movedOn();
        $this->travel(1)->days();
        $this->takeOriginalOut($this->originals['battery']);
        $leftAt = $this->movedAt();

        $this->assertNotSame($placedOn, $this->movedOn());
        $this->assertSame(
            [trans('tests.component_check_replaced', ['date' => $this->movedOn()])],
            $this->overview()['open_check']['details']->all()
        );
        $this->openList($runs['diagnostics'])
            ->assertOk()
            ->assertSee(trans('tests.line_component_replaced', ['date' => $leftAt]));
    }

    public function test_a_page_that_was_open_during_the_swap_cannot_answer_for_the_new_component(): void
    {
        $this->finishUpTo('cleaning');
        $first = $this->swapOriginal('battery');
        $check = $this->startCheck();
        $line = $check->results()->sole();
        $this->answerLine($check, $line, TestResult::STATUS_FAIL);
        $this->takeOut($first);
        $this->placeNew($this->categories['battery']);

        $this->saveLine($check, $line, ['status' => TestResult::STATUS_PASS])
            ->assertStatus(409)
            ->assertJsonPath('message', trans('tests.line_locked'));
        $this->assertSame(TestResult::STATUS_FAIL, $line->fresh()->status);

        // Opening the page again gives the new battery its own line.
        $this->openList($check)
            ->assertOk()
            ->assertSee(trans('tests.line_component_replaced', ['date' => $this->movedAt()]));
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertNull($this->overview()['open_check']);
    }

    // The condition of the new component ----------------------------------------

    public function test_the_condition_follows_the_check_until_someone_chooses_one(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($battery);
        $check = $this->startCheck();
        $line = $check->results()->sole();

        $this->answerLine($check, $line, TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->answerLine($check, $line, TestResult::STATUS_FAIL);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);

        $this->actingAs($this->refurbisher)
            ->post(route('hardware.components.condition.update', [$this->asset, $battery]), [
                'condition_code' => ComponentInstance::CONDITION_BROKEN,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->answerLine($check, $line, TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_BROKEN, $battery->fresh()->condition_code);
    }

    public function test_the_condition_stays_unknown_when_it_is_unclear_what_was_checked(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->placeCustom('Accu zonder merk');
        $charger = $this->placeCustom('Lader 65W');

        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $charger->fresh()->condition_code);

        // Once one of the two left it is asked again, and then it is clear what it is about.
        $this->takeOut($charger);
        $this->assertTrue($this->overview()['open_check']['can_be_done']);
        $this->answerStep($this->startCheck(), 'Batterij', TestResult::STATUS_PASS);

        $this->assertNull($this->overview()['open_check']);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $charger->fresh()->condition_code);
    }

    public function test_the_condition_of_what_is_placed_after_the_check_stays_as_it_is(): void
    {
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->placeCustom('Accu zonder merk');
        $check = $this->startCheck();
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);

        $charger = $this->placeCustom('Lader 65W');
        $this->saveLine($check, $check->results()->sole(), ['note' => 'Houdt het vol'])->assertOk();

        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $charger->fresh()->condition_code);

        // Correcting the answer does not make it about the charger as well.
        $this->answerStep($check, 'Batterij', TestResult::STATUS_FAIL);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $charger->fresh()->condition_code);
    }

    public function test_an_optional_step_that_nobody_filled_in_does_not_change_the_condition(): void
    {
        $this->steps['battery']->update(['is_required' => false]);
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($battery);
        $this->swapOriginal('display');
        $check = $this->startCheck();

        $this->answerStep($check, 'Scherm', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
    }

    public function test_the_condition_waits_for_every_step_of_the_component(): void
    {
        $this->addComponentStep($this->workflows['diagnostics'], 'Accuduur', $this->categories['battery']);
        $this->finishUpTo('cleaning');
        $this->takeOriginalOut($this->originals['battery']);
        $battery = $this->newComponent($this->categories['battery'], $this->unknownCondition());
        $this->place($battery);
        $check = $this->startCheck();

        $this->answerStep($check, 'Batterij', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $battery->fresh()->condition_code);
        $this->answerStep($check, 'Accuduur', TestResult::STATUS_PASS);
        $this->assertSame(ComponentInstance::CONDITION_GOOD, $battery->fresh()->condition_code);
    }

    /**
     * A refurbisher is busy with a new battery when the display is replaced as
     * well. One of the steps about the display is for a supervisor.
     *
     * @return array{check: TestRun, original: ComponentInstance, other: ComponentInstance}
     */
    private function checkThatGetsAStepForASupervisor(): array
    {
        $this->addComponentStep($this->workflows['presale'], 'Kleurtest', $this->categories['display']);
        $this->finishUpTo('presale');
        $this->workflows['presale']->update(['execution_level' => WorkflowProfile::EXECUTION_SUPERVISOR]);
        $this->swapOriginal('battery');
        $check = $this->startCheck();

        return [
            'check' => $check,
            'original' => $this->takeOriginalOut($this->originals['display']),
            'other' => $this->placeNew($this->categories['display']),
        ];
    }

    /**
     * Only the step of the check, without the workflows around it.
     */
    private function stepOnScreen(User $user): TestView
    {
        $this->actingAs($user);

        return $this->view('tests.partials.component-check-step', [
            'asset' => $this->asset,
            'canStartRun' => true,
            'check' => $this->overview()['component_checks']->sole(),
        ]);
    }
}
