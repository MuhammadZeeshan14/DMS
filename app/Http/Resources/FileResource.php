<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class FileResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'               => $this->id,
            'name'             => $this->name,
            'document_type'    => $this->document_type,
            'file_type'        => $this->file_type,
            'file_size'        => $this->file_size,
            'file_size_human'  => $this->file_size_formatted,
            'version'          => $this->version,
            'is_latest'        => $this->is_latest_version,
            'virus_scan_status'=> $this->virus_scan_status,
            'is_deleted'       => $this->is_deleted,
            'folder'           => $this->whenLoaded('folder', fn() => [
                'id'   => $this->folder->id,
                'name' => $this->folder->name,
            ]),
            'uploaded_by'      => $this->whenLoaded('uploadedBy', fn() => [
                'id'   => $this->uploadedBy->id,
                'name' => $this->uploadedBy->name,
            ]),
            'metadata'         => $this->whenLoaded('metadata', fn() =>
                $this->metadata->pluck('meta_value', 'meta_key')
            ),
            'permissions'      => $this->whenLoaded('permissions', fn() =>
                $this->permissions->map(fn($p) => [
                    'employee_id' => $p->employee_id,
                    'name'        => $p->employee?->name,
                    'permission'  => $p->permission,
                    'granted_at'  => $p->granted_at,
                ])
            ),
            // download_url added on-demand (not for list views — too expensive)
            'created_at'       => $this->created_at?->toIso8601String(),
            'updated_at'       => $this->updated_at?->toIso8601String(),
            // file_path is intentionally OMITTED — never exposed
        ];
    }
}

