@props(['look', 'name', 'tag' => 'h1', 'picture' => false])

{{-- A game's name, drawn the way the game would. It scales with the space it gets. --}}
<div {{ $attributes->class('game-masthead') }}>
    <{{ $tag }} class="game-title">
        @foreach (in_array($look, ['hot-takes', 'pecking-order']) ? explode(' ', $name) : [$name] as $word)
            <span>{{ $word }}</span>
        @endforeach
    </{{ $tag }}>

    @if ($picture && $look === 'commonwealths')
        <x-game-mode-cards.commonwealths-journey class="game-masthead-picture" />
    @endif
</div>
