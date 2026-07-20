<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BulkUploadBatch extends Model
{
    // UI-REDESIGN START: align bulk upload model with migration schema
    protected $table = 'bulk_upload_batches';
    protected $fillable = [
        'created_by','folder_id','document_type','status','total_files',
        'processed_files','failed_files','completed_at',
    ];
    protected $casts = [
        'completed_at' => 'datetime',
    ];
    // UI-REDESIGN END

    public function items(): HasMany
    {
        return $this->hasMany(BulkUploadItem::class, 'batch_id');
    }
}
