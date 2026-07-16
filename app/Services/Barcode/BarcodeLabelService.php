<?php

namespace App\Services\Barcode;

use App\Models\File;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Picqer\Barcode\BarcodeGeneratorSVG;

class BarcodeLabelService
{
    /**
     * Resolve the string encoded into barcode / used as document code.
     */
    public function resolvePayload(File $file, bool $persistIfGenerated = false): string
    {
        $barcode = trim((string) $file->getMeta('barcode_value', ''));
        if ($barcode !== '') {
            return $barcode;
        }

        $fileId = trim((string) $file->getMeta('file_id', ''));
        if ($fileId !== '') {
            return $fileId;
        }

        $generated = sprintf('DOC-%d-%s', $file->id, strtoupper(substr(md5((string) $file->checksum), 0, 8)));

        if ($persistIfGenerated) {
            $file->setMeta('barcode_value', $generated);
        }

        return $generated;
    }

    /**
     * Deep-link payload for QR (opens document in DMS when scanned).
     */
    public function resolveQrPayload(File $file): string
    {
        return route('files.show', $file->id, absolute: true);
    }

    /**
     * Code 128 as SVG (no GD required — works on default XAMPP PHP).
     */
    public function barcodeSvg(string $payload, int $height = 70, int $widthFactor = 2): string
    {
        $generator = new BarcodeGeneratorSVG();
        $safe = $this->sanitizeForCode128($payload);

        return $generator->getBarcode($safe, $generator::TYPE_CODE_128, $widthFactor, $height);
    }

    /**
     * QR as SVG (no GD required).
     */
    public function qrSvg(string $payload, int $size = 220): string
    {
        return (new Builder(
            writer: new SvgWriter(),
            data: $payload,
            size: $size,
            margin: 8,
        ))->build()->getString();
    }

    /**
     * Whether PNG writers can run (needs ext-gd).
     */
    public function supportsPng(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreate');
    }

    private function sanitizeForCode128(string $payload): string
    {
        $safe = preg_replace('/[^\x20-\x7E]/', '-', $payload) ?? $payload;
        $safe = trim($safe);
        if ($safe === '') {
            $safe = 'EMPTY';
        }

        // Code128 can choke on some punctuation lengths; keep labels printable & short
        $safe = preg_replace('/\s+/', '-', $safe) ?? $safe;

        return mb_substr($safe, 0, 48);
    }
}
