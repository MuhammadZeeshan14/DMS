@extends('layouts.app')

@section('title', 'Add Team Member')
@section('page-title', 'Add Team Member — ' . $department->name)

@section('content')
<div style="max-width:520px">
    <a href="{{ route('department.employees') }}" class="btn btn-outline btn-sm mb-3">
        <i class="bi bi-arrow-left me-1"></i>Back to team
    </a>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <p class="text-muted small">New users are created in <strong>{{ $department->name }}</strong>. Assign a sub-department and role (Employee, Viewer, or Employer).</p>

            <form method="POST" action="{{ route('department.employees.store') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Full name</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Email</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email') }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Sub-department</label>
                    <select name="sub_department_id" class="form-select" required>
                        <option value="">— Select —</option>
                        @foreach($subDepartments as $sub)
                            <option value="{{ $sub->id }}" {{ old('sub_department_id') == $sub->id ? 'selected' : '' }}>{{ $sub->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Designation</label>
                    <input type="text" name="designation" class="form-control" value="{{ old('designation', 'Employee') }}">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone') }}">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Password</label>
                    <input type="password" name="password" class="form-control" required minlength="8">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Confirm password</label>
                    <input type="password" name="password_confirmation" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Role</label>
                    @foreach($roles as $role)
                    <label class="d-block mb-1">
                        <input type="checkbox" name="role_ids[]" value="{{ $role->id }}"
                            {{ in_array($role->id, old('role_ids', [])) || ($role->role_name === 'Employee' && !old('role_ids')) ? 'checked' : '' }}>
                        {{ $role->role_name }}
                    </label>
                    @endforeach
                </div>
                <button type="submit" class="btn btn-primary">Create employee</button>
            </form>
        </div>
    </div>
</div>
@endsection
