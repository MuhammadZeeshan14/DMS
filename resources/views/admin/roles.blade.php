{{-- resources/views/admin/roles.blade.php --}}
@extends('layouts.app')

@section('title', 'Roles & Permissions')
@section('page-title', 'Roles & Permissions')

@push('styles')
<style>
.roles-page { max-width: 1000px; }
.roles-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; margin-bottom: 32px; }
.role-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 20px 22px; position: relative; transition: box-shadow .2s, border-color .2s; }
.role-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,.08); border-color: #d1d5db; }
.role-card-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
.role-icon { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
.role-icon.admin    { background: #fef3c7; }
.role-icon.manager  { background: #dbeafe; }
.role-icon.employer { background: #dcfce7; }
.role-icon.employee { background: #f3e8ff; }
.role-icon.viewer   { background: #f1f5f9; }
.role-icon.default  { background: #f3f4f6; }
.role-name { font-size: 15px; font-weight: 700; color: #111827; margin-top: 12px; }
.role-desc { font-size: 12px; color: #6b7280; margin-top: 3px; line-height: 1.5; }
.role-meta { display: flex; align-items: center; gap: 8px; margin-top: 14px; flex-wrap: wrap; }
.role-count-pill { display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; color: #1d4ed8; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
.role-scope-pill  { display: inline-flex; align-items: center; gap: 5px; background: #f0fdf4; color: #166534; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 20px; }
.role-system-badge { display: inline-flex; align-items: center; gap: 4px; background: #f9fafb; color: #9ca3af; font-size: 10px; font-weight: 600; text-transform: uppercase; padding: 2px 8px; border-radius: 4px; border: 1px solid #e5e7eb; }
.section-header-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
.section-label { font-size: 15px; font-weight: 700; color: #111827; }
.matrix-wrap { overflow-x: auto; margin-bottom: 32px; border-radius: 12px; border: 1px solid #e5e7eb; }
.matrix-table { width: 100%; border-collapse: collapse; background: #fff; }
.matrix-table th { background: #f9fafb; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; padding: 12px 14px; text-align: center; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
.matrix-table th:first-child { text-align: left; min-width: 200px; }
.matrix-table td { padding: 10px 14px; border-bottom: 1px solid #f3f4f6; font-size: 12px; text-align: center; vertical-align: middle; }
.matrix-table td:first-child { text-align: left; }
.matrix-table tr:last-child td { border-bottom: none; }
.matrix-table tr:hover td { background: #fafafa; }
.dot-yes { color: #16a34a; font-size: 15px; font-weight: 700; }
.dot-no  { color: #d1d5db; font-size: 14px; }
.all-perms-table-wrap { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
.all-perms-table { width: 100%; border-collapse: collapse; }
.all-perms-table th { background: #f9fafb; font-size: 11px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; padding: 12px 16px; text-align: left; border-bottom: 1px solid #e5e7eb; }
.all-perms-table td { padding: 11px 16px; border-bottom: 1px solid #f3f4f6; font-size: 13px; vertical-align: middle; }
.all-perms-table tr:last-child td { border-bottom: none; }
.all-perms-table tr:hover td { background: #fafafa; }
.perm-code { font-family: monospace; font-size: 12px; color: #4f46e5; background: #eff6ff; padding: 3px 8px; border-radius: 4px; display: inline-block; }
.info-box { background: linear-gradient(135deg,#eff6ff,#f0f9ff); border: 1px solid #bfdbfe; border-radius: 10px; padding: 13px 16px; font-size: 13px; color: #1e40af; margin-bottom: 24px; display: flex; align-items: flex-start; gap: 10px; }
</style>
@endpush

@section('content')
{{-- UI-REDESIGN START: standardized role management heading --}}
<x-ui.page-header title="Roles and permissions" kicker="Administration" description="Review system roles, access scopes, and permission coverage." icon="bi-shield-check" />
{{-- UI-REDESIGN END --}}
<div class="roles-page">

<div style="margin-bottom:20px;display:flex;gap:10px;flex-wrap:wrap">
    <a href="{{ route('admin.employees') }}" class="btn btn-outline btn-sm"><i class="bi bi-arrow-left me-1"></i>Employees</a>
    <a href="{{ route('admin.pending') }}"   class="btn btn-outline btn-sm"><i class="bi bi-hourglass-split me-1"></i>Pending Approvals</a>
</div>

<div class="info-box">
    <i class="bi bi-info-circle-fill" style="font-size:15px;flex-shrink:0;margin-top:1px"></i>
    <div>
        <strong>Role-based access control (RBAC)</strong> — Each employee is assigned one or more roles.
        Roles determine what actions are available system-wide. For per-employee overrides, go to
        <a href="{{ route('admin.employees') }}" style="color:#1d4ed8;font-weight:600">Employees</a>
        and click <strong>🛡 Perms</strong>.
    </div>
</div>

{{-- ── System Roles ── --}}
<div class="section-header-row">
    <div class="section-label">🎭 System Roles</div>
    <span style="font-size:12px;color:#9ca3af">{{ $roles->count() }} roles defined</span>
</div>

<div class="roles-grid">
@php
$roleIcons = [
    'Admin'    => ['icon'=>'👑','class'=>'admin'],
    'Manager'  => ['icon'=>'🧑‍💼','class'=>'manager'],
    'Employer' => ['icon'=>'🏢','class'=>'employer'],
    'Employee' => ['icon'=>'👤','class'=>'employee'],
    'Viewer'   => ['icon'=>'👁️','class'=>'viewer'],
];
@endphp
@foreach($roles as $role)
@php $ri = $roleIcons[$role->role_name] ?? ['icon'=>'🔰','class'=>'default']; @endphp
<div class="role-card">
    <div class="role-card-top">
        <div class="role-icon {{ $ri['class'] }}">{{ $ri['icon'] }}</div>
        <span class="role-system-badge"><i class="bi bi-lock-fill" style="font-size:9px"></i> System</span>
    </div>
    <div class="role-name">{{ $role->role_name }}</div>
    @if($role->description)<div class="role-desc">{{ $role->description }}</div>@endif
    <div class="role-meta">
        <span class="role-count-pill">
            <i class="bi bi-people-fill"></i>
            {{ $role->employees_count }} {{ $role->employees_count === 1 ? 'employee' : 'employees' }}
        </span>
        @if($role->default_data_scope ?? null)
        <span class="role-scope-pill">
            <i class="bi bi-database"></i>
            {{ ucfirst(str_replace('_',' ',$role->default_data_scope)) }}
        </span>
        @endif
    </div>
</div>
@endforeach
</div>

{{-- ── Permission Matrix ── --}}
<div class="section-header-row">
    <div class="section-label">📊 Role Permission Matrix</div>
    <span style="font-size:12px;color:#9ca3af">Default grants per role</span>
</div>

<div class="matrix-wrap">
<table class="matrix-table">
    <thead>
        <tr>
            <th>Permission</th>
            <th>👑 Admin</th>
            <th>🧑‍💼 Manager</th>
            <th>🏢 Employer</th>
            <th>👤 Employee</th>
            <th>👁️ Viewer</th>
        </tr>
    </thead>
    <tbody>
    @php
    $matrixGroups = [
        'Documents' => [
            'view_files'         => [1,1,1,1,1],
            'download_files'     => [1,1,1,0,1],
            'upload_files'       => [1,1,1,1,0],
            'edit_files'         => [1,1,0,0,0],
            'delete_files'       => [1,1,0,0,0],
        ],
        'Organisation' => [
            'manage_folders'        => [1,1,0,1,0],
            'manage_permissions'    => [1,1,0,0,0],
            'manage_employees'      => [1,1,0,0,0],
            'manage_roles'          => [1,0,0,0,0],
            'manage_organizations'  => [1,0,0,0,0],
        ],
    ];
    @endphp
    @foreach($matrixGroups as $groupLabel => $perms)
    <tr>
        <td colspan="6" style="background:#f9fafb;font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;padding:8px 14px 4px;text-align:left">
            {{ $groupLabel }}
        </td>
    </tr>
    @foreach($perms as $perm => $cols)
    <tr>
        <td><span class="perm-code">{{ $perm }}</span></td>
        @foreach($cols as $has)
        <td>@if($has)<span class="dot-yes" title="Granted">✓</span>@else<span class="dot-no" title="Not granted">—</span>@endif</td>
        @endforeach
    </tr>
    @endforeach
    @endforeach
    </tbody>
</table>
</div>

{{-- ── All Permissions Reference ── --}}
<div class="section-header-row">
    <div class="section-label">🔑 All Available Permissions</div>
    <span style="font-size:12px;color:#9ca3af">{{ $permissions->count() }} permissions</span>
</div>

<div class="all-perms-table-wrap">
    <table class="all-perms-table">
        <thead>
            <tr>
                <th>Permission Key</th>
                <th>Category</th>
                <th>Description</th>
                <th>Default Roles</th>
            </tr>
        </thead>
        <tbody>
        @php
        $permCats = [
            'view_files'=>'Documents','download_files'=>'Documents','upload_files'=>'Documents',
            'edit_files'=>'Documents','delete_files'=>'Documents',
            'manage_folders'=>'Organisation','manage_permissions'=>'Admin',
            'manage_employees'=>'Admin','manage_roles'=>'Admin','manage_organizations'=>'Admin',
        ];
        $catColors = [
            'Documents'    => ['bg'=>'#dbeafe','color'=>'#1d4ed8'],
            'Organisation' => ['bg'=>'#dcfce7','color'=>'#166534'],
            'Admin'        => ['bg'=>'#fef3c7','color'=>'#92400e'],
        ];
        $permRoles = [
            'view_files'           => ['Admin','Manager','Employer','Employee','Viewer'],
            'download_files'       => ['Admin','Manager','Employer','Viewer'],
            'upload_files'         => ['Admin','Manager','Employer','Employee'],
            'edit_files'           => ['Admin','Manager'],
            'delete_files'         => ['Admin','Manager'],
            'manage_folders'       => ['Admin','Manager','Employee'],
            'manage_permissions'   => ['Admin','Manager'],
            'manage_employees'     => ['Admin','Manager'],
            'manage_roles'         => ['Admin'],
            'manage_organizations' => ['Admin'],
        ];
        @endphp
        @foreach($permissions as $perm)
        @php
            $cat = $permCats[$perm->permission_name] ?? 'Other';
            $cs  = $catColors[$cat] ?? ['bg'=>'#f3f4f6','color'=>'#374151'];
            $gr  = $permRoles[$perm->permission_name] ?? [];
        @endphp
        <tr>
            <td><span class="perm-code">{{ $perm->permission_name }}</span></td>
            <td>
                <span style="display:inline-block;background:{{ $cs['bg'] }};color:{{ $cs['color'] }};font-size:11px;font-weight:600;padding:2px 8px;border-radius:4px">
                    {{ $cat }}
                </span>
            </td>
            <td style="color:#6b7280;font-size:12px">{{ $perm->description ?? '—' }}</td>
            <td>
                @if(count($gr) > 0)
                    @foreach($gr as $r)
                        <span style="display:inline-block;background:#f3f4f6;color:#374151;font-size:11px;font-weight:500;padding:1px 6px;border-radius:4px;margin:1px">{{ $r }}</span>
                    @endforeach
                @else
                    <span style="color:#d1d5db;font-size:12px">—</span>
                @endif
            </td>
        </tr>
        @endforeach
        </tbody>
    </table>
</div>

</div>{{-- end .roles-page --}}
@endsection
