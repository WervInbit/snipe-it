<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Company;
use App\Models\ComponentInstance;
use App\Models\User;
use App\Services\Identifiers\IdentifierResolver;
use Tests\TestCase;

class IdentifierLookupTest extends TestCase
{
    public function testNavigationAndManualSearchResolveExactSerialAcrossTypes(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $asset = Asset::factory()->create(['asset_tag' => 'TEST-TAG', 'serial' => 'MIX-001']);
        $part = ComponentInstance::factory()->create(['serial' => 'MIX-002']);
        $this->get(route('hardware.index'))->assertOk()
            ->assertSee(route('findbyidentifier/hardware'), false)
            ->assertSee(trans('identifiers.lookup'));
        $this->get(route('findbyidentifier/hardware', ['q' => '  mix-001 ']))
            ->assertRedirect(route('hardware.show', $asset))->assertSessionHas('topsearch', true);
        $this->get(route('findbyidentifier/hardware', ['q' => 'test-tag']))
            ->assertRedirect(route('hardware.show', $asset));
        $this->get(route('findbyserial/hardware', ['any' => 'mix-001']))
            ->assertRedirect(route('hardware.show', $asset));
        $this->get(route('findbyidentifier/hardware', ['q' => 'mix-002']))
            ->assertRedirect(route('components.show', $part));
        $this->get(route('scan.lookup', ['code' => 'mix-002']))
            ->assertRedirect(route('components.show', $part));
    }

    public function testPartOfANumberListsTheDevicesAndComponentsThatContainIt(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $asset = Asset::factory()->create(['asset_tag' => 'TEST-TAG', 'serial' => 'MIX-001']);
        $part = ComponentInstance::factory()->create(['serial' => 'MIX-002']);
        $other = Asset::factory()->create(['asset_tag' => 'ELSEWHERE', 'serial' => 'NOT-THIS-ONE']);

        foreach (['findbyidentifier/hardware' => 'q', 'scan.lookup' => 'code'] as $route => $field) {
            // Shorter than the four characters that suggestions need.
            foreach (['MIX-00', 'mix'] as $text) {
                $this->get(route($route, [$field => $text]))
                    ->assertRedirect(route('identifiers.results', ['q' => $text]));
                $this->get(route('identifiers.results', ['q' => $text]))->assertOk()
                    ->assertSee(route('hardware.show', $asset), false)
                    ->assertSee(route('components.show', $part), false)
                    ->assertDontSee(route('hardware.show', $other).'"', false);
            }
        }
    }

    public function testANumberThatNobodyHasSearchesTheListInsteadOfShowingEverything(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        Asset::factory()->create(['asset_tag' => 'TEST-TAG']);
        $list = route('hardware.index', ['search' => 'NO<b>BODY']);

        $this->get(route('findbyidentifier/hardware', ['q' => 'NO<b>BODY']))->assertRedirect($list)
            ->assertSessionHas('warning', trans('identifiers.not_found', ['value' => 'NO<b>BODY']));
        $this->get($list)->assertOk()->assertDontSee('NO<b>BODY', false)
            ->assertSee(e(trans('identifiers.not_found', ['value' => 'NO<b>BODY'])), false)
            ->assertSee('data-search-text="NO&lt;b&gt;BODY"', false);
        $this->get(route('findbytag/hardware', ['any' => 'NOBODY']))
            ->assertRedirect(route('hardware.index', ['search' => 'NOBODY']));
    }

    public function testTagAndSerialCollisionRequiresExplicitVisibleChoiceWithoutChangingQr(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $asset = Asset::factory()->create(['asset_tag' => 'CHOOSE-001', 'serial' => 'OTHER-001']);
        $part = ComponentInstance::factory()->create(['serial' => 'CHOOSE-001']);
        $params = ['field' => 'any', 'value' => 'CHOOSE-001'];
        $url = route('identifiers.choose', $params);
        $this->get(route('findbyidentifier/hardware', ['q' => 'CHOOSE-001']))->assertRedirect($url);
        $this->get(route('scan.lookup', ['code' => 'CHOOSE-001']))->assertRedirect($url);
        $this->get($url)->assertOk()->assertSeeText(trans('identifiers.tag'))
            ->assertSeeText(trans('identifiers.serial'))->assertSeeText($part->component_tag);
        $this->get(route('identifiers.choose', $params + ['selected_type' => 'component', 'selected_id' => $part->id]))
            ->assertRedirect(route('components.show', $part));
        $this->get(route('identifiers.choose', $params + ['selected_type' => 'asset', 'selected_id' => 99999]))
            ->assertNotFound();
        $this->get(route('findbytag/hardware', ['any' => $asset->asset_tag]))
            ->assertRedirect(route('hardware.show', $asset));
    }

