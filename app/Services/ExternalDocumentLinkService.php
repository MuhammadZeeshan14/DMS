<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ExternalDocumentLink;
use App\Models\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ExternalDocumentLinkService
{
    // UI-REDESIGN START: external document sharing link workflow
    public function create(File $file, Employee $creator, array $data): array
    {
        $token = Str::random(48);
        $link = $file->externalLinks()->create([
            'created_by' => $creator->id,
            'token_hash' => hash('sha256', $token),
            'password_hash' => filled($data['password'] ?? null) ? Hash::make($data['password']) : null,
            'expires_at' => $data['expires_at'] ?? now()->addDays(7),
            'allow_download' => (bool) ($data['allow_download'] ?? false),
            'max_uses' => $data['max_uses'] ?? null,
        ]);

        ActivityLog::record('external_link_create', $file, [
            'link_id' => $link->id,
            'expires_at' => $link->expires_at?->toIso8601String(),
            'allow_download' => $link->allow_download,
            'max_uses' => $link->max_uses,
        ]);

        return ['link' => $link, 'token' => $token, 'url' => route('external-links.show', $token)];
    }

    public function findByToken(string $token): ?ExternalDocumentLink
    {
        return ExternalDocumentLink::query()
            ->with(['file.metadata', 'file.uploadedBy', 'file.folder', 'creator'])
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    public function markAccessed(ExternalDocumentLink $link): void
    {
        $link->forceFill([
            'access_count' => $link->access_count + 1,
            'last_accessed_at' => now(),
        ])->save();

        ActivityLog::record('external_link_access', $link->file, ['link_id' => $link->id]);
    }

    public function revoke(ExternalDocumentLink $link): void
    {
        $link->forceFill(['revoked_at' => now()])->save();
        ActivityLog::record('external_link_revoke', $link->file, ['link_id' => $link->id]);
    }
    // UI-REDESIGN END
}
