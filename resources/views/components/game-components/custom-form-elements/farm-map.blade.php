@props(['element'])

@php
    $art = fn ($name) => asset("images/farm/medieval-rts/{$name}.png");

    $cells = collect($element['cells']);
    $here = $cells->firstWhere('is_here', true);
    $type_names = \App\Support\FormBuilderElements\Farm\FarmFormElements::TYPE_NAMES;

    $map_key = \App\Modifiers\Farm\FarmMap::key();

    // the key only explains what's on this player's map
    $known_types = $cells->pluck('type')->filter()->unique()->sort()->values();
    $sides = $cells->pluck('rivers')->flatMap(fn ($rivers) => array_values($rivers));
    $symbols = collect([
        ['player-blue', 'Teammate', $cells->contains('teammates', true)],
        ['player-red', 'Rival', $cells->contains('rivals', true)],
        ['leader-gray', 'Town crier', $cells->contains('npc', 'crier')],
        ['field-plowed', 'Field', $cells->contains(fn ($cell) => in_array($cell['field'], ['seedlings', 'sprouts', 'rotted']))],
        ['field-ripe', 'Ripe field', $cells->contains('field', 'mature')],
        ['silo', 'Silo', $cells->contains('silo', true)],
        ['mill', 'Mill', $cells->contains('mill', true)],
        ['watchtower', 'Watchtower', $cells->contains('watchtower', true)],
        ['road', 'Road', $cells->contains('road', true)],
    ])->filter(fn ($symbol) => $symbol[2]);
@endphp

<div
    class="farm -mt-4 sm:mt-0"
    data-farm-wide
    data-farm-here="{{ $here['label'] ?? '' }}"
    x-data="{
        whole: false,
        show_key: false,
        chosen: null,
        here: null,
        init() {
            this.here = this.$root.dataset.farmHere;
            this.whole = ! this.here;
            this.$nextTick(() => this.center());
        },
        {{-- the map is re-rendered in place, so read what we need from it again --}}
        refreshed() {
            if (this.here !== this.$root.dataset.farmHere) {
                this.here = this.$root.dataset.farmHere;
                this.chosen = null;
                this.center('smooth');
            } else if (this.chosen) {
                this.choose(this.$root.querySelector(`[data-space='${this.chosen.label}']`));
            }
        },
        choose(cell) {
            if (! cell) {
                return;
            }

            const label = cell.dataset.space;

            this.chosen = {
                label,
                x: label.charCodeAt(0) - 65,
                y: parseInt(label.slice(1)) - 1,
                name: 'Uncharted land',
                class: 'is-unknown',
                details: [],
                cost: 0,
                ...JSON.parse(cell.dataset.about),
            };
        },
        center(behavior = 'instant') {
            const cell = this.$root.querySelector(`[data-space='${this.here}']`);
            const view = this.$refs.view;

            if (! cell || this.whole) {
                return;
            }

            view.scrollTo({
                left: cell.offsetLeft - (view.clientWidth - cell.offsetWidth) / 2,
                top: cell.offsetTop - (view.clientHeight - cell.offsetHeight) / 2,
                behavior,
            });
        },
        move() {
            this.$wire.set('round_properties.{{ $map_key }}.{{ $element['property_name'] }}', this.chosen.label, false);

            return this.$wire.callClassAction('move', 'modifier', '{{ $map_key }}', null);
        },
    }"
    x-on:component-refreshed.window="$nextTick(() => refreshed())"
