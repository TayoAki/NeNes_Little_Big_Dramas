<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Release
{
    public static function available(object $show): bool
    {
        $today = now('UTC')->toDateString();
        if ($show->status !== 'published' || ! $show->approved_at || ! $show->rights_ref || ! $show->starts || $show->starts > $today || $show->ends < $today) {
            return false;
        }
        if ($show->rating !== 'all' && ! session('adult')) {
            return false;
        }
        if ($show->territories === '*') {
            return true;
        }
        // Only enable this behind a proxy that strips client-supplied values.
        $header = config('viewer.country_header');
        $country = $header ? strtoupper((string) request()->header($header)) : '';

        return preg_match('/^[A-Z]{2}$/D', $country) && in_array($country, explode(',', (string) $show->territories), true);
    }

    public static function check(object $show): void
    {
        if (! $show->rights_ref || ! $show->territories || ! $show->starts || ! $show->ends || $show->ends < now('UTC')->toDateString() || $show->starts > $show->ends) {
            throw ValidationException::withMessages(['rights_ref' => 'Add a current or future license, dates and permitted territories.']);
        }
        if ($show->territories !== '*' && ! config('viewer.country_header')) {
            throw ValidationException::withMessages(['territories' => 'Configure a trusted country source before releasing restricted titles.']);
        }
        $assets = DB::table('studio_assets')->where('show_id', $show->id)->orderBy('position')->get(['position', 'stream_state']);
        if ($assets->count() < 2 || $assets->pluck('position')->all() !== range(0, $assets->count() - 1) || $assets->contains(fn ($a) => $a->stream_state && $a->stream_state !== 'ready')) {
            throw ValidationException::withMessages(['file' => 'A cover and a complete sequence of ready episodes are required.']);
        }
    }

    public static function asset(int $id, bool $lock = false): ?object
    {
        $q = DB::table('studio_assets as a')->join('shows as s', 's.id', '=', 'a.show_id')->where('a.id', $id);
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first(['s.*', 'a.id as asset_id', 'a.position', 'a.stream_video', 'a.stream_library', 'a.stream_state', 'a.mime', 'a.bytes']);
    }

    public static function allows(?User $user, object $a): bool
    {
        if ($user?->can('admin') || ($user?->can('studio') && $a->owner_id === $user->id)) {
            return true;
        }

        return self::available($a) && ($a->position <= $a->free_count || ($user && DB::table('unlocks')->where('user_id', $user->id)->where('episode', 'a'.$a->asset_id)->exists()));
    }
}
