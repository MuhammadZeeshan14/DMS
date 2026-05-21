<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'categories';
    protected $fillable = ['name', 'color', 'icon', 'org_id'];

    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class,'folder_id');
    }
}
