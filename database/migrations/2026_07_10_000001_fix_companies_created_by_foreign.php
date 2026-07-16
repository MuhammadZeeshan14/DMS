<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * companies.created_by was incorrectly constrained to users(id).
 * DMS authenticates via employees — align FK with organizations.created_by.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('companies', 'created_by')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->foreignId('created_by')->nullable()->after('is_deleted');
            });
        }

        Schema::table('companies', function (Blueprint $table) {
            // Drop wrong FK (users) if present
            try {
                $table->dropForeign(['created_by']);
            } catch (\Throwable) {
                // Already dropped or never existed on this environment
            }
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->foreign('created_by')
                ->references('id')
                ->on('employees')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }
};
