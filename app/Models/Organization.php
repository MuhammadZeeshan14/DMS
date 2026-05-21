<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Organization extends Model {
    use SoftDeletes;
    protected $fillable = ['name','org_code','description','country','industry','logo_path','is_active','is_deleted','created_by'];
    protected $casts    = ['is_active'=>'boolean','is_deleted'=>'boolean'];
    public function companies(): HasMany  { return $this->hasMany(Company::class); }
    public function createdBy(): BelongsTo{ return $this->belongsTo(Employee::class,'created_by'); }
    public function scopeActive($q)       { return $q->where('is_active',true)->where('is_deleted',false); }
}