    public function testOnlyVisibleLiveRecordsCountForEitherLookup(): void
    {
        [$a, $b] = Company::factory()->count(2)->create();
        $user = User::factory()->for($a)->create(['permissions' => json_encode(['assets.view' => '1'])]);
        $asset = Asset::factory()->for($a)->create(['serial' => 'VISIBLE-1234']);
        Asset::factory()->for($b)->create(['asset_tag' => 'VISIBLE-1234']);
        ComponentInstance::factory()->make(['component_tag' => 'VISIBLE-1234'])->allowDuplicateTag()->save();
        Asset::factory()->for($a)->create(['serial' => 'VISIBLE-5678'])->delete();
        $this->settings->enableMultipleFullCompanySupport();
        $this->actingAs($user)->get(route('findbyidentifier/hardware', ['q' => 'visible-1234']))
            ->assertRedirect(route('hardware.show', $asset));
        $this->getJson(route('identifiers.suggestions', ['q' => 'visible']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.url', route('hardware.show', $asset));
        $this->actingAs(User::factory()->create())->getJson(route('identifiers.suggestions', ['q' => 'visible']))
            ->assertJsonPath('total', 0);
        $this->assertSame([], app(IdentifierResolver::class)->existingSerialLinks(['VISIBLE-1234']));
    }

    public function testSuggestionsAreLiteralAndCappedButAllResultsRemainAvailable(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $part = ComponentInstance::factory()->create(['serial' => 'ABC-%_\\X-TEST']);
        $this->getJson(route('identifiers.suggestions', ['q' => 'ABC']))->assertUnprocessable();
        $this->getJson(route('identifiers.suggestions', ['q' => '%_\\x']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.url', route('components.show', $part));
        $this->getJson(route('identifiers.suggestions', ['q' => 'ABC-%%%']))->assertJsonPath('total', 0);
        foreach (range(1, 11) as $number) {
            Asset::factory()->create(['serial' => "TEST-PART-$number"]);
        }
        $all = $this->getJson(route('identifiers.suggestions', ['q' => 'test']))
            ->assertJsonCount(10, 'items')->assertJsonPath('total', 12)->json('all');
        $this->get($all)->assertOk()->assertSeeText($part->component_tag)->assertSeeText('TEST-PART-11');
    }

    public function testOneRecordMatchingBothFieldsIsCountedOnce(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'DUAL', 'serial' => 'DUAL']);
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('findbyidentifier/hardware', ['q' => 'dual']))->assertRedirect(route('hardware.show', $asset));
        $this->getJson(route('identifiers.suggestions', ['q' => 'dual']))->assertJsonPath('total', 1);
    }

    public function testAnExactDuplicateSerialOpensTheChooserFromAllManualEntryPoints(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        Asset::factory()->create(['serial' => 'DEMO-DUPLICATE']);
        Asset::factory()->make(['serial' => 'DEMO-DUPLICATE'])->allowDuplicateSerial()->save();
        $choice = ['field' => 'any', 'value' => 'DEMO-DUPLICATE'];
        $this->get(route('findbyidentifier/hardware', ['q' => 'DEMO-DUPLICATE']))
            ->assertRedirect(route('identifiers.choose', $choice));
        $this->get(route('scan.lookup', ['code' => 'DEMO-DUPLICATE']))
            ->assertRedirect(route('identifiers.choose', $choice));
        $this->get(route('findbyserial/hardware', ['serial' => 'DEMO-DUPLICATE']))
            ->assertRedirect(route('identifiers.choose', [
                'field' => 'serial', 'value' => 'DEMO-DUPLICATE', 'type' => 'asset',
            ]));
    }
}
