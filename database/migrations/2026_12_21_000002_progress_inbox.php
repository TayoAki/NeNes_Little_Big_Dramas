<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('progress_inbox', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 64);
            $table->string('series', 24);
            $table->text('payload');
            $table->timestamp('received_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_inbox');
    }
};
