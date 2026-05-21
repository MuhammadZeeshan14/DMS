<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_permission', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->enum('permission', ['view', 'download', 'edit', 'admin'])->default('view');
            $table->foreignId('granted_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('granted_at')->nullable();
            $table->unique(['file_id', 'employee_id']);       // one permission row per file/employee
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_permission');
    }
};
