<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPermission extends Model {
    public $timestamps  = false;
    protected $table    = 'document_permission';
    protected $fillable = ['file_id','employee_id','permission','granted_by','granted_at'];
    protected $casts    = ['granted_at'=>'datetime'];
    public function file(): BelongsTo      { return $this->belongsTo(File::class); }
    public function employee(): BelongsTo  { return $this->belongsTo(Employee::class); }
    public function grantedBy(): BelongsTo { return $this->belongsTo(Employee::class,'granted_by'); }
}