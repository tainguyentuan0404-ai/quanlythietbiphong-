<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrow_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->string('kind', 16);
            $table->dateTime('sent_at');
            $table->unique(['request_id', 'kind']);
            $table->foreign('request_id')->references('id')->on('borrow_requests');
        });
        DB::statement("ALTER TABLE borrow_reminders ADD CONSTRAINT chk_borrow_reminders_kind CHECK (kind IN ('due_soon','overdue'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('borrow_reminders');
    }
};
