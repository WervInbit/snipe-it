<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\ModelNumberImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DisplayAssetImagesTest extends TestCase
{
    public function test_asset_images_display_with_captions(): void
    {
        Storage::fake('public');

        $asset = Asset::factory()->create();
        $user = User::factory()->superuser()->create();

        $this->actingAs($user)->post(route('asset-images.store', $asset), [
            'image' => [UploadedFile::fake()->image('front.jpg')],
            'caption' => ['Front'],
        ])->assertRedirect(route('hardware.show', $asset));

        $asset->refresh();
        $storedPath = $asset->images()->first()->file_path;

        $this->actingAs($user)
            ->get(route('hardware.show', $asset))
            ->assertSee('Front')
            ->assertSee('/storage/' . $storedPath, false);
    }

    public function test_asset_image_placeholder_when_empty(): void
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->superuser()->create();

        $this->actingAs($user)
            ->get(route('hardware.show', $asset))
            ->assertSee(trans('general.no_asset_images'));
    }

    public function test_model_number_product_image_displays_without_asset_or_model_image(): void
    {
        $asset = Asset::factory()->create([
            'image' => null,
            'image_override_enabled' => true,
        ]);
        $modelNumberImage = ModelNumberImage::create([
            'model_number_id' => $asset->model_number_id,
            'file_path' => 'model_numbers/'.$asset->model_number_id.'/front.jpg',
            'caption' => 'Product front',
            'sort_order' => 0,
        ]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($modelNumberImage->file_path), false)
            ->assertDontSee(trans('general.cover_image_notice'));
    }

    public function test_refurbisher_cannot_see_delete_button(): void
    {
        Storage::fake('public');

        $asset = Asset::factory()->create();
        $supervisor = User::factory()->supervisor()->editAssets()->create();

        $this->actingAs($supervisor)->post(route('asset-images.store', $asset), [
            'image' => [UploadedFile::fake()->image('front.jpg')],
            'caption' => ['Front'],
        ])->assertRedirect(route('hardware.show', $asset));

        $asset->images()->firstOrFail();

        $refurbisher = User::factory()->refurbisher()->viewAssets()->editAssets()->create();
        $this->actingAs($refurbisher)
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSee('name="caption"', false)
            ->assertDontSee('asset-image-delete-form');
    }

    public function test_explicit_image_permissions_display_image_management_controls(): void
    {
        Storage::fake('public');

        $asset = Asset::factory()->create();
        $user = User::factory()->create([
            'permissions' => json_encode([
                'assets.view' => '1',
                'assets.edit' => '1',
                'assets.images.upload' => '1',
                'assets.images.manage' => '1',
            ]),
        ]);

        $this->actingAs($user)->post(route('asset-images.store', $asset), [
            'image' => [UploadedFile::fake()->image('explicit.jpg')],
            'caption' => ['Explicit'],
        ])->assertRedirect(route('hardware.show', $asset));

        $asset->images()->firstOrFail();

        $this->actingAs($user)
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertSee('name="caption"', false)
            ->assertSee('asset-image-delete-form');
    }

    public function test_explicit_manage_permission_displays_delete_without_upload_permission(): void
    {
        $asset = Asset::factory()->create();
        $asset->images()->create([
            'file_path' => 'assets/'.$asset->id.'/existing.jpg',
            'caption' => 'Existing',
            'sort_order' => 1,
            'source' => 'asset_upload',
        ]);
        $user = User::factory()->create([
            'permissions' => json_encode([
                'assets.view' => '1',
                'assets.edit' => '1',
                'assets.images.manage' => '1',
            ]),
        ]);

        $this->actingAs($user)
            ->get(route('hardware.show', $asset))
            ->assertOk()
            ->assertDontSee('name="caption"', false)
            ->assertSee('asset-image-delete-form');
    }
}
