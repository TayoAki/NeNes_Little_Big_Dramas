<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshSeries;
use App\ProgressBatch;
use App\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ViewingController extends Controller
{
    public static function audience(Request $r): string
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

        if (! $r->user() && config('viewer.batch_guests')) {
            DB::table('progress_inbox')->insert([
                'audience' => $key['audience'], 'series' => $series,
                'payload' => json_encode($data + ['received' => $now->format('Y-m-d H:i:s.u')], JSON_THROW_ON_ERROR), 'received_at' => $now,
            ]);

            return response()->json(['queued' => true], 202);
        }

        return ProgressBatch::save($key, $series, $data, $now);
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
