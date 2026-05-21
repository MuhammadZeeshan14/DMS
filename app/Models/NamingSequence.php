<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NamingSequence extends Model
{
    protected $table = 'naming_sequences';
    protected $fillable = [
        'naming_convention_id','prefix','last_sequence','year',
    ];
}
