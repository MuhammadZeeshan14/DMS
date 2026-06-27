<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    protected $fillable = [
        'file_id',
        'chunk_index',
        'content',
        'embedding',
    ];

    protected $casts = [
        'chunk_index' => 'integer',
        'embedding'   => 'array',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
