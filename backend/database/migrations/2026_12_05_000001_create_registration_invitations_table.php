<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('registration_invitations')) {
            Schema::create('registration_invitations', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->string('school_code', 32)->unique();
                $table->string('email', 254)->unique();
                $table->string('account_type', 16);
                $table->string('activation_hash', 255);
                $table->foreignId('user_id')->nullable()->unique()->constrained('users');
                $table->timestamp('issued_at')->useCurrent();
                $table->timestamp('used_at')->nullable();
            });
            DB::statement("ALTER TABLE registration_invitations ADD CONSTRAINT chk_registration_invitations_type CHECK (account_type IN ('student', 'lecturer'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_invitations');
    }
};
