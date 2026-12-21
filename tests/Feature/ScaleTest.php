<?php

namespace Tests\Feature;

use App\Jobs\RefreshSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_isolation_paging_and_worker(): void
    {
        $u = User::factory()->create(['role' => 'creator']);
        for ($i = 1; $i <= 26; $i++) {
            $id = DB::table('shows')->insertGetId(['title' => 'Test '.$i, 'owner_id' => $u->id, 'genre' => 'Drama', 'synopsis' => 'Preview', 'starts' => '2025-01-01', 'ends' => '2099-01-01', 'rights_ref' => 'owned', 'status' => 'published', 'published_at' => now(), 'approved_at' => now(), 'territories' => '*', 'rating' => $i === 26 ? '18+' : 'all']);
            $a = DB::table('studio_assets')->insertGetId(['show_id' => $id, 'position' => 1, 'label' => 'Preview', 'mime' => 'video/mp4', 'payload' => '', 'bytes' => 0]);
        }
        // Repeat visits on separate days count as one viewer. Ignore stale visits.
        foreach (range(1, 10) as $visitor) {
            foreach ([0, 1] as $daysAgo) {
                DB::table('view_days')->insert(['series' => 'a25', 'audience' => 'test'.$visitor, 'day' => now('UTC')->subDays($daysAgo)->toDateString()]);
            }
        }
        DB::table('view_days')->insert(['series' => 'a25', 'audience' => 'old', 'day' => now('UTC')->subDays(7)->toDateString()]);
        DB::table('view_days')->insert(['series' => 'a24', 'audience' => 'one', 'day' => now('UTC')->toDateString()]);
        $this->getJson('/catalog?page=1')->assertJsonPath('shows.0.trend', 10)->assertJsonMissingPath('shows.1.trend');
        DB::table('view_days')->whereIn('series', ['a24', 'a25'])->delete();
        $this->getJson('/catalog?page=1')->assertJsonCount(24, 'shows')->assertJsonPath('next', 2)->assertJsonPath('shows.0.name', 'Test 25');
        $this->getJson('/catalog?page=2')->assertJsonCount(1, 'shows');
        $this->withSession(['adult' => true])->getJson('/catalog?page=1')->assertJsonPath('shows.0.name', 'Test 26');
        $this->withSession(['adult' => false])->getJson('/catalog?page=1')->assertJsonPath('shows.0.name', 'Test 25');
        $this->actingAs($u)->get('/creator?page=2')->assertOk()->assertSee('Test 1');
        $payload = ['clip' => 'a'.$a, 'cursor' => 9000, 'duration' => 10000, 'ranges' => [[0, 6000], [3000, 9000]]];
        $this->withSession(['adult' => true])->postJson('/viewing', $payload)->assertOk()->assertJsonPath('watched', 9000);
        $this->postJson('/viewing', $payload)->assertJsonPath('completed', true);
        $this->assertDatabaseCount('view_days', 1);
        (new RefreshSeries($id))->handle();
        $this->assertDatabaseHas('series_reports', ['series_id' => $id, 'total' => 1, 'finished' => 1]);
        DB::table('shows')->where('id', $id)->update(['status' => 'draft']);
        $this->getJson('/catalog?page=1')->assertJsonPath('shows.0.name', 'Test 25');
        $this->get('/ready')->assertOk();
    }
}
