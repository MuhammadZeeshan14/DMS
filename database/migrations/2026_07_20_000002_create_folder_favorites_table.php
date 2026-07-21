<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: per-user folder favorites
        Schema::create('folder_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['folder_id', 'employee_id']);
        });
        // UI-REDESIGN END
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_favorites');
    }
};
