<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function __construct($resource, private bool $includeOrg = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $data = [
            'id'                => $this->id,
            'employee_code'     => $this->employee_code,
            'name'              => $this->name,
            'email'             => $this->email,
            'designation'       => $this->designation,
            'phone'             => $this->phone,
            'joining_date'      => $this->joining_date?->toDateString(),
            'employment_status' => $this->employment_status,
            'is_active'         => $this->is_active,
            'last_login_at'     => $this->last_login_at?->toIso8601String(),
            'photo_url'         => $this->photo_path ? asset('storage/' . $this->photo_path) : null,
            'roles'             => $this->whenLoaded('roles', fn () =>
                $this->roles->pluck('role_name')
            ),
            'permissions'       => $this->whenLoaded('permissions', fn () =>
                $this->permissions->map(fn ($p) => [
                    'name'       => $p->permission_name,
                    'data_scope' => $p->pivot->data_scope ?? null,
                ])
            ),
        ];

        if ($this->includeOrg && $this->relationLoaded('subDepartment')) {
            $data['organization']   = $this->subDepartment?->department?->office?->company?->organization?->name;
            $data['company']        = $this->subDepartment?->department?->office?->company?->name;
            $data['office']         = $this->subDepartment?->department?->office?->name;
            $data['department']     = $this->subDepartment?->department?->name;
            $data['sub_department'] = $this->subDepartment?->name;
        }

        return $data;
    }
}
