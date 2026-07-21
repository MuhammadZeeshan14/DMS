<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'categories';
    protected $fillable = ['name', 'color', 'icon', 'org_id'];

    // UI-REDESIGN START: org-scoped category relationships
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'org_id');
    }

    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class, 'category_id');
    }
    // UI-REDESIGN END
}
