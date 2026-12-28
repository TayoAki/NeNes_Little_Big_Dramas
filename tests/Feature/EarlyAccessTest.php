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

    public function test_only_admins_can_view_first_signup_sources_and_search(): void
    {
        $url = '/admin/early-access';
        $this->get($url)->assertRedirect('/admin/login');
        foreach (['h', 'w', 'w', 'home'] as $i => $source) {
            $this->postJson('/early-access', ['email' => "fan$i@example.com", 'source' => $source])->assertOk();
        }
        $this->postJson('/early-access', ['email' => 'fan1@example.com', 'source' => 'h'])->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'creator']))->post($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin')->assertOk()->assertSee('4 signups');
        $this->get($url)->assertOk()->assertSeeInOrder(['The Plus One', '50.0%', 'After Hours', '25.0%'])
            ->assertSee('fan3@example.com')->assertSee('General signup')->assertViewHas('general', 1);
        $this->get($url.'?source=w')->assertSee('fan1@example.com')->assertDontSee('fan0@example.com');
        $this->post($url, ['email' => 'FAN0@example.com'])->assertSee('fan0@example.com')->assertDontSee('fan2@example.com');
        $this->travel(10)->days();
        $this->get($url.'?days=7')->assertOk()->assertDontSee('fan0@example.com')->assertViewHas('total', 0);
        $this->get($url.'?days=30')->assertOk()->assertViewHas('total', 4);
    }

    public function test_report_resolves_creator_titles_and_paginates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $id = DB::table('shows')->insertGetId(['owner_id' => $admin->id, 'title' => 'A new drama', 'genre' => 'Drama', 'synopsis' => 'Pilot']);
        $this->postJson('/early-access', ['email' => 'first@example.com', 'source' => 'a'.$id])->assertOk();
        $entry = (array) DB::table('early_access')->first();
        unset($entry['id']);
        for ($i = 0; $i < 25; $i++) {
            $entry['email_key'] = hash('sha256', (string) $i);
            $entry['address'] = encrypt("fan$i@example.com", false);
            DB::table('early_access')->insert($entry);
        }
        $this->actingAs($admin)->get('/admin/early-access')->assertOk()->assertSee('A new drama')
            ->assertSee('Next')->assertDontSee('first@example.com');
        $this->get('/admin/early-access?page=2')->assertSee('first@example.com');
    }
}
