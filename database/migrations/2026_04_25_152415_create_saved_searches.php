<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('name');
            // FIXED: renamed from query_params to query + filters to match model/controller
            $table->string('query')->nullable();          // the search term
            $table->json('filters')->nullable();          // additional filter state
            $table->boolean('is_shared')->default(false);
            $table->boolean('alert_on_new_results')->default(false);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
