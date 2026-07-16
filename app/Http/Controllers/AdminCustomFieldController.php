<?php

namespace App\Http\Controllers;

use App\Models\CustomFieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AdminCustomFieldController extends Controller
{
    public function index(Request $request)
    {
        $documentType = $request->query('document_type');

        $definitions = CustomFieldDefinition::query()
            ->when($documentType, fn ($q) => $q->where('document_type', $documentType))
            ->orderBy('document_type')
            ->orderBy('sort_order')
            ->orderBy('field_label')
            ->get();

        $types = CustomFieldDefinition::query()
            ->select('document_type')
            ->distinct()
            ->orderBy('document_type')
            ->pluck('document_type');

        $builtinTypes = ['Contract', 'Invoice', 'Policy', 'Report', 'HR Document', 'Finance', 'Legal', 'Memo', 'Other', 'PDF', 'Word', 'Excel', 'PowerPoint', 'Image', 'Text'];

        return view('admin.custom-fields.index', [
            'definitions'  => $definitions,
            'types'        => $types->merge($builtinTypes)->unique()->sort()->values(),
            'documentType' => $documentType,
            'fieldTypes'   => ['text', 'textarea', 'number', 'date', 'dropdown', 'checkbox', 'email', 'url'],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateDefinition($request);

        $def = CustomFieldDefinition::create([
            ...$validated,
            'options'       => $this->parseOptions($request->input('options_text'), $validated['field_type']),
            'created_by'    => Auth::id(),
            'is_active'     => $request->boolean('is_active', true),
            'is_required'   => $request->boolean('is_required'),
            'is_searchable' => $request->boolean('is_searchable', true),
            'sort_order'    => $validated['sort_order'] ?? 0,
        ]);

        // Always return to unfiltered list so the new row is visible immediately
        return redirect()
            ->route('admin.custom-fields')
            ->with('success', "Custom field “{$def->field_label}” created for {$def->document_type}.");
    }

    public function update(Request $request, CustomFieldDefinition $customField)
    {
        $validated = $this->validateDefinition($request, $customField->id);

        $customField->update([
            ...$validated,
            'options'       => $this->parseOptions($request->input('options_text'), $validated['field_type']),
            'is_active'     => $request->boolean('is_active'),
            'is_required'   => $request->boolean('is_required'),
            'is_searchable' => $request->boolean('is_searchable'),
        ]);

        return back()->with('success', 'Custom field updated.');
    }

    public function destroy(CustomFieldDefinition $customField)
    {
        $customField->delete();

        return back()->with('success', 'Custom field deleted.');
    }

    /**
     * JSON list for upload modal (by document type).
     */
    public function apiList(Request $request)
    {
        $type = $request->query('document_type');
        if (!$type) {
            return response()->json(['data' => []]);
        }

        $fields = CustomFieldDefinition::query()
            ->where('document_type', $type)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('field_label')
            ->get()
            ->map(fn (CustomFieldDefinition $f) => [
                'id'       => $f->id,
                'key'      => $f->field_name,
                'label'    => $f->field_label,
                'type'     => $f->field_type === 'dropdown' ? 'select' : $f->field_type,
                'required' => (bool) $f->is_required,
                'options'  => $f->options ?? [],
                'placeholder' => '',
            ]);

        return response()->json(['data' => $fields]);
    }

    private function validateDefinition(Request $request, ?int $ignoreId = null): array
    {
        $name = strtolower(preg_replace('/[^a-zA-Z0-9_]+/', '_', (string) $request->input('field_name', '')));
        $name = trim($name, '_');
        $request->merge(['field_name' => $name]);

        return $request->validate([
            'document_type' => 'required|string|max:100',
            'field_name'    => [
                'required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('custom_field_definitions', 'field_name')
                    ->where(fn ($q) => $q->where('document_type', $request->input('document_type')))
                    ->ignore($ignoreId),
            ],
            'field_label'   => 'required|string|max:150',
            'field_type'    => 'required|in:text,textarea,number,date,dropdown,checkbox,email,url',
            'sort_order'    => 'nullable|integer|min:0|max:9999',
        ]);
    }

    private function parseOptions(?string $text, string $fieldType): ?array
    {
        if ($fieldType !== 'dropdown') {
            return null;
        }

        $opts = collect(preg_split('/[\r\n,]+/', (string) $text) ?: [])
            ->map(fn ($o) => trim($o))
            ->filter()
            ->values()
            ->all();

        return $opts ?: [];
    }
}
