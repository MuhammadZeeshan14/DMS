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
       Schema::create('bulk_upload_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->string('document_type')->nullable();
            $table->unsignedInteger('total_files')->default(0);
            $table->unsignedInteger('processed_files')->default(0);
            $table->unsignedInteger('failed_files')->default(0);
            $table->enum('status', ['pending', 'processing', 'completed', 'partial_failure', 'failed'])
                  ->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // UI-REDESIGN: match the table created by up() so rollbacks remain safe
        Schema::dropIfExists('bulk_upload_batches');
    }
};
