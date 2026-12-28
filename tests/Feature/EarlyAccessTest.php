<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EarlyAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_is_email_only_and_reserves_one_bonus(): void
    {
        $this->postJson('/early-access', ['email' => 'bad'])->assertUnprocessable();
        $this->postJson('/early-access', ['email' => 'Fan@example.com', 'coins' => 5000])->assertOk();
        $this->postJson('/early-access', ['email' => 'fan@example.com', 'source' => 'w'])->assertOk();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('early_access', 1);
        $entry = DB::table('early_access')->first();
        $this->assertSame(100, $entry->coins);
        $this->assertNotSame('fan@example.com', $entry->address);
        $this->artisan('bonita:launch --send')->assertFailed();
    }

    public function test_only_matching_signed_claim_can_credit_once_after_launch(): void
    {
        $user = User::factory()->create(['coins' => 0]);
        $this->postJson('/early-access', ['email' => $user->email])->assertOk();
        $id = DB::table('early_access')->value('id');
        $url = URL::signedRoute('launch.claim', ['id' => $id]);
        $this->actingAs($user)->post($url)->assertForbidden();
        config(['viewer.early_access' => false]);
        $this->postJson('/early-access', ['email' => $user->email])->assertGone();
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs($user)->post('/launch/'.$id)->assertForbidden();
        $this->get($url)->assertOk();
        $this->assertSame(0, $user->fresh()->coins);
        $this->post($url)->assertOk();
        $this->post($url)->assertOk();
        $this->assertSame(100, $user->fresh()->coins);
    }
}
