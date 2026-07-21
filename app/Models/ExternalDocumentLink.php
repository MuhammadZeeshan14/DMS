<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalDocumentLink extends Model
{
    // UI-REDESIGN START: external document sharing link model
    protected $fillable = [
        'file_id',
        'created_by',
        'token_hash',
        'password_hash',
        'expires_at',
        'allow_download',
        'max_uses',
        'access_count',
        'last_accessed_at',
        'revoked_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'allow_download' => 'boolean',
        'last_accessed_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function isUsable(): bool
    {
        if ($this->revoked_at) {
            return false;
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return !$this->max_uses || $this->access_count < $this->max_uses;
    }

    public function requiresPassword(): bool
    {
        return (bool) $this->password_hash;
    }
    // UI-REDESIGN END
}
