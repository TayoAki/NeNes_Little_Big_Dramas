<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilot_thresholds', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('min_viewers');
            foreach (['green_finish', 'green_signup', 'pause_finish', 'pause_signup'] as $key) {
                $table->decimal($key, 5, 2);
            }
            $table->unsignedBigInteger('updated_by');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pilot_thresholds');
    }
};
