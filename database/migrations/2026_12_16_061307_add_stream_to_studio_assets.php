<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('studio_assets', function (Blueprint $table) {
            $table->uuid('stream_video')->nullable()->unique();
            $table->string('stream_library', 32)->nullable();
            $table->string('stream_state', 16)->nullable();
            $table->string('stream_file', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('studio_assets', function (Blueprint $table) {
            $table->dropUnique(['stream_video']);
            $table->dropColumn(['stream_video', 'stream_library', 'stream_state', 'stream_file']);
        });
    }
};
