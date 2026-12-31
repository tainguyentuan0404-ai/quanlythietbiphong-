<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('borrow_debts')) {
            Schema::create('borrow_debts', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->foreignId('return_record_id')->unique()->constrained('return_records');
                $table->date('due_date');
                $table->string('commitment_note', 1000);
                $table->decimal('compensation_amount', 12, 2)->nullable();
                $table->string('settle_note', 1000)->nullable();
                $table->foreignId('settled_by')->nullable()->constrained('users');
                $table->dateTime('settled_at')->nullable();
            });
            DB::statement('ALTER TABLE borrow_debts ADD CONSTRAINT chk_borrow_debts_amount CHECK (compensation_amount IS NULL OR compensation_amount >= 0)');
            DB::statement('ALTER TABLE borrow_debts ADD CONSTRAINT chk_borrow_debts_settled CHECK ((settled_by IS NULL) = (settled_at IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('borrow_debts');
    }
};
