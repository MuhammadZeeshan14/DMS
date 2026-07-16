<?php
// ══════════════════════════════════════════════════════════════════════════════
// app/Models/Employee.php
// FIXED: Added isAdmin() helper so controllers/views don't repeat the long
//        hasAnyPermission() call. All existing methods preserved.
// ══════════════════════════════════════════════════════════════════════════════
namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Employee extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'employees';

    protected $fillable = [
        'sub_department_id', 'employee_code', 'name', 'email', 'password',
        'designation', 'phone', 'joining_date', 'employment_status',
        'photo_path', 'is_active', 'is_deleted', 'last_login_at', 'created_by',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'failed_login_count',
        'account_locked_at',
        'last_login_ip',
        'created_by',
    ];

    protected $casts = [
        'is_active'     => 'boolean',
        'is_deleted'    => 'boolean',
        'joining_date'  => 'date',
        'last_login_at' => 'datetime',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function subDepartment(): BelongsTo
    {
        return $this->belongsTo(SubDepartment::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'employee_roles')->withTimestamps();
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'employee_permissions')
                    ->withPivot('data_scope')->withTimestamps();
    }

    public function uploadedFiles(): HasMany
    {
        return $this->hasMany(File::class, 'uploaded_by');
    }

    public function createdFolders(): HasMany
    {
        return $this->hasMany(Folder::class, 'created_by');
    }

    // ── Permission helpers ────────────────────────────────────────────────────

    public function hasPermission(string $name): bool
    {
        return $this->permissions()->where('permission_name', $name)->exists();
    }

    public function hasAnyPermission(string ...$names): bool
    {
        return $this->permissions()->whereIn('permission_name', $names)->exists();
    }

    /**
     * System administrator — full org control (not department managers).
     * Requires the Admin role or manage_organizations; manage_employees alone
     * is a department-admin capability and must not unlock system admin UI.
     */
    public function isAdmin(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('role_name', 'Admin')
            || $this->hasPermission('manage_organizations');
    }

    /** Department-level administrator (Manager role). */
    public function isDeptAdmin(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('role_name', 'Manager');
    }

    /**
     * Returns the broadest data_scope among all granted permissions.
     * Priority: all_org > company > own_dept
     */
    public function getBroadestDataScope(): string
    {
        $priority = ['all_org' => 3, 'company' => 2, 'own_dept' => 1];
        $scopes   = $this->permissions()->pluck('employee_permissions.data_scope')->toArray();
        if (empty($scopes)) return 'own_dept';
        usort($scopes, fn($a, $b) => ($priority[$b] ?? 0) <=> ($priority[$a] ?? 0));
        return $scopes[0];
    }

    // ── Computed attributes ───────────────────────────────────────────────────

    /**
     * Derived company_id via the org hierarchy:
     * employee → sub_department → department → office → company
     */
    public function getCompanyIdAttribute(): ?int
    {
        return $this->subDepartment?->department?->office?->company_id;
    }

    /** Department ID of this employee (null if not set). */
    public function getDepartmentId(): ?int
    {
        return $this->subDepartment?->department_id;
    }

    // ── Backward-compat alias ────────────────────────────────────────────────
    public function getDataScope(): string { return $this->getBroadestDataScope(); }

    // ── Scopes ───────────────────────────────────────────────────────────────
    public function scopeActive($q)
    {
        return $q->where('is_active', true)->where('is_deleted', false);
    }

    // ── Auto-generate employee_code on create ─────────────────────────────────
    protected static function booted(): void
    {
        static::creating(function (Employee $emp) {
            if (empty($emp->employee_code)) {
                $last              = static::withTrashed()->max('id') ?? 0;
                $emp->employee_code = 'EMP-' . str_pad($last + 1, 4, '0', STR_PAD_LEFT);
            }
        });
    }
}
