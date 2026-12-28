<?php

use App\Http\Controllers\EarlyAccessController;
use App\Http\Controllers\PilotController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\ViewingController;
use App\Models\User;
use App\Release;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

Route::get('/ready', function () {
    DB::select('select 1');
    Cache::store(config('viewer.shared_store'))->get('ready');

    if (config('viewer.batch_guests') && DB::table('progress_inbox')->where('received_at', '<', now('UTC')->subMinutes(2))->exists()) {
        return response()->json(['ready' => false], 503)->header('Cache-Control', 'no-store');
    }

    return response()->json(['ready' => true])->header('Cache-Control', 'no-store');
})->middleware('throttle:60,1');
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [RecoveryController::class, 'form'])->name('password.request');
    Route::post('/forgot-password', [RecoveryController::class, 'send'])->middleware('throttle:signin');
    Route::get('/reset-password/{token}', [RecoveryController::class, 'form'])->name('password.reset');
    Route::post('/reset-password', [RecoveryController::class, 'reset'])->middleware('throttle:signin');
});

Route::view('/login', 'login')->middleware('guest')->name('login');
Route::post('/login', function (Request $request) {
    $credentials = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:72']);
    if ($request->boolean('register')) {
        $request->validate(['email' => 'unique:users,email', 'password' => 'min:12|confirmed']);
        Auth::login(User::create(['name' => 'Viewer'] + $credentials));
    } elseif (! Auth::attempt($credentials)) {
        throw ValidationException::withMessages(['email' => 'Check your email and password.']);
    }
    $request->session()->regenerate();

    if ($request->boolean('import_guest')) {
        $request->session()->flash('import_guest_for', Auth::id());
    }

    // Only accept the internal player route, never an arbitrary return URL.
    $play = $request->input('play');
    if (is_string($play) && preg_match('~^[1-9][0-9]{0,14}/[1-9][0-9]{0,3}$~D', $play)) {
        $request->session()->forget('url.intended');

        return redirect('/#play/'.$play);
    }

    return redirect()->intended('/');
})->middleware(['guest', 'throttle:signin']);

Route::get('/', function (Request $request) {
    $user = $request->user();
    $grants = $user ? DB::table('unlocks')->where('user_id', $user->id)->pluck('episode') : [];

    $price = config('viewer.unlock_price');
    $history = ViewingController::history($request);
    ['shows' => $shows,'next' => $next] = StudioController::catalog();
    $importGuest = $user && $request->session()->pull('import_guest_for') === $user->id;

    return response()->view('viewer', compact('user', 'grants', 'shows', 'next', 'importGuest', 'price', 'history'))->header('Cache-Control', 'private, no-store');
});

Route::get('/catalog', function (Request $r) {
    $data = $r->validate(['page' => 'required|integer|min:1|max:100000']);

    return response()->json(StudioController::catalog((int) $data['page']))->header('Cache-Control', 'private, no-store');
})->middleware('throttle:viewer');

Route::get('/samples/{clip}.{format}', function (Request $request, string $clip, string $format) {
    abort_if($format === 'vtt' && ! str_starts_with($clip, 'w'), 404);
    abort_unless(str_ends_with($clip, '1') || ($request->user() && DB::table('unlocks')
        ->where('user_id', $request->user()->id)->where('episode', $clip)->exists()), 403);

    return response()->file(resource_path("media/$clip.$format"), [
        'Content-Type' => $format === 'vtt' ? 'text/vtt' : 'video/mp4',
        'Cache-Control' => 'private, no-store',
    ]);
})->where('clip', 'w[12]|[rhtdfc]1')->where('format', 'mp4|vtt');

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    });

    Route::post('/unlock/{clip}', function (Request $request, string $clip) {
        return DB::transaction(function () use ($request, $clip) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (str_starts_with($clip, 'a')) {
                $a = Release::asset((int) substr($clip, 1), true);
                abort_unless($a && Release::available($a) && $a->position > $a->free_count && (! $a->stream_video || $a->stream_state === 'ready'), 404);
            }
            $key = ['user_id' => $user->id, 'episode' => $clip];
            if (! DB::table('unlocks')->where($key)->exists()) {
                $price = config('viewer.unlock_price');
                abort_if($user->coins < $price, 409, 'Insufficient coins');
                $user->decrement('coins', $price);
                DB::table('unlocks')->insert($key + ['cost' => $price, 'created_at' => now()]);
            }

            return ['coins' => $user->coins, 'clip' => $clip];
        }, 3);
    })->where('clip', 'w2|a[1-9][0-9]{0,17}')->middleware('throttle:30,1');
});

require __DIR__.'/studio.php';

Route::post('/viewing', [ViewingController::class, 'record'])->middleware('throttle:viewer');
Route::delete('/viewing', [ViewingController::class, 'clear'])->middleware('auth');
Route::post('/audience', function (Request $request) {
    $request->session()->put('adult', $request->boolean('adult'));

    return redirect('/#Profile');
});

Route::get('/admin/pilots', PilotController::class)->name('admin.pilots')->middleware(['auth', 'can:admin', 'throttle:60,1']);
Route::post('/admin/pilots/thresholds', [PilotController::class, 'save'])->middleware(['auth', 'can:admin', 'throttle:20,1']);
Route::match(['get', 'post'], '/admin/early-access', [EarlyAccessController::class, 'report'])
    ->middleware(['auth', 'can:admin', 'throttle:60,1']);
Route::post('/early-access', [EarlyAccessController::class, 'reserve'])->middleware('throttle:20,1');
Route::match(['get', 'post'], '/launch/{id}', [EarlyAccessController::class, 'claim'])
    ->whereNumber('id')->middleware(['signed', 'auth', 'throttle:20,1'])->name('launch.claim');
