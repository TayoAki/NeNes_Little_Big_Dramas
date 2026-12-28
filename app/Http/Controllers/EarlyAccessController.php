<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EarlyAccessController extends Controller
{
    public const PREVIEWS = [
        'w' => 'The Plus One',
        'r' => 'Reunion Rules',
        'h' => 'After Hours',
        't' => 'The Last Toast',
        'd' => 'Double Life',
        'f' => 'Family Money',
        'c' => 'Second Chances',
    ];

    private static function key(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), config('app.key'));
    }

    public static function summary(int $days = 0): array
    {
        $since = $days ? now()->subDays($days) : null;
        $counts = DB::table('early_access')->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->selectRaw('source, count(*) as signups')->groupBy('source')
            ->orderByDesc('signups')->orderBy('source')->pluck('signups', 'source');

        $titles = ['home' => 'General signup'] + self::PREVIEWS;
        $ids = $counts->keys()->filter(fn ($code) => str_starts_with($code, 'a'))->map(fn ($code) => substr($code, 1));
        foreach (DB::table('shows')->whereIntegerInRaw('id', $ids)->pluck('title', 'id') as $id => $title) {
            $titles['a'.$id] = $title;
        }

        $total = $counts->sum();
        $ranking = $counts->except('home')->filter(fn ($count, $code) => isset($titles[$code]));
        $general = $counts->get('home', 0);
        $unknown = $total - $general - $ranking->sum();

        return compact('counts', 'titles', 'ranking', 'total', 'general', 'unknown', 'since', 'days');
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'days' => 'nullable|integer|in:0,7,30',
            'source' => 'nullable|string|max:32',
        ]);
        $summary = self::summary((int) ($data['days'] ?? 0));
        $source = $data['source'] ?? '';
        $since = $summary['since'];
        // Exact-match lookup keeps plaintext addresses out of URLs and access logs.
        $email = $request->isMethod('post') ? ($request->validate(['email' => 'required|string|email:rfc|max:254'])['email']) : '';
        $entries = DB::table('early_access')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($source !== '', fn ($q) => $q->where('source', $source))
            ->when($email !== '', fn ($q) => $q->where('email_key', self::key($email)))
            ->orderByDesc('id')->paginate(25)->appends($request->only('source', 'days'))->fragment('signups');

        foreach ($entries as $entry) {
            $entry->email = Crypt::decryptString($entry->address);
        }

        return response()->view('early-access', $summary + compact('entries', 'source', 'email'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function reserve(Request $request)
    {
        abort_unless(config('viewer.early_access'), 410);
        $data = $request->validate([
            'email' => 'required|string|email:rfc|max:254',
            'source' => ['nullable', 'string', 'regex:/^(home|[wrhtdfc]|a[1-9][0-9]{0,17})$/D'],
        ]);
        $email = strtolower(trim($data['email']));
        $source = $data['source'] ?? 'home';
        $now = now('UTC');
        DB::transaction(function () use ($email, $source, $now, $request) {
            $new = DB::table('early_access')->insertOrIgnore([
                'email_key' => self::key($email),
                'address' => Crypt::encryptString($email),
                'coins' => config('viewer.launch_bonus'),
                'source' => $source,
                'created_at' => $now,
            ]);
            if ($new && $source !== 'home') {
                DB::table('pilot_signups')->insertOrIgnore([
                    'series' => $source,
                    'audience' => ViewingController::audience($request),
                    'joined_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
            }
        }, 3);

        return response()->json(['reserved' => true])->header('Cache-Control', 'no-store');
    }

    public function claim(Request $request, int $id)
    {
        abort_if(config('viewer.early_access'), 403);

        return DB::transaction(function () use ($request, $id) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $entry = DB::table('early_access')->where('id', $id)->lockForUpdate()->first();
            abort_unless($entry && hash_equals($entry->email_key, self::key($user->email)), 403);
            $claimed = $entry->claimed_at || DB::table('early_access')->where('claimed_by', $user->id)->exists();
            if ($request->isMethod('post') && ! $claimed) {
                DB::table('early_access')->where('id', $id)->update(['claimed_at' => now(), 'claimed_by' => $user->id]);
                $user->increment('coins', $entry->coins);
                $claimed = true;
            }

            return response()->view('launch', ['coins' => $entry->coins, 'claimed' => $claimed])
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        });
    }
}
