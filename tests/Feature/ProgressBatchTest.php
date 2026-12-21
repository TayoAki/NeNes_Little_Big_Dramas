<?php

namespace Tests\Feature;

use App\Models\User;
use App\ProgressBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProgressBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_batch_merges_overlaps_and_keeps_original_day(): void
    {
        config(['viewer.batch_guests' => true]);
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('a', 40));
        $this->travelTo(now('UTC')->startOfDay()->subMinute());
        $data = ['clip' => 'w1', 'duration' => 24000, 'cursor' => 10000, 'ranges' => [[0, 10000]]];
        $this->postJson('/viewing', $data)->assertAccepted();
        $this->postJson('/viewing', $data)->assertAccepted();
        $this->assertDatabaseCount('viewing', 0);
        $this->travel(4)->minutes();
        $this->get('/ready')->assertStatus(503);
        $this->assertSame(2, ProgressBatch::drain());
        $this->get('/ready')->assertOk();
        $this->assertDatabaseHas('viewing', ['ranges' => '[[0,10000]]', 'completed_at' => null]);
        $this->postJson('/viewing', array_replace($data, ['cursor' => 24000, 'ranges' => [[9000, 24000]]]))->assertAccepted();
        $this->artisan('progress:drain', ['--once' => true])->assertSuccessful();
        $this->assertSame(0, ProgressBatch::drain());
        $this->assertDatabaseCount('viewing', 1);
        $this->assertNotNull(DB::table('viewing')->value('completed_at'));
        $this->assertDatabaseHas('viewing', ['cursor_ms' => 24000, 'ranges' => '[[0,24000]]']);
        $this->assertDatabaseCount('view_days', 2);
    }

    public function test_access_checks_precede_enqueue_and_members_still_sync_immediately(): void
    {
        config(['viewer.batch_guests' => true]);
        $data = ['clip' => 'w1', 'duration' => 24000, 'cursor' => 5000, 'ranges' => [[0, 5000]]];
        $this->postJson('/viewing', ['clip' => 'w2'] + $data)->assertForbidden();
        $this->postJson('/viewing', ['ranges' => [[8000, 7000]]] + $data)->assertUnprocessable();
        $this->actingAs(User::factory()->create())->postJson('/viewing', $data)->assertOk()->assertJsonPath('watched', 5000);
        $this->assertDatabaseCount('progress_inbox', 0);
        $this->delete('/viewing')->assertNoContent();
        $this->assertDatabaseHas('viewing', ['hidden' => true]);
    }
}
