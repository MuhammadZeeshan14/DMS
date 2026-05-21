<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model {
    protected $fillable = ['role_name','description'];
    public function employees(): BelongsToMany {
        return $this->belongsToMany(Employee::class,'employee_roles')->withTimestamps();
    }
}