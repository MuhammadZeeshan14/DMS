<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FIXED: password column is now in the main employees migration,
    // so this migration is a no-op kept only to avoid missing migration errors.
    public function up(): void
    {
        // password column already created in 2026_04_16_000008_create_employees_table
    }

    public function down(): void
    {
        //
    }
};
