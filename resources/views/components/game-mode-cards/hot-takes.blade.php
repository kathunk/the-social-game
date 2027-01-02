@props(['modes'])

@php
    // Hot Takes is a single-mode family. Just take the first one.
    $mode = $modes->first();
    if (! $mode) {
        return;
    }
@endphp

<div class="rounded-2xl bg-bold-orange text-pale p-5 shadow-sm overflow-hidden relative">
    <div class="grid grid-cols-[1fr_auto] gap-4 items-start">
        <div class="min-w-0">
            <h3 class="font-bold text-xl mb-1">{{ $mode->name }}</h3>
            <p class="text-xs opacity-90 leading-relaxed mb-3">
                Build your perfect tier list, then guess how your friends ranked theirs.
            </p>

            <div class="flex gap-1.5 flex-wrap">
                <span class="text-[10px] font-semibold bg-white/15 rounded-full px-2 py-0.5">2–10 players</span>
                <span class="text-[10px] font-semibold bg-white/15 rounded-full px-2 py-0.5">~15 min</span>
                @if (! $mode->is_public)
                    <span class="text-[10px] font-bold uppercase tracking-wide bg-white/20 rounded-full px-2 py-0.5">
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
        class="mt-4 w-full rounded-lg bg-white text-bold-orange font-bold py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
    >
        Start a game
    </button>
</div>
