<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('early_access', function (Blueprint $table) {
            $table->id();
            $table->string('email_key', 64)->unique();
            $table->text('address');
            $table->unsignedInteger('coins');
            $table->string('source', 32);
            $table->timestamp('created_at');
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('claimed_at')->nullable();
            $table->unsignedBigInteger('claimed_by')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_access');
    }
};
