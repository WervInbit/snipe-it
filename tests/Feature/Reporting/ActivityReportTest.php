<?php

namespace Tests\Feature\Reporting;

use App\Models\Asset;
use App\Models\Company;
use App\Models\User;
use App\Models\Actionlog;
use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\TestCase;

class ActivityReportTest extends TestCase
{
    public function testRequiresPermissionToViewActivity()
    {
        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.activity.index'))
            ->assertForbidden();
    }

    public function testRecordsAreScopedToCompanyWhenMultipleCompanySupportEnabled()
    {
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $superUser = User::factory()->superuser()->make();

        $userInCompanyA = User::factory()
            ->viewUsers()
            ->viewAssets()
            ->canViewReports()
            ->create(['company_id' => $companyA->id]);

        $userInCompanyB = User::factory()
            ->viewUsers()
            ->viewAssets()
            ->canViewReports()
            ->create(['company_id' => $companyB->id]);

        Asset::factory()->count(5)->create(['company_id' => $companyA->id]);
        Asset::factory()->count(4)->create(['company_id' => $companyB->id]);
        Asset::factory()->count(3)->create();

        Actionlog::factory()->count(5)->create([
            'action_type' => 'update',
            'company_id' => $companyA->id,
        ]);
        Actionlog::factory()->count(4)->create([
            'action_type' => 'update',
            'company_id' => $companyB->id,
        ]);
        Actionlog::factory()->count(3)->create([
            'action_type' => 'update',
            'company_id' => $companyB->id,
        ]);

        // I don't love this, since it doesn't test that we're actually storing the company ID appropriately
        // but it's better than what we had
        $response = $this->actingAsForApi($userInCompanyA)
            ->getJson(route('api.activity.index'))
            ->assertOk()
            ->assertJsonStructure([
                'rows',
            ])
            ->assertJson(fn(AssertableJson $json) => $json->has('rows', 5)->etc());


        $this->actingAsForApi($userInCompanyB)
            ->getJson(
                route('api.activity.index'))
            ->assertOk()
            ->assertJsonStructure([
                'rows',
            ])
            ->assertJson(fn(AssertableJson $json) => $json->has('rows', 7)->etc());





    }

    public function testAssetHistoryIncludesItemAndTargetActivityOnlyForTheRequestedAsset(): void
    {
        $asset = Asset::factory()->create();
        $otherAsset = Asset::factory()->create();
        $historyLocation = Location::factory()->create(['name' => 'History Intake']);

        Actionlog::factory()->create([
            'item_id' => $asset->id,
            'item_type' => Asset::class,
            'note' => 'Requested asset item activity',
            'log_meta' => json_encode([
                'location_id' => [
                    'old' => null,
                    'new' => $historyLocation->id,
                ],
            ]),
        ]);
        Actionlog::factory()->create([
            'item_id' => $otherAsset->id,
            'item_type' => Asset::class,
            'target_id' => $asset->id,
            'target_type' => Asset::class,
            'note' => 'Requested asset target activity',
        ]);
        Actionlog::factory()->create([
            'item_id' => $otherAsset->id,
            'item_type' => Asset::class,
            'note' => 'Unrelated asset activity',
        ]);

        $response = $this->actingAsForApi(User::factory()->viewAssets()->create())
            ->getJson(route('api.assets.history', $asset));

        $response->assertOk();
        $notes = collect($response->json('rows'))->pluck('note');

        $this->assertTrue($notes->contains('Requested asset item activity'));
        $this->assertTrue($notes->contains('Requested asset target activity'));
        $this->assertFalse($notes->contains('Unrelated asset activity'));

        $itemRow = collect($response->json('rows'))
            ->firstWhere('note', 'Requested asset item activity');
        $this->assertStringContainsString(
            'History Intake',
            $itemRow['log_meta'][trans('admin/locations/message.current_location')]['new']
        );
    }

    public function testAssetHistoryDoesNotGrantGlobalActivityReportAccess(): void
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->viewAssets()->create();

        $this->actingAsForApi($user)
            ->getJson(route('api.assets.history', $asset))
            ->assertOk();

        $this->actingAsForApi($user)
            ->getJson(route('api.activity.index'))
            ->assertForbidden();
    }

    public function testAssetHistoryPaginatesAProductionSizedTimelineWithBoundedQueries(): void
    {
        $asset = Asset::factory()->create();
        Actionlog::query()
            ->where('item_id', $asset->id)
            ->where('item_type', Asset::class)
            ->delete();
        Actionlog::factory()->count(1000)->create([
            'item_id' => $asset->id,
            'item_type' => Asset::class,
            'action_type' => 'note',
            'log_meta' => null,
        ]);
        $user = User::factory()->viewAssets()->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAsForApi($user)->getJson(route('api.assets.history', [
            'asset' => $asset,
            'limit' => 50,
            'offset' => 500,
            'sort' => 'created_at',
            'order' => 'desc',
        ]));

        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response
            ->assertOk()
            ->assertJsonPath('total', 1000)
            ->assertJsonCount(50, 'rows');
        $this->assertLessThan(
            60,
            $queryCount,
            'One history page must not perform work proportional to the full timeline.'
        );
    }

}
