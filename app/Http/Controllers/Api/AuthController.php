<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeResource;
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
            'employee' => (new EmployeeResource($employee->load(['roles', 'permissions'])))->resolve(),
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
        return response()->json(['data' => (new EmployeeResource($e))->resolve()]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => 'required|email']);

        return response()->json([
            'message' => 'If an account exists for that email, password reset instructions will be sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'token'    => 'required|string',
        ]);

        return response()->json([
            'message' => 'Password reset is not enabled. Contact your administrator.',
        ], 501);
    }
}