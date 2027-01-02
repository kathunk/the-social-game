@php
    $theme = App\Support\GameTheme::current();
@endphp
<x-layouts.app.sidebar :title="$title ?? null" class="bg-light-orange">
    <flux:main class="w-full max-w-screen-sm mx-auto lg:mt-12">
        @if ($theme?->is_lobby)
            <x-game-themes.masthead :look="$theme->key" :name="$theme->name" picture />
        @elseif ($theme)
            {{-- On a phone, the name is in the bar at the top --}}
            <div class="game-nameplate mb-6 text-center max-lg:hidden"><x-game-themes.name :look="$theme->key" :name="$theme->name" /></div>
        @endif

        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
