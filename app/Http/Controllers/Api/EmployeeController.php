<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\AdminController;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Support\EmployeeScope;
use App\Support\UserDataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse {
        if (!EmployeeScope::canManageEmployees($request->user()) && !UserDataScope::isAdmin($request->user())) {
            return response()->json([
                'data' => [(new EmployeeResource($request->user()->load(['subDepartment.department.office.company', 'roles', 'permissions'])))->resolve()],
                'meta' => ['total' => 1, 'current_page' => 1, 'last_page' => 1],
            ]);
        }

        $employees = EmployeeScope::employeesQuery($request->user())
            ->with(['subDepartment.department.office.company','roles','permissions'])
            ->when($request->search, fn($q,$s)=>$q->where('name','LIKE',"%$s%")->orWhere('email','LIKE',"%$s%")->orWhere('employee_code','LIKE',"%$s%"))
            ->when($request->sub_department_id, fn($q,$id)=>$q->where('sub_department_id',$id))
            ->when($request->employment_status, fn($q,$s)=>$q->where('employment_status',$s))
            ->orderBy('name')->paginate(20);

        return response()->json([
            'data' => collect($employees->items())->map(fn ($e) => (new EmployeeResource($e))->resolve())->values(),
            'meta' => ['total'=>$employees->total(),'current_page'=>$employees->currentPage(),'last_page'=>$employees->lastPage()],
        ]);
    }

    public function store(Request $request): JsonResponse {
        $actor = $request->user();
        $d = $request->validate([
            'name'=>'required|string|max:255','email'=>'required|email|unique:employees,email',
            'designation'=>'required|string|max:255','phone'=>'nullable|string|max:20',
            'joining_date'=>'required|date','employment_status'=>'required|in:active,on_leave,suspended,terminated',
            'password'=>'required|string|min:8','sub_department_id'=>'required|exists:sub_departments,id',
            'photo'=>'nullable|image|max:2048',
            'role_ids'=>'required|array|min:1','role_ids.*'=>'exists:roles,id',
        ]);

        if (!UserDataScope::isAdmin($actor)) {
            EmployeeScope::assertSubDepartmentInScope($actor, (int) $d['sub_department_id']);
            EmployeeScope::assertAssignableRoles($d['role_ids']);
        }

        $employee = null;
        \DB::transaction(function() use($d,$request,$actor,&$employee){
            if($request->hasFile('photo')) $d['photo_path']=$request->file('photo')->store('photos','public');
            $d['password']=Hash::make($d['password']);
            $d['created_by']=$actor->id;
            $employee=Employee::create(\Arr::except($d,['role_ids','permissions','photo']));
            $employee->roles()->sync($d['role_ids']);
            app(AdminController::class)->syncPermissionsForEmployee($employee->fresh('roles'));
        });
        return response()->json(['data'=>(new EmployeeResource($employee->fresh(['roles','permissions','subDepartment'])))->resolve(),'message'=>'Employee created.'],201);
    }

    public function show(Request $request, Employee $employee): JsonResponse {
        if (!EmployeeScope::canManage($request->user(), $employee) && (int) $employee->id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['data'=>(new EmployeeResource($employee->load(['subDepartment.department.office.company.organization','roles','permissions'])))->resolve()]);
    }

    public function update(Request $request, Employee $employee): JsonResponse {
        abort_unless(EmployeeScope::canManage($request->user(), $employee), 403);

        $d=$request->validate([
            'name'=>'sometimes|string|max:255','email'=>'sometimes|email|unique:employees,email,'.$employee->id,
            'designation'=>'sometimes|string|max:255','phone'=>'nullable|string|max:20',
            'joining_date'=>'sometimes|date','employment_status'=>'sometimes|in:active,on_leave,suspended,terminated',
            'sub_department_id'=>'sometimes|exists:sub_departments,id','photo'=>'nullable|image|max:2048',
        ]);

        if (isset($d['sub_department_id']) && !UserDataScope::isAdmin($request->user())) {
            EmployeeScope::assertSubDepartmentInScope($request->user(), (int) $d['sub_department_id']);
        }

        if($request->hasFile('photo')){
            if($employee->photo_path) Storage::disk('public')->delete($employee->photo_path);
            $d['photo_path']=$request->file('photo')->store('photos','public');
        }
        $employee->update($d);
        return response()->json(['data'=>(new EmployeeResource($employee->fresh()))->resolve(),'message'=>'Updated.']);
    }

    public function assignRoles(Request $request, Employee $employee): JsonResponse {
        abort_unless(EmployeeScope::canManage($request->user(), $employee), 403);

        $request->validate(['role_ids'=>'required|array','role_ids.*'=>'exists:roles,id']);

        if (!UserDataScope::isAdmin($request->user())) {
            EmployeeScope::assertAssignableRoles($request->role_ids);
        }

        $employee->roles()->sync($request->role_ids);

        $rolePermMap = [
            'Admin'    => ['scope'=>'all_org',  'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees','manage_roles','manage_organizations']],
            'Manager'  => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files','edit_files','delete_files','manage_permissions','manage_folders','manage_employees']],
            'Employer' => ['scope'=>'own_dept', 'perms'=>['view_files','download_files','upload_files']],
            'Employee' => ['scope'=>'own_dept', 'perms'=>['view_files','upload_files']],
            'Viewer'   => ['scope'=>'own_dept', 'perms'=>['view_files','download_files']],
        ];

        $priority = ['Admin'=>5,'Manager'=>4,'Employer'=>3,'Employee'=>2,'Viewer'=>1];
        $roles     = \App\Models\Role::whereIn('id', $request->role_ids)->pluck('role_name')->toArray();
        usort($roles, fn($a,$b) => ($priority[$b]??0) <=> ($priority[$a]??0));
        $topRole   = $roles[0] ?? null;

        if ($topRole && isset($rolePermMap[$topRole])) {
            $scope    = $rolePermMap[$topRole]['scope'];
            $permNames= $rolePermMap[$topRole]['perms'];
            $permIds  = \App\Models\Permission::whereIn('permission_name', $permNames)->pluck('id');
            $rows     = [];
            foreach ($permIds as $pid) $rows[$pid] = ['data_scope' => $scope];
            $employee->permissions()->sync($rows);
        }

        return response()->json([
            'message'     => 'Roles and permissions assigned.',
            'roles'       => $employee->fresh('roles')->roles->pluck('role_name'),
            'top_role'    => $topRole,
        ]);
    }

    public function assignPermissions(Request $request, Employee $employee): JsonResponse {
        abort_unless(EmployeeScope::canManage($request->user(), $employee), 403);

        if (! UserDataScope::isAdmin($request->user())) {
            return response()->json([
                'message' => 'Only system administrators can assign custom permissions directly.',
            ], 403);
        }

        $request->validate(['permissions'=>'required|array','permissions.*.permission_id'=>'required|exists:permissions,id','permissions.*.data_scope'=>'required|in:own_dept,company,all_org']);
        $rows=[];
        foreach($request->permissions as $p) $rows[$p['permission_id']]=['data_scope'=>$p['data_scope']];
        $employee->permissions()->sync($rows);
        return response()->json(['message'=>'Permissions assigned.']);
    }

    public function deactivate(Request $request, Employee $employee): JsonResponse {
        abort_unless(EmployeeScope::canManage($request->user(), $employee), 403);

        $employee->update(['is_active'=>false]);
        $employee->tokens()->delete();
        return response()->json(['message'=>'Employee deactivated.']);
    }

    public function destroy(Request $request, Employee $employee): JsonResponse {
        abort_unless(UserDataScope::isAdmin($request->user()), 403);

        $employee->update(['is_deleted'=>true,'is_active'=>false]);
        $employee->tokens()->delete(); $employee->delete();
        return response()->json(['message'=>'Employee deleted.']);
    }
}
