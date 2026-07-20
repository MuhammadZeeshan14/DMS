<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchIndex extends Model
{
    // UI-REDESIGN START: align search index model with its persisted schema
    protected $table = 'search_index';
    public $timestamps = false;
    protected $fillable = [
        'file_id','searchable_text','indexed_at',
    ];
    // UI-REDESIGN END

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
