<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // UI-REDESIGN START: approval due dates reminders escalation and revisions
        Schema::table('document_approvals', function (Blueprint $table) {
            $table->timestamp('due_at')->nullable()->after('requested_at');
            $table->timestamp('reminder_sent_at')->nullable()->after('due_at');
            $table->timestamp('escalated_at')->nullable()->after('reminder_sent_at');
            $table->timestamp('revision_requested_at')->nullable()->after('escalated_at');
            $table->text('revision_notes')->nullable()->after('revision_requested_at');
            $table->index(['status', 'due_at']);
        });
        // UI-REDESIGN END
    }

    public function down(): void
    {
        // UI-REDESIGN START: approval due dates reminders escalation and revisions rollback
        Schema::table('document_approvals', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_at']);
            $table->dropColumn([
                'due_at',
                'reminder_sent_at',
                'escalated_at',
                'revision_requested_at',
                'revision_notes',
            ]);
        });
        // UI-REDESIGN END
    }
};
