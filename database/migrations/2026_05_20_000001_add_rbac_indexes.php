<?php
// ══════════════════════════════════════════════════════════════════════════════
// Migration: Add performance indexes for RBAC ownership queries
// These indexes speed up the owner-scoped WHERE clauses added in v9.
// ══════════════════════════════════════════════════════════════════════════════
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Index on folders.created_by — heavily used in all user-scoped queries
        Schema::table('folders', function (Blueprint $table) {
            if (!$this->indexExists('folders', 'folders_created_by_index')) {
                $table->index('created_by', 'folders_created_by_index');
            }
            if (!$this->indexExists('folders', 'folders_visibility_scope_index')) {
                $table->index('visibility_scope', 'folders_visibility_scope_index');
            }
        });

        // Index on files.uploaded_by — heavily used in all user-scoped file queries
        Schema::table('files', function (Blueprint $table) {
            if (!$this->indexExists('files', 'files_uploaded_by_index')) {
                $table->index('uploaded_by', 'files_uploaded_by_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('folders', function (Blueprint $table) {
            $table->dropIndex('folders_created_by_index');
            $table->dropIndex('folders_visibility_scope_index');
        });
        Schema::table('files', function (Blueprint $table) {
            $table->dropIndex('files_uploaded_by_index');
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            $sm = Schema::getConnection()->getDoctrineSchemaManager();
            return isset($sm->listTableIndexes($table)[$index]);
        } catch (\Throwable) {
            return false;
        }
    }
};
