<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model {
    protected $fillable = ['permission_name','description'];
    public function employees(): BelongsToMany {
        return $this->belongsToMany(Employee::class,'employee_permissions')
                    ->withPivot('data_scope')->withTimestamps();
    }
}