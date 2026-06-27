<?php

namespace App\Services\AI;

use App\Models\DocumentChunk;
use App\Models\File;

class DocumentChunkService
{
    public function storeChunks(File $file, string $text): int
    {
        $text = trim($text);
        if ($text === '') {
            DocumentChunk::where('file_id', $file->id)->delete();
            return 0;
        }

        $size    = (int) config('ai.chunking.size', 1000);
        $overlap = (int) config('ai.chunking.overlap', 100);
        $chunks  = $this->splitText($text, $size, $overlap);

        DocumentChunk::where('file_id', $file->id)->delete();

        foreach ($chunks as $index => $content) {
            DocumentChunk::create([
                'file_id'     => $file->id,
                'chunk_index' => $index,
                'content'     => $content,
                'embedding'   => null,
            ]);
        }

        return count($chunks);
    }

    /**
     * @return list<string>
     */
    private function splitText(string $text, int $size, int $overlap): array
    {
        $chunks = [];
        $length = strlen($text);
        $step   = max(1, $size - $overlap);
        $pos    = 0;

        while ($pos < $length) {
            $chunks[] = substr($text, $pos, $size);
            $pos += $step;
        }

        return $chunks ?: [$text];
    }
}
