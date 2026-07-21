<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\CustomFieldDefinition;
use App\Models\File;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FileMetadataService
{
    // UI-REDESIGN START: complete SRS metadata management service
    public const FIELD_DEFINITIONS = [
        'file_id'          => ['label' => 'Document ID', 'type' => 'text'],
        'document_number'  => ['label' => 'Document Number', 'type' => 'text'],
        'reference_number' => ['label' => 'Reference Number', 'type' => 'text'],
        'subject'          => ['label' => 'Subject', 'type' => 'text'],
        'department'       => ['label' => 'Department', 'type' => 'text'],
        'category'         => ['label' => 'Category', 'type' => 'text'],
        'subcategory'      => ['label' => 'Subcategory', 'type' => 'text'],
        'author'           => ['label' => 'Author', 'type' => 'text'],
        'owner'            => ['label' => 'Owner', 'type' => 'text'],
        'status'           => ['label' => 'Status', 'type' => 'select', 'options' => ['draft', 'active', 'pending_approval', 'approved', 'rejected', 'archived', 'obsolete', 'superseded']],
        'classification'   => ['label' => 'Classification', 'type' => 'select', 'options' => ['public', 'internal', 'confidential', 'restricted']],
        'confidentiality'  => ['label' => 'Confidentiality', 'type' => 'select', 'options' => ['public', 'internal', 'confidential']],
        'effective_date'   => ['label' => 'Effective Date', 'type' => 'date'],
        'expiry_date'      => ['label' => 'Expiry Date', 'type' => 'date'],
        'retention_date'   => ['label' => 'Retention Date', 'type' => 'date'],
        'barcode_value'    => ['label' => 'Barcode Value', 'type' => 'text'],
        'qr_code_value'    => ['label' => 'QR Code Value', 'type' => 'text'],
        'tags'             => ['label' => 'Tags', 'type' => 'text'],
        'keywords'         => ['label' => 'Keywords', 'type' => 'text'],
        'description'      => ['label' => 'Description', 'type' => 'textarea'],
        'remarks'          => ['label' => 'Remarks', 'type' => 'textarea'],
    ];

    public static function validationRules(string $presence = 'nullable'): array
    {
        $baseRule = $presence === 'sometimes' ? 'sometimes|nullable' : $presence;
        $rules = [];
        foreach (self::FIELD_DEFINITIONS as $key => $definition) {
            $rules[$key] = match ($definition['type']) {
                'date' => "{$baseRule}|date",
                'select' => "{$baseRule}|in:".implode(',', $definition['options']),
                'textarea' => "{$baseRule}|string|max:2000",
                default => "{$baseRule}|string|max:500",
            };
        }

        $rules['expiry_date'] = "{$baseRule}|date|after_or_equal:effective_date";
        $rules['custom_fields'] = 'nullable|array';
        $rules['custom_fields.*'] = 'nullable';

        return $rules;
    }

    public function sync(File $file, array $data, bool $deleteBlank = true): File
    {
        $metadata = Arr::only($data, array_keys(self::FIELD_DEFINITIONS));
        foreach ($metadata as $key => $value) {
            $value = $this->normalizeValue($key, $value);
            if ($value === null || $value === '') {
                if ($deleteBlank) {
                    $file->metadata()->where('meta_key', $key)->delete();
                }
                continue;
            }

            $file->setMeta($key, $value);
        }

        $this->syncCustomFields($file, $data['custom_fields'] ?? [], $deleteBlank);

        (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

        return $file->fresh(['metadata', 'customFieldValues.definition']);
    }

    public function customFieldDefinitions(?string $documentType)
    {
        if (!$documentType) {
            return collect();
        }

        return CustomFieldDefinition::where('document_type', $documentType)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    private function syncCustomFields(File $file, array $values, bool $deleteBlank): void
    {
        if ($values === []) {
            return;
        }

        $definitions = CustomFieldDefinition::whereIn('id', array_keys($values))->get()->keyBy('id');
        $rules = [];
        foreach ($definitions as $definition) {
            $rules[(string) $definition->id] = $this->ruleForCustomField($definition);
        }

        Validator::make($values, $rules)->validate();

        foreach ($values as $definitionId => $value) {
            $definition = $definitions->get((int) $definitionId);
            if (!$definition) {
                continue;
            }

            $value = $this->normalizeCustomValue($value);
            if ($value === null || $value === '') {
                if ($deleteBlank && !$definition->is_required) {
                    $file->customFieldValues()->where('custom_field_definition_id', $definition->id)->delete();
                }
                continue;
            }

            $file->customFieldValues()->updateOrCreate(
                ['custom_field_definition_id' => $definition->id],
                [
                    'field_key'   => $definition->field_name,
                    'field_value' => $value,
                    'value'       => $value,
                ]
            );
        }
    }

    private function ruleForCustomField(CustomFieldDefinition $definition): string
    {
        $rules = [$definition->is_required ? 'required' : 'nullable'];
        $rules[] = match ($definition->field_type) {
            'number' => 'numeric',
            'date' => 'date',
            'email' => 'email',
            'url' => 'url',
            'dropdown' => 'in:'.implode(',', $definition->options ?? []),
            'checkbox' => 'boolean',
            default => 'string|max:2000',
        };

        return implode('|', $rules);
    }

    private function normalizeValue(string $key, mixed $value): ?string
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter(array_map('trim', $value)));
        }

        $value = trim((string) $value);
        if (in_array($key, ['tags', 'keywords'], true)) {
            $value = collect(explode(',', $value))
                ->map(fn ($item) => trim($item))
                ->filter()
                ->unique()
                ->implode(', ');
        }

        return $value === '' ? null : $value;
    }

    private function normalizeCustomValue(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            $value = implode(', ', array_filter(array_map('trim', $value)));
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
    // UI-REDESIGN END
}
