<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\User;
use Tests\TestCase;

class StoreAssetsTest extends TestCase
{
    public function testPageRenders()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.create'))
            ->assertOk()
            ->assertSee("document.getElementById('rtd_location_id_location_select')", false)
            ->assertSee('id="model_select_id"', false)
            ->assertDontSee('id="category_select_id"', false)
            ->assertSee("input.closest('[class*=\"col-\"]')", false)
            ->assertSee("box.style.overflowWrap = 'anywhere'", false)
            ->assertDontSee('user_add(', false);
    }
}
