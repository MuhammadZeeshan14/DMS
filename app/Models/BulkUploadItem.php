<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BulkUploadItem extends Model
{
    protected $table = 'bulk_upload_items';
    // UI-REDESIGN START: align bulk upload item model with migration schema
    protected $fillable = [
        'batch_id','original_filename','status',
        'file_id','error_message',
    ];
    // UI-REDESIGN END

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BulkUploadBatch::class, 'batch_id');
    }
}
