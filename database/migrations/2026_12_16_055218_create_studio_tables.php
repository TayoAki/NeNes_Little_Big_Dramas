<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role', 12)->default('viewer')->index());
        Schema::create('studio_setup', function (Blueprint $t) {
            $t->integer('id')->primary();
            $t->string('digest', 64)->nullable();
            $t->timestamp('expires_at');
        });
        DB::table('studio_setup')->insert(['id' => 1, 'digest' => null, 'expires_at' => now()->addDays(7)]);
        Schema::create('shows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_id')->constrained('users');
            $t->string('title', 100);
            $t->string('genre', 40);
            $t->text('synopsis');
            $t->string('status', 16)->default('draft')->index();
            $t->text('feedback')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('studio_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('show_id')->constrained('shows')->cascadeOnDelete();
            $t->string('label', 100);
            $t->string('mime', 40);
            $t->integer('position');
            $t->integer('bytes');
            $t->longText('payload');
            $t->unique(['show_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_assets');
        Schema::dropIfExists('shows');
        Schema::dropIfExists('studio_setup');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn('role');
        });
    }
};
