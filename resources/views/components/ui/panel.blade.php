{{-- UI-REDESIGN START: reusable content panel --}}
@props(['title' => null, 'description' => null])

<section {{ $attributes->class(['dms-panel']) }}>
    @if($title || isset($actions))
        <header class="card-header d-flex align-items-center justify-content-between gap-3">
            <div>
                @if($title)<div class="section-title">{{ $title }}</div>@endif
                @if($description)<div class="text-muted text-sm mt-1">{{ $description }}</div>@endif
            </div>
            @isset($actions)<div class="page-actions">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div class="card-body">{{ $slot }}</div>
</section>
{{-- UI-REDESIGN END --}}
