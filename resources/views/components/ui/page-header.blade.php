{{-- UI-REDESIGN START: reusable enterprise page heading --}}
@props([
    'title',
    'description' => null,
    'kicker' => null,
    'icon' => null,
])

<div {{ $attributes->class(['page-heading']) }}>
    <div class="page-heading-copy">
        @if($kicker)<div class="page-kicker">{{ $kicker }}</div>@endif
        <h1>
            @if($icon)<i class="bi {{ $icon }} me-2" aria-hidden="true"></i>@endif
            {{ $title }}
        </h1>
        @if($description)<p>{{ $description }}</p>@endif
    </div>
    @isset($actions)
        <div class="page-actions">{{ $actions }}</div>
    @endisset
</div>
{{-- UI-REDESIGN END --}}
