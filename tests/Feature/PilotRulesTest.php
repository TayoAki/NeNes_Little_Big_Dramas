<?php

namespace Tests\Feature;

use App\Models\User;
use App\PilotRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PilotRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_boundaries_and_mixed_signals(): void
    {
        foreach ([
            [0, null, null, 'collecting'],
            [999, 100, 100, 'collecting'],
            [1000, 70, 15, 'greenlight'],
            [1000, 69.999, 15, 'retest'],
            [1000, 80, 2, 'retest'],
            [1000, 45, 16, 'retest'],
            [1000, 50, 4, 'retest'],
            [1000, 49, 5, 'retest'],
            [1000, 49, 4, 'pause'],
        ] as [$tracked, $completion, $conversion, $expected]) {
            $result = PilotRules::evaluate(compact('tracked', 'completion', 'conversion'), PilotRules::DEFAULTS);
            $this->assertSame($expected, $result['decision']);
            $this->assertNotEmpty($result['reason']);
        }
    }

    public function test_admin_changes_are_shared_and_recompute_without_changing_playback(): void
    {
        $url = '/admin/pilots/thresholds';
        $data = ['min_viewers' => 1, 'green_finish' => 75.5, 'green_signup' => 20, 'days' => 7, 'sort' => 'finished'] + PilotRules::DEFAULTS;
        $this->post($url, $data)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['role' => 'creator']))->post($url, $data)->assertForbidden();
        $this->postJson('/viewing', ['clip' => 'w1', 'cursor' => 24000, 'duration' => 24000, 'ranges' => [[0, 24000]]])->assertOk();
        $this->postJson('/early-access', ['email' => 'fan@example.com', 'source' => 'w'])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/admin/pilots')->assertOk()->assertSee('Adjust thresholds')->assertSee('999 more tracked viewers needed.');
        $this->post($url, $data)->assertRedirect('/admin/pilots?days=7&sort=finished');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $rows = $this->get('/admin/pilots?days=7')->assertOk()->assertSee('75.5% completion')->viewData('pilots');
        $this->assertSame('greenlight', $rows['w']['decision']);
        $this->assertSame('collecting', $rows['r']['decision']);
        $this->postJson($url, ['min_viewers' => 0, 'green_finish' => 101, 'pause_signup' => 22] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors(['min_viewers', 'green_finish', 'pause_signup']);
        $this->assertDatabaseHas('pilot_thresholds', ['min_viewers' => 1, 'green_finish' => 75.5]);
        $this->post($url, PilotRules::DEFAULTS)->assertRedirect('/admin/pilots');
        $this->assertDatabaseCount('pilot_thresholds', 1);
        $this->assertDatabaseCount('viewing', 1);
    }
}
