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
       Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('color', 7)->default('#3B82F6'); // hex color
            $table->string('icon', 50)->nullable();
            $table->unsignedBigInteger('org_id');           // scoped per org
            $table->timestamps();
        });
        Schema::table('folders', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('name')
                  ->constrained('categories')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // UI-REDESIGN START: category rollback safety
        if (Schema::hasColumn('folders', 'category_id')) {
            Schema::table('folders', function (Blueprint $table) {
                $table->dropForeign(['category_id']);
                $table->dropColumn('category_id');
            });
        }
        Schema::dropIfExists('categories');
        // UI-REDESIGN END
    }
};
