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
        Schema::create('naming_conventions', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');
            // Pattern tokens: {dept_code} {doc_type} {YYYY} {MM} {DD} {seq} {uploader_code}
            $table->string('pattern');             // e.g. "{dept_code}-{doc_type}-{YYYY}-{seq}"
            $table->boolean('allow_override')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamps();

            $table->unique('document_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('naming_conventions');
    }
};
