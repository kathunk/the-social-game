@props(['look', 'name', 'tag' => 'h1', 'picture' => false])

@php
    $lines = match ($look) {
        'hot-takes', 'pecking-order' => explode(' ', $name),
        'elephant' => explode(' ', $name, 2),
        default => [$name],
    };
@endphp

{{-- A game's name, drawn the way the game would. It scales with the space it gets. --}}
<div {{ $attributes->class('game-masthead') }}>
    <{{ $tag }} class="game-title">
        @foreach ($lines as $line)
            <span><x-game-themes.name :look="$look" :name="$line" /></span>
        @endforeach
    </{{ $tag }}>

    @if ($picture && $look === 'commonwealths')
        <x-game-mode-cards.commonwealths-journey class="game-masthead-picture" />
    @endif
</div>
