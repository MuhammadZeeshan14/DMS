<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchHistory extends Model
{
    protected $table = 'search_history';

    // FIXED: aligned with migration columns (query_term, filters, result_count)
    public $timestamps = false;

    protected $fillable = [
        'employee_id', 'query_term', 'filters', 'result_count',
    ];

    protected $casts = [
        'filters'     => 'array',
        'searched_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
