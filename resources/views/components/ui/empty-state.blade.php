{{-- UI-REDESIGN START: reusable accessible empty state --}}
@props([
    'title',
    'description' => null,
    'icon' => 'bi-inbox',
])

<div {{ $attributes->class(['empty-state']) }} role="status">
    <i class="bi {{ $icon }} empty-state-icon" aria-hidden="true"></i>
    <div class="empty-state-title">{{ $title }}</div>
    @if($description)<div class="empty-state-sub">{{ $description }}</div>@endif
    @isset($action)<div class="mt-4">{{ $action }}</div>@endisset
</div>
{{-- UI-REDESIGN END --}}
