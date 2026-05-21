<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds default_data_scope to roles so the system knows what scope
 * to assign when a role is attached to an employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (!Schema::hasColumn('roles', 'default_data_scope')) {
                $table->enum('default_data_scope', ['own_dept', 'company', 'all_org'])
                      ->default('own_dept')
                      ->after('description');
            }
        });

        // Seed the canonical values
        $map = [
            'Admin'    => 'all_org',
            'Manager'  => 'own_dept',
            'Employer' => 'own_dept',
            'Employee' => 'own_dept',
            'Viewer'   => 'own_dept',
        ];
        foreach ($map as $roleName => $scope) {
            \App\Models\Role::where('role_name', $roleName)
                ->update(['default_data_scope' => $scope]);
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('default_data_scope');
        });
    }
};
