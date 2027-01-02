@props(['modes'])

@php
    // The elephant family has two modes: head-to-head (max 2 players) and
    // practice vs the bot (max 1). Either may be missing (e.g. mid-rollout) —
    // render whichever buttons we have modes for.
    $versus = $modes->first(fn ($m) => $m->max_players !== 1);
    $bot = $modes->first(fn ($m) => $m->max_players === 1);
    $any = $versus ?? $bot;

    if (! $any) {
        return;
    }
@endphp

<div data-game-theme="elephant" class="game-surface rounded-2xl p-5 shadow-sm">
    {{-- The board sits next to everything else, or only next to the text on a phone --}}
    <div class="grid grid-cols-[1fr_auto] gap-x-5 gap-y-4 sm:grid-rows-[auto_1fr_auto]">
        <h3 class="elephant-type col-span-2 font-bold text-xl sm:col-span-1"><x-game-themes.name look="elephant" name="Elephant in the Room" /></h3>

        <div class="min-w-0">
            <p class="text-sm leading-relaxed mb-3">
                Slide tiles, block with the elephant, and be the first to make your shape.
            </p>

            <div class="flex gap-1.5 flex-wrap">
                <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">1–2 players</span>
                <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">~3 min</span>
                @if ($any && ! $any->is_public)
                    <span class="text-[10px] font-bold uppercase tracking-wide game-pill rounded-full px-2 py-0.5">Hidden</span>
                @endif
            </div>
        </div>

        <x-landing.elephant-bot-match board-only class="w-32 sm:col-start-2 sm:row-span-3 sm:row-start-1 sm:w-56" />

        <div class="col-span-2 flex flex-col gap-2 sm:col-span-1">
            @if ($versus)
                <button
                    wire:click="startGameFromMode('{{ $versus->id }}')"
                    wire:loading.attr="disabled"
                    class="w-full rounded-xl text-white font-bold py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
                    style="background-color: #FF6857;"
                >
                    Challenge a friend
                </button>
            @endif
            @if ($bot)
                <button
                    wire:click="startGameFromMode('{{ $bot->id }}')"
                    wire:loading.attr="disabled"
                    class="w-full rounded-xl text-white font-bold py-2.5 px-4 text-sm hover:scale-[1.02] transition-transform"
                    style="background-color: #007393;"
                >
                    Practice vs the Bot
                </button>
            @endif
        </div>
    </div>
</div>
