@props(['look'])

{{-- Fills the page or block it is in, behind everything else. Behind a page, it stays still while the page scrolls. --}}
<div class="game-backdrop" aria-hidden="true">
    @if ($look === 'hot-takes')
        @foreach (['A', 'B', 'C', 'D', 'F'] as $tier)
            <div><span>{{ $tier }}</span></div>
        @endforeach
    @endif
</div>
