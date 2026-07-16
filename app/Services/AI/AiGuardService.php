<?php

namespace App\Services\AI;

use App\Models\File;

class AiGuardService
{
    public function isEnabled(): bool
    {
        return (bool) config('ai.enabled', false);
    }

    public function canProcess(File $file): bool
    {
        return $this->skipReason($file) === null;
    }

    public function skipReason(File $file): ?string
    {
        if (!$this->isEnabled()) {
            return 'disabled';
        }

        if (config('ai.skip_confidential', true) && $file->getMeta('confidentiality', 'internal') === 'confidential') {
            return 'confidential';
        }

        return null;
    }

    public function isConfidential(File $file): bool
    {
        return $file->getMeta('confidentiality', 'internal') === 'confidential';
    }

    public function shouldHideExtractedText(File $file): bool
    {
        return config('ai.skip_confidential', true) && $this->isConfidential($file);
    }
}
