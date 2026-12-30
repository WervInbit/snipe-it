<?php

namespace Tests\Feature\Components\Ui;

use App\Models\Asset;
use App\Models\ComponentEvent;
use App\Models\ComponentInstance;
use App\Models\User;
use App\Services\ComponentLifecycleService;
use App\Services\Components\ComponentHistoryService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Until December 2026 the tray reminder wrote its line again every fifteen minutes. Those lines stay in
 * the database; every page shows the first one of each stay in a tray, with how often it was repeated.
 */
class TrayReminderHistoryTest extends TestCase
{
    private User $user;

    private Asset $asset;

    private ComponentInstance $component;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-01 08:00:00'));
        $this->user = User::factory()->superuser()->create();
        $this->asset = Asset::factory()->create();
        $this->component = ComponentInstance::factory()->installed($this->asset->id)->create();
        app(ComponentLifecycleService::class)->removeToTray($this->component, $this->user, ['note' => 'Out for a repair.']);
        $this->component->refresh();
    }

    public function testRepeatedLinesOfOneStayShowAsOneEverywhere(): void
    {
        $this->repeatOldReminder(40, '2026-06-02 08:15:00');

        $this->assertHistoryShows([['flagged_needs_verification', 39], ['removed_to_tray', null]]);
        $text = 'Nog 39 keer herhaald, voor het laatst op ';
        $page = $this->actingAs($this->user)->get(route('components.show', $this->component))->assertOk()->getContent();
        // The status history and the full history each have the line once.
        $this->assertSame(2, substr_count($page, $text));
        $this->assertSame(2, substr_count($page, $text.'2026-06-02 18:00.'));
        $this->assertSame(1, substr_count($page, 'Automatisch gemarkeerd: controle nodig'));
        $this->assertStringContainsString('<td>Systeem</td>', $page);
        $this->assertStringNotContainsString('general.system', $page);

        $page = $this->actingAs($this->user)->get(route('hardware.show', $this->asset))->assertOk()->getContent();
        // Once in the table and once in the cards for a phone.
        $this->assertSame(2, substr_count($page, $text));
        $this->assertSame(2, substr_count($page, 'Automatisch gemarkeerd: controle nodig'));
        $this->assertStringNotContainsString('general.system', $page);

        $events = $this->actingAsForApi($this->user)->getJson(route('api.components.show', $this->component))->assertOk()->json('events');
        $this->assertSame(['flagged_needs_verification', 'removed_to_tray'], array_column($events, 'event_type'));
        $this->assertSame(41, $this->component->events()->count());
    }

    public function testEveryStayAndEveryLineByAPersonIsStillThere(): void
    {
        $lifecycle = app(ComponentLifecycleService::class);
        $this->repeatOldReminder(5, '2026-06-02 08:15:00');
        $this->travelTo(Carbon::parse('2026-06-03 09:00:00'));
        $lifecycle->flagNeedsVerification($this->component->fresh(), ['performed_by' => $this->user, 'note' => 'Looks bent.']);
        $this->travelTo(Carbon::parse('2026-06-03 10:00:00'));
        $lifecycle->moveToStock($this->component->fresh(), null, ['performed_by' => $this->user]);
        $this->travelTo(Carbon::parse('2026-06-04 10:00:00'));
        $lifecycle->removeToTray($this->component->fresh(), $this->user);
        $this->component->refresh();
        $this->repeatOldReminder(1, '2026-06-05 10:15:00');
        $other = ComponentInstance::factory()->inTray($this->user)->create(['transfer_started_at' => '2026-06-04 10:00:00']);
        $this->repeatOldReminder(3, '2026-06-05 10:15:00', $other);

        $this->assertHistoryShows([
            ['flagged_needs_verification', null],
            ['removed_to_tray', null],
            ['moved_to_stock', null],
            ['flagged_needs_verification', null],
            ['flagged_needs_verification', 4],
            ['removed_to_tray', null],
        ]);
        $this->assertSame(2, app(ComponentHistoryService::class)->forComponent($other)->first()->repeats['times']);
        $this->actingAs($this->user)->get(route('components.show', $this->component))->assertOk()->assertSee('Looks bent.');
    }

    public function testLinesOfTheSameMomentStandNewestFirst(): void
    {
        $lifecycle = app(ComponentLifecycleService::class);
        $lifecycle->moveToStock($this->component->fresh(), null, ['performed_by' => $this->user]);
        $lifecycle->removeToTray($this->component->fresh(), $this->user);

        $this->assertHistoryShows([['removed_to_tray', null], ['moved_to_stock', null], ['removed_to_tray', null]]);
    }

    public function testTheTextIsEnglishForAnEnglishUser(): void
    {
        $this->repeatOldReminder(3, '2026-06-02 08:15:00');
        $this->user->update(['locale' => 'en-US']);

        $this->actingAs($this->user)
            ->get(route('components.show', $this->component))
            ->assertOk()
            ->assertSee('Repeated 2 more times, last on');
    }

    /** @param  array<int, array{string, int|null}>  $expected  newest first: event type and number of repeats */
    private function assertHistoryShows(array $expected): void
    {
        $history = app(ComponentHistoryService::class);
        foreach ([$history->forComponent($this->component), $history->forAsset($this->asset)] as $events) {
            $this->assertSame(
                $expected,
                $events->map(fn (ComponentEvent $event) => [$event->event_type, $event->repeats['times'] ?? null])->all()
            );
        }
    }

    /** What the reminder left behind before it was corrected: the same line, every fifteen minutes. */
    private function repeatOldReminder(int $times, string $from, ?ComponentInstance $component = null): void
    {
        $component ??= $this->component;
        foreach (range(0, $times - 1) as $turn) {
            $this->travelTo(Carbon::parse($from)->addMinutes(15 * $turn));
            app(ComponentLifecycleService::class)->flagNeedsVerification($component->fresh(), [
                'performed_by' => null,
                'needs_verification_at' => now(),
                'note' => 'Tray aging threshold exceeded.',
                'payload_json' => [
                    'aged_from_transfer' => true,
                    'transfer_started_at' => $component->transfer_started_at->toISOString(),
                ],
            ]);
        }
    }
}
