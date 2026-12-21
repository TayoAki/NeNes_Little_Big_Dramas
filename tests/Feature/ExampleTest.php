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
        $this->get('/')->assertOk()->assertViewHas('user', null);
        $this->get('/samples/w1.mp4', ['Range' => 'bytes=0-99'])->assertStatus(206);
        $this->get('/samples/b1.mp4')->assertNotFound();
        $this->get('/samples/w2.mp4')->assertForbidden();
        $this->get('/samples/s1.mp4')->assertNotFound();
        $this->postJson('/unlock/w2')->assertUnauthorized();
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get('/samples/w1.mp4')->assertOk();
        $this->get('/samples/w2.mp4')->assertForbidden();
        $this->postJson('/unlock/w2', ['cost' => 0])->assertJsonPath('coins', 20);
        $this->postJson('/unlock/w2')->assertJsonPath('coins', 20);
        $this->assertDatabaseCount('unlocks', 1);
        $this->get('/samples/w2.mp4', ['Range' => 'bytes=0-99'])->assertStatus(206);
        $this->actingAs(User::factory()->create())->get('/samples/w2.mp4')->assertForbidden();
        $this->postJson('/unlock/s2')->assertNotFound();
    }

    public function test_registration_returns_to_the_lock_without_spending(): void
    {
        $this->get('/login?join=1&play=15%2F2')->assertSee('Return to episode 2');
        $this->post('/login', [
            'register' => 1, 'import_guest' => 1, 'email' => 'guest@example.test', 'play' => '15/2',
            'password' => 'test-password', 'password_confirmation' => 'test-password',
        ])->assertRedirect('/#play/15/2');
        $this->assertAuthenticated();
        $this->get('/')->assertViewHas('importGuest', true);
        $this->get('/')->assertViewHas('importGuest', false);
        $this->assertDatabaseCount('unlocks', 0);
        $this->get('/samples/w2.mp4')->assertForbidden();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_server_price_is_shown_debited_and_recorded(): void
    {
        config(['viewer.unlock_price' => 12]);
        $this->actingAs(User::factory()->create(['coins' => 30]));
        $this->get('/')->assertViewHas('price', 12);
        $this->postJson('/unlock/w2', ['cost' => 0])->assertJsonPath('coins', 18);
        $this->assertDatabaseHas('unlocks', ['episode' => 'w2', 'cost' => 12]);
    }

    public function test_insufficient_funds_do_not_grant_access(): void
    {
        $this->actingAs(User::factory()->create(['coins' => 0]))->postJson('/unlock/w2')->assertConflict();
        $this->assertDatabaseCount('unlocks', 0);
    }
}
