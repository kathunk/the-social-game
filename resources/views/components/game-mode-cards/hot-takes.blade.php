@props(['modes'])

@php
    // Hot Takes is a single-mode family. Just take the first one.
    $mode = $modes->first();
    if (! $mode) {
        return;
    }
@endphp

<x-game-themes.surface look="hot-takes" class="rounded-2xl p-5">
    <x-game-themes.masthead look="hot-takes" :name="$mode->name" tag="h3" class="is-one-line" />

    <div data-card class="p-4">
        <div class="grid grid-cols-[1fr_auto] gap-4 items-start">
            <div class="min-w-0">
                <p class="text-sm leading-relaxed mb-3">
                    Build your perfect tier list, then guess how your friends ranked theirs.
                </p>

                <div class="flex gap-1.5 flex-wrap">
                    <span class="game-pill text-[10px] font-semibold rounded-full px-2 py-0.5">2–10 players</span>
                    <span class="game-pill text-[10px] font-semibold rounded-full px-2 py-0.5">~15 min</span>
                    @if (! $mode->is_public)
                        <span class="game-pill text-[10px] font-bold uppercase tracking-wide rounded-full px-2 py-0.5">
                            Hidden · admin only
                        </span>
                    @endif
                </div>
            </div>

            {{-- Mini tier list mockup: fixed tier letters, snack chips that keep
                 trading places. Visible at every width — on narrow screens the
                 description column compresses and wraps beside it. --}}
            <div class="w-28 sm:w-32 shrink-0">
                <x-game-mode-cards.hot-takes-preview />
            </div>
        </div>

        <button
            wire:click="startGameFromMode('{{ $mode->id }}')"
            wire:loading.attr="disabled"
            class="game-button mt-4 w-full rounded-lg py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
        >
            Start a game
        </button>
    </div>
</x-game-themes.surface>
