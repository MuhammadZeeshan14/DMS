<?php

namespace App\Http\Requests;

use App\Models\Folder;
use App\Models\FileMetadata;
use App\Support\UserDataScope;
use Illuminate\Foundation\Http\FormRequest;

class UploadFileRequest extends FormRequest
{
    // UI-REDESIGN START: unified upload validation contract
    public const MAX_FILE_KILOBYTES = 51200;

    public const ALLOWED_EXTENSIONS = 'pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,bmp,tif,tiff,webp,txt,csv,zip,msg,eml';

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasPermission('upload_files');
    }

    public function rules(): array
    {
        return array_merge([
            'file'                      => [
                'required', 'file',
                'max:'.self::MAX_FILE_KILOBYTES,
                'mimes:'.self::ALLOWED_EXTENSIONS,
            ],
            'folder_id'                 => 'required|exists:folders,id',
            'name'                      => 'required|string|max:255',
            'document_type'             => 'required|string|max:100',
        ], self::metadataRules(), [
            'description'               => 'nullable|string|max:2000',
            'permissions'               => 'nullable|array',
            'permissions.*.employee_id' => 'required_with:permissions|exists:employees,id',
            'permissions.*.permission'  => 'required_with:permissions|in:view,download,edit,admin',
        ]);
    }

    public static function metadataRules(): array
    {
        return [
            'owner_name'       => 'nullable|string|max:255',
            'file_id'          => 'nullable|string|max:100',
            'file_date'        => 'nullable|date',
            'department'       => 'nullable|string|max:255',
            'category'         => 'nullable|string|max:150',
            'subcategory'      => 'nullable|string|max:150',
            'author'           => 'nullable|string|max:255',
            'description'      => 'nullable|string|max:2000',
            'remarks'          => 'nullable|string|max:2000',
            'tags'             => 'nullable|string|max:500',
            'keywords'         => 'nullable|string|max:500',
            'document_number'  => 'nullable|string|max:100',
            'reference_number' => 'nullable|string|max:100',
            'barcode_value'    => 'nullable|string|max:255',
            'qr_value'         => 'nullable|string|max:255',
            'status'           => 'nullable|string|max:100',
            'classification'   => 'nullable|string|max:100',
            'security_level'   => 'nullable|string|max:100',
            'effective_date'   => 'nullable|date',
            'expiry_date'      => 'nullable|date|after_or_equal:effective_date',
            'retention_date'   => 'nullable|date',
            'confidentiality'  => 'nullable|in:public,internal,confidential',
        ];
    }
    // UI-REDESIGN END

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $folder = Folder::find($this->input('folder_id'));
            // UI-REDESIGN START: upload target hierarchy guard
            try {
                $resolvedFolder = $folder ? UserDataScope::resolveUploadTargetFolder($this->user(), $folder) : null;
            } catch (\Illuminate\Validation\ValidationException) {
                $resolvedFolder = null;
            }

            if (!$resolvedFolder || !UserDataScope::canUploadToFolder($this->user(), $resolvedFolder)) {
                $validator->errors()->add('folder_id', 'You do not have access to this folder.');
            }
            // UI-REDESIGN END

            // UI-REDESIGN START: server-enforced document identifier uniqueness
            $documentId = trim((string) $this->input('file_id'));
            if ($documentId !== '' && FileMetadata::where('meta_key', 'file_id')->where('meta_value', $documentId)->exists()) {
                $validator->errors()->add('file_id', 'This document ID is already in use.');
            }
            // UI-REDESIGN END
        });
    }

    public function messages(): array
    {
        return [
            'file.max'   => 'File size must not exceed 50 MB.',
            'file.mimes' => 'Unsupported file type. Allowed: PDF, Office files, images, text, CSV, ZIP, MSG and EML.',
        ];
    }
}
