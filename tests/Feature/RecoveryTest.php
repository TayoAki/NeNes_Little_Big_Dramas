<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_is_single_use_and_preserves_the_episode(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $data = ['email' => $user->email, 'play' => '15/2'];
        $this->get('/forgot-password?play=15%2F2')->assertOk();
        $this->post('/forgot-password', $data)->assertSessionHas('status');
        $notice = Notification::sent($user, ResetPassword::class)->first();
        $this->get('/reset-password/'.$notice->token.'?'.http_build_query($data))->assertOk()->assertSee('New password');
        $data += ['token' => $notice->token, 'password' => 'my-new-test-password', 'password_confirmation' => 'my-new-test-password'];
        $this->post('/reset-password', $data)->assertRedirect('/login?play=15%2F2');
        $this->assertTrue(Hash::check($data['password'], $user->fresh()->password));
        $this->post('/reset-password', $data)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_mail_points_to_the_configured_host_and_returns_staff_to_their_portal(): void
    {
        config(['app.url' => 'https://bonita.example.test']);
        $user = User::factory()->create(['role' => 'creator']);
        $this->post('/forgot-password', ['email' => $user->email, 'portal' => 'creator'])->assertSessionHas('status');
        $message = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertStringContainsString('https://bonita.example.test/reset-password/', $message->getHtmlBody());
        $this->assertStringContainsString('portal=creator', $message->getHtmlBody());
    }

    public function test_staff_links_and_unknown_email(): void
    {
        foreach (['admin', 'creator'] as $portal) {
            $this->get("/$portal/login")->assertSee("/forgot-password?portal=$portal");
            $this->get("/forgot-password?portal=$portal")->assertSee("/$portal/login");
        }
        $this->post('/forgot-password', ['email' => 'unknown@example.test'])->assertSessionHas('status');
    }

    public function test_sample_captions_follow_episode_access(): void
    {
        $this->get('/samples/w1.vtt')->assertOk();
        $this->get('/samples/w2.vtt')->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson('/unlock/w2')->assertOk();
        $this->get('/samples/w2.vtt')->assertOk();
    }
}
