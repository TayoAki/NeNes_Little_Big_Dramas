<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->unsignedInteger('coins')->default(30));
        Schema::create('unlocks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('episode', 20);
            $table->unsignedInteger('cost');
            $table->timestamp('created_at');
            $table->primary(['user_id', 'episode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unlocks');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('coins'));
    }
};
