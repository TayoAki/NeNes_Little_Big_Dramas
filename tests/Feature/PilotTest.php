<?php

namespace Tests\Feature;

use App\Models\User;
use App\ProgressBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PilotTest extends TestCase
{
    use RefreshDatabase;

    private function play(string $clip, array $ranges): void
    {
        $this->postJson('/viewing', ['clip' => $clip, 'duration' => 24000, 'cursor' => 24000, 'ranges' => $ranges])->assertSuccessful();
    }

    private function report(string $filters = '')
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin/pilots'.$filters)->assertOk()->viewData('pilots');
    }

    public function test_report_is_private_and_deduplicates_real_coverage_and_signups(): void
    {
        $this->get('/admin/pilots')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['role' => 'creator']))->get('/admin/pilots')->assertForbidden();
        $this->play('w1', [[0, 12000]]);
        $this->play('w1', [[0, 12000]]);
        $this->play('w1', [[12000, 21600]]);
        $this->postJson('/early-access', ['email' => 'first@example.com', 'source' => 'w'])->assertOk();
        $this->postJson('/early-access', ['email' => 'second@example.com', 'source' => 'w'])->assertOk();
        $this->actingAs(User::factory()->create());
        $this->play('w1', [[23000, 24000]]);
        $this->play('r1', []);
        $this->postJson('/early-access', ['email' => 'first@example.com', 'source' => 'w'])->assertOk();
        $this->actingAs(User::factory()->create());
        $this->postJson('/early-access', ['email' => 'before@example.com', 'source' => 'h'])->assertOk();
        $this->travel(1)->seconds();
        $this->play('h1', [[0, 24000]]);
        $rows = $this->report();
        $this->assertSame(2, $rows['w']['started']);
        $this->assertSame(1, $rows['w']['finished']);
        $this->assertEquals(50, $rows['w']['completion']);
        $this->assertEquals(50, $rows['w']['conversion']);
        $this->assertSame(0, $rows['h']['joined']);
        $this->assertNull($rows['r']['conversion']);
        $this->assertSame('h', $this->report('?sort=completion')->keys()->first());
        $this->travel(8)->days();
        $this->assertSame(0, $this->report('?days=7')['w']['started']);
        $this->assertSame(2, $this->report('?days=30')['w']['started']);
    }

    public function test_guest_signup_matches_the_play_before_batch_processing(): void
    {
        config(['viewer.batch_guests' => true]);
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
        $this->play('h1', [[0, 24000]]);
        $this->travel(1)->seconds();
        $this->postJson('/early-access', ['email' => 'guest@example.com', 'source' => 'h'])->assertOk();
        $this->travel(5)->minutes();
        ProgressBatch::drain();
        $this->assertEquals(100, $this->report()['h']['conversion']);
        DB::table('viewing')->update(['played_at' => null]);
        $row = $this->report()['h'];
        $this->assertSame(1, $row['finished']);
        $this->assertNull($row['conversion']);
    }

    public function test_only_the_current_first_creator_episode_counts(): void
    {
        $owner = User::factory()->create();
        $show = DB::table('shows')->insertGetId(['owner_id' => $owner->id, 'title' => 'Pilot', 'status' => 'published',
            'genre' => 'Drama', 'synopsis' => 'Pilot', 'approved_at' => now(), 'rights_ref' => 'test',
            'territories' => '*', 'starts' => now()->subDay()->toDateString(), 'ends' => now()->addDay()->toDateString(), 'free_count' => 2]);
        $this->actingAs($owner);
        foreach ([2, 1] as $position) {
            $asset = DB::table('studio_assets')->insertGetId(['show_id' => $show, 'label' => 'Part', 'position' => $position,
                'mime' => 'video/mp4', 'bytes' => 10, 'payload' => 'data']);
            $this->play('a'.$asset, [[0, $position === 1 ? 24000 : 500]]);
        }
        $this->postJson('/early-access', ['email' => 'creator@example.com', 'source' => 'a'.$show])->assertOk();
        $row = $this->report()['a'.$show];
        $this->assertSame(1, $row['started']);
        $this->assertSame(1, $row['finished']);
        $this->assertSame(1, $row['joined']);
    }
}
