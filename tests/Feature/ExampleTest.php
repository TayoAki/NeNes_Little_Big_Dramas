<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_enforces_access_and_debits_only_once(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->postJson('/unlock/s2')->assertUnauthorized();
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get('/samples/s1.mp4')->assertOk();
        $this->get('/samples/s2.mp4')->assertForbidden();
        $this->postJson('/unlock/s2', ['cost' => 0])->assertJsonPath('coins', 20);
        $this->postJson('/unlock/s2')->assertJsonPath('coins', 20);
        $this->assertDatabaseCount('unlocks', 1);
        $this->get('/samples/s2.mp4', ['Range' => 'bytes=0-99'])->assertStatus(206);
        $this->actingAs(User::factory()->create())->get('/samples/s2.mp4')->assertForbidden();
        $this->postJson('/unlock/s9')->assertNotFound();
    }

    public function test_insufficient_funds_do_not_grant_access(): void
    {
        $this->actingAs(User::factory()->create(['coins' => 0]))->postJson('/unlock/b2')->assertConflict();
        $this->assertDatabaseCount('unlocks', 0);
    }
}
