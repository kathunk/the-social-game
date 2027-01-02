@props(['modes'])

@php
    if ($modes->isEmpty()) {
        return;
    }

    // Resolve variant metadata for each mode via the registry, then sort by
    // the variant's declared display order.
    $modesWithMeta = $modes
        ->map(fn ($mode) => [
            'mode' => $mode,
            'meta' => \App\Support\GameModeCardRegistry::variantMetaForMode('pecking-order', $mode),
        ])
        ->sortBy(fn ($entry) => $entry['meta']['sort'])
        ->values();
@endphp

<x-game-themes.surface look="pecking-order" class="rounded-2xl p-5">
    <x-game-themes.masthead look="pecking-order" name="Pecking Order" tag="h3" class="is-one-line" />

    <div data-card class="p-4">
        <p class="text-sm leading-relaxed mb-3">
            A popularity contest for the truly devious. Pick a variant.
        </p>

        <div class="flex gap-1.5 flex-wrap mb-3">
            <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">4–12 players</span>
            <span class="text-[10px] font-semibold game-pill rounded-full px-2 py-0.5">~30 min</span>
        </div>

        <div class="space-y-2">
            @foreach ($modesWithMeta as $entry)
                @php
                    $mode = $entry['mode'];
                    $meta = $entry['meta'];
                @endphp
                <button
                    wire:click="startGameFromMode('{{ $mode->id }}')"
                    wire:loading.attr="disabled"
                    class="w-full text-left rounded-xl border border-current/20 hover:border-current/50 hover:bg-current/5 px-3 py-2.5 transition-colors group"
                >
                    <div class="flex items-start gap-3">
                        <div class="text-xl leading-none shrink-0 mt-0.5">{{ $meta['emoji'] }}</div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <div class="font-bold text-sm">{{ $mode->name }}</div>
                                @if (! $mode->is_public)
                                    <span class="text-[9px] font-bold uppercase tracking-wide game-pill rounded-full px-2 py-0.5">
                                        Hidden
                                    </span>
                                @endif
                            </div>
                            @if (! empty($mode->description))
                                <div class="text-[11px] opacity-70 leading-snug mt-0.5">{{ $mode->description }}</div>
                            @endif
                        </div>
                        <div class="opacity-60 group-hover:opacity-100 transition-opacity shrink-0 mt-0.5">→</div>
                    </div>
                </button>
            @endforeach
        </div>
    </div>
</x-game-themes.surface>
