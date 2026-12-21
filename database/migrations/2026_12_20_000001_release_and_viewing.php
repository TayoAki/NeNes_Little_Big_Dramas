<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shows', function (Blueprint $t) {
            $t->unsignedSmallInteger('free_count')->default(1);
            $t->string('rating', 8)->default('all');
            $t->string('rights_ref')->nullable();
            $t->date('starts')->nullable();
            $t->date('ends')->nullable();
            $t->string('territories', 512)->nullable();
            $t->timestamp('approved_at')->nullable();
        });
        Schema::create('captions', function (Blueprint $t) {
            $t->foreignId('asset_id')->constrained('studio_assets')->cascadeOnDelete();
            $t->string('lang', 16);
            $t->longText('body');
            $t->primary(['asset_id', 'lang']);
        });
        Schema::create('viewing', function (Blueprint $t) {
            $t->id();
            $t->string('audience', 64);
            $t->string('series', 24)->index();
            $t->string('clip', 20);
            $t->unsignedInteger('duration_ms');
            $t->unsignedInteger('cursor_ms');
            $t->longText('ranges');
            $t->timestamp('completed_at')->nullable();
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->unique(['audience', 'clip']);
        });
        Schema::create('view_days', function (Blueprint $t) {
            $t->string('audience', 64);
            $t->string('series', 24);
            $t->date('day');
            $t->primary(['series', 'audience', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('view_days');
        Schema::dropIfExists('viewing');
        Schema::dropIfExists('captions');
        Schema::table('shows', fn (Blueprint $t) => $t->dropColumn(['free_count', 'rating', 'rights_ref', 'starts', 'ends', 'territories', 'approved_at']));
    }
};
