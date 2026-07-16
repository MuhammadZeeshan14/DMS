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
            'owner_name'                => 'nullable|string|max:255',
            'file_id'                   => 'nullable|string|max:100',
            'file_date'                 => 'nullable|date',
            'barcode_value'             => 'nullable|string|max:255',
            'reference_number'          => 'nullable|string|max:255',
            'remarks'                   => 'nullable|string|max:2000',
            'permissions'               => 'nullable|array',
            'permissions.*.employee_id' => 'required_with:permissions|exists:employees,id',
            'permissions.*.permission'  => 'required_with:permissions|in:view,download,edit,admin',
        ];
    }

    /**
     * Include custom_* keys so FileUploadService can persist them.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);
        if ($key !== null) {
            return $data;
        }

        foreach ($this->all() as $k => $v) {
            if (str_starts_with((string) $k, 'custom_') && $v !== null && $v !== '') {
                $data[$k] = $v;
            }
        }

        return $data;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $folder = Folder::find($this->input('folder_id'));
            if (!$folder || !UserDataScope::canAccessFolder($this->user(), $folder)) {
                $validator->errors()->add('folder_id', 'You do not have access to this folder.');
            }

            $uploaded = $this->file('file');
            if ($uploaded && $uploaded->getSize() === 0) {
                $validator->errors()->add('file', 'The file is empty. Please choose a file with content.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'file.max'   => 'File size must not exceed 50 MB.',
            'file.min'   => 'The file is empty. Please choose a file with content.',
            'file.mimes' => 'Unsupported file type. Allowed: PDF, Word, Excel, PowerPoint, images, text, CSV, ZIP.',
        ];
    }
}
