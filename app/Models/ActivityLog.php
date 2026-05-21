<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    const UPDATED_AT = null;

    protected $table = 'activity_logs';

    protected $fillable = [
        'employee_id', 'action', 'entity_type', 'entity_id',
        'metadata', 'ip_address', 'user_agent',
    ];

    protected $casts = ['metadata' => 'array'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Blade / legacy accessors */
    public function getModelTypeAttribute(): ?string
    {
        return $this->entity_type;
    }

    public function getModelIdAttribute(): ?int
    {
        return $this->entity_id;
    }

    public function getPayloadAttribute(): array
    {
        return $this->metadata ?? [];
    }

    public static function record(mixed $actionOrEmpId, mixed $modelOrAction = null, mixed $payloadOrType = [], mixed $modelId = null, array $legacyPayload = [], mixed $legacyRequest = null): void
    {
        try {
            if (is_int($actionOrEmpId)) {
                static::create([
                    'employee_id' => $actionOrEmpId,
                    'action'      => $modelOrAction,
                    'entity_type' => is_string($payloadOrType) ? $payloadOrType : null,
                    'entity_id'   => $modelId,
                    'metadata'    => $legacyPayload,
                    'ip_address'  => request()->ip(),
                    'user_agent'  => request()->userAgent(),
                ]);
                return;
            }

            $action  = $actionOrEmpId;
            $model   = $modelOrAction;
            $payload = is_array($payloadOrType) ? $payloadOrType : [];

            static::create([
                'employee_id' => auth()->id() ?? null,
                'action'      => $action,
                'entity_type' => $model ? get_class($model) : ($payload['entity_type'] ?? null),
                'entity_id'   => $model?->id ?? ($payload['entity_id'] ?? null),
                'metadata'    => $payload,
                'ip_address'  => request()->ip(),
                'user_agent'  => request()->userAgent(),
            ]);
        } catch (\Throwable $e) {
            // Never let logging break the main request
        }
    }
}
