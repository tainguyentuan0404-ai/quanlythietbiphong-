<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrow_requests', function (Blueprint $table) {
            $table->index(['submitted_at', 'id'], 'borrow_requests_submitted_at_id_index');
        });
        Schema::table('damage_reports', function (Blueprint $table) {
            $table->index(['status', 'reported_at'], 'damage_reports_status_reported_at_index');
        });
        Schema::table('return_records', function (Blueprint $table) {
            $table->index(['status', 'requested_at'], 'return_records_status_requested_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('borrow_requests', fn (Blueprint $table) => $table->dropIndex('borrow_requests_submitted_at_id_index'));
        Schema::table('damage_reports', fn (Blueprint $table) => $table->dropIndex('damage_reports_status_reported_at_index'));
        Schema::table('return_records', fn (Blueprint $table) => $table->dropIndex('return_records_status_requested_at_index'));
    }
};
