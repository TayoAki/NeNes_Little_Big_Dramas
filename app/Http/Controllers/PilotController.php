<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PilotController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'days' => 'nullable|integer|in:0,7,30',
            'sort' => 'nullable|in:started,finished,completion,joined,conversion',
        ]);
        $days = (int) ($data['days'] ?? 0);
        $sort = $data['sort'] ?? 'joined';
        $since = $days ? now('UTC')->subDays($days) : null;
        $titles = EarlyAccessController::PREVIEWS;
        $clips = [];
        foreach ($titles as $code => $title) {
            $clips[$code] = $code.'1';
        }
        $uploads = DB::table('shows as s')->join('studio_assets as a', 'a.show_id', '=', 's.id')
            ->where('a.position', 1)->where('s.status', 'published')->get(['s.id', 's.title', 'a.id as asset']);
        foreach ($uploads as $show) {
            $titles['a'.$show->id] = $show->title;
            $clips['a'.$show->id] = 'a'.$show->asset;
        }

        // Both tables enforce uniqueness per audience and clip or show.
        $stats = DB::table('viewing as v')->leftJoin('pilot_signups as p', function ($join) {
            $join->on('p.series', '=', 'v.series')->on('p.audience', '=', 'v.audience')
                ->on('p.joined_at', '>=', 'v.played_at');
        })->whereIn('v.clip', array_values($clips))->where('v.ranges', '!=', '[]')
            ->when($since, fn ($q) => $q->whereRaw('coalesce(v.played_at, v.created_at) >= ?', [$since]))
            ->groupBy('v.clip')->selectRaw('v.clip, count(*) as starts, count(v.completed_at) as finishes,
                count(v.played_at) as tracked, count(p.audience) as signups')->get()->keyBy('clip');

        $pilots = collect($titles)->map(function ($title, $code) use ($stats, $clips) {
            $row = $stats->get($clips[$code]);
            $started = (int) ($row->starts ?? 0);
            $finished = (int) ($row->finishes ?? 0);
            $tracked = (int) ($row->tracked ?? 0);
            $joined = (int) ($row->signups ?? 0);
            $completion = $started ? 100 * $finished / $started : null;
            $conversion = $tracked ? 100 * $joined / $tracked : null;

            return compact('code', 'title', 'started', 'finished', 'tracked', 'joined', 'completion', 'conversion');
        })->sortByDesc(fn ($pilot) => $pilot['started'])->sortByDesc(fn ($pilot) => $pilot[$sort] ?? -1);

        return response()->view('pilots', compact('pilots', 'days', 'sort'))
            ->header('Cache-Control', 'private, no-store');
    }
}
