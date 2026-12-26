<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class WarningMessageTest extends TestCase
{
    public function test_a_warning_is_shown_once(): void
    {
        $page = $this->actingAs(User::factory()->superuser()->create())
            ->withSession(['warning' => 'Controleer scherm & batterij'])
            ->get(route('hardware.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($page, 'Controleer scherm &amp; batterij'));
        $this->assertSame(1, substr_count($page, 'class="alert alert-warning'));
    }
}
