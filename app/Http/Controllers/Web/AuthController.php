<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $employee = Employee::where('email', $request->email)
            ->where('is_deleted', false)
            ->first();

        if (! $employee || ! Hash::check($request->password, $employee->password)) {
            return response()->json(['message' => 'Incorrect credentials.'], 422);
        }

        if (! $employee->is_active) {
            return response()->json(['message' => 'Account deactivated. Contact administrator.'], 403);
        }

        if ($employee->employment_status === 'terminated') {
            return response()->json(['message' => 'Account terminated.'], 403);
        }

        Auth::login($employee);
        $request->session()->regenerate();
        $employee->update(['last_login_at' => now()]);
        ActivityLog::record('login', $employee);

        return response()->json([
            'success'  => true,
            'redirect' => '/dashboard',
        ]);
    }
}
