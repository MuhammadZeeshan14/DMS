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
        Schema::create('barcode_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('barcode_prefix');      // match if barcode starts with this
            $table->foreignId('target_folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->string('document_type')->nullable(); // auto-assign this document_type
            $table->json('auto_tags')->nullable();  // auto-assign these tags
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('barcode_routing_rules');
    }
};
