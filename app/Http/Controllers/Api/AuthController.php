<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate(['email'=>'required|email','password'=>'required|string']);
        $employee = Employee::where('email',$request->email)->where('is_deleted',false)->first();
        if(!$employee || !Hash::check($request->password,$employee->password))
            throw ValidationException::withMessages(['email'=>['Incorrect credentials.']]);
        if(!$employee->is_active)
            return response()->json(['message'=>'Account deactivated. Contact administrator.'],403);
        if($employee->employment_status==='terminated')
            return response()->json(['message'=>'Account terminated.'],403);
        $employee->update(['last_login_at'=>now()]);
        \App\Models\ActivityLog::record('login', $employee);
        $token = $employee->createToken('dms-token')->plainTextToken;
        return response()->json([
            'token'    => $token,
            'employee' => [
                'id'            => $employee->id,
                'name'          => $employee->name,
                'email'         => $employee->email,
                'employee_code' => $employee->employee_code,
                'designation'   => $employee->designation,
                'roles'         => $employee->roles->pluck('role_name'),
                'permissions'   => $employee->permissions->pluck('permission_name'),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        \App\Models\ActivityLog::record('logout', $user);
        $user->currentAccessToken()->delete();
        return response()->json(['message'=>'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $e = $request->user()->load(['subDepartment.department.office.company.organization','roles','permissions']);
        return response()->json(['data'=>[
            'id'               => $e->id,
            'employee_code'    => $e->employee_code,
            'name'             => $e->name,
            'email'            => $e->email,
            'designation'      => $e->designation,
            'phone'            => $e->phone,
            'joining_date'     => $e->joining_date?->toDateString(),
            'employment_status'=> $e->employment_status,
            'is_active'        => $e->is_active,
            'last_login_at'    => $e->last_login_at?->toIso8601String(),
            'photo_url'        => $e->photo_path ? asset('storage/'.$e->photo_path) : null,
            'organization'     => $e->subDepartment?->department?->office?->company?->organization?->name,
            'company'          => $e->subDepartment?->department?->office?->company?->name,
            'office'           => $e->subDepartment?->department?->office?->name,
            'department'       => $e->subDepartment?->department?->name,
            'sub_department'   => $e->subDepartment?->name,
            'roles'            => $e->roles->pluck('role_name'),
            'permissions'      => $e->permissions->map(fn($p)=>[
                'name'       => $p->permission_name,
                'data_scope' => $p->pivot->data_scope,
            ]),
        ]]);
    }
}