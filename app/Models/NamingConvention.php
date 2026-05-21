<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NamingConvention extends Model
{
    protected $table = 'naming_conventions';
    protected $fillable = [
        'name','pattern','description','is_active',
    ];
    protected $casts = ['is_active' => 'boolean'];
}
