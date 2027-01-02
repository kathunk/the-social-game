@props(['modes'])

@php
    $mode = $modes->first();
    if (! $mode) {
        return;
    }

    $player_range = match (true) {
        $mode->min_players && $mode->max_players => "{$mode->min_players}–{$mode->max_players} players",
        (bool) $mode->min_players => "{$mode->min_players}+ players",
        (bool) $mode->max_players => "Up to {$mode->max_players} players",
        default => 'Any size',
    };
@endphp

{{-- Wood, like the frame around the farm in the game itself --}}
<div
    class="overflow-hidden rounded-2xl text-[#fff6e0] shadow-sm"
    style="background: repeating-linear-gradient(0deg, transparent 0 22px, rgb(0 0 0 / .14) 22px 24px), #7a4b24;"
>
    <div class="p-1.5 pb-0">
        <x-game-mode-cards.commonwealths-journey class="rounded-xl" />
    </div>

    <div class="p-5 pt-4">
        <h3 class="font-bold text-xl">{{ $mode->name }}</h3>
        <p class="text-xs leading-relaxed mt-1 mb-3">
            Grow grain, build with your team, and watch your back. Alliances can break at any moment.
        </p>

        <div class="flex gap-1.5 flex-wrap mb-4">
            <span class="text-[10px] font-semibold bg-black/25 rounded-full px-2 py-0.5">{{ $player_range }}</span>
            <span class="text-[10px] font-semibold bg-black/25 rounded-full px-2 py-0.5">Play at your own pace</span>
            @if (! $mode->is_public)
                <span class="text-[10px] font-bold uppercase tracking-wide bg-black/40 rounded-full px-2 py-0.5">
                    Hidden · admin only
                </span>
            @endif
        </div>

        <div class="flex flex-col gap-2">
            @foreach ($modes as $option)
                <button
                    wire:click="startGameFromMode('{{ $option->id }}')"
                    wire:loading.attr="disabled"
                    class="w-full rounded-lg bg-[#1d7d44] text-white font-bold py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
                >
                    {{ $modes->count() > 1 ? "Start {$option->name}" : 'Start a game' }}
                </button>
            @endforeach
        </div>
    </div>
</div>
