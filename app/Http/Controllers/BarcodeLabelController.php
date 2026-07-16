<?php

namespace App\Http\Controllers;

use App\Models\File;
use App\Services\Barcode\BarcodeLabelService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BarcodeLabelController extends Controller
{
    public function __construct(private BarcodeLabelService $labels) {}

    public function barcodeImage(File $file): Response
    {
        $this->authorize('view', $file);
        $payload = $this->labels->resolvePayload($file);
        $svg = $this->labels->barcodeSvg($payload);

        return response($svg, 200, [
            'Content-Type'        => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="barcode-'.$file->id.'.svg"',
            'Cache-Control'       => 'private, max-age=120',
        ]);
    }

    public function qrImage(File $file): Response
    {
        $this->authorize('view', $file);
        $svg = $this->labels->qrSvg($this->labels->resolveQrPayload($file));

        return response($svg, 200, [
            'Content-Type'        => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="qr-'.$file->id.'.svg"',
            'Cache-Control'       => 'private, max-age=120',
        ]);
    }

    public function downloadBarcode(File $file): Response
    {
        $this->authorize('view', $file);
        $payload = $this->labels->resolvePayload($file);
        $svg = $this->labels->barcodeSvg($payload, 90, 2);

        return response($svg, 200, [
            'Content-Type'        => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="barcode-'.$file->id.'.svg"',
        ]);
    }

    public function downloadQr(File $file): Response
    {
        $this->authorize('view', $file);
        $svg = $this->labels->qrSvg($this->labels->resolveQrPayload($file), 320);

        return response($svg, 200, [
            'Content-Type'        => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="qr-'.$file->id.'.svg"',
        ]);
    }

    public function printLabel(File $file)
    {
        $this->authorize('view', $file);
        $code = $this->labels->resolvePayload($file);

        return view('documents.barcode-label', [
            'file'       => $file,
            'code'       => $code,
            'barcodeUrl' => route('files.barcode.image', $file),
            'qrUrl'      => route('files.qr.image', $file),
            'qrPayload'  => $this->labels->resolveQrPayload($file),
        ]);
    }

    public function generate(Request $request, File $file)
    {
        $this->authorize('update', $file);

        $existing = trim((string) $file->getMeta('barcode_value', ''));
        if ($existing === '') {
            $fromFileId = trim((string) $file->getMeta('file_id', ''));
            $value = $fromFileId !== ''
                ? $fromFileId
                : ('BC-'.strtoupper(Str::random(4)).'-'.$file->id.'-'.now()->format('ymd'));
            $file->setMeta('barcode_value', $value);

            try {
                \App\Models\ActivityLog::record('generate_barcode', $file, [
                    'barcode_value' => $value,
                    'by'            => Auth::id(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Activity log for barcode generate failed: '.$e->getMessage());
            }
        }

        return redirect()
            ->route('files.barcode.label', $file)
            ->with('success', 'Barcode label ready — print or download below.');
    }
}
