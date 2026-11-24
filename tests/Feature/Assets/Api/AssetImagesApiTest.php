<?php

namespace Tests\Feature\Assets\Api;

use App\Models\Asset;
use App\Models\ModelNumberImage;
use App\Models\User;
use Tests\TestCase;

class AssetImagesApiTest extends TestCase
{
    public function test_asset_images_api_returns_model_number_defaults_when_override_disabled(): void
    {
        $asset = Asset::factory()->create(['image_override_enabled' => false]);
        $modelNumberId = $asset->model_number_id;

        ModelNumberImage::create([
            'model_number_id' => $modelNumberId,
            'file_path' => 'model_numbers/'.$modelNumberId.'/back.jpg',
            'caption' => 'Back',
            'sort_order' => 2,
        ]);

        ModelNumberImage::create([
            'model_number_id' => $modelNumberId,
            'file_path' => 'model_numbers/'.$modelNumberId.'/front.jpg',
            'caption' => 'Front',
            'sort_order' => 1,
        ]);

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.assets.images', $asset));

        $response
            ->assertOk()
            ->assertJsonPath('payload.product_images.source', 'model_number_default')
            ->assertJsonPath('payload.product_images.images.0.caption', 'Front')
            ->assertJsonPath('payload.product_images.images.1.caption', 'Back')
            ->assertJsonCount(0, 'payload.evidence_gallery')
            ->assertJsonMissingPath('payload.source')
            ->assertJsonMissingPath('payload.images');
    }

    public function test_asset_gallery_never_overrides_model_number_product_images(): void
    {
        $asset = Asset::factory()->create([
            'image_override_enabled' => true,
            'image' => 'legacy-cover.jpg',
        ]);

        ModelNumberImage::create([
            'model_number_id' => $asset->model_number_id,
            'file_path' => 'model_numbers/'.$asset->model_number_id.'/product.jpg',
            'caption' => 'Product image',
            'sort_order' => 0,
        ]);

        $asset->images()->create([
            'file_path' => 'assets/'.$asset->id.'/second.jpg',
            'caption' => 'Second',
            'sort_order' => 5,
            'source' => 'asset_upload',
        ]);

        $asset->images()->create([
            'file_path' => 'assets/'.$asset->id.'/first.jpg',
            'caption' => 'First',
            'sort_order' => 0,
            'source' => 'asset_upload',
        ]);

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.assets.images', $asset));

        $response
            ->assertOk()
            ->assertJsonPath('payload.product_images.source', 'model_number_default')
            ->assertJsonPath('payload.product_images.images.0.caption', 'Product image')
            ->assertJsonCount(1, 'payload.product_images.images')
            ->assertJsonPath('payload.evidence_gallery.0.caption', 'First')
            ->assertJsonPath('payload.evidence_gallery.0.source', 'asset_upload')
            ->assertJsonPath('payload.evidence_gallery.0.sort_order', 0)
            ->assertJsonPath('payload.evidence_gallery.1.caption', 'Second')
            ->assertJsonPath('payload.evidence_gallery.1.sort_order', 5)
            ->assertJsonCount(2, 'payload.evidence_gallery')
            ->assertJsonMissingPath('payload.image_override_enabled')
            ->assertJsonMissingPath('payload.asset_gallery_count');
    }
}
