<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: per-user document favorites
        Schema::create('document_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['file_id', 'employee_id']);
        });
        // UI-REDESIGN END
    }

    public function down(): void
    {
        // UI-REDESIGN: document favorites rollback
        Schema::dropIfExists('document_favorites');
    }
};
