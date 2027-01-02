@props(['look', 'as' => 'div'])

{{-- Any block that stands for a game, on a page that isn't the game's own --}}
<{{ $as }} data-game-theme="{{ $look }}" {{ $attributes->class('game-surface') }}>
    <x-game-themes.backdrop :look="$look" />
    {{ $slot }}
</{{ $as }}>
