<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedSearch extends Model
{
    protected $table = 'saved_searches';

    // FIXED: aligned fillable with actual DB columns used in SearchController
    protected $fillable = [
        'employee_id', 'name', 'query', 'filters', 'is_shared',
    ];

    protected $casts = [
        'filters'   => 'array',
        'is_shared' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
