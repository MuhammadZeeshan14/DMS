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
        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');        // which doc type this field applies to
            $table->string('field_name');           // machine name e.g. contract_value
            $table->string('field_label');          // human label e.g. "Contract Value"
            $table->enum('field_type', ['text', 'textarea', 'number', 'date', 'dropdown', 'checkbox', 'email', 'url']);
            $table->json('options')->nullable();    // for dropdown: ["Option A","Option B"]
            $table->boolean('is_required')->default(false);
            $table->boolean('is_searchable')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();

            $table->unique(['document_type', 'field_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('custom_field_definitions');
    }
};
