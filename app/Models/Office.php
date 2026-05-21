<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends Model {
    use SoftDeletes;
    protected $fillable = ['company_id','name','location','is_active','is_deleted'];
    protected $casts    = ['is_active'=>'boolean','is_deleted'=>'boolean'];
    public function company(): BelongsTo      { return $this->belongsTo(Company::class); }
    public function departments(): HasMany    { return $this->hasMany(Department::class); }
    public function scopeActive($q)           { return $q->where('is_active',true)->where('is_deleted',false); }
}