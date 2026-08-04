<?php

namespace App\Http\Requests;

use App\Models\Folder;
use App\Support\UserDataScope;
use Illuminate\Foundation\Http\FormRequest;

class UploadBatchRequest extends FormRequest
{
    // UI-REDESIGN START: validated multiple and folder upload request
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasPermission('upload_files');
    }

    public function rules(): array
    {
        return array_merge([
            'files'            => 'required|array|min:1|max:100',
            'files.*'          => [
                'required',
                'file',
                'max:'.UploadFileRequest::MAX_FILE_KILOBYTES,
                'mimes:'.UploadFileRequest::ALLOWED_EXTENSIONS,
            ],
            'relative_paths'   => 'nullable|array|max:100',
            'relative_paths.*' => 'nullable|string|max:1000',
            'folder_id'        => 'required|exists:folders,id',
            'document_type'    => 'required|string|max:100',
            'upload_type'      => 'required|in:multiple,folder',
        ], UploadFileRequest::metadataRules());
    }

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

            // UI-REDESIGN START: folder upload creation hierarchy guard
            if ($this->input('upload_type') === 'folder' && (!$resolvedFolder || !UserDataScope::canCreateFolderIn($this->user(), $resolvedFolder))) {
                $validator->errors()->add('upload_type', 'You cannot create folders at this hierarchy level.');
            }
            // UI-REDESIGN END

            $paths = $this->input('relative_paths', []);
            if ($paths && count($paths) !== count($this->file('files', []))) {
                $validator->errors()->add('relative_paths', 'Each uploaded file must have one matching relative path.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'files.max'     => 'A batch may contain at most 100 files.',
            'files.*.max'   => 'Each file must not exceed 50 MB.',
            'files.*.mimes' => 'One or more files use an unsupported format.',
        ];
    }
    // UI-REDESIGN END
}
