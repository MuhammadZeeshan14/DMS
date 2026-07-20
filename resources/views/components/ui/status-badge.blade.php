{{-- UI-REDESIGN START: reusable semantic status badge --}}
@props(['tone' => 'gray', 'icon' => null])
<span {{ $attributes->class(['badge', 'badge-'.$tone]) }}>
    @if($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif
    {{ $slot }}
</span>
{{-- UI-REDESIGN END --}}
