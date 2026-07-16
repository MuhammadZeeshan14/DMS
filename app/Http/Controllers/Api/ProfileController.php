<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
use App\Models\ActivityLog;
use App\Services\EmployeeAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $employee = $request->user()->load([
            'roles', 'permissions',
            'subDepartment.department.office.company.organization',
        ]);

        return response()->json(['data' => (new EmployeeResource($employee))->resolve()]);
    }

    public function update(Request $request): JsonResponse
    {
        $employee = $request->user();
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|unique:employees,email,' . $employee->id,
            'phone'       => 'nullable|string|max:20',
            'designation' => 'nullable|string|max:255',
        ]);

        $employee->update($validated);

        return response()->json([
            'message' => 'Profile updated.',
            'data'    => (new EmployeeResource($employee->fresh()))->resolve(),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => 'required|string|min:8|confirmed',
        ]);

        $employee = $request->user();

        if (!Hash::check($request->current_password, $employee->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        $employee->update(['password' => Hash::make($request->password)]);
        $employee->tokens()->delete();

        return response()->json(['message' => 'Password changed. Please log in again.']);
    }

    public function destroy(Request $request, EmployeeAccountService $accountService): JsonResponse
    {
        $request->validate([
            'password' => 'required|string',
            'confirm'  => 'required|accepted',
        ]);

        $employee = $request->user();

        if (!Hash::check($request->password, $employee->password)) {
            return response()->json(['message' => 'Current password is incorrect.'], 422);
        }

        ActivityLog::record($employee->id, 'account_deleted', 'Employee', $employee->id, [], $request);
        $accountService->deleteAndAnonymize($employee);

        return response()->json(['message' => 'Account deleted and personal data anonymized.']);
    }
}
