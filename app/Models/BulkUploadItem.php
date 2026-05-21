<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulkUploadItem extends Model
{
    protected $table = 'bulk_upload_items';
    protected $fillable = [
        'batch_id','original_filename','stored_path','status',
        'file_id','error_message',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BulkUploadBatch::class, 'batch_id');
    }
}
