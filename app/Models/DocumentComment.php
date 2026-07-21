<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentComment extends Model
{
    use SoftDeletes;

    // UI-REDESIGN START: document viewer comments model
    protected $fillable = ['file_id', 'employee_id', 'type', 'page_number', 'selected_text', 'body'];

    protected $casts = [
        'page_number' => 'integer',
    ];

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
