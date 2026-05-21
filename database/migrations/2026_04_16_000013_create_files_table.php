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
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->string('name');                           // display title
            $table->string('file_path');                     // storage path — NEVER expose in API
            $table->string('file_type', 100)->nullable();    // MIME type
            $table->string('document_type', 100)->nullable(); // Contract, Policy, Invoice, etc.
            $table->unsignedBigInteger('file_size')->default(0); // bytes
            $table->string('checksum', 64)->nullable();      // SHA256 for duplicate detection
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('parent_file_id')              // self-ref for version chain
                  ->nullable()
                  ->constrained('files')
                  ->nullOnDelete();
            $table->enum('virus_scan_status', ['pending', 'clean', 'infected'])->default('pending');
            $table->foreignId('uploaded_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->boolean('is_deleted')->default(false);
            $table->timestamps();
            $table->softDeletes();

            // Indexes for common queries
            $table->index(['folder_id', 'is_deleted']);
            $table->index(['checksum']);                      // fast duplicate lookup
            $table->index(['virus_scan_status']);
        });
        
        Schema::table('files', function (Blueprint $table) {
            $table->foreignId('checked_out_by')
                  ->nullable()->after('uploaded_by')
                  ->constrained('employees')->nullOnDelete();
            $table->timestamp('checked_out_at')->nullable()->after('checked_out_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('files');
        Schema::table('files', fn($t) => $t->dropForeign(['checked_out_by'])->dropColumn(['checked_out_by', 'checked_out_at']));
    }
};
