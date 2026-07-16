<?php

namespace App\Jobs;

use App\Models\File;
use App\Models\SearchIndex;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AutoIndexJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public File $file) {}

    public function handle(): void
    {
        $file = $this->file->fresh(['metadata', 'permissions']);
        if (!$file) return;

        // Build searchable text from all sources
        $isConfidential = $file->getMeta('confidentiality', 'internal') === 'confidential';

        $parts = [
            $file->name,
            $file->document_type,
            $file->getMeta('description'),
            $file->getMeta('tags'),
            $isConfidential ? null : $file->getMeta('ocr_text'),
            $isConfidential ? null : $file->getMeta('ai_summary'),
            $file->getMeta('original_filename'),
        ];

        // Include custom field values
        $customValues = $file->customFieldValues()->with('definition')->get();
        foreach ($customValues as $cfv) {
            $text = $cfv->field_value ?? $cfv->value;
            if ($text && (!$cfv->definition || ($cfv->definition->is_searchable ?? true))) {
                $parts[] = $text;
            }
        }

        $parts[] = $file->getMeta('barcode_value');
        $parts[] = $file->getMeta('reference_number');
        $parts[] = $file->getMeta('remarks');
        $parts[] = $file->getMeta('file_id');
        $parts[] = $file->getMeta('owner_name');

        $searchableText = implode(' ', array_filter($parts));

        SearchIndex::updateOrCreate(
            ['file_id'        => $file->id],
            ['searchable_text'=> $searchableText, 'indexed_at' => now()]
        );
    }
}
