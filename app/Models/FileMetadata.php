<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileMetadata extends Model {
    public $timestamps = false;
    protected $table   = 'files_metadata';
    protected $fillable= ['file_id','meta_key','meta_value'];
    public function file(): BelongsTo { return $this->belongsTo(File::class); }
}