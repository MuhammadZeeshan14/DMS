<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: explicit folder access grants
        Schema::create('folder_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->enum('permission', ['view', 'edit', 'admin'])->default('view');
            $table->foreignId('granted_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->unique(['folder_id', 'employee_id']);
            $table->index(['employee_id', 'permission']);
        });
        // UI-REDESIGN END
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_permissions');
    }
};
