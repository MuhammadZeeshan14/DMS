<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model {
    use SoftDeletes;
    protected $fillable = ['office_id','name','is_active','is_deleted'];
    protected $casts    = ['is_active'=>'boolean','is_deleted'=>'boolean'];
    public function office(): BelongsTo            { return $this->belongsTo(Office::class); }
    public function subDepartments(): HasMany      { return $this->hasMany(SubDepartment::class); }
    public function scopeActive($q)                { return $q->where('is_active',true)->where('is_deleted',false); }
}