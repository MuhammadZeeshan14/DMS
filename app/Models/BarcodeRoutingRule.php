<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarcodeRoutingRule extends Model
{
    protected $table = 'barcode_routing_rules';
    // UI-REDESIGN START: align barcode rule model with routing schema
    protected $fillable = [
        'barcode_prefix','target_folder_id','document_type',
        'auto_tags','is_active',
    ];
    protected $casts = ['auto_tags' => 'array', 'is_active' => 'boolean'];
    // UI-REDESIGN END

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'target_folder_id');
    }
}
