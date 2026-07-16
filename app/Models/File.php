<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class File extends Model {
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'folder_id','name','file_path','file_type','document_type',
        'file_size','checksum','version','parent_file_id',
        'virus_scan_status','uploaded_by','is_deleted',
        'checked_out_by','checked_out_at',
        'approval_status','rejection_reason',
        'dept_approved_by','dept_approved_at',
        'system_approved_by','system_approved_at',
    ];

    protected $hidden = ['file_path'];

    protected $casts = [
        'file_size'      => 'integer',
        'version'        => 'integer',
        'is_deleted'     => 'boolean',
        'checked_out_at' => 'datetime',
        'dept_approved_at' => 'datetime',
        'system_approved_at' => 'datetime',
    ];

    public function folder(): BelongsTo      { return $this->belongsTo(Folder::class); }
    public function uploadedBy(): BelongsTo  { return $this->belongsTo(Employee::class,'uploaded_by'); }
    public function checkedOutBy(): BelongsTo{ return $this->belongsTo(Employee::class,'checked_out_by'); }
    public function parentFile(): BelongsTo  { return $this->belongsTo(File::class,'parent_file_id'); }
    public function childVersions(): HasMany { return $this->hasMany(File::class,'parent_file_id'); }
    public function metadata(): HasMany      { return $this->hasMany(FileMetadata::class); }
    public function customFieldValues(): HasMany { return $this->hasMany(CustomFieldValue::class, 'file_id'); }
    public function permissions(): HasMany   { return $this->hasMany(DocumentPermission::class); }
    public function documentChunks(): HasMany { return $this->hasMany(DocumentChunk::class); }
    public function workflowEvents(): HasMany
    {
        return $this->hasMany(WorkflowEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function getMeta(string $key, mixed $default = null): mixed {
        $m = $this->metadata->firstWhere('meta_key', $key);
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
        $versions = collect([$this]);
        $cur      = $this;
        while ($cur->parent_file_id) {
            $cur = static::withTrashed()->find($cur->parent_file_id);
            if (!$cur) break;
            $versions->push($cur);
        }
        return $versions->sortBy('version')->values();
    }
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

    /**
     * Whether download/stream should be allowed given virus scan policy.
     * Always blocks infected. When require_clean is on (default in production),
     * only status "clean" is allowed.
     */
    public function virusScanAllowsAccess(): bool
    {
        $status = $this->virus_scan_status ?? 'pending';
        if ($status === 'infected') {
            return false;
        }

        $require = config('dms.virus_scan.require_clean');
        if ($require === null) {
            $require = app()->environment('production');
        }

        if (! $require) {
            return true;
        }

        return $status === 'clean';
    }

    public function virusScanBlockMessage(): string
    {
        $status = $this->virus_scan_status ?? 'pending';
        return match ($status) {
            'infected' => 'File is not available — flagged by virus scan.',
            'pending'  => 'File is still being scanned. Try again shortly.',
            'error'    => 'Virus scan could not complete. Contact your administrator.',
            default    => 'File is not available until virus scan reports clean.',
        };
    }

    public function scopeClean($q)          { return $q->where('virus_scan_status','clean'); }
    public function scopeNotDeleted($q)     { return $q->where('is_deleted', false); }
    public function scopeLatestVersions($q) {
        return $q->whereNotIn('id', fn($s) => $s->select('parent_file_id')->from('files')->whereNotNull('parent_file_id'));
    }
}
