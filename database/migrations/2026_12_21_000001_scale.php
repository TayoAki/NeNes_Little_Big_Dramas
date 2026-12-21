<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shows', fn (Blueprint $t) => $t->index(['status', 'published_at', 'id']));
        Schema::table('viewing', fn (Blueprint $t) => $t->index(['audience', 'hidden', 'updated_at']));
        Schema::connection(config('viewer.reports'))->create('series_reports', function (Blueprint $t) {
            $t->bigInteger('series_id')->primary();
            foreach (['total', 'eligible', 'finished', 'returned'] as $column) {
                $t->bigInteger($column);
            }$t->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::connection(config('viewer.reports'))->dropIfExists('series_reports');
        Schema::table('shows', fn (Blueprint $t) => $t->dropIndex(['status', 'published_at', 'id']));
        Schema::table('viewing', fn (Blueprint $t) => $t->dropIndex(['audience', 'hidden', 'updated_at']));
    }
};
