<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('email_otps')) {
            Schema::create('email_otps', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->string('email', 254);
                $table->string('purpose', 32);
                $table->char('code_hash', 64);
                $table->dateTime('expires_at');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->dateTime('verified_at')->nullable();
                $table->dateTime('used_at')->nullable();
                $table->dateTime('created_at');
                $table->index(['email', 'purpose', 'created_at']);
            });
            DB::statement("ALTER TABLE email_otps ADD CONSTRAINT chk_email_otps_purpose CHECK (purpose IN ('register', 'password_reset', 'password_change'))");
        }

        if (!Schema::hasTable('otp_sandbox_messages')) {
            Schema::create('otp_sandbox_messages', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->id();
                $table->string('email', 254);
                $table->string('purpose', 32);
                $table->string('code', 6);
                $table->dateTime('created_at');
                $table->index('created_at');
            });
            DB::statement("ALTER TABLE otp_sandbox_messages ADD CONSTRAINT chk_otp_sandbox_purpose CHECK (purpose IN ('register', 'password_reset', 'password_change'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_sandbox_messages');
        Schema::dropIfExists('email_otps');
    }
};
