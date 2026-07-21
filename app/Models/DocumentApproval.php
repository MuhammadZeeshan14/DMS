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
        'decided_at',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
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
