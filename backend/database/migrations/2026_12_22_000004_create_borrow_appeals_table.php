<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('borrow_appeals')) {
            Schema::create('borrow_appeals', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->foreignId('borrower_id')->constrained('users');
                $table->string('reason', 1000);
                $table->string('status', 16)->default('pending');
                $table->foreignId('decided_by')->nullable()->constrained('users');
                $table->string('decision_note', 500)->nullable();
                $table->dateTime('created_at');
                $table->dateTime('decided_at')->nullable();
                $table->index(['borrower_id', 'status']);
                $table->index(['status', 'created_at']);
            });
            DB::statement("ALTER TABLE borrow_appeals ADD CONSTRAINT chk_borrow_appeals_status CHECK (status IN ('pending','approved','rejected'))");
            DB::statement("ALTER TABLE borrow_appeals ADD CONSTRAINT chk_borrow_appeals_decision CHECK ((status = 'pending') = (decided_by IS NULL) AND (status = 'pending') = (decided_at IS NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('borrow_appeals');
    }
};
