<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AttributeDefinition;
use App\Models\ComponentDefinition;
use App\Models\ComponentDefinitionAttribute;
use App\Models\ModelNumberAttribute;
use App\Models\ModelNumberComponentTemplate;
use App\Models\Setting;
use App\Models\TestResult;
use App\Models\TestRun;
use App\Models\TestType;
use App\Models\User;
use App\Models\WorkflowProfile;
use App\Models\WorkflowProfileItem;
use App\Services\WorkflowRunDefinitionService;
use Tests\TestCase;

class ShowAssetTest extends TestCase
{
    public function testPageForAssetWithMissingModelStillRenders()
    {
        $asset = Asset::factory()->create();

        $asset->model_id = null;
        $asset->forceSave();

        $asset->refresh();

        $this->assertNull($asset->fresh()->model_id, 'This test needs model_id to be null to be helpful.');

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk();
    }

    public function testAssignedAssetDetailPageHidesCheckoutUiAndShowsSingleQrLabelDownload(): void
    {
        $settings = Setting::getSettings();
        if ($settings) {
            Setting::unguarded(fn () => $settings->update(['qr_formats' => 'png,pdf,qr']));
            Setting::$_cache = null;
        }

        $asset = Asset::factory()->assignedToUser()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertDontSee(trans('admin/hardware/form.checkedout_to'));
        $response->assertDontSee('name="checkout_at"', false);
        $response->assertDontSee('id="checkout_at"', false);
        $response->assertDontSee(trans('general.checkin_and_delete'));
        $response->assertDontSee(trans('general.print_pdf'));
        $response->assertDontSee('Download QR code');
        $response->assertDontSee(trans('general.download_png'));
        $response->assertSee(trans('general.download_qr_label'));
    }

    public function testDetailPageQrPanelUsesConstrainedPrinterControls(): void
    {
        config([
            'qr_templates.queues' => ['dymo99010', 'dymo330'],
            'qr_templates.print_queue' => 'dymo330',
            'qr_templates.queue_labels' => [
                'dymo99010' => 'Office - LabelWriter 400 Turbo',
                'dymo330' => 'Storage - LabelWriter 330 Turbo',
            ],
        ]);

        $settings = Setting::getSettings();
        if ($settings) {
            Setting::unguarded(fn () => $settings->update(['qr_formats' => 'png,pdf,qr']));
            Setting::$_cache = null;
        }

        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('asset-printer-picker', false);
        $response->assertSee('<option value="dymo330" selected>', false);
        $response->assertSeeText('Office - LabelWriter 400 Turbo');
        $response->assertSeeText('Storage - LabelWriter 330 Turbo');
        $response->assertSee('box-sizing: border-box;', false);
        $response->assertSee('width: 100%;', false);
    }

