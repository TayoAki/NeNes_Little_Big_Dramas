<?php

namespace App;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ProgressBatch
{
    private static function coverage(array $previous, array $incoming, int $duration): array
    {
        $ranges = array_merge($previous, $incoming);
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

        return [$merged, $watched];
    }

    public static function save(array $key, string $series, array $data, Carbon $now): array
    {
        return DB::transaction(function () use ($key, $series, $data, $now) {
            $row = DB::table('viewing')->where($key)->lockForUpdate()->first();
            if (! $row) {
                DB::table('viewing')->insertOrIgnore($key + ['series' => $series, 'duration_ms' => $data['duration'], 'cursor_ms' => 0, 'ranges' => '[]', 'created_at' => $now, 'updated_at' => $now]);
                $row = DB::table('viewing')->where($key)->lockForUpdate()->firstOrFail();
            }
            $duration = $row->duration_ms;
            abort_if(abs($duration - $data['duration']) > max(1500, $duration * 0.02), 422);
            [$merged,$watched] = self::coverage(json_decode($row->ranges, true), $data['ranges'], $duration);
            $done = $row->completed_at ?? ($watched >= 0.9 * $duration ? $now : null);
            if (! $row->hidden && (int) $row->cursor_ms === min($data['cursor'], $duration) && $row->ranges === json_encode($merged) && substr($row->updated_at, 0, 10) === $now->toDateString()) {
                return ['completed' => (bool) $done, 'watched' => $watched];
            }
            $played = $row->played_at;
            if ($row->ranges === '[]' && $watched > 0) {
                $played = $now->format('Y-m-d H:i:s.u');
            }
            DB::table('viewing')->where('id', $row->id)->update(['played_at' => $played, 'ranges' => json_encode($merged), 'cursor_ms' => min($data['cursor'], $duration), 'completed_at' => $done, 'hidden' => false, 'updated_at' => $now]);
            if (count($data['ranges']) && ($row->ranges === '[]' || substr($row->updated_at, 0, 10) !== $now->toDateString())) {
                DB::table('view_days')->insertOrIgnore(['audience' => $key['audience'], 'series' => $series, 'day' => $now->toDateString()]);
            }

            return ['completed' => (bool) $done, 'watched' => $watched];
        }, 3);
    }

    // One consumer group. Lock the oldest events until all changes commit together.
    public static function drain(): int
    {
        return DB::transaction(function () {
            $events = DB::table('progress_inbox')->orderBy('id')->limit(200)->lockForUpdate()->get();
            if ($events->isEmpty()) {
                return 0;
            }
            $rows = [];
            $days = [];
            $existing = DB::table('viewing')->whereIn('audience', $events->pluck('audience')->unique()->values()->all())
                ->whereIn('clip', $events->map(fn ($event) => json_decode($event->payload, true)['clip'])->unique()->values()->all())
                ->lockForUpdate()->get()->keyBy(fn ($row) => $row->audience.':'.$row->clip);
            foreach ($events as $event) {
                $data = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
                $id = $event->audience.':'.$data['clip'];
                $now = $event->received_at;
                $row = $rows[$id] ?? (isset($existing[$id]) ? (array) $existing[$id] : [
                    'audience' => $event->audience, 'clip' => $data['clip'], 'series' => $event->series,
                    'duration_ms' => $data['duration'], 'created_at' => $now, 'played_at' => null, 'completed_at' => null, 'ranges' => '[]',
                ]);
                unset($row['id']);
                $duration = $row['duration_ms'];
                try {
                    abort_if(abs($duration - $data['duration']) > max(1500, $duration * 0.02), 422);
                    [$merged,$watched] = self::coverage(json_decode($row['ranges'], true), $data['ranges'], $duration);
                } catch (HttpException $e) {
                    if ($e->getStatusCode() !== 422) {
                        throw $e;
                    }
                    logger()->warning('progress.invalid_coverage', ['event' => $event->id]);

                    continue;
                }
                if ($row['ranges'] === '[]' && $watched > 0) {
                    $row['played_at'] = $data['received'] ?? null;
                }
                if ($watched >= 0.9 * $duration) {
                    $row['completed_at'] ??= $now;
                }
                if ($data['ranges']) {
                    $day = substr($now, 0, 10);
                    $days[$event->audience.':'.$event->series.':'.$day] = ['audience' => $event->audience, 'series' => $event->series, 'day' => $day];
                }
                $rows[$id] = array_replace($row, ['cursor_ms' => min($duration, $data['cursor']), 'ranges' => json_encode($merged), 'updated_at' => $now, 'hidden' => false]);
            }
            if ($rows) {
                DB::table('viewing')->upsert(array_values($rows), ['audience', 'clip'], ['cursor_ms', 'ranges', 'updated_at', 'completed_at', 'hidden', 'played_at']);
            }
            if ($days) {
                DB::table('view_days')->insertOrIgnore(array_values($days));
            }
            DB::table('progress_inbox')->whereIn('id', $events->pluck('id'))->delete();

            return $events->count();
        }, 3);
    }
}
