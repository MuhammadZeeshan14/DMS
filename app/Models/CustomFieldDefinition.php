<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFieldDefinition extends Model
{
    protected $table = 'custom_field_definitions';
    // UI-REDESIGN START: align custom field model with SRS metadata schema
    protected $fillable = [
        'document_type','field_name','field_label','field_type','options','is_required',
        'is_searchable','sort_order','is_active','created_by',
    ];
    protected $casts = [
        'options' => 'array',
        'is_required' => 'boolean',
        'is_searchable' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getNameAttribute(): ?string
    {
        return $this->field_name;
    }

    public function getLabelAttribute(): ?string
    {
        return $this->field_label;
    }
    // UI-REDESIGN END
}
