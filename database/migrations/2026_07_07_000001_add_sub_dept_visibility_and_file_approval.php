<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE folders MODIFY visibility_scope ENUM('private','sub_dept','dept','company','all_org') NOT NULL DEFAULT 'dept'");
        }

        Schema::table('files', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('published')->after('is_deleted');
            $table->text('rejection_reason')->nullable()->after('approval_status');
            $table->foreignId('dept_approved_by')->nullable()->after('rejection_reason')->constrained('employees')->nullOnDelete();
            $table->timestamp('dept_approved_at')->nullable()->after('dept_approved_by');
            $table->foreignId('system_approved_by')->nullable()->after('dept_approved_at')->constrained('employees')->nullOnDelete();
            $table->timestamp('system_approved_at')->nullable()->after('system_approved_by');
            $table->index('approval_status');
        });

        // Existing files remain visible
        DB::table('files')->whereNull('approval_status')->update(['approval_status' => 'published']);
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropForeign(['dept_approved_by']);
            $table->dropForeign(['system_approved_by']);
            $table->dropColumn([
                'approval_status', 'rejection_reason',
                'dept_approved_by', 'dept_approved_at',
                'system_approved_by', 'system_approved_at',
            ]);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE folders MODIFY visibility_scope ENUM('private','dept','company','all_org') NOT NULL DEFAULT 'dept'");
        }
    }
};
