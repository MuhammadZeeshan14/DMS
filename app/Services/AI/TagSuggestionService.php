<?php

namespace App\Services\AI;

use App\Models\File;

class TagSuggestionService
{
    /**
     * Merge AI suggested tags into manual tags without removing existing ones.
     */
    public function applySuggestions(File $file, bool $applyDocumentType = false): array
    {
        $existing = $this->parseTags($file->getMeta('tags', ''));
        $suggested = $this->parseTags($file->getMeta('ai_suggested_tags', ''));

        $merged = $this->mergeTags($existing, $suggested);
        $file->setMeta('tags', implode(', ', $merged));

        $appliedType = null;
        if ($applyDocumentType) {
            $suggestedType = $file->getMeta('ai_suggested_document_type');
            if ($suggestedType && (!$file->document_type || $file->document_type === 'Other')) {
                $file->update(['document_type' => $suggestedType]);
                $file->setMeta('document_type', $suggestedType);
                $appliedType = $suggestedType;
            }
        }

        return [
            'tags'          => $merged,
            'document_type' => $appliedType,
        ];
    }

    /**
     * @return list<string>
     */
    public function parseTags(?string $value): array
    {
        if (!$value) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * @param  list<string>  $existing
     * @param  list<string>  $suggested
     * @return list<string>
     */
    public function mergeTags(array $existing, array $suggested): array
    {
        $merged = $existing;
        $lower  = array_map('strtolower', $existing);

        foreach ($suggested as $tag) {
            if ($tag === '' || in_array(strtolower($tag), $lower, true)) {
                continue;
            }
            $merged[] = $tag;
            $lower[]  = strtolower($tag);
        }

        return $merged;
    }
}
