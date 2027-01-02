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

<x-game-themes.surface look="commonwealths" class="rounded-2xl p-5">
    <x-game-themes.masthead look="commonwealths" :name="$mode->name" tag="h3" picture />

    <div data-card class="p-4">
        <p class="text-sm leading-relaxed mb-3">
            An asynchronous online board game that 100 people can play together.
        </p>

        <div class="flex gap-1.5 flex-wrap mb-4">
            <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">{{ $player_range }}</span>
            <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">5 days</span>
            @if (! $mode->is_public)
                <span class="text-[10px] font-bold uppercase tracking-wide game-pill rounded-full px-2 py-0.5">
                    Hidden · admin only
                </span>
            @endif
        </div>

        <div class="flex flex-col gap-2">
            @foreach ($modes as $option)
                <button
                    wire:click="startGameFromMode('{{ $option->id }}')"
                    wire:loading.attr="disabled"
                    class="w-full rounded-lg game-button py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
                >
                    {{ $modes->count() > 1 ? "Start {$option->name}" : 'Start a game' }}
                </button>
            @endforeach
        </div>
    </div>
</x-game-themes.surface>
