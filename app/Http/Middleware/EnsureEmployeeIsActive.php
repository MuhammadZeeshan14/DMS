<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureEmployeeIsActive
{
    public function handle(Request $request, Closure $next): mixed
    {
        $employee = $request->user();

        if (!$employee) {
            // FIXED: return correct response format for web vs API requests
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            return redirect()->route('login');
        }

        if (!$employee->is_active) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Account deactivated. Contact administrator.'], 403);
            }
            auth()->logout();
            return redirect()->route('login')->with('error', 'Your account has been deactivated.');
        }

        if (isset($employee->employment_status) && $employee->employment_status === 'terminated') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Account terminated.'], 403);
            }
            auth()->logout();
            return redirect()->route('login')->with('error', 'Your account has been terminated.');
        }

        return $next($request);
    }
}
