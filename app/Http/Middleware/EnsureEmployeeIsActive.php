<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureEmployeeIsActive
{
    public function handle(Request $request, Closure $next): mixed
    {
        $employee = $request->user();

        if (!$employee) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect()->route('login');
        }

        if (!$employee->sub_department_id) {
            $message = 'Your account is not assigned to a sub-department. Contact your administrator.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }
            $this->logoutUser($request, $employee);
            return redirect()->route('login')->with('error', $message);
        }

        if (!$employee->is_active || $employee->employment_status === 'terminated') {
            $message = !$employee->is_active
                ? 'Account deactivated. Contact administrator.'
                : 'Account terminated.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            $this->logoutUser($request, $employee);

            return redirect()->route('login')->with('error', $message);
        }

        return $next($request);
    }

    private function logoutUser(Request $request, $employee): void
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        $employee->tokens()->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
