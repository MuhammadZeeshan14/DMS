<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\SavedSearch;
use App\Models\SearchHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmployeeAccountService
{
    /**
     * Soft-delete and anonymize personal data for self-service account removal.
     */
    public function deleteAndAnonymize(Employee $employee): void
    {
        DB::transaction(function () use ($employee) {
            if ($employee->photo_path) {
                Storage::disk('public')->delete($employee->photo_path);
            }

            $employee->tokens()->delete();
            SavedSearch::where('employee_id', $employee->id)->delete();
            SearchHistory::where('employee_id', $employee->id)->delete();

            $employee->update([
                'name'                => 'Deleted User #' . $employee->id,
                'email'               => 'deleted-' . $employee->id . '@anonymized.local',
                'phone'               => null,
                'photo_path'          => null,
                'password'            => Hash::make(Str::random(64)),
                'designation'         => null,
                'is_active'           => false,
                'is_deleted'          => true,
                'employment_status'   => 'terminated',
                'last_login_ip'       => null,
                'failed_login_count'  => 0,
                'account_locked_at'   => null,
            ]);

            $employee->roles()->detach();
            $employee->permissions()->detach();

            $employee->delete();
        });
    }
}
