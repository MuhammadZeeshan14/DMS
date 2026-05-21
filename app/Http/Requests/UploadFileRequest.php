<?php

namespace App\Http\Requests;

use App\Models\Folder;
use App\Support\UserDataScope;
use Illuminate\Foundation\Http\FormRequest;

class UploadFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasPermission('upload_files');
    }

    public function rules(): array
    {
        return [
            'file'                      => [
                'required', 'file',
                'max:51200',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,gif,txt,csv,zip',
            ],
            'folder_id'                 => 'required|exists:folders,id',
            'name'                      => 'required|string|max:255',
            'document_type'             => 'required|string|max:100',
            'description'               => 'nullable|string|max:2000',
            'tags'                      => 'nullable|string|max:500',
            'effective_date'            => 'nullable|date',
            'expiry_date'               => 'nullable|date|after_or_equal:effective_date',
            'confidentiality'           => 'nullable|in:public,internal,confidential',
            'permissions'               => 'nullable|array',
            'permissions.*.employee_id' => 'required_with:permissions|exists:employees,id',
            'permissions.*.permission'  => 'required_with:permissions|in:view,download,edit,admin',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $folder = Folder::find($this->input('folder_id'));
            if (!$folder || !UserDataScope::canAccessFolder($this->user(), $folder)) {
                $validator->errors()->add('folder_id', 'You do not have access to this folder.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'file.max'   => 'File size must not exceed 50 MB.',
            'file.mimes' => 'Unsupported file type. Allowed: PDF, Word, Excel, PowerPoint, images, text, CSV, ZIP.',
        ];
    }
}
