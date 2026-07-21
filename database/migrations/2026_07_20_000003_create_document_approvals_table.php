<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: document approval workflow records
        Schema::create('document_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('employees')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->text('comments')->nullable();
            $table->text('decision_notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'assigned_to']);
            $table->index(['file_id', 'status']);
        });

        DB::table('permissions')->updateOrInsert(
            ['permission_name' => 'approve_files'],
            [
                'description' => 'Review, approve, and reject submitted documents',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $permissionId = DB::table('permissions')->where('permission_name', 'approve_files')->value('id');
        if ($permissionId) {
            DB::table('employee_roles')
                ->join('roles', 'employee_roles.role_id', '=', 'roles.id')
                ->whereIn('roles.role_name', ['Admin', 'Manager'])
                ->select('employee_roles.employee_id', 'roles.role_name')
                ->orderBy('employee_roles.employee_id')
                ->get()
                ->each(function ($row) use ($permissionId) {
                    DB::table('employee_permissions')->updateOrInsert(
                        ['employee_id' => $row->employee_id, 'permission_id' => $permissionId],
                        [
                            'data_scope' => $row->role_name === 'Admin' ? 'all_org' : 'own_dept',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                });
        }
        // UI-REDESIGN END
    }

    public function down(): void
    {
        Schema::dropIfExists('document_approvals');
    }
};
