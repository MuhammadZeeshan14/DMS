<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FolderFavorite extends Model
{
    // UI-REDESIGN START: per-user folder favorite model
    protected $fillable = ['folder_id', 'employee_id'];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
    // UI-REDESIGN END
}
