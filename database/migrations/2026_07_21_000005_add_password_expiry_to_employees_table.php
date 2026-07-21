<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: account lock and password expiry fields
        Schema::table('employees', function (Blueprint $table) {
            $table->timestamp('password_changed_at')->nullable()->after('password');
            $table->timestamp('password_expires_at')->nullable()->after('password_changed_at');
        });
        // UI-REDESIGN END
    }

    public function down(): void
    {
        // UI-REDESIGN: password expiry fields rollback
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['password_changed_at', 'password_expires_at']);
        });
    }
};
