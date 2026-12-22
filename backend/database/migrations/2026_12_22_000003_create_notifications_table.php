<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('kind', 32);
                $table->string('title', 255);
                $table->string('body', 255)->nullable();
                $table->string('url', 255);
                $table->string('dedupe_key', 64)->nullable()->unique();
                $table->dateTime('read_at')->nullable();
                $table->dateTime('created_at');
                $table->index(['user_id', 'read_at']);
                $table->index('created_at');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
