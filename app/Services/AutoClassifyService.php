<?php

namespace App\Services;

use App\Jobs\AutoIndexJob;
use App\Models\BarcodeRoutingRule;
use App\Models\File;

class AutoClassifyService
{
    // UI-REDESIGN START: barcode-driven metadata classification
    public function applyRoutingRules(File $file, string $barcodeValue): ?BarcodeRoutingRule
    {
        $rule = BarcodeRoutingRule::where('is_active', true)
            ->get()
            ->sortByDesc(fn (BarcodeRoutingRule $candidate) => strlen($candidate->barcode_prefix))
            ->first(fn (BarcodeRoutingRule $candidate) => str_starts_with($barcodeValue, $candidate->barcode_prefix));

        if (!$rule) {
            return null;
        }

        $updates = [];
        if ($rule->target_folder_id) {
            $updates['folder_id'] = $rule->target_folder_id;
        }
        if ($rule->document_type) {
            $updates['document_type'] = $rule->document_type;
        }
        if ($updates !== []) {
            $file->update($updates);
        }

        if ($rule->document_type) {
            $file->setMeta('document_type', $rule->document_type);
        }
        if ($rule->auto_tags) {
            $existing = collect(explode(',', (string) $file->getMeta('tags')))
                ->map(fn ($tag) => trim($tag))
                ->filter();
            $tags = $existing->merge($rule->auto_tags)->unique()->implode(', ');
            $file->setMeta('tags', $tags);
        }

        $file->setMeta('barcode_routing_rule_id', $rule->id);
        (new AutoIndexJob($file->fresh(['metadata', 'customFieldValues'])))->handle();

        return $rule;
    }
    // UI-REDESIGN END
}
