<?php

namespace App\Jobs;

use App\Http\Controllers\ViewingController;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class RefreshSeries implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $tries = 3;

    public function __construct(public int $id) {}

    public function uniqueId(): string
    {
        return 'series-'.$this->id;
    }

    public function handle(): void
    {
        $stats = ViewingController::aggregate($this->id);
        DB::connection(config('viewer.reports'))->table('series_reports')->upsert([['series_id' => $this->id, 'updated_at' => now()] + $stats], ['series_id']);
    }
}
