<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_department_id')->constrained('sub_departments')->cascadeOnDelete();
            $table->string('employee_code', 20)->unique();
            $table->string('name');
            $table->string('email')->unique();
            // FIXED: renamed password_hash → password to match Employee model & seeder
            $table->string('password');
            $table->string('designation')->nullable();
            $table->string('phone', 20)->nullable();
            $table->date('joining_date')->nullable();
            $table->enum('employment_status', ['active', 'on_leave', 'suspended', 'terminated'])
                  ->default('active');
            $table->string('photo_path', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_deleted')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->unsignedTinyInteger('failed_login_count')->default(0);
            $table->timestamp('account_locked_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Self-referencing FK for created_by
        Schema::table('employees', function (Blueprint $table) {
            $table->foreign('created_by')->references('id')->on('employees')->nullOnDelete();
        });

        // created_by FK on organizations
        Schema::table('organizations', function (Blueprint $table) {
            $table->foreign('created_by')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
