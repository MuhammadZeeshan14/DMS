<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folder extends Model {
    use SoftDeletes;

    // UI-REDESIGN: allow folder taxonomy assignment without changing existing folder contracts
    protected $fillable = ['parent_id','name','category_id','visibility_scope','created_by','is_deleted'];
    protected $casts    = ['is_deleted' => 'boolean'];

    public function parent(): BelongsTo    { return $this->belongsTo(Folder::class,'parent_id'); }
    public function children(): HasMany    { return $this->hasMany(Folder::class,'parent_id'); }
    public function files(): HasMany       { return $this->hasMany(File::class); }
    public function createdBy(): BelongsTo { return $this->belongsTo(Employee::class,'created_by')->with(['subDepartment.department.office']); }
    // UI-REDESIGN: folder category relationship
    public function category(): BelongsTo  { return $this->belongsTo(Category::class); }

    // UI-REDESIGN START: folder access and favorite relationships
    public function permissions(): HasMany { return $this->hasMany(FolderPermission::class); }
    public function favorites(): HasMany   { return $this->hasMany(FolderFavorite::class); }

    public function employeeCanAccess(int $employeeId, string $level = 'view'): bool
    {
        $hierarchy = ['view' => 1, 'edit' => 2, 'admin' => 3];
        $permission = $this->permissions()->where('employee_id', $employeeId)->value('permission');

        return ($hierarchy[$permission] ?? 0) >= ($hierarchy[$level] ?? 1);
    }

    public function isFavoriteFor(int $employeeId): bool
    {
        return $this->favorites()->where('employee_id', $employeeId)->exists();
    }

    public function inheritPermissionsFrom(Folder $parent, int $grantedBy): void
    {
        $rows = $parent->permissions()->get()->map(fn (FolderPermission $permission) => [
            'folder_id'   => $this->id,
            'employee_id' => $permission->employee_id,
            'permission'  => $permission->permission,
            'granted_by'  => $grantedBy,
            'created_at'  => now(),
            'updated_at'  => now(),
        ])->all();

        if ($rows) {
            FolderPermission::upsert($rows, ['folder_id', 'employee_id'], ['permission', 'granted_by', 'updated_at']);
        }
    }
    // UI-REDESIGN END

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