>
    <x-game-components.custom-form-elements.farm-styles />
    <x-game-components.custom-form-elements.farm-hud :hud="$element['hud']" />

    <div class="farm-map">
        <div x-ref="view" class="farm-map-view" :class="{ 'is-whole': whole }" style="position: relative">
            <div class="farm-grid" x-on:click="choose($event.target.closest('[data-space]'))" x-on:keydown.enter="choose($event.target.closest('[data-space]'))">
                <div class="farm-axis is-column is-corner"></div>
                @for ($x = 0; $x <= $cells->max('x'); $x++)
                    <div class="farm-axis is-column">{{ chr(65 + $x) }}</div>
                @endfor
                @for ($y = 0; $y <= $cells->max('y'); $y++)
                    <div class="farm-axis is-row" style="grid-area: {{ $y + 2 }} / 1">{{ $y + 1 }}</div>
                @endfor

                @foreach ($cells as $cell)
                    @php
                        // a little variety, so that a stretch of grass doesn't look like wallpaper
                        $variety = ['is-a', '', 'is-b', ''][($cell['x'] * 7 + $cell['y'] * 5 + $cell['x'] * $cell['y']) % 4];
                        $name = $cell['type'] ? $type_names[$cell['type']] : null;
                        $about = array_filter([
                            'name' => $name,
                            'class' => $name ? "farm-{$cell['type']} is-{$cell['npc']}" : null,
                            'is_here' => $cell['is_here'],
                            'is_in_reach' => $cell['cost'] !== null,
                            'cost' => $cell['cost'],
                            'can_move' => $cell['can_move'],
                            'blocked_by_river' => $cell['blocked_by_river'],
                            'details' => $cell['details'],
                        ]);

                        // [image, description, style], from back to front
                        $sprites = array_filter([
                            $cell['road'] ? ['road', '', 'left: 0; top: 32%; width: 100%; height: 42%'] : null,
                            $cell['watchtower'] ? ['watchtower', 'Watchtower', 'left: 6%; top: 4%; width: 23%'] : null,
                            $cell['silo'] ? ['silo', 'Silo', 'left: '.($cell['mill'] ? 30 : 48).'%; top: 5%; width: 36%'] : null,
                            $cell['mill'] ? ['mill', 'Mill', 'right: 8%; top: 5%; width: 22%'] : null,
                            $cell['mill'] ? ['mill-blades', '', 'right: 2%; top: 1%; width: 34%'] : null,
                            $cell['field'] ? [$cell['field'] === 'mature' ? 'field-ripe' : 'field-plowed', 'Field', 'right: 5%; bottom: 5%; width: 42%'] : null,
                            $cell['field'] === 'sprouts' ? ['sprout', '', 'right: 15%; bottom: 14%; width: 22%'] : null,
                            $cell['npc'] === 'crier' ? ['leader-gray', 'Town Crier', 'left: 60%; top: 30%; width: 28%'] : null,
                            $cell['rivals'] ? ['player-red', 'Rival', 'left: 4%; bottom: 8%; width: 25%'] : null,
                            $cell['teammates'] ? ['player-blue', 'Teammate', 'left: '.($cell['rivals'] ? 20 : 8).'%; bottom: 5%; width: 25%'] : null,
                            $cell['is_here'] ? ['leader-blue', 'You', 'left: 31%; top: 22%; width: 38%; z-index: 5'] : null,
                        ]);
                        $badges = array_filter([
                            $cell['field'] === 'mature' ? ['🌾', 'farm-emoji', 'right: 12%; bottom: 8%'] : null,
                            $cell['npc'] === 'crier' ? ['📣', 'farm-emoji', 'left: 62%; top: 4%'] : null,
                            $cell['is_here'] ? ['', 'farm-halo', ''] : null,
                            $cell['can_move'] ? [$cell['cost'] === 0 ? 'free' : $cell['cost'].' 💪', 'farm-step', ''] : null,
                        ]);
                    @endphp
                    <div
                        wire:key="{{ $cell['label'] }}"
                        role="button"
                        tabindex="0"
                        aria-label="{{ $cell['label'] }}, {{ $name ?? 'Uncharted land' }}{{ $cell['is_here'] ? ', you are here' : '' }}"
                        data-space="{{ $cell['label'] }}" {{ $cell['blocked_by_river'] ? 'data-blocked-by-river' : '' }}
                        data-about="{{ json_encode((object) $about) }}"
                        style="grid-area: {{ $cell['y'] + 2 }} / {{ $cell['x'] + 2 }}"
                        @class([
                            'farm-cell',
                            'is-unknown' => ! $name,
                            'farm-'.$cell['type'].' '.$variety => $name,
                            'is-'.$cell['npc'] => $cell['npc'],
                            'is-memory' => $name && ! $cell['in_view'],
                            'is-reachable' => $cell['can_move'],
                        ])
                    >@foreach ($cell['rivers'] as $side => $crossing)<div class="farm-river farm-bank is-{{ $side }}"></div><div class="farm-river is-{{ $side }}" data-river="{{ $cell['label'] }}-{{ $side }}{{ $crossing === 'bridge' ? '-bridge' : '' }}"></div><div class="farm-{{ $crossing === 'bridge' ? 'bridge' : 'no-bridge' }} is-{{ $side }}"></div>@endforeach
                    @foreach ($sprites as [$image, $description, $style])<img src="{{ $art($image) }}" alt="{{ $description }}" title="{{ $description }}" style="{{ $style }}">@endforeach
                    @foreach ($badges as [$text, $class, $style])<span class="{{ $class }}" style="{{ $style }}">{{ $text }}</span>@endforeach</div>
                @endforeach

                <template x-if="chosen">
                    <div class="farm-chosen-cell" :style="`grid-area: ${chosen.y + 2} / ${chosen.x + 2}`"></div>
                </template>
            </div>
        </div>
    </div>

    <div class="mt-3 flex gap-2">
        @if ($here)
            <button type="button" class="farm-button is-plain is-small" x-on:click="whole = ! whole; $nextTick(() => center())">
                <span x-text="whole ? '🔍 Close up' : '🗺️ Whole map'">🗺️ Whole map</span>
            </button>
        @endif
        <button type="button" class="farm-button is-plain is-small" x-on:click="show_key = ! show_key" :aria-expanded="show_key">🧭 Map key</button>
    </div>

    <div x-show="show_key" x-cloak class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 text-sm">
        @foreach ($known_types as $type)
            <div class="flex items-center gap-2">
                <div class="farm-cell farm-{{ $type }} flex-shrink-0 rounded" style="--cell: 2.25rem; cursor: default"></div>
                {{ $type_names[$type] }}
            </div>
        @endforeach
        <div class="flex items-center gap-2">
            <div class="farm-cell is-unknown flex-shrink-0 rounded" style="--cell: 2.25rem; cursor: default"></div>
            Uncharted land
        </div>
        @if ($here)
            <div class="flex items-center gap-2"><span class="flex w-9 justify-center"><img src="{{ $art('leader-blue') }}" alt="" class="h-8"></span>You are here</div>
        @endif
        @foreach ($symbols as [$image, $label])
            <div class="flex items-center gap-2"><span class="flex w-9 justify-center"><img src="{{ $art($image) }}" alt="" class="max-h-8" style="max-width: 2.25rem"></span>{{ $label }}</div>
        @endforeach
        @if ($sides->isNotEmpty())
            <div class="flex items-center gap-2"><span class="h-2 w-9 rounded-sm" style="background: #3f9be0"></span>River</div>
        @endif
        @if ($sides->contains('bridge'))
            <div class="flex items-center gap-2"><span class="relative h-4 w-9"><span class="farm-bridge" style="inset: 0"></span></span>Bridge</div>
        @endif
        <div class="flex items-center gap-2"><span class="w-9 h-9 rounded border-2 border-dashed" style="border-color: #7a4b24"></span>You can move here</div>
        <div class="col-span-full farm-note">Faded land is land you remember but can't see right now.</div>
    </div>

    {{-- The chosen space --}}
    <template x-if="chosen">
        <div class="farm-chosen mt-3 flex items-center gap-3 p-2.5" data-farm-chosen>
            <div class="farm-cell flex-shrink-0 rounded-lg" style="--cell: 3rem; cursor: default" :class="chosen.class"></div>
            <div class="min-w-0 flex-1">
                <div class="font-bold leading-tight"><span x-text="chosen.label"></span> <span class="font-medium" x-text="chosen.name"></span></div>
                <template x-for="detail in chosen.details">
                    <div class="farm-note" x-text="detail"></div>
                </template>
                <div class="farm-note" x-show="chosen.blocked_by_river">🌊 The river is in the way. You need a bridge.</div>
                <div class="farm-note" x-show="chosen.is_here">You are here.</div>
                <div class="farm-note" x-show="chosen.is_in_reach && ! chosen.can_move">You're too tired to get here yet.</div>
                <div class="farm-note" x-show="! chosen.is_here && ! chosen.is_in_reach && ! chosen.blocked_by_river">Too far to reach from here.</div>
            </div>
            <template x-if="chosen.can_move">
                <button type="button" class="farm-button flex-shrink-0" x-on:click="move()" wire:loading.attr="disabled" data-farm-move>
                    Move <span class="farm-cost" x-text="chosen.cost === 0 ? 'free' : `${chosen.cost} 💪`"></span>
                </button>
            </template>
            <button type="button" class="self-start px-1 text-lg leading-none" style="color: var(--ink-soft)" x-on:click="chosen = null" aria-label="Close">×</button>
        </div>
    </template>
</div>
