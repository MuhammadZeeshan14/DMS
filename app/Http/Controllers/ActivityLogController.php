<?php

namespace App\Http\Controllers;

use App\Support\UserDataScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = UserDataScope::isAdmin($user);

        $query = UserDataScope::activity($user)->with('employee');

        if ($isAdmin && $request->filled('user_id')) {
            $query->where('employee_id', $request->integer('user_id'));
        }

        $query->when($request->filled('action'), fn ($q) => $q->where('action', $request->action))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date_to));

        $logs = $query->paginate(50)->appends($request->all());

        $sidebarFolders = UserDataScope::rootFolders($user)
            ->select('id', 'name', 'color')
            ->limit(10)
            ->get();

        $employees = $isAdmin
            ? \App\Models\Employee::where('is_deleted', false)->select('id', 'name')->orderBy('name')->get()
            : collect();

        return view('activity.index', compact('logs', 'sidebarFolders', 'employees', 'isAdmin'));
    }
}
