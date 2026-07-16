<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('event', 40); // submitted, dept_approved, system_approved, published, rejected, resubmitted
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['file_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_events');
    }
};
