<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BulkUploadBatch extends Model
{
    protected $table = 'bulk_upload_tracking';
    protected $fillable = [
        'uploaded_by','folder_id','status','total_files',
        'processed_files','failed_files','started_at','completed_at',
    ];
    protected $casts = [
        'started_at'   => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BulkUploadItem::class, 'batch_id');
    }
}
