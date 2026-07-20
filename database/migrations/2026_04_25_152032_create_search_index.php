<?php
use Illuminate\Support\Facades\DB;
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
        Schema::create('search_index', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->unique()->constrained('files')->cascadeOnDelete();
            $table->longText('searchable_text');  // combined: name + tags + ocr + custom fields
            $table->timestamp('indexed_at')->nullable();
        });
        // FULLTEXT index — must be raw SQL
        // UI-REDESIGN START: portable search-index migration for automated upload tests
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE search_index ADD FULLTEXT ft_searchable (searchable_text)');
        }
        // UI-REDESIGN END
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('search_index');
    }
};
