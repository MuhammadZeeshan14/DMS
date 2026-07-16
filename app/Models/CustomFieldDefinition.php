<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomFieldDefinition extends Model
{
    protected $table = 'custom_field_definitions';

    protected $fillable = [
        'document_type',
        'field_name',
        'field_label',
        'field_type',
        'options',
        'is_required',
        'is_searchable',
        'sort_order',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'options'       => 'array',
        'is_required'   => 'boolean',
        'is_searchable' => 'boolean',
        'is_active'     => 'boolean',
        'sort_order'    => 'integer',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class, 'custom_field_definition_id');
    }
}
