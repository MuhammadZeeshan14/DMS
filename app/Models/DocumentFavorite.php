<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentFavorite extends Model
{
    // UI-REDESIGN START: per-user document favorite model
    protected $fillable = ['file_id', 'employee_id'];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
    // UI-REDESIGN END
}
