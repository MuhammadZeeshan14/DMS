<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderPermission extends Model
{
    // UI-REDESIGN START: explicit folder permission model
    protected $fillable = ['folder_id', 'employee_id', 'permission', 'granted_by'];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'granted_by');
    }
    // UI-REDESIGN END
}
