<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            // For DB-driven custom field definitions
            $table->foreignId('custom_field_definition_id')->nullable()->constrained('custom_field_definitions')->nullOnDelete();
            // FIXED: For dynamic custom_* fields coming directly from the upload form
            $table->string('field_key')->nullable();
            $table->text('field_value')->nullable();
            // For the edit-flow using definition IDs
            $table->text('value')->nullable();
            $table->timestamps();

            // Unique constraint: one value per (file + field_key) OR (file + definition)
            $table->unique(['file_id', 'field_key'], 'uq_cfv_file_field_key');
            $table->unique(['file_id', 'custom_field_definition_id'], 'uq_cfv_file_definition');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
    }
};
