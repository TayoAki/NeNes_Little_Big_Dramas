<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshSeries;
use App\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ViewingController extends Controller
{
    private static function audience(Request $r): string
    {
        return $r->user() ? 'u'.$r->user()->id : hash_hmac('sha256', $r->session()->getId(), config('app.key'));
    }

    public static function history(Request $r)
    {
        if (! $r->user()) {
            return [];
        }

        return DB::table('viewing')->where('audience', self::audience($r))->where('hidden', false)
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(500)->get(['clip', 'cursor_ms', 'duration_ms', 'completed_at', 'updated_at']);
    }

    public function clear(Request $r)
    {
        DB::table('viewing')->where('audience', self::audience($r))->update(['hidden' => true, 'cursor_ms' => 0]);

        return response()->noContent();
    }

    public function record(Request $r)
    {
        $data = $r->validate(['clip' => ['required', 'string', 'regex:/^(?:w[12]|[rhtdfc]1|a[1-9][0-9]{0,17})$/D'],
            'cursor' => 'required|integer|min:0|max:21600000', 'duration' => 'required|integer|min:1|max:21600000',
            'ranges' => 'present|array|list|max:32', 'ranges.*' => 'array|list|size:2', 'ranges.*.*' => 'integer|min:0|max:21600000']);
        $clip = $data['clip'];
        $series = $clip[0];
        if ($series === 'a') {
            $a = Release::asset((int) substr($clip, 1));
            abort_unless($a && $a->position && Release::available($a) && Gate::allows('view-studio-asset', $a), 404);
            $series = 'a'.$a->id;
        } else {
            abort_unless($clip[1] === '1' || ($r->user() && DB::table('unlocks')->where('user_id', $r->user()->id)->where('episode', $clip)->exists()), 403);
        }
        $key = ['audience' => self::audience($r), 'clip' => $clip];
        $now = now('UTC');
        abort_if($data['cursor'] > $data['duration'], 422);
        foreach ($data['ranges'] as [$start,$end]) {
            abort_if($start >= $end || $end > $data['duration'] || $end - $start > 30000, 422);
        }

        return DB::transaction(function () use ($key, $series, $data, $now) {
            $row = DB::table('viewing')->where($key)->lockForUpdate()->first();
            if (! $row) {
                DB::table('viewing')->insertOrIgnore($key + ['series' => $series, 'duration_ms' => $data['duration'], 'cursor_ms' => 0, 'ranges' => '[]', 'created_at' => $now, 'updated_at' => $now]);
                $row = DB::table('viewing')->where($key)->lockForUpdate()->firstOrFail();
            }
            $duration = $row->duration_ms;
            abort_if(abs($duration - $data['duration']) > max(1500, $duration * 0.02), 422);
            $ranges = array_merge(json_decode($row->ranges, true), $data['ranges']);
            sort($ranges);
            $merged = [];
            $watched = 0;
            foreach ($ranges as [$from,$to]) {
                $to = min($duration, $to);
                if ($to <= $from) {
                    continue;
                }
                $last = count($merged) - 1;
                if ($last >= 0 && $from <= $merged[$last][1]) {
                    $watched += max(0, $to - $merged[$last][1]);
                    $merged[$last][1] = max($merged[$last][1], $to);
                } else {
                    $merged[] = [$from, $to];
                    $watched += $to - $from;
                }
            }
            abort_if(count($merged) > 4096, 422);
            $done = $row->completed_at ?? ($watched >= 0.9 * $duration ? $now : null);
            if (! $row->hidden && (int) $row->cursor_ms === min($data['cursor'], $duration) && $row->ranges === json_encode($merged) && substr($row->updated_at, 0, 10) === $now->toDateString()) {
                return ['completed' => (bool) $done, 'watched' => $watched];
            }
            DB::table('viewing')->where('id', $row->id)->update(['ranges' => json_encode($merged), 'cursor_ms' => min($data['cursor'], $duration), 'completed_at' => $done, 'hidden' => false, 'updated_at' => $now]);
            if (count($data['ranges']) && ($row->ranges === '[]' || substr($row->updated_at, 0, 10) !== $now->toDateString())) {
                DB::table('view_days')->insertOrIgnore(['audience' => $key['audience'], 'series' => $series, 'day' => $now->toDateString()]);
            }

            return ['completed' => (bool) $done, 'watched' => $watched];
        }, 3);
    }

    public static function stats(int $id): array
    {
        $db = DB::connection(config('viewer.reports'));
        $row = $db->table('series_reports')->where('series_id', $id)->first();
        if ((! $row || $row->updated_at < now()->subMinutes(10)->toDateTimeString()) && ! app()->runningUnitTests()) {
            RefreshSeries::dispatch($id)->onConnection(config('viewer.report_queue'));
        }

        return $row ? (array) $row : ['total' => 0, 'finished' => 0, 'eligible' => 0, 'returned' => 0, 'updated_at' => null];
    }

    public static function aggregate(int $id): array
    {
        $db = DB::connection(config('viewer.reader'));
        $clips = $db->table('studio_assets')->where('show_id', $id)->where('position', '>', 0)->pluck('id')->map(fn ($n) => 'a'.$n);
        $series = 'a'.$id;
        $now = now('UTC');
        $viewers = $db->table('viewing')->where('series', $series)->whereIn('clip', $clips)->where('ranges', '!=', '[]')
            ->selectRaw('audience, min(created_at) as started, count(completed_at) as finished, max(completed_at) as last_completion')
            ->groupBy('audience');
        $total = $finished = $eligible = $returned = 0;
        $days = $db->table('view_days')->where('series', $series)->get(['audience', 'day'])->groupBy('audience');
        foreach ($viewers->cursor() as $viewer) {
            $total++;
            $start = Carbon::parse($viewer->started, 'UTC');
            if ($viewer->finished == $clips->count() && $viewer->last_completion <= $start->copy()->addDays(7)->toDateTimeString()) {
                $finished++;
            }
            $next = $start->copy()->addDay()->toDateString();
            if ($next < $now->toDateString()) {
                $eligible++;
                if (($days[$viewer->audience] ?? collect())->contains('day', $next)) {
                    $returned++;
                }
            }
        }

        return compact('total', 'finished', 'eligible', 'returned');
    }
}
