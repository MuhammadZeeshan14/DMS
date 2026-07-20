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

        // UI-REDESIGN START: index every persisted metadata value
        // Build searchable text from all sources. This keeps newly introduced
        // SRS metadata fields searchable without maintaining a fragile key list.
        $parts = [
            $file->name,
            $file->document_type,
        ];
        foreach ($file->metadata as $metadata) {
            $parts[] = $metadata->meta_value;
        }

        // Include custom field values
        $customValues = $file->customFieldValues()->with('definition')->get();
        foreach ($customValues as $cfv) {
            $text = $cfv->field_value ?? $cfv->value;
            if ($text && (!$cfv->definition || ($cfv->definition->is_searchable ?? true))) {
                $parts[] = $text;
            }
        }

        $searchableText = implode(' ', array_filter($parts));

        SearchIndex::updateOrCreate(
            ['file_id'        => $file->id],
            ['searchable_text'=> $searchableText, 'indexed_at' => now()]
        );
        // UI-REDESIGN END
    }
}
