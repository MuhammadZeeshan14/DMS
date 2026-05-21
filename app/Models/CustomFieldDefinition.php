<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFieldDefinition extends Model
{
    protected $table = 'custom_field_definitions';
    protected $fillable = [
        'name','label','field_type','options','is_required',
        'applies_to','is_active',
    ];
    protected $casts = ['options' => 'array', 'is_required' => 'boolean', 'is_active' => 'boolean'];
}
