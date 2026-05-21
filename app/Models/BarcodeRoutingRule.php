<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BarcodeRoutingRule extends Model
{
    protected $table = 'barcode_routing_rules';
    protected $fillable = [
        'barcode_prefix','folder_id','document_type',
        'naming_convention_id','is_active','description',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }
}
