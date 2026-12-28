<?php

namespace App\Http\Controllers;

use App\PilotRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PilotController extends Controller
{
    private const FILTERS = [
        'days' => 'nullable|integer|in:0,7,30',
        'sort' => 'nullable|in:started,finished,completion,joined,conversion',
    ];

    public function save(Request $request)
    {
        $filters = $request->validate(self::FILTERS);
        $rules = $request->validate([
            'min_viewers' => 'required|integer|min:1|max:1000000000',
            'green_finish' => 'required|numeric|decimal:0,2|between:0,100',
            'green_signup' => 'required|numeric|decimal:0,2|between:0,100',
            'pause_finish' => 'required|numeric|decimal:0,2|between:0,100|lte:green_finish',
            'pause_signup' => 'required|numeric|decimal:0,2|between:0,100|lte:green_signup',
        ], [
            'pause_finish.lte' => 'The pause finish rate cannot exceed the greenlight finish rate.',
            'pause_signup.lte' => 'The pause signup rate cannot exceed the greenlight signup rate.',
        ]);
        DB::table('pilot_thresholds')->upsert([
            'id' => 1, 'updated_by' => $request->user()->id, 'updated_at' => now('UTC'),
        ] + $rules, ['id']);

        return redirect()->route('admin.pilots', $filters)->with('notice', 'Thresholds saved for all admins. Recommendations updated.');
    }

    public function __invoke(Request $request)
    {
        $data = $request->validate(self::FILTERS);
        $rules = (array) DB::table('pilot_thresholds')->find(1) + PilotRules::DEFAULTS;
        $labels = PilotRules::LABELS;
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

        $pilots = collect($titles)->map(function ($title, $code) use ($stats, $clips, $rules) {
            $row = $stats->get($clips[$code]);
            $started = (int) ($row->starts ?? 0);
            $finished = (int) ($row->finishes ?? 0);
            $tracked = (int) ($row->tracked ?? 0);
            $joined = (int) ($row->signups ?? 0);
            $completion = $started ? 100 * $finished / $started : null;
            $conversion = $tracked ? 100 * $joined / $tracked : null;

            $pilot = compact('code', 'title', 'started', 'finished', 'tracked', 'joined', 'completion', 'conversion');

            return $pilot + PilotRules::evaluate($pilot, $rules);
        })->sortByDesc(fn ($pilot) => $pilot['started'])->sortByDesc(fn ($pilot) => $pilot[$sort] ?? -1);

        return response()->view('pilots', compact('pilots', 'days', 'sort', 'rules', 'labels'))
            ->header('Cache-Control', 'private, no-store');
    }
}
