<?php

namespace App\Support;

class UploadedDocumentRules
{
    public const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'jpg', 'jpeg', 'png', 'gif', 'txt', 'csv',
    ];

    public const MIME_BY_EXTENSION = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'txt'  => 'text/plain',
        'csv'  => 'text/csv',
    ];

    /** @return array{0: string, 1: string} [extension, mime] */
    public static function resolveStoredType(\Illuminate\Http\UploadedFile $file): array
    {
        $ext = strtolower($file->extension() ?: $file->guessExtension() ?: '');

        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new \InvalidArgumentException('Unsupported file type.');
        }

        return [$ext, self::MIME_BY_EXTENSION[$ext] ?? $file->getMimeType()];
    }

    public static function validationRule(): array
    {
        return ['required', 'file', 'max:51200', 'mimes:' . implode(',', self::ALLOWED_EXTENSIONS)];
    }

    public static function safeFilename(string $name): string
    {
        $name = preg_replace('/[\r\n\x00-\x1F"]/', '', basename($name)) ?: 'download';

        return addslashes($name);
    }

    public static function trustedMimeForFile(\App\Models\File $file): string
    {
        $ext = strtolower(pathinfo($file->file_path ?: $file->name, PATHINFO_EXTENSION));

        return self::MIME_BY_EXTENSION[$ext] ?? 'application/octet-stream';
    }
}
