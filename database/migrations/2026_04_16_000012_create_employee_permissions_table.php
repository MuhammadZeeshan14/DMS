<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_permissions', function (Blueprint $table) {
            if (!Schema::hasColumn('employee_permissions', 'data_scope')) {
                $table->enum('data_scope', ['own_dept', 'company', 'all_org'])->default('own_dept')->after('permission_id');
            }
            if (!Schema::hasColumn('employee_permissions', 'created_at')) {
                $table->timestamps();
            }
        });

        Schema::table('employee_permissions', function (Blueprint $table) {
            $table->unique(['employee_id', 'permission_id']);
        });
    }

    public function down(): void
    {
        Schema::table('employee_permissions', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'permission_id']);
            $table->dropColumn(['data_scope', 'created_at', 'updated_at']);
        });
    }
};
