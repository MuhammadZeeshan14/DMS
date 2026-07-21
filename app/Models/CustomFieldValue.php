<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomFieldValue extends Model
{
    protected $table = 'custom_field_values';

    // FIXED: field_key and field_value columns — match how FileUploadService stores them
    protected $fillable = [
        'file_id',
        'custom_field_definition_id',  // for DB-defined fields
        'field_key',                   // for dynamic custom_* fields from upload form
        'field_value',
        'value',                       // alias used by edit flow
    ];

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(CustomFieldDefinition::class, 'custom_field_definition_id');
    }

    // UI-REDESIGN START: custom metadata value display helper
    public function getDisplayValueAttribute(): ?string
    {
        return $this->field_value ?? $this->value;
    }
    // UI-REDESIGN END
}
