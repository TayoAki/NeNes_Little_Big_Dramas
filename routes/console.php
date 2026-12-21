<?php

use App\Http\Controllers\StreamController;
use App\Models\User;
use App\ProgressBatch;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Issues a time-limited invitation using only a locally generated SHA-256 digest.
Artisan::command('studio:prepare {digest}', function () {
    $digest = $this->argument('digest');
    if (! preg_match('/^[0-9a-f]{64}$/D', $digest)) {
        $this->error('A SHA-256 digest is required.');

        return 1;
    }

    return DB::transaction(function () use ($digest) {
        $setup = DB::table('studio_setup')->where('id', 1);
        $setup->lockForUpdate()->firstOrFail();
        if (User::where('role', 'admin')->exists()) {
            $this->error('An admin already exists.');

            return 1;
        }
        $setup->update(['digest' => $digest, 'expires_at' => now()->addDays(7)]);
        $this->info('Admin setup enabled for seven days.');

        return 0;
    });
})->purpose('Prepare one-time access for the first administrator');

Artisan::command('progress:drain {--once}', function () {
    do {
        $count = ProgressBatch::drain();
        if (! $count && ! $this->option('once')) {
            usleep(100000);
        }
    } while (! $this->option('once'));
})->purpose('Commit durable guest playback events in batches of up to 200');

Artisan::command('scale:check', function () {
    $checks = [
        'Shared catalog, rate limits and sessions on Redis/Valkey' => config('viewer.shared_store') === 'redis' && config('cache.default') === 'redis' && config('session.driver') === 'redis',
        'Protected Stream configuration present' => StreamController::enabled(),
        'Guest batch processing configured' => (bool) config('viewer.batch_guests'),
        'Guest queue has no event older than two minutes' => ! DB::table('progress_inbox')->where('received_at', '<', now('UTC')->subMinutes(2))->exists(),
    ];
    if ($checks['Shared catalog, rate limits and sessions on Redis/Valkey']) {
        $key = 'scale-check:'.Str::uuid();
        $cache = Cache::store('redis');
        $cache->put($key, 'ok', 30);
        $checks['Cache write and read succeeded'] = $cache->pull($key) === 'ok';
    }
    foreach ($checks as $name => $ok) {
        $this->line(($ok ? 'PASS ' : 'CHECK ').$name);
    }
    $this->line('Check the worker heartbeat, CDN enforcement, autoscaling, alerts and peak capacity separately.');

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Check local scale prerequisites without printing secrets');
