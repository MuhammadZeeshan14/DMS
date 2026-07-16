<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Organization, Company, Office, Department, SubDepartment};
use App\Support\ScopedRouteBindings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    // ── Organizations ─────────────────────────────────────────────────────────
    public function index(): JsonResponse {
        return response()->json(['data' => Organization::active()->withCount('companies')->orderBy('name')->paginate(20)]);
    }
    public function store(Request $request): JsonResponse {
        $d = $request->validate([
            'name'=>'required|string|max:255',
            'org_code'=>'required|string|max:20|unique:organizations,org_code',
            'description'=>'nullable|string','country'=>'nullable|string|max:100',
            'industry'=>'nullable|string|max:100','logo'=>'nullable|image|max:2048',
        ]);
        if($request->hasFile('logo')) $d['logo_path']=$request->file('logo')->store('logos','public');
        $d['created_by']=$request->user()->id;
        return response()->json(['data'=>Organization::create($d),'message'=>'Organization created.'],201);
    }
    public function show(Organization $organization): JsonResponse {
        return response()->json(['data'=>$organization->load('companies.offices.departments.subDepartments')]);
    }
    public function update(Request $request, Organization $organization): JsonResponse {
        $d=$request->validate([
            'name'=>'sometimes|string|max:255',
            'org_code'=>'sometimes|string|max:20|unique:organizations,org_code,'.$organization->id,
            'description'=>'nullable|string','country'=>'nullable|string|max:100',
            'industry'=>'nullable|string|max:100','is_active'=>'sometimes|boolean',
        ]);
        $organization->update($d);
        return response()->json(['data'=>$organization,'message'=>'Updated.']);
    }
    public function destroy(Organization $organization): JsonResponse {
        $organization->update(['is_deleted'=>true]); $organization->delete();
        return response()->json(['message'=>'Deleted.']);
    }

    // ── Companies ─────────────────────────────────────────────────────────────
    public function indexCompanies(Organization $organization): JsonResponse {
        return response()->json(['data'=>$organization->companies()->active()->withCount('offices')->paginate(20)]);
    }
    public function storeCompany(Request $request, Organization $organization): JsonResponse {
        $d=$request->validate(['name'=>'required|string|max:255','company_code'=>'required|string|max:20|unique:companies,company_code','address'=>'nullable|string','phone'=>'nullable|string|max:20','email'=>'nullable|email']);
        $d['organization_id']=$organization->id; $d['created_by']=$request->user()->id;
        return response()->json(['data'=>Company::create($d),'message'=>'Company created.'],201);
    }
    public function updateCompany(Request $request, Organization $organization, Company $company): JsonResponse {
        ScopedRouteBindings::assertCompanyInOrganization($organization, $company);
        $d=$request->validate(['name'=>'sometimes|string|max:255','company_code'=>'sometimes|string|max:20|unique:companies,company_code,'.$company->id,'address'=>'nullable|string','phone'=>'nullable|string|max:20','email'=>'nullable|email','is_active'=>'sometimes|boolean']);
        $company->update($d);
        return response()->json(['data'=>$company]);
    }
    public function destroyCompany(Organization $organization, Company $company): JsonResponse {
        ScopedRouteBindings::assertCompanyInOrganization($organization, $company);
        $company->update(['is_deleted'=>true]); $company->delete();
        return response()->json(['message'=>'Company deleted.']);
    }

    // ── Offices ───────────────────────────────────────────────────────────────
    public function indexOffices(Company $company): JsonResponse {
        return response()->json(['data'=>$company->offices()->active()->withCount('departments')->paginate(20)]);
    }
    public function storeOffice(Request $request, Company $company): JsonResponse {
        $d=$request->validate(['name'=>'required|string|max:255','location'=>'nullable|string|max:255']);
        $d['company_id']=$company->id;
        return response()->json(['data'=>Office::create($d),'message'=>'Office created.'],201);
    }
    public function updateOffice(Request $request, Company $company, Office $office): JsonResponse {
        ScopedRouteBindings::assertOfficeInCompany($company, $office);
        $office->update($request->validate(['name'=>'sometimes|string|max:255','location'=>'nullable|string|max:255','is_active'=>'sometimes|boolean']));
        return response()->json(['data'=>$office]);
    }
    public function destroyOffice(Company $company, Office $office): JsonResponse {
        ScopedRouteBindings::assertOfficeInCompany($company, $office);
        $office->update(['is_deleted'=>true]); $office->delete();
        return response()->json(['message'=>'Office deleted.']);
    }

    // ── Departments ───────────────────────────────────────────────────────────
    public function indexDepartments(Office $office): JsonResponse {
        return response()->json(['data'=>$office->departments()->active()->withCount('subDepartments')->paginate(50)]);
    }
    public function storeDepartment(Request $request, Office $office): JsonResponse {
        $d=$request->validate(['name'=>'required|string|max:255']);
        $d['office_id']=$office->id;
        return response()->json(['data'=>Department::create($d),'message'=>'Department created.'],201);
    }
    public function updateDepartment(Request $request, Office $office, Department $department): JsonResponse {
        ScopedRouteBindings::assertDepartmentInOffice($office, $department);
        $department->update($request->validate(['name'=>'sometimes|string|max:255','is_active'=>'sometimes|boolean']));
        return response()->json(['data'=>$department]);
    }
    public function destroyDepartment(Office $office, Department $department): JsonResponse {
        ScopedRouteBindings::assertDepartmentInOffice($office, $department);
        $department->update(['is_deleted'=>true]); $department->delete();
        return response()->json(['message'=>'Department deleted.']);
    }

    // ── Sub-Departments ───────────────────────────────────────────────────────
    public function indexSubDepartments(Department $department): JsonResponse {
        return response()->json(['data'=>$department->subDepartments()->active()->withCount('employees')->paginate(50)]);
    }
    public function storeSubDepartment(Request $request, Department $department): JsonResponse {
        $d=$request->validate(['name'=>'required|string|max:255']);
        $d['department_id']=$department->id;
        return response()->json(['data'=>SubDepartment::create($d),'message'=>'Sub-department created.'],201);
    }
    public function updateSubDepartment(Request $request, Department $department, SubDepartment $subDepartment): JsonResponse {
        ScopedRouteBindings::assertSubDepartmentInDepartment($department, $subDepartment);
        $subDepartment->update($request->validate(['name'=>'sometimes|string|max:255','is_active'=>'sometimes|boolean']));
        return response()->json(['data'=>$subDepartment]);
    }
    public function destroySubDepartment(Department $department, SubDepartment $subDepartment): JsonResponse {
        ScopedRouteBindings::assertSubDepartmentInDepartment($department, $subDepartment);
        $subDepartment->update(['is_deleted'=>true]); $subDepartment->delete();
        return response()->json(['message'=>'Sub-department deleted.']);
    }

    // ── Cascading Dropdown Helpers ────────────────────────────────────────────
    public function dropdownOrganizations(): JsonResponse {
        return response()->json(Organization::active()->select('id','name','org_code')->orderBy('name')->get());
    }
    public function dropdownCompanies(Request $request): JsonResponse {
        $request->validate(['organization_id'=>'required|exists:organizations,id']);
        return response()->json(Company::active()->where('organization_id',$request->organization_id)->select('id','name','company_code')->orderBy('name')->get());
    }
    public function dropdownOffices(Request $request): JsonResponse {
        $request->validate(['company_id'=>'required|exists:companies,id']);
        return response()->json(Office::active()->where('company_id',$request->company_id)->select('id','name','location')->orderBy('name')->get());
    }
    public function dropdownDepartments(Request $request): JsonResponse {
        $request->validate(['office_id'=>'required|exists:offices,id']);
        return response()->json(Department::active()->where('office_id',$request->office_id)->select('id','name')->orderBy('name')->get());
    }
    public function dropdownSubDepartments(Request $request): JsonResponse {
        $request->validate(['department_id'=>'required|exists:departments,id']);
        return response()->json(SubDepartment::active()->where('department_id',$request->department_id)->select('id','name')->orderBy('name')->get());
    }
}