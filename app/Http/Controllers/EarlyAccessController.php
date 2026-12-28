<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EarlyAccessController extends Controller
{
    private static function key(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), config('app.key'));
    }

    public function reserve(Request $request)
    {
        abort_unless(config('viewer.early_access'), 410);
        $data = $request->validate([
            'email' => 'required|string|email:rfc|max:254',
            'source' => ['nullable', 'string', 'regex:/^(home|[wrhtdfc]|a[1-9][0-9]{0,17})$/D'],
        ]);
        $email = strtolower(trim($data['email']));
        DB::table('early_access')->insertOrIgnore([
            'email_key' => self::key($email),
            'address' => Crypt::encryptString($email),
            'coins' => config('viewer.launch_bonus'),
            'source' => $data['source'] ?? 'home',
            'created_at' => now(),
        ]);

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
