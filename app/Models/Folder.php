<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model {
    use HasFactory, SoftDeletes;

    protected $fillable = ['parent_id','name','color','visibility_scope','created_by','is_deleted'];
    protected $casts    = ['is_deleted' => 'boolean'];

    public function parent(): BelongsTo    { return $this->belongsTo(Folder::class,'parent_id'); }
    public function children(): HasMany    { return $this->hasMany(Folder::class,'parent_id'); }
    public function files(): HasMany       { return $this->hasMany(File::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(Employee::class,'created_by')->with(['subDepartment.department.office']); }

    public function getAncestors(): array {
        $ancestors = []; $current = $this;
        while ($current->parent_id) {
            $current = $current->parent;
            if (!$current) break;
            array_unshift($ancestors, ['id' => $current->id, 'name' => $current->name]);
        }
        return $ancestors;
    }

    public function getAllDescendantIds(): array {
        $ids = [];
        $children = static::where('parent_id', $this->id)->where('is_deleted', false)->get();
        foreach ($children as $child) {
            $ids[] = $child->id;
            $ids   = array_merge($ids, $child->getAllDescendantIds());
        }
        return $ids;
    }

    public function scopeNotDeleted($q) { return $q->where('is_deleted', false); }
}
