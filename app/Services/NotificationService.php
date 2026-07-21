<?php

namespace App\Services;

use App\Models\{DmsNotification, Employee};
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class NotificationService
{
    // UI-REDESIGN START: in-app notification delivery service
    public function createFor(Employee|int $employee, string $type, string $title, ?string $body = null, ?string $actionUrl = null, array $data = []): DmsNotification
    {
        return DmsNotification::create([
            'employee_id' => $employee instanceof Employee ? $employee->id : $employee,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'action_url' => $actionUrl,
            'data' => $data === [] ? null : $data,
        ]);
    }

    public function createForMany(iterable $employees, string $type, string $title, ?string $body = null, ?string $actionUrl = null, array $data = [], ?int $exceptEmployeeId = null): void
    {
        collect($employees)
            ->map(fn ($employee) => $employee instanceof Employee ? $employee->id : (int) $employee)
            ->filter(fn (int $id) => $id > 0 && $id !== $exceptEmployeeId)
            ->unique()
            ->each(fn (int $id) => $this->createFor($id, $type, $title, $body, $actionUrl, $data));
    }

    public function paginatedFor(Employee $employee, int $perPage = 20): LengthAwarePaginator
    {
        return $employee->dmsNotifications()
            ->latest()
            ->paginate($perPage);
    }

    public function recentFor(Employee $employee, int $limit = 10): Collection
    {
        return $employee->dmsNotifications()
            ->latest()
            ->limit($limit)
            ->get();
    }

    public function unreadCount(Employee $employee): int
    {
        return $employee->dmsNotifications()->whereNull('read_at')->count();
    }

    public function markRead(DmsNotification $notification, Employee $employee): DmsNotification
    {
        abort_unless((int) $notification->employee_id === (int) $employee->id, 403);
        if (!$notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return $notification->fresh();
    }

    public function markAllRead(Employee $employee): int
    {
        return $employee->dmsNotifications()
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
    // UI-REDESIGN END
}
