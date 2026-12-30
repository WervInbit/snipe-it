<?php

namespace Tests\Feature\Components\Console;

use App\Models\ComponentInstance;
use App\Models\User;
use App\Services\ComponentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AgeTrayComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function testTrayAgingOnlyEscalatesStaleComponentsAndMarksHistoryAsAutomatic(): void
    {
        $user = User::factory()->superuser()->create(['locale' => 'en-US']);
        $staleComponent = ComponentInstance::factory()->inTray($user)->create([
            'transfer_started_at' => now()->subHours(30),
        ]);
        $freshComponent = ComponentInstance::factory()->inTray($user)->create([
            'transfer_started_at' => now()->subHours(1),
        ]);

        $this->artisan('components:age-tray')
            ->assertExitCode(0);

        $staleComponent->refresh();
        $freshComponent->refresh();

        $this->assertSame(ComponentInstance::STATUS_IN_TRANSFER, $staleComponent->status);
        $this->assertSame(ComponentInstance::LIFECYCLE_IN_TRAY, $staleComponent->lifecycle_status);
        $this->assertSame(ComponentInstance::CONDITION_STATUS_NEEDS_ATTENTION, $staleComponent->condition_status);
        $this->assertSame(ComponentInstance::STATUS_IN_TRANSFER, $freshComponent->status);
        $this->assertDatabaseHas('component_events', [
            'component_instance_id' => $staleComponent->id,
            'event_type' => 'flagged_needs_verification',
        ]);

        $staleEvent = $staleComponent->events()->firstOrFail();
        $this->assertTrue((bool) data_get($staleEvent->payload_json, 'aged_from_transfer'));

        $this->actingAs($user)
            ->get(route('components.show', $staleComponent))
            ->assertOk()
            ->assertSee('Auto-Flagged Needs Verification');
    }

    public function testEachStayInATrayIsFlaggedOnce(): void
    {
        $user = User::factory()->superuser()->create();
        $component = ComponentInstance::factory()->inTray($user)->create([
            'condition_code' => ComponentInstance::CONDITION_GOOD,
            'condition_status' => ComponentInstance::CONDITION_STATUS_GOOD,
            'transfer_started_at' => now()->subHours(25),
        ]);

        $this->remind(3);

        $this->assertSame(ComponentInstance::CONDITION_UNKNOWN, $component->refresh()->condition_code);
        $this->assertSame(1, $this->flags($component));

        // Out of the tray and back in: the day starts again.
        $lifecycle = app(ComponentLifecycleService::class);
        $lifecycle->moveToStock($component, null, ['performed_by' => $user]);
        $this->travel(1)->hours();
        $lifecycle->removeToTray($component->fresh(), $user);
        $this->remind(1);
        $this->assertSame(1, $this->flags($component));

        $this->travel(25)->hours();
        $this->remind(3);
        $this->assertSame(2, $this->flags($component));
    }

    /** @return array<string, array{\Closure(ComponentLifecycleService, ComponentInstance, User): mixed, string}> */
    public static function judgedInTheTray(): array
    {
        return [
            'set to good' => [
                fn ($lifecycle, $component, $user) => $lifecycle->updateCondition($component, ComponentInstance::CONDITION_GOOD, ['performed_by' => $user]),
                ComponentInstance::CONDITION_GOOD,
            ],
            'set to poor' => [
                fn ($lifecycle, $component, $user) => $lifecycle->updateCondition($component, ComponentInstance::CONDITION_POOR, ['performed_by' => $user]),
                ComponentInstance::CONDITION_POOR,
            ],
            'checked' => [
                fn ($lifecycle, $component, $user) => $lifecycle->confirmVerification($component, null, ['performed_by' => $user]),
                ComponentInstance::CONDITION_GOOD,
            ],
            'marked defective' => [
                fn ($lifecycle, $component, $user) => $lifecycle->markDefective($component, ['performed_by' => $user]),
                ComponentInstance::CONDITION_BROKEN,
            ],
        ];
    }

    #[DataProvider('judgedInTheTray')]
    public function testAConditionSetInTheTrayStays(\Closure $judge, string $expected): void
    {
        $user = User::factory()->superuser()->create();
        $before = ComponentInstance::factory()->inTray($user)->create(['transfer_started_at' => now()->subHours(20)]);
        $after = ComponentInstance::factory()->inTray($user)->create(['transfer_started_at' => now()->subHours(30)]);

        // One judged before the day is over, the other after the reminder already flagged it.
        $this->remind(1);
        $this->assertSame(1, $this->flags($after));
        $judge(app(ComponentLifecycleService::class), $before, $user);
        $judge(app(ComponentLifecycleService::class), $after->fresh(), $user);
        $this->travel(10)->hours();
        $this->remind(2);

        $this->assertSame($expected, $before->refresh()->condition_code);
        $this->assertSame($expected, $after->refresh()->condition_code);
        $this->assertSame(0, $this->flags($before));
        $this->assertSame(1, $this->flags($after));
    }

    public function testAPartThatWasPoorOrBrokenBeforeTheTrayStaysThatWay(): void
    {
        $user = User::factory()->superuser()->create();
        $parts = collect([ComponentInstance::CONDITION_POOR, ComponentInstance::CONDITION_BROKEN])
            ->map(fn (string $condition) => ComponentInstance::factory()->inTray($user)->create([
                'condition_code' => $condition,
                'condition_status' => ComponentInstance::CONDITION_STATUS_DAMAGED,
                'transfer_started_at' => now()->subDays(3),
            ]));

        $this->remind(2);

        $this->assertSame(
            [ComponentInstance::CONDITION_POOR, ComponentInstance::CONDITION_BROKEN],
            $parts->map(fn (ComponentInstance $part) => $part->refresh()->condition_code)->all()
        );
        $this->assertDatabaseMissing('component_events', ['event_type' => 'flagged_needs_verification']);
    }

    private function remind(int $times): void
    {
        for ($run = 0; $run < $times; $run++) {
            $this->travel(15)->minutes();
            $this->artisan('components:age-tray')->assertExitCode(0);
        }
    }

    private function flags(ComponentInstance $component): int
    {
        return $component->events()->where('event_type', 'flagged_needs_verification')->count();
    }
}
