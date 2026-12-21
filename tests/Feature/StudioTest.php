<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_pages_are_separate(): void
    {
        foreach (['/login', '/login?join=1'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('/creator/login')->assertDontSee('/admin/login');
        }
        foreach (['admin', 'creator'] as $role) {
            $this->get("/$role/login")->assertOk()->assertViewIs("$role-login")
                ->assertSee('action="/'.$role.'/login"', false)->assertDontSee('Create account');
        }
    }

    public function test_setup_sign_in_and_grant_are_guarded(): void
    {
        $admin = User::factory()->create();
        $viewer = User::factory()->create();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/creator')->assertRedirect('/creator/login');
        $this->get('/admin/login')->assertOk()->assertSee('Admin sign-in');
        $this->get('/creator/login')->assertOk()->assertSee('Creator sign-in');
        $this->post('/admin/login', ['email' => $viewer->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($admin)->get('/admin')->assertForbidden();
        $this->get('/creator')->assertForbidden();
        $this->get('/admin/setup')->assertStatus(410);
        $code = bin2hex(random_bytes(24));
        $this->artisan('studio:prepare', ['digest' => hash('sha256', $code)])->assertSuccessful();
        $this->get('/admin/setup')->assertOk();
        $this->post('/admin/setup', ['current_password' => str_repeat('x', 48), 'password' => 'password'])->assertSessionHasErrors('code');
        $this->post('/admin/setup', ['current_password' => $code, 'password' => 'password'])->assertRedirect('/admin');
        $this->artisan('studio:prepare', ['digest' => hash('sha256', $code)])->assertFailed();
        $this->actingAs($viewer)->post('/admin/setup', ['current_password' => $code, 'password' => 'password'])->assertStatus(410);
        $this->post("/admin/members/$viewer->id", ['role' => 'creator'])->assertForbidden();
        $this->actingAs($admin->fresh())->get('/admin')->assertOk();
        $this->post("/admin/members/$viewer->id", ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->post("/admin/members/$viewer->id", ['role' => 'creator'])->assertRedirect();
        $this->actingAs($viewer->fresh())->get('/creator')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->actingAs($admin->fresh())->post("/admin/members/$viewer->id", ['role' => 'viewer'])->assertRedirect();
        $this->actingAs($viewer->fresh())->get('/creator')->assertForbidden();
    }

    public function test_series_stay_private_until_approved_and_can_be_removed(): void
    {
        $owner = User::factory()->create(['role' => 'creator']);
        $other = User::factory()->create(['role' => 'creator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create();
        $this->actingAs($owner)->post('/creator/series', ['title' => 'Moonrise', 'rights_ref' => 'Original', 'territories' => '*', 'starts' => '2020-01-01', 'ends' => '2099-12-31', 'genre' => 'Drama', 'synopsis' => 'A test series'])->assertRedirect();
        $id = DB::table('shows')->value('id');
        $url = '/creator/series/'.$id;
        $review = '/admin/series/'.$id;
        $this->get($url)->assertOk();
        $this->post($url, ['action' => 'submit'])->assertSessionHasErrors();
        $this->post($url, ['action' => 'cover', 'file' => new UploadedFile(public_path('art/scover.webp'), 'cover.webp', null, null, true)])->assertSessionDoesntHaveErrors();
        $this->post($url, ['action' => 'episode', 'label' => 'Home', 'file' => new UploadedFile(resource_path('media/s1.mp4'), 'clip.mp4', null, null, true)])->assertSessionDoesntHaveErrors();
        $asset = DB::table('studio_assets')->where('position', 1)->value('id');
        $this->assertNotNull($asset);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->get("/media/$asset")->assertNotFound();
        $this->post($url, ['action' => 'submit'])->assertNotFound();
        $this->actingAs($owner)->post($url, ['action' => 'submit'])->assertRedirect();
        $this->post($review, ['decision' => 'publish', 'approve_rights' => 1])->assertForbidden();
        $this->post($url, ['action' => 'remove', 'position' => 1])->assertConflict();
        $this->actingAs($viewer)->get('/')->assertDontSee('Moonrise');
        $this->actingAs($admin)->get($url)->assertOk();
        $this->post($review, ['decision' => 'return', 'feedback' => 'Check audio'])->assertRedirect();
        $this->actingAs($owner)->get($url)->assertSee('Check audio');
        $this->post($url, ['action' => 'submit'])->assertRedirect();
        $this->actingAs($admin)->post($review, ['decision' => 'publish', 'approve_rights' => 1])->assertRedirect();
        $this->actingAs($viewer)->get('/')->assertOk()->assertSee('Moonrise');
        $this->get("/media/$asset", ['Range' => 'bytes=5-70'])->assertStatus(206)->assertContent(file_get_contents(resource_path('media/s1.mp4'), false, null, 5, 66));
        $this->actingAs($admin)->post($review, ['decision' => 'unpublish', 'feedback' => 'Editing'])->assertRedirect();
        $this->actingAs($viewer)->get("/media/$asset")->assertNotFound();
    }
}
