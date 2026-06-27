<?php

namespace App\Contracts\AI;

interface AiProviderInterface
{
    public function getName(): string;

    /**
     * Generate a plain-text summary from document content.
     *
     * @param  array<string, mixed>  $context  Optional file context (name, document_type, etc.)
     */
    public function summarize(string $text, array $context = []): string;

    /**
     * Suggest document type and tags from content (never applied automatically).
     *
     * @param  array<string, mixed>  $context
     * @return array{document_type: ?string, tags: list<string>}
     */
    public function suggestTags(string $text, array $context = []): array;
}
