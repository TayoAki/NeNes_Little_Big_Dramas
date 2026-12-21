<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_and_draft_visibility_matches_for_both_delivery_methods(): void
    {
        config(['stream.library' => '123', 'stream.api' => 'fake-upload-key', 'stream.token' => 'fake-token', 'stream.host' => 'vz-example.b-cdn.net']);
        $owner = User::factory()->create(['role' => 'creator']);
        $id = DB::table('shows')->insertGetId(['owner_id' => $owner->id, 'title' => 'Winter', 'genre' => 'Drama', 'synopsis' => 'Snow']);
        $file = DB::table('studio_assets')->insertGetId([
            'show_id' => $id, 'position' => 1, 'label' => 'First', 'mime' => 'video/mp4', 'bytes' => 3, 'payload' => base64_encode('abc'),
        ]);
        $stream = DB::table('studio_assets')->insertGetId([
            'show_id' => $id, 'position' => 2, 'label' => 'Second', 'mime' => 'application/vnd.apple.mpegurl', 'bytes' => 0, 'payload' => '',
            'stream_video' => '0fff2af0-44df-4229-99d2-a16d867ac238', 'stream_state' => 'ready', 'stream_library' => '123',
        ]);
        $check = function (int $status) use ($file, $stream) {
            $this->get('/media/'.$file)->assertStatus($status);
            $this->getJson('/stream/'.$stream)->assertStatus($status);
        };
        $check(404);
        DB::table('shows')->where('id', $id)->update(['status' => 'published', 'approved_at' => now(), 'rights_ref' => 'Own', 'starts' => '2020-01-01', 'ends' => '2099-12-31', 'territories' => '*', 'free_count' => 2]);
        $check(200);
        DB::table('shows')->where('id', $id)->update(['status' => 'draft']);
        $check(404);
        $this->actingAs(User::factory()->create(['role' => 'creator']));
        $check(404);
        $this->actingAs($owner);
        $check(200);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $check(200);
    }

    public function test_signed_direct_upload_checks_ownership_ready_state_and_review(): void
    {
        $guid = '0fff2af0-44df-4229-99d2-a16d867ac238';
        $endpoint = 'https://video.bunnycdn.com/library/123/videos';
        Http::preventStrayRequests();
        Http::fake([$endpoint => Http::response(['guid' => $guid]), $endpoint.'/'.$guid => Http::sequence()->push(['guid' => $guid, 'status' => 2])->push(['guid' => $guid, 'status' => 3])]);
        config(['stream.library' => '123', 'stream.api' => 'fake-upload-key', 'stream.token' => 'fake-token', 'stream.host' => 'vz-example.b-cdn.net']);
        $owner = User::factory()->create(['role' => 'creator']);
        $other = User::factory()->create(['role' => 'creator']);
        $admin = User::factory()->create(['role' => 'admin']);
        $viewer = User::factory()->create();
        $this->actingAs($owner)->post('/creator/series', ['title' => 'Winter', 'genre' => 'Comedy', 'synopsis' => 'A snow day.']);
        $id = DB::table('shows')->value('id');
        $url = '/creator/series/'.$id;
        $data = ['label' => 'Episode 1', 'fingerprint' => hash('sha256', 'file')];
        $this->get($url)->assertSee('Full episode')->assertDontSee('fake-upload-key');
        $this->actingAs($viewer)->postJson($url.'/stream', $data)->assertForbidden();
        $this->actingAs($other)->postJson($url.'/stream', $data)->assertNotFound();
        Http::assertNothingSent();
        $ticket = $this->actingAs($owner)->postJson($url.'/stream', $data)->assertOk()->assertDontSee('fake-upload-key')->json();
        $this->assertSame(hash('sha256', '123fake-upload-key'.$ticket['expires'].$guid), $ticket['signature']);
        $asset = $ticket['asset'];
        $this->postJson($url.'/stream', $data)->assertJsonPath('asset', $asset);
        Http::assertSentCount(1);
        $this->postJson($url.'/stream/'.$asset)->assertJsonPath('state', 'processing');
        $this->getJson('/stream/'.$asset)->assertNotFound();
        $this->postJson($url, ['action' => 'submit'])->assertUnprocessable();
        $this->actingAs($other)->postJson($url.'/stream/'.$asset)->assertNotFound();
        $this->actingAs($owner)->postJson($url.'/stream/'.$asset)->assertJsonPath('state', 'ready');
        $this->get('/media/'.$asset)->assertNotFound();
        $this->actingAs($viewer)->getJson('/stream/'.$asset)->assertNotFound();
        $this->actingAs($admin)->getJson('/stream/'.$asset)->assertOk()->assertDontSee('fake-token');
        DB::table('shows')->where('id', $id)->update(['status' => 'published', 'approved_at' => now(), 'rights_ref' => 'Own', 'starts' => '2020-01-01', 'ends' => '2099-12-31', 'territories' => '*', 'free_count' => 2]);
        $play = $this->actingAs($viewer)->getJson('/stream/'.$asset)->assertOk()->json('url');
        $this->assertStringStartsWith('https://vz-example.b-cdn.net/bcdn_token=HS256-', $play);
        $this->assertStringEndsWith('/'.$guid.'/playlist.m3u8', $play);
        $this->actingAs($owner)->postJson($url.'/stream', $data)->assertConflict();
        $this->assertDatabaseHas('studio_assets', ['id' => $asset, 'payload' => '', 'stream_state' => 'ready']);
    }
}
