<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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
