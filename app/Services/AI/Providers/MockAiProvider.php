<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AiProviderInterface;

class MockAiProvider implements AiProviderInterface
{
    public function getName(): string
    {
        return 'mock';
    }

    public function summarize(string $text, array $context = []): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            return 'No content available to summarize.';
        }

        $title = $context['name'] ?? 'Document';
        $type  = $context['document_type'] ?? 'file';

        $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
        $sentences = array_slice($sentences, 0, 3);
        $excerpt   = implode(' ', $sentences);

        if (strlen($excerpt) > 480) {
            $excerpt = substr($excerpt, 0, 477) . '…';
        }

        $wordCount = str_word_count($text);

        return sprintf(
            '[Mock AI Summary] This %s ("%s") contains approximately %d words. Key excerpt: %s',
            strtolower($type),
            $title,
            $wordCount,
            $excerpt
        );
    }

    public function suggestTags(string $text, array $context = []): array
    {
        $haystack = strtolower($text . ' ' . ($context['name'] ?? '') . ' ' . ($context['document_type'] ?? ''));
        $tags     = [];

        $rules = [
            'finance'  => ['invoice', 'payment', 'budget', 'financial', 'tax', 'revenue', 'expense', 'accounting'],
            'hr'       => ['employee', 'salary', 'leave', 'recruitment', 'onboarding', 'personnel', 'payroll'],
            'legal'    => ['contract', 'agreement', 'clause', 'liability', 'terms', 'legal', 'warranty'],
            'policy'   => ['policy', 'procedure', 'compliance', 'guideline', 'regulation'],
            'report'   => ['report', 'analysis', 'summary', 'findings', 'quarterly', 'annual'],
            'approved' => ['approved', 'signed', 'authorized'],
        ];

        foreach ($rules as $tag => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    $tags[] = $tag;
                    break;
                }
            }
        }

        $suggestedType = null;
        if (str_contains($haystack, 'invoice')) {
            $suggestedType = 'Invoice';
        } elseif (str_contains($haystack, 'contract') || str_contains($haystack, 'agreement')) {
            $suggestedType = 'Contract';
        } elseif (str_contains($haystack, 'report')) {
            $suggestedType = 'Report';
        } elseif (str_contains($haystack, 'policy')) {
            $suggestedType = 'Policy';
        } elseif (str_contains($haystack, 'memo')) {
            $suggestedType = 'Memo';
        }

        $existingType = $context['document_type'] ?? null;
        if ($existingType && $existingType !== 'Other') {
            $suggestedType = null;
        }

        return [
            'document_type' => $suggestedType,
            'tags'          => array_values(array_unique($tags)),
        ];
    }
}
