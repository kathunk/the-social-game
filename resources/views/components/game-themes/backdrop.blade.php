@props(['theme'])

{{-- Stays still behind the page while it scrolls --}}
<div class="game-backdrop" aria-hidden="true">
    @if ($theme->key === 'hot-takes')
        @foreach (['A', 'B', 'C', 'D', 'F'] as $tier)
            <div><span>{{ $tier }}</span></div>
        @endforeach
    @endif
</div>
