<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentApproval extends Model
{
    // UI-REDESIGN START: document approval workflow model
    protected $fillable = [
        'file_id',
        'requested_by',
        'assigned_to',
        'status',
        'comments',
        'decision_notes',
        'decided_by',
        'requested_at',
        'due_at',
        'reminder_sent_at',
        'escalated_at',
        'revision_requested_at',
        'revision_notes',
        'decided_at',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'due_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'escalated_at' => 'datetime',
        'revision_requested_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'requested_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_to');
    }

    public function decisionMaker(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'decided_by');
    }
    // UI-REDESIGN END
}
