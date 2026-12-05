<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('borrow_requests', 'usage_room_id')) {
            Schema::table('borrow_requests', function (Blueprint $table) {
                $table->foreignId('usage_room_id')->nullable()->constrained('rooms');
                $table->dateTime('session_start_at')->nullable();
                $table->dateTime('session_end_at')->nullable();
                $table->index(['session_start_at', 'session_end_at']);
            });
            DB::statement('ALTER TABLE borrow_requests ADD CONSTRAINT chk_borrow_requests_session CHECK ((usage_room_id IS NULL AND session_start_at IS NULL AND session_end_at IS NULL) OR (usage_room_id IS NOT NULL AND session_start_at IS NOT NULL AND session_end_at IS NOT NULL AND session_start_at < session_end_at AND session_start_at >= pickup_at AND session_end_at <= due_at))');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('borrow_requests', 'usage_room_id')) {
            DB::statement('ALTER TABLE borrow_requests DROP CHECK chk_borrow_requests_session');
            Schema::table('borrow_requests', function (Blueprint $table) {
                $table->dropIndex(['session_start_at', 'session_end_at']);
                $table->dropConstrainedForeignId('usage_room_id');
                $table->dropColumn(['session_start_at', 'session_end_at']);
            });
        }
    }
};
