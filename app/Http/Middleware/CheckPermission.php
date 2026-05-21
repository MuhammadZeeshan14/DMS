<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): mixed
    {
        $employee = $request->user();
        if (!$employee) return response()->json(['message'=>'Unauthenticated.'],401);
        if (!$employee->is_active) return response()->json(['message'=>'Account deactivated.'],403);
        foreach ($permissions as $p) {
            if ($employee->hasPermission($p)) return $next($request);
        }
        return response()->json(['message'=>'Permission denied.','required'=>$permissions],403);
    }
}