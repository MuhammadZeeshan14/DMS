<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchIndex extends Model
{
    protected $table = 'search_index';
    protected $fillable = [
        'file_id','content','indexed_at',
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
