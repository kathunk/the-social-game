@props(['theme'])

<div class="game-masthead">
    @if ($theme->key === 'commonwealths')
        <h1>{{ $theme->name }}</h1>
        <x-game-mode-cards.commonwealths-journey class="game-masthead-picture" />
    @else
        <h1>
            @foreach (explode(' ', $theme->name) as $word)
                <span>{{ $word }}</span>
            @endforeach
        </h1>
    @endif
</div>
