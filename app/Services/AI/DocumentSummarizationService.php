<?php

namespace App\Services\AI;

use App\Contracts\AI\AiProviderInterface;
use App\Models\File;

class DocumentSummarizationService
{
    public function __construct(
        private AiProviderInterface $provider,
        private AiGuardService $guard,
    ) {}

    public function summarize(File $file): ?string
    {
        if (!$this->guard->canProcess($file)) {
            return null;
        }

        $text = trim((string) $file->getMeta('ocr_text', ''));
        $min  = (int) config('ai.summarization.min_text_length', 50);

        if (strlen($text) < $min) {
            return null;
        }

        $maxInput = (int) config('ai.summarization.max_input_chars', 12000);
        if (strlen($text) > $maxInput) {
            $text = substr($text, 0, $maxInput);
        }

        return $this->provider->summarize($text, [
            'name'          => $file->name,
            'document_type' => $file->document_type,
            'file_id'       => $file->id,
        ]);
    }
}
