<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * OpenAI-backed provider. Activated via AI_PROVIDER=openai and OPENAI_API_KEY.
 */
class OpenAiProvider implements AiProviderInterface
{
    public function getName(): string
    {
        return config('ai.openai.model', 'gpt-4o-mini');
    }

    public function summarize(string $text, array $context = []): string
    {
        $apiKey = config('ai.openai.api_key');
        if (empty($apiKey)) {
            throw new RuntimeException('OPENAI_API_KEY is not configured.');
        }

        $title = $context['name'] ?? 'Document';
        $type  = $context['document_type'] ?? 'document';

        $response = Http::withToken($apiKey)
            ->timeout(60)
            ->post(rtrim(config('ai.openai.base_url'), '/') . '/chat/completions', [
                'model' => config('ai.openai.model'),
                'messages' => [
                    [
                        'role'    => 'system',
                        'content' => 'You summarize business documents concisely in 2-4 sentences. Do not invent facts not present in the text.',
                    ],
                    [
                        'role'    => 'user',
                        'content' => "Summarize this {$type} titled \"{$title}\":\n\n{$text}",
                    ],
                ],
                'temperature' => 0.2,
                'max_tokens'  => 300,
            ]);

        if (!$response->successful()) {
            Log::error('OpenAI summarization failed', [
                'status' => $response->status(),
            ]);
            throw new RuntimeException('OpenAI summarization failed. Check server logs.');
        }

        return trim($response->json('choices.0.message.content') ?? '');
    }

    public function suggestTags(string $text, array $context = []): array
    {
        $apiKey = config('ai.openai.api_key');
        if (empty($apiKey)) {
            throw new RuntimeException('OPENAI_API_KEY is not configured.');
        }

        $response = Http::withToken($apiKey)
            ->timeout(60)
            ->post(rtrim(config('ai.openai.base_url'), '/') . '/chat/completions', [
                'model' => config('ai.openai.model'),
                'messages' => [
                    [
                        'role'    => 'system',
                        'content' => 'Return JSON only: {"document_type":"Invoice|Contract|Report|Policy|Memo|HR Document|Legal|Finance|Other|null","tags":["tag1","tag2"]}. Use tags like finance, hr, legal, policy, report. Do not invent facts.',
                    ],
                    [
                        'role'    => 'user',
                        'content' => 'Suggest document type and tags for: ' . mb_substr($text, 0, 4000),
                    ],
                ],
                'temperature' => 0.1,
                'max_tokens'  => 200,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            Log::error('OpenAI tag suggestion failed', [
                'status' => $response->status(),
            ]);
            throw new RuntimeException('OpenAI tag suggestion failed. Check server logs.');
        }

        $parsed = json_decode($response->json('choices.0.message.content') ?? '{}', true) ?: [];

        return [
            'document_type' => $parsed['document_type'] ?? null,
            'tags'          => array_values(array_filter($parsed['tags'] ?? [])),
        ];
    }
}
