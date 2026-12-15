<?php

namespace Tests\Feature\Settings;

use App\Models\Asset;
use App\Models\ComponentInstance;
use App\Models\Setting;
use App\Models\User;
use App\Services\CupsPrinterDiscovery;
use App\Services\LabelPrinterConfiguration;
use App\Services\QrLabelPrintService;
use Mockery;
use Tests\TestCase;

class LabelPrinterSettingsTest extends TestCase
{
    public function testOnlySuperusersCanReadOrChangePrinterSettings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('settings.printers.index'))->assertForbidden();
        $this->post(route('settings.printers.save'), ['queues' => ['dymo400']])->assertForbidden();
        $this->assertNull(Setting::first()->label_printers);
    }

    public function testPanelShowsExistingCupsQueuesAndLegacySelectionsWithoutSaving(): void
    {
        config([
            'qr_templates.queues' => ['dymo330'],
            'qr_templates.print_queue' => 'dymo330',
            'qr_templates.queue_labels' => ['dymo330' => 'Storage - LabelWriter 330 Turbo'],
        ]);
        $cups = Mockery::mock(CupsPrinterDiscovery::class);
        $cups->shouldReceive('discover')->once()->andReturn([
            'queues' => ['DYMO330', 'dymo400_olimex_pilot'], 'available' => true,
        ]);
        app()->instance(CupsPrinterDiscovery::class, $cups);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('settings.printers.index'))
            ->assertOk()
            ->assertSee('dymo400_olimex_pilot')
            ->assertSeeText('Storage - LabelWriter 330 Turbo')
            ->assertViewHas('queues', ['dymo330', 'dymo400_olimex_pilot'])
            ->assertViewHas('selectedQueues', ['dymo330']);
        $this->assertNull(Setting::first()->label_printers);
    }

    public function testSaveReplacesLegacyListAndDefaultForBothLabelWidgets(): void
    {
        config(['qr_templates.queues' => ['legacy'], 'qr_templates.print_queue' => 'legacy']);
        $user = User::factory()->superuser()->create();
        $this->actingAs($user)->post(route('settings.printers.save'), [
            'queues' => ['workshop', 'intake'], 'default_queue' => 'intake',
        ])->assertRedirect(route('settings.printers.index'))->assertSessionHasNoErrors();

        $this->assertSame(
            ['queues' => ['workshop', 'intake'], 'default' => 'intake'],
            Setting::first()->label_printers
        );
        $printer = app(QrLabelPrintService::class);
        $this->assertSame(['workshop', 'intake'], $printer->queues());
        $this->assertSame('intake', $printer->resolveQueue(null));
        $this->assertNull($printer->resolveQueue('legacy'));

        config(['qr_templates.queue_labels' => ['intake' => 'Storage - Intake']]);
        $component = ComponentInstance::factory()->create();
        $asset = Asset::factory()->create();
        foreach ([route('components.show', $component), route('hardware.show', $asset)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<option value="intake" selected>', false)
                ->assertSeeText('Storage - Intake')
                ->assertDontSee('<option value="legacy"', false);
        }
    }

    public function testClearingAllPrintersDoesNotRestoreLegacyDefaultOrAllowExplicitJobs(): void
    {
        config(['qr_templates.queues' => ['legacy'], 'qr_templates.print_queue' => 'legacy']);
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.printers.save'), [])
            ->assertSessionHasNoErrors();
        $this->assertSame([], app(LabelPrinterConfiguration::class)->queues());
        $this->assertNull(app(QrLabelPrintService::class)->resolveQueue(null));
        $this->assertTrue(app(LabelPrinterConfiguration::class)->isManaged());
        $printer = Mockery::mock(QrLabelPrintService::class)->makePartial();
        $printer->shouldNotReceive('printPdf');
        app()->instance(QrLabelPrintService::class, $printer);

        $component = ComponentInstance::factory()->create();
        $asset = Asset::factory()->create();
        $token = 'disabled-label-printer-token';
        $this->withSession(['_token' => $token]);
        foreach ([route('components.print-label', $component), route('hardware.print-label', $asset)] as $url) {
            $this->postJson($url, ['_token' => $token, 'template' => 'dymo-s0929120-25x25', 'queue' => 'legacy'])
                ->assertOk()->assertJsonPath('status', 'error')
                ->assertJsonStructure(['messages' => ['queue']]);
            $this->postJson($url, ['_token' => $token, 'template' => 'dymo-s0929120-25x25'])
                ->assertUnprocessable()->assertJsonFragment([
                    'message' => trans('general.label_printer_queue_not_configured'),
                ]);
        }
    }

    public function testSelectedQueuesStillRenderWhileCupsIsUnavailable(): void
    {
        $setting = Setting::getSettings();
        $setting->label_printers = ['queues' => ['workshop'], 'default' => 'workshop'];
        $setting->save();
        $cups = Mockery::mock(CupsPrinterDiscovery::class);
        $cups->shouldReceive('discover')->once()->andReturn(['queues' => [], 'available' => false]);
        app()->instance(CupsPrinterDiscovery::class, $cups);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('settings.printers.index'))->assertOk()
            ->assertSee(trans('admin/settings/printers.unavailable'))
            ->assertViewHas('selectedQueues', ['workshop']);
        $this->assertSame(['workshop'], Setting::first()->label_printers['queues']);
    }

    public function testDefaultMustBeOneOfTheEnabledQueues(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.printers.save'), ['queues' => ['intake'], 'default_queue' => 'workshop'])
            ->assertSessionHasErrors('default_queue');
        $this->assertNull(Setting::first()->label_printers);
    }

    public function testOfflineQueueEntryRejectsInvalidAndDuplicateNames(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        foreach (["intake\nINTAKE", "intake\n--help", 'printer;touch-file', 'printer/path'] as $names) {
            $this->post(route('settings.printers.save'), ['additional_queues' => $names])
                ->assertSessionHasErrors();
            $this->assertNull(Setting::first()->label_printers);
        }
    }

    public function testOfflineQueueEntryCanAddAnExistingQueueAndSetTheFirstDefault(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.printers.save'), ['additional_queues' => "intake\r\nworkshop\n"])
            ->assertSessionHasNoErrors();
        $this->assertSame(
            ['queues' => ['intake', 'workshop'], 'default' => 'intake'],
            Setting::first()->label_printers
        );
    }

    public function testLegacyConfigurationWorksBeforeTheFirstSave(): void
    {
        config(['qr_templates.queues' => ['legacy'], 'qr_templates.print_queue' => 'legacy']);
        $this->assertFalse(app(LabelPrinterConfiguration::class)->isManaged());
        $this->assertSame(['legacy'], app(QrLabelPrintService::class)->queues());
        $this->assertSame('legacy', app(QrLabelPrintService::class)->resolveQueue(null));
    }

    public function testSingleEnvironmentDefaultIsSelectableAndUnconfiguredQueuesAreRejected(): void
    {
        config(['qr_templates.queues' => [], 'qr_templates.print_queue' => 'legacy']);
        $printer = app(QrLabelPrintService::class);
        $this->assertSame(['legacy'], $printer->queues());
        $this->assertSame('legacy', $printer->resolveQueue(null));
        $this->assertNull($printer->resolveQueue('elsewhere'));
        config(['qr_templates.print_queue' => null]);
        $this->assertSame([], $printer->queues());
        $this->assertNull($printer->resolveQueue('legacy'));
    }

    public function testBothSourcesMustUseUniqueValidQueueNames(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        foreach ([['intake'], ['-invalid'], [['nested']]] as $queues) {
            $this->post(route('settings.printers.save'), [
                'queues' => $queues, 'additional_queues' => 'INTAKE',
            ])->assertSessionHasErrors();
            $this->assertNull(Setting::first()->label_printers);
        }
    }

    public function testRestoringTheEnvironmentIsDistinctFromDisablingPrinting(): void
    {
        config(['qr_templates.queues' => ['office'], 'qr_templates.print_queue' => 'office']);
        $printer = app(QrLabelPrintService::class);
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.printers.save'), [])->assertSessionHasNoErrors();
        $this->assertNull($printer->resolveQueue(null));

        $this->post(route('settings.printers.save'), ['restore_environment' => '1'])
            ->assertRedirect(route('settings.printers.index'));
        $this->assertNull(Setting::first()->label_printers);
        $this->assertSame('office', $printer->resolveQueue(null));
    }
}
