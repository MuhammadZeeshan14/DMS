<?php

namespace App\Services\AI;

use App\Contracts\AI\AiProviderInterface;
use App\Models\File;

class AutoTaggingService
{
    public function __construct(
        private AiProviderInterface $provider,
        private AiGuardService $guard,
    ) {}

    /**
     * @return array{document_type: ?string, tags: list<string>}|null
     */
    public function suggest(File $file): ?array
    {
        if (!$this->guard->canProcess($file)) {
            return null;
        }

        $text = trim((string) $file->getMeta('ocr_text', ''));
        if (strlen($text) < (int) config('ai.summarization.min_text_length', 50)) {
            return null;
        }

        $maxInput = (int) config('ai.summarization.max_input_chars', 12000);
        if (strlen($text) > $maxInput) {
            $text = substr($text, 0, $maxInput);
        }

        return $this->provider->suggestTags($text, [
            'name'          => $file->name,
            'document_type' => $file->document_type,
            'file_id'       => $file->id,
        ]);
    }

    public function storeSuggestions(File $file, array $suggestions): void
    {
        $tags = $suggestions['tags'] ?? [];
        if (!empty($tags)) {
            $file->setMeta('ai_suggested_tags', implode(', ', $tags));
        }

        if (!empty($suggestions['document_type'])) {
            $file->setMeta('ai_suggested_document_type', $suggestions['document_type']);
        }

        $file->setMeta('ai_tags_at', now()->toIso8601String());
    }
}