    public function testSerialIsShownImmediatelyAfterTheAssetTag(): void
    {
        $asset = Asset::factory()->create([
            'serial' => 'SERIAL-POSITION-123',
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSeeInOrder([
                'class="js-copy-assettag"',
                'class="js-copy-serial"',
                'data-testid="asset-detail-model"',
                'data-testid="asset-detail-model-number"',
                'name="status_id"',
            ], false);
    }

    public function testDetailPageKeepsCalculatedSpecMetadataInBlockLayout(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('.spec-detail-meta {', false);
        $response->assertSee('display: block !important;', false);
        $response->assertSee('word-break: normal;', false);
        $response->assertSee('.spec-source-indicator {', false);
        $response->assertSee('display: inline-flex !important;', false);
    }

    public function testDetailPageDisplaysUnitsForNumericSpecificationValues(): void
    {
        $model = AssetModel::factory()->create();
        $modelNumber = $model->ensurePrimaryModelNumber();
        $asset = Asset::factory()->for($model, 'model')->create([
            'model_number_id' => $modelNumber->id,
        ]);
        $storage = AttributeDefinition::create([
            'key' => 'storage_capacity_gb',
            'label' => 'Storage Capacity',
            'datatype' => AttributeDefinition::DATATYPE_INT,
            'unit' => 'GB',
        ]);
        $screen = AttributeDefinition::create([
            'key' => 'display_size_inches',
            'label' => 'Screen Size',
            'datatype' => AttributeDefinition::DATATYPE_DECIMAL,
            'unit' => 'in',
        ]);

        ModelNumberAttribute::create([
            'model_number_id' => $modelNumber->id,
            'attribute_definition_id' => $storage->id,
            'value' => '256',
            'raw_value' => '256',
            'display_order' => 0,
        ]);
        ModelNumberAttribute::create([
            'model_number_id' => $modelNumber->id,
            'attribute_definition_id' => $screen->id,
            'value' => '15.6',
            'raw_value' => '15.6',
            'display_order' => 1,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSeeText('Storage Capacity')
            ->assertSeeText('256 GB')
            ->assertSeeText('Screen Size')
            ->assertSeeText('15.6"');
    }

    public function testDetailPageWarnsWhenManualModelValueConflictsWithComponentSpec(): void
    {
        $model = AssetModel::factory()->create();
        $modelNumber = $model->ensurePrimaryModelNumber();
        $asset = Asset::factory()->for($model, 'model')->create([
            'model_number_id' => $modelNumber->id,
        ]);
        $storageType = AttributeDefinition::create([
            'key' => 'storage_type',
            'label' => 'Opslagtype',
            'datatype' => AttributeDefinition::DATATYPE_ENUM,
            'allow_custom_values' => false,
        ]);
        $nvmeOption = $storageType->options()->create([
            'value' => 'nvme',
            'label' => 'NVMe-SSD',
            'active' => true,
            'sort_order' => 0,
        ]);
        $ssdOption = $storageType->options()->create([
            'value' => 'ssd',
            'label' => 'SATA-SSD',
            'active' => true,
            'sort_order' => 1,
        ]);
        $componentDefinition = ComponentDefinition::factory()->create([
            'name' => 'Storage 128GB SATA SSD',
        ]);
        ComponentDefinitionAttribute::create([
            'component_definition_id' => $componentDefinition->id,
            'attribute_definition_id' => $storageType->id,
            'attribute_option_id' => $ssdOption->id,
            'value' => 'ssd',
            'raw_value' => 'ssd',
            'sort_order' => 0,
            'resolves_to_spec' => true,
        ]);
        ModelNumberComponentTemplate::create([
            'model_number_id' => $modelNumber->id,
            'component_definition_id' => $componentDefinition->id,
            'expected_name' => 'Storage Device',
            'expected_qty' => 1,
            'is_required' => true,
            'sort_order' => 0,
        ]);
        ModelNumberAttribute::create([
            'model_number_id' => $modelNumber->id,
            'attribute_definition_id' => $storageType->id,
            'attribute_option_id' => $nvmeOption->id,
            'value' => 'nvme',
            'raw_value' => 'nvme',
            'display_order' => 0,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSee('data-testid="asset-spec-manual-component-conflict"', false)
            ->assertSeeText('Opslagtype')
            ->assertSeeText('SATA-SSD')
            ->assertSeeText('NVMe-SSD')
            ->assertSeeText('Component value is being used.');
    }

    public function testDetailPageRendersQrPanelBelowPrimaryActionButtons(): void
    {
        $settings = Setting::getSettings();
        if ($settings) {
            Setting::unguarded(fn () => $settings->update(['qr_formats' => 'png,pdf,qr']));
            Setting::$_cache = null;
        }

        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('data-testid="asset-qr-action-panel"', false);
        $response->assertSeeInOrder([
            trans('tests.run_test_button'),
            trans('admin/hardware/general.edit'),
            trans('general.add_note'),
            trans('admin/hardware/general.clone'),
            trans('general.delete'),
            trans('general.print_qr'),
        ], false);
    }

    public function testDetailPageUsesClipboardTestsIconAndTranslatedStatusHistory(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertDontSee('fa-vial');
        $response->assertSee('fa-solid fa-clipboard-check');
        $response->assertDontSee('general.status_history');
        $response->assertSee(trans('general.status_history'));
    }

    public function testHistoryRequestWaitsForTheHistoryTabAndShowsRecoverableFeedback(): void
    {
        $asset = Asset::factory()->create();
        $historyUrl = route('api.assets.history', $asset);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('data-history-url="' . e($historyUrl) . '"', false);
        $response->assertDontSee('data-url="' . e($historyUrl) . '"', false);
        $response->assertSee('data-history-status', false);
        $response->assertSee('data-history-retry', false);
        $response->assertSee("shown.bs.tab', 'a[href=\"#history\"]'", false);
        $response->assertSee("load-error.bs.table.assetHistoryLoad", false);
    }

    public function testComponentModalsAreHoistedAndRecoverStaleMobileScrollLocks(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee("var componentModals = $('#assetComponentStorageModal, #assetComponentTrayModal');", false);
        $response->assertSee('componentModals.appendTo(document.body);', false);
        $response->assertSee("$(document).on('hidden.bs.modal.assetScrollRecovery', assetModalSelector", false);
        $response->assertSee("'#hardware-tests-workflow-override-modal'", false);
        $response->assertSee("'#photoViewerModal'", false);
        $response->assertSee("$('body').removeClass('modal-open');", false);
        $response->assertSee("$('.modal-backdrop').remove();", false);
    }

    public function testDetailPageRendersStatusEventActorLink(): void
    {
        $actor = User::factory()->superuser()->create();
        $asset = Asset::factory()->create();
        $asset->statusEvents()->firstOrFail()->update(['triggered_by' => $actor->id]);

        $response = $this->actingAs($actor)->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee(route('users.show', $actor), false);
        $response->assertSee(e($actor->present()->fullName()), false);
        $response->assertSee('id="asset-status-history-drawer"', false);
        $response->assertSee('data-status-history-open', false);
        $response->assertSee(trans('general.performed_by'));
        $response->assertDontSee('general.performed_by');
    }

    public function testDetailPageUploadTabIsNotFloatedRight(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee(trans('button.upload'));
        $response->assertDontSee('<li class="pull-right">', false);
    }

    public function testDetailPageShowsRunTestButtonLinkingToTestsTab(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee(trans('tests.run_test_button'));
        $response->assertSee('href="#tests"', false);
        $response->assertSee('aria-controls="tests"', false);
        $response->assertSee('data-testid="hardware-run-test-button"', false);
        $response->assertSee('hardware-run-test-button', false);
    }

    public function testDetailPageRendersResponsiveTestsStartRunActions(): void
    {
        $asset = Asset::factory()->create();
        $diagnostics = WorkflowProfile::factory()->create([
            'name' => 'Standard Diagnostics',
            'is_default' => true,
            'display_order' => 0,
        ]);
        $shipping = WorkflowProfile::factory()->create([
            'name' => 'Shipping Laptop',
            'is_default' => false,
            'display_order' => 1,
        ]);
        WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $diagnostics->id,
            'workflow_item_id' => TestType::factory()->create()->id,
        ]);
        WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $shipping->id,
            'workflow_item_id' => TestType::factory()->create()->id,
        ]);
        $shipping->prerequisites()->sync([$diagnostics->id]);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('data-testid="hardware-tests-tab-actions"', false);
        $response->assertSee(trans('tests.tests_workflows'));
        $response->assertSee('data-testid="hardware-tests-start-form"', false);
        $response->assertSee('data-testid="workflow-progression"', false);
        $response->assertSee('data-testid="workflow-step"', false);
        $response->assertSee('data-workflow-position="1"', false);
        $response->assertSee('data-workflow-position="2"', false);
        $response->assertSee('workflow-progression__item--locked', false);
        $response->assertSee('name="workflow_profile_id"', false);
        $response->assertSee('Standard Diagnostics');
        $response->assertSee('Shipping Laptop');
        $response->assertSee(trans('tests.view_all_workflows'));
        $response->assertSee('data-testid="hardware-tests-tab-fab"', false);
        $response->assertSee('data-testid="hardware-tests-tab-fab-label"', false);
        $response->assertSee('data-opens-workflow-list="true"', false);
        $response->assertSee('workflowChooser.scrollIntoView', false);
        $response->assertSee(route('test-runs.store', $asset), false);
        $response->assertDontSee('data-testid="hardware-tests-start-form-desktop"', false);
        $response->assertDontSee('data-testid="hardware-tests-tab-fab-form"', false);
        $response->assertDontSee('class="mb-3 text-right"', false);
        $this->assertGreaterThanOrEqual(
            2,
            substr_count($response->getContent(), 'modal.appendTo(document.body);'),
            'Status and workflow modals must be hoisted above Bootstrap backdrops.'
        );
    }

    public function testDetailPageTestsTabUsesSingleColumnRunList(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('<div class="col-md-12">', false);
        $response->assertDontSee('<div class="col-md-6 col-sm-12">', false);
        $response->assertSee('data-testid="hardware-tests-run-list"', false);
    }

    public function testInfoTabShowsTheRequiredSaleWorkflowDependencyChainInOrder(): void
    {
        $asset = Asset::factory()->create();
        $profiles = collect([
            ['name' => 'Standard Diagnostics', 'order' => 0, 'blocks' => false],
            ['name' => 'Cleaning', 'order' => 1, 'blocks' => false],
            ['name' => 'Pre-Sale Check', 'order' => 2, 'blocks' => true],
        ])->map(function (array $config): WorkflowProfile {
            $profile = WorkflowProfile::factory()->create([
                'name' => $config['name'],
                'display_order' => $config['order'],
                'blocks_sale_readiness' => $config['blocks'],
            ]);
            WorkflowProfileItem::factory()->create([
                'workflow_profile_id' => $profile->id,
                'workflow_item_id' => TestType::factory()->create(['applies_to_all' => true])->id,
                'is_required' => true,
            ]);

            return $profile;
        });
        $profiles[1]->prerequisites()->sync([$profiles[0]->id]);
        $profiles[2]->prerequisites()->sync([$profiles[1]->id]);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('data-testid="required-workflow-summary"', false);
        $response->assertSeeInOrder([
            '1. Standard Diagnostics',
            '2. Cleaning',
            '3. Pre-Sale Check',
        ]);
        $response->assertSee('Open Workflows');
    }

    public function testDetailPageLabelsTestHistoryByWorkflowProfile(): void
    {
        $asset = Asset::factory()->create();
        $profile = WorkflowProfile::factory()->create([
            'name' => 'Standard Diagnostics',
        ]);
        $item = TestType::factory()->create(['name' => 'Keyboard']);
        $run = TestRun::factory()->create([
            'asset_id' => $asset->id,
            'workflow_profile_id' => $profile->id,
            'profile_name_snapshot' => $profile->name,
        ]);
        TestResult::factory()->create([
            'workflow_run_id' => $run->id,
            'workflow_item_id' => $item->id,
            'status' => TestResult::STATUS_PASS,
        ]);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('Standard Diagnostics #' . $run->id);
        $response->assertDontSee(trans('tests.test_run') . ' #' . $run->id);
    }

    public function testDetailPageRendersFoldableLatestTestsAttentionBlock(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('data-testid="asset-tests-attention"', false);
        $response->assertSee('asset-tests-attention__chevron', false);
        $response->assertSee(trans('tests.click_to_unfold'));
        $response->assertSee('aria-expanded="false"', false);
    }

    public function testDetailPageNamesMissingBlockingWorkflowProfiles(): void
    {
        $asset = Asset::factory()->create();
        $diagnosticItem = TestType::factory()->create(['name' => 'Diagnostic', 'applies_to_all' => true]);
        $photoItem = TestType::factory()->create(['name' => 'Sale Photos', 'applies_to_all' => true]);
        $diagnostics = WorkflowProfile::factory()->create([
            'name' => 'Diagnostics',
            'blocks_sale_readiness' => true,
        ]);
        $salePhotos = WorkflowProfile::factory()->create([
            'name' => 'Sale Photos',
            'blocks_sale_readiness' => true,
        ]);
        $diagnosticProfileItem = WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $diagnostics->id,
            'workflow_item_id' => $diagnosticItem->id,
            'is_required' => true,
        ]);
        WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $salePhotos->id,
            'workflow_item_id' => $photoItem->id,
            'is_required' => true,
        ]);
        $diagnosticHash = app(WorkflowRunDefinitionService::class)
            ->forProfile($asset, $diagnostics)['readiness_context_hash'];
        $run = TestRun::factory()->create([
            'asset_id' => $asset->id,
            'workflow_profile_id' => $diagnostics->id,
            'profile_name_snapshot' => $diagnostics->name,
            'readiness_context_hash' => $diagnosticHash,
        ]);
        TestResult::factory()->create([
            'workflow_run_id' => $run->id,
            'workflow_item_id' => $diagnosticItem->id,
            'workflow_profile_item_id' => $diagnosticProfileItem->id,
            'status' => TestResult::STATUS_PASS,
            'is_required' => true,
        ]);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee(trans('tests.missing_workflow_profiles', ['profiles' => 'Sale Photos']));
    }

    public function testTestsIndexUsesStructuredResultRows(): void
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->create();
        $profile = WorkflowProfile::factory()->create([
            'name' => 'Standard Diagnostics',
            'is_default' => true,
        ]);
        $item = TestType::factory()->create([
            'name' => 'Keyboard',
            'slug' => 'keyboard',
        ]);
        WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $profile->id,
            'workflow_item_id' => $item->id,
        ]);
        $run = TestRun::factory()->create([
            'asset_id' => $asset->id,
            'user_id' => $user->id,
            'workflow_profile_id' => $profile->id,
            'profile_name_snapshot' => $profile->name,
            'profile_slug_snapshot' => $profile->slug,
        ]);
        TestResult::factory()->create([
            'workflow_run_id' => $run->id,
            'workflow_item_id' => $item->id,
            'status' => TestResult::STATUS_PASS,
            'note' => 'Keyboard responds',
        ]);

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('test-runs.index', $asset));

        $response->assertOk();
        $response->assertSee('test-result-label', false);
        $response->assertSee('test-result-status', false);
        $response->assertSee('test-result-note', false);
        $response->assertSee('data-testid="test-run-row"', false);
        $response->assertSee('data-testid="test-run-toggle"', false);
        $response->assertSee('data-testid="test-run-details"', false);
        $response->assertSee('test-run-row__actions', false);
        $response->assertSee('data-testid="tests-index-start-run-form"', false);
        $response->assertSee('class="mb-3"', false);
    }

    public function testDetailPageRendersSeparateStatusAndQualityRows(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset));

        $response->assertOk();
        $response->assertSee('id="asset-status-row"', false);
        $response->assertSee('id="asset-quality-row"', false);
    }

    public function testDetailPageMarksCompletedWorkflowGreenAndShowsAllDoneMessage(): void
    {
        $asset = Asset::factory()->create();
        $profile = WorkflowProfile::factory()->create(['name' => 'Finished Workflow']);
        $type = TestType::factory()->create(['name' => 'Finished step', 'applies_to_all' => true]);
        $profileItem = WorkflowProfileItem::factory()->create([
            'workflow_profile_id' => $profile->id,
            'workflow_item_id' => $type->id,
            'is_required' => true,
        ]);
        $definition = app(WorkflowRunDefinitionService::class)->forProfile($asset, $profile);
        $run = TestRun::factory()->create([
            'asset_id' => $asset->id,
            'workflow_profile_id' => $profile->id,
            'readiness_context_hash' => $definition['readiness_context_hash'],
            'finished_at' => now(),
        ]);
        TestResult::factory()->create([
            'workflow_run_id' => $run->id,
            'workflow_item_id' => $type->id,
            'workflow_profile_item_id' => $profileItem->id,
            'status' => TestResult::STATUS_PASS,
            'is_required' => true,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSee('workflow-progression__item--completed', false)
            ->assertSee('data-testid="all-workflows-completed"', false)
            ->assertSee(trans('tests.all_workflows_completed'));
    }
}
