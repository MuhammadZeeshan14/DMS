<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'file_id',
        'actor_id',
        'event',
        'from_status',
        'to_status',
        'comment',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_id');
    }

    public function label(): string
    {
        return config('approval.event_labels.' . $this->event, str_replace('_', ' ', ucfirst($this->event)));
    }
}
