<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model {
    use SoftDeletes;
    protected $fillable = ['organization_id','name','company_code','address','phone','email','is_active','is_deleted','created_by'];
    protected $casts    = ['is_active'=>'boolean','is_deleted'=>'boolean'];
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    public function offices(): HasMany        { return $this->hasMany(Office::class); }
    public function createdBy(): BelongsTo   { return $this->belongsTo(Employee::class,'created_by'); }
    public function scopeActive($q)          { return $q->where('is_active',true)->where('is_deleted',false); }
}