<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('viewing', function (Blueprint $table) {
            $table->dateTime('played_at', 6)->nullable();
            $table->index(['clip', 'created_at']);
        });
        Schema::create('pilot_signups', function (Blueprint $table) {
            $table->string('series', 24);
            $table->string('audience', 64);
            $table->dateTime('joined_at', 6);
            $table->primary(['series', 'audience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pilot_signups');
        Schema::table('viewing', function (Blueprint $table) {
            $table->dropIndex(['clip', 'created_at']);
            $table->dropColumn('played_at');
        });
    }
};
