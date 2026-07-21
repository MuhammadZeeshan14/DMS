<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class File extends Model {
    use SoftDeletes;

    // UI-REDESIGN START: SRS metadata bridge
    public const SRS_METADATA_KEYS = [
        'file_id',
        'description',
        'department',
        'category',
        'subcategory',
        'author',
        'owner',
        'subject',
        'tags',
        'keywords',
        'document_number',
        'reference_number',
        'barcode_value',
        'qr_code_value',
        'classification',
        'confidentiality',
        'status',
        'effective_date',
        'expiry_date',
        'retention_date',
        'remarks',
    ];
    // UI-REDESIGN END

    protected $fillable = [
        'folder_id','name','file_path','file_type','document_type',
        'file_size','checksum','version','parent_file_id',
        'virus_scan_status','uploaded_by','is_deleted',
        // FIXED: checkout fields must be in fillable for ->update() to work
        'checked_out_by','checked_out_at',
    ];

    protected $hidden = ['file_path'];

    protected $casts = [
        'file_size'      => 'integer',
        'version'        => 'integer',
        'is_deleted'     => 'boolean',
        'checked_out_at' => 'datetime',
    ];

    public function folder(): BelongsTo      { return $this->belongsTo(Folder::class); }
    public function uploadedBy(): BelongsTo  { return $this->belongsTo(Employee::class,'uploaded_by'); }
    public function checkedOutBy(): BelongsTo{ return $this->belongsTo(Employee::class,'checked_out_by'); }
    public function parentFile(): BelongsTo  { return $this->belongsTo(File::class,'parent_file_id'); }
    public function childVersions(): HasMany { return $this->hasMany(File::class,'parent_file_id'); }
    public function metadata(): HasMany      { return $this->hasMany(FileMetadata::class); }
    public function customFieldValues(): HasMany { return $this->hasMany(CustomFieldValue::class, 'file_id'); }
    public function permissions(): HasMany   { return $this->hasMany(DocumentPermission::class); }
    // UI-REDESIGN: document viewer comments relationship
    public function comments(): HasMany      { return $this->hasMany(DocumentComment::class); }
    // UI-REDESIGN: external document sharing links relationship
    public function externalLinks(): HasMany { return $this->hasMany(ExternalDocumentLink::class); }
    // UI-REDESIGN: per-user document favorites relationship
    public function favorites(): HasMany     { return $this->hasMany(DocumentFavorite::class); }
    // UI-REDESIGN START: document approval workflow relationships
    public function approvals(): HasMany     { return $this->hasMany(DocumentApproval::class); }
    // UI-REDESIGN END

    // UI-REDESIGN START: SRS metadata bridge
    public function getAttribute($key): mixed {
        if (is_string($key) && in_array($key, self::SRS_METADATA_KEYS, true) && !array_key_exists($key, $this->attributes)) {
            return $this->getMeta($key);
        }

        return parent::getAttribute($key);
    }

    public function metadataMap(): \Illuminate\Support\Collection {
        $metadata = $this->relationLoaded('metadata') ? $this->metadata : $this->metadata()->get();
        return $metadata->pluck('meta_value', 'meta_key');
    }
    // UI-REDESIGN END

    public function getMeta(string $key, mixed $default = null): mixed {
        $metadata = $this->relationLoaded('metadata') ? $this->metadata : $this->metadata()->get();
        $m = $metadata->firstWhere('meta_key', $key);
        return $m ? $m->meta_value : $default;
    }
    public function setMeta(string $key, mixed $value): void {
        $this->metadata()->updateOrCreate(['meta_key' => $key], ['meta_value' => (string)$value]);
    }
    public function setMetaBatch(array $data): void {
        foreach ($data as $k => $v) if ($v !== null && $v !== '') $this->setMeta($k, $v);
    }
    public function employeeCanAccess(int $empId, string $level = 'view'): bool {
        $h = ['view' => 1,'download' => 2,'edit' => 3,'admin' => 4];
        $p = $this->permissions()->where('employee_id', $empId)->first();
        if (!$p) return false;
        return ($h[$p->permission] ?? 0) >= ($h[$level] ?? 1);
    }
    public function getVersionHistory(): \Illuminate\Support\Collection {
        // UI-REDESIGN START: complete version chain traversal
        $root = $this;
        while ($root->parent_file_id) {
            $parent = static::withTrashed()->find($root->parent_file_id);
            if (!$parent) break;
            $root = $parent;
        }

        $versions = collect();
        $stack = [$root];
        while ($stack) {
            $current = array_pop($stack);
            if (!$current || $versions->contains('id', $current->id)) continue;
            $versions->push($current);
            foreach (static::withTrashed()->where('parent_file_id', $current->id)->get() as $child) {
                $stack[] = $child;
            }
        }

        return $versions->sortBy('version')->values();
        // UI-REDESIGN END
    }
    // UI-REDESIGN START: document approval workflow helpers
    public function pendingApproval(): ?DocumentApproval {
        $approvals = $this->relationLoaded('approvals') ? $this->approvals : $this->approvals()->latest('requested_at')->get();
        return $approvals->firstWhere('status', 'pending');
    }
    // UI-REDESIGN END
    // UI-REDESIGN START: document favorite helper
    public function isFavoriteFor(int $employeeId): bool
    {
        return $this->favorites()->where('employee_id', $employeeId)->exists();
    }
    // UI-REDESIGN END
    public function getFileSizeFormattedAttribute(): string {
        $b = $this->file_size;
        if ($b < 1024)      return $b . ' B';
        if ($b < 1048576)   return round($b / 1024, 1) . ' KB';
        if ($b < 1073741824) return round($b / 1048576, 1) . ' MB';
        return round($b / 1073741824, 2) . ' GB';
    }
    public function getIsLatestVersionAttribute(): bool {
        return !static::where('parent_file_id', $this->id)->exists();
    }

    public function scopeClean($q)          { return $q->where('virus_scan_status','clean'); }
    public function scopeNotDeleted($q)     { return $q->where('is_deleted', false); }
    public function scopeLatestVersions($q) {
        return $q->whereNotIn('id', fn($s) => $s->select('parent_file_id')->from('files')->whereNotNull('parent_file_id'));
    }
}
