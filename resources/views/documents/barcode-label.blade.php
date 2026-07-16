@extends('layouts.app')
@section('title', 'Label: ' . $file->name)
@section('page-title', 'Barcode / QR Label')

@section('content')
<style>
@media print {
    .no-print, .sidebar, .topbar, .breadcrumb, .flash, nav, .main-header { display: none !important; }
    .label-sheet { box-shadow: none !important; border: 1px solid #ddd !important; margin: 0 auto !important; }
    body, .content-area { background: #fff !important; }
}
.label-sheet {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 32px 28px;
    max-width: 440px;
    margin: 0 auto;
    text-align: center;
}
.label-meta { font-size: 12px; color: #6b7280; margin-bottom: 22px; line-height: 1.5; }
.label-section-title {
    font-size: 11px; font-weight: 600; color: #9ca3af;
    text-transform: uppercase; letter-spacing: .06em; margin-bottom: 10px;
}
.label-code {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 13px; margin: 10px 0 24px; color: #111827;
}
.label-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; }
</style>

<div class="breadcrumb no-print" style="margin-bottom:14px">
    <a href="{{ route('dashboard') }}">Home</a>
    <span class="bc-sep">›</span>
    <a href="{{ route('files.show', $file->id) }}">{{ \Illuminate\Support\Str::limit($file->name, 40) }}</a>
    <span class="bc-sep">›</span>
    <span>Label</span>
</div>

@if(session('success'))
<div class="alert alert-success no-print">{{ session('success') }}</div>
@endif

<div class="label-actions no-print">
    <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
    <a href="{{ route('files.barcode.download', $file) }}" class="btn btn-outline">Download barcode</a>
    <a href="{{ route('files.qr.download', $file) }}" class="btn btn-outline">Download QR</a>
    <a href="{{ route('files.show', $file) }}" class="btn btn-outline">Back to document</a>
</div>

<div class="label-sheet">
    <div style="font-size:15px;font-weight:600;color:#111827;margin-bottom:4px;word-break:break-word">
        {{ $file->name }}
    </div>
    <div class="label-meta">
        {{ $file->document_type ?: 'Document' }}
        · v{{ $file->version }}
        · #{{ $file->id }}
    </div>

    <div class="label-section-title">Barcode (Code 128)</div>
    <div style="background:#fafafa;border:1px solid #f3f4f6;border-radius:8px;padding:14px 10px;margin-bottom:4px">
        <img src="{{ $barcodeUrl }}" alt="Barcode"
             style="max-width:100%;height:70px;width:auto;display:block;margin:0 auto">
    </div>
    <div class="label-code">{{ $code }}</div>

    <div class="label-section-title">QR code</div>
    <div style="background:#fafafa;border:1px solid #f3f4f6;border-radius:8px;padding:16px;display:inline-block">
        <img src="{{ $qrUrl }}" alt="QR Code" width="180" height="180"
             style="display:block;width:180px;height:180px">
    </div>
    <div style="font-size:11px;color:#9ca3af;margin-top:12px;word-break:break-all;line-height:1.4">
        Scan to open document
    </div>
</div>
@endsection
