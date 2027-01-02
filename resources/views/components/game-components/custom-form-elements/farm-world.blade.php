@props(['element'])

{{--
    One picture of the farm with three zoom levels, and the meters that go with it:
    your own space, the 3x3 spaces around you (the same drawing, zoomed out), and the whole map.
--}}
@php
    $art = fn ($name) => asset("images/farm/medieval-rts/{$name}.png");

    $actions_key = \App\Modifiers\Farm\FarmActions::key();
    $map_key = \App\Modifiers\Farm\FarmMap::key();
    $type_names = \App\Support\FormBuilderElements\Farm\FarmFormElements::TYPE_NAMES;

    $space = $element['player_space'];
    $others = collect($element['space_players'])->where('is_viewer', false);
    $cells = collect($element['cells']);
    $cells_by_label = $cells->keyBy('label');
    $here = $cells->firstWhere('is_here', true);

    $npc_emoji = fn ($cell) => match ($cell['npc']) {
        'crier' => '📣',
        'swamp_person' => $cell['needs_help'] ? '🆘' : '💚',
        'tax_collector' => '💰',
        default => null,
    };

    // the tunnel leads anywhere
    $opens_on = $space['type'] === 'tunnel' ? 'map' : '';

    // the key only explains what's on this player's map
    $known_types = $cells->pluck('type')->filter()->unique()->sort()->values();
    $sides = $cells->pluck('rivers')->flatMap(fn ($rivers) => array_values($rivers));
    $symbols = collect([
        ['player-blue', 'Teammate', $cells->contains('teammates', true)],
        ['player-red', 'Rival', $cells->contains('rivals', true)],
        ['swamp-person', 'Swamp person', $cells->contains('npc', 'swamp_person')],
        ['tax-collector', 'Tax collector', $cells->contains('npc', 'tax_collector')],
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
    data-farm-here="{{ $here['label'] }}"
    data-farm-opens-on="{{ $opens_on }}"
    data-farm-refusal="{{ $errors->first('action_error') }}"
    x-data="{
        zoom: 'nearby',
        {{-- the last level they picked, to go back to when they leave a space that opened on another one --}}
        picked: 'nearby',
        show_key: false,
        chosen: null,
        here: null,
        is_moving: false,
        is_zooming: false,
        is_walking: false,
        when_refreshed: null,
        {{-- why their last move didn't work, or is taking long --}}
        problem: null,
        prefers_stillness: matchMedia('(prefers-reduced-motion: reduce)').matches,
        init() {
            this.here = this.$root.dataset.farmHere;
            this.zoom = this.$root.dataset.farmOpensOn || this.picked;
        },
        arrive() {
            this.here = this.$root.dataset.farmHere;
            this.chosen = this.problem = null;
            this.show(this.$root.dataset.farmOpensOn || this.picked);
        },
        {{-- the farm is re-rendered in place, so read what we need from it again --}}
        refreshed() {
            this.when_refreshed?.();

            if (this.here !== this.$root.dataset.farmHere) {
                {{-- move() walks there first --}}
                this.is_moving || this.arrive();
            } else if (this.chosen) {
                this.choose(this.chosen.label);
            }
        },
        zoomTo(level) {
            if (this.is_zooming) {
                return;
            }

            this.picked = level;
            this.chosen = null;
            this.show(level);
        },
        {{--
            Your space and the nearby ones are one drawing, so CSS zooms between them. The map is another one.
            To zoom to or from it, both are shown with the nearby spaces right on top of the same ones on
            the map, and they shrink or grow together while the top one fades.
        --}}
        async show(level) {
            const from = this.zoom;
            const old_height = this.$refs.stage.offsetHeight;

            this.zoom = level;

            if ((from === 'map') === (level === 'map') || this.is_zooming || this.prefers_stillness) {
                return;
            }

            this.is_zooming = true;

            try {
                await this.animateZoom(from, level, old_height);
            } finally {
                this.is_zooming = false;
            }

            {{-- the picture is shorter than the map, so they may have scrolled past it --}}
            if (level !== 'map') {
                this.$refs.scene.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        },
        async animateZoom(from, level, old_height) {
            const { stage, scene, nearby, grid } = this.$refs;

            await Alpine.nextTick();

            const box = (element) => {
                const { left, top, width, height } = element.getBoundingClientRect();

                return { left, top, width, x: left + width / 2, y: top + height / 2 };
            };
            const picture = box(scene);
            const space = box(grid.querySelector(`[data-space='${this.here}']`));
            const map = box(grid);
            const close_up = from === 'space' || level === 'space' ? 3 : 1;
            const shrunk = space.width * 3 / scene.clientWidth;
            const grown = close_up / shrunk;
            const timing = { duration: 500, easing: 'ease-in-out', direction: level === 'map' ? 'normal' : 'reverse' };

            await Promise.allSettled([
                nearby.animate([
                    { transform: `translate(0px, 0px) scale(${close_up})`, opacity: 1 },
                    { opacity: 1, offset: 0.4 },
                    { transform: `translate(${space.x - picture.x}px, ${space.y - picture.y}px) scale(${shrunk})`, opacity: 0 },
                ], timing),
                grid.animate([
                    { transform: `translate(${picture.x - map.left - grown * (space.x - map.left)}px, ${picture.y - map.top - grown * (space.y - map.top)}px) scale(${grown})` },
                    { transform: 'translate(0px, 0px) scale(1)' },
                ], timing),
                stage.animate([
                    { height: `${old_height}px` },
                    { height: `${this.$refs[level === 'map' ? 'map' : 'picture'].offsetHeight}px` },
                ], { ...timing, direction: 'normal' }),
            ].map((animation) => animation.finished));
        },
        about(label) {
            const cell = this.$root.querySelector(`[data-space='${label}']`);

            return cell && {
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
        choose(label) {
            if (label === this.here) {
                this.zoomTo('nearby');
            } else if (label) {
                this.chosen = this.about(label);
            }
        },
        {{-- spaces are big enough here to move with a single tap --}}
        tap(label) {
            if (label === this.here) {
                this.zoomTo(this.zoom === 'space' ? 'nearby' : 'space');
            } else if (this.about(label)?.can_move) {
                this.move(label);
            } else {
                this.choose(label);
            }
        },
        async move(label) {
            if (this.is_moving || this.is_zooming) {
                return;
            }

            const from = this.here;
            const refreshed = new Promise((resolve) => this.when_refreshed = resolve);
            {{-- Livewire never settles a call whose request failed, which would leave them walking forever --}}
            let stop_listening;
            const lost = new Promise((resolve) => stop_listening = Livewire.hook('commit', ({ component, commit, fail }) => {
                if (component.id === this.$wire.$id && commit.calls.some(({ method }) => method === 'callClassAction')) {
                    fail(() => resolve('lost'));
                }
            }));
            const slow = setTimeout(() => this.problem = `Still on the way to ${label}…`, 2500);

            this.is_moving = true;
            this.problem = null;

            try {
                this.startWalking();
                this.$wire.set('round_properties.{{ $map_key }}.selected_space', label, false);

                {{-- FarmMap has no component of its own, and without one the action is ignored --}}
                const moved = this.$wire.callClassAction('move', 'modifier', '{{ $map_key }}', { elements: [] }).then(() => refreshed);
                const outcome = await Promise.race([moved, lost]);

                clearTimeout(slow);
                this.problem = null;

                if (this.$root.dataset.farmHere !== from) {
                    await this.walk(from, this.$root.dataset.farmHere);
                    this.arrive();
                } else if (outcome === 'lost') {
                    this.problem = 'The connection dropped. Check where you are, then try again.';
                    {{-- they may have moved all the same --}}
                    this.$wire.softRefresh();
                } else {
                    this.problem = this.$root.dataset.farmRefusal || null;
                }
            } finally {
                clearTimeout(slow);
                stop_listening();
                this.is_moving = this.is_walking = false;
                this.$refs.walk.replaceChildren();
            }
        },
        {{--
            The player stays in the middle of the nearby spaces, and the land slides by under them. They start
            walking right away, in front of a copy of the old spaces. Once the new ones are here, both slide.
        --}}
        startWalking() {
            if (this.zoom !== 'nearby' || this.prefers_stillness) {
                return;
            }

            const land = this.$refs.nearby.cloneNode(true);
            const walker = this.$refs.nearby.cloneNode(false);
            const space = this.$refs.nearby.querySelector('.is-here svg').cloneNode(false);

            space.append(this.$refs.nearby.querySelector('.farm-viewer').cloneNode(true));
            walker.append(space);
            walker.classList.add('farm-walker');
            [land, walker].forEach((copy) => copy.removeAttribute('x-ref'));
            this.$refs.walk.replaceChildren(land, walker);
            this.is_walking = true;
        },
        async walk(from, to) {
            if (this.prefers_stillness) {
                return;
            }

            const timing = { duration: 700, easing: 'ease-in-out' };
            const slide = (element, start, end) => element.animate([
                { transform: `translate(${start[0]}px, ${start[1]}px)` },
                { transform: `translate(${end[0]}px, ${end[1]}px)` },
            ], timing).finished;
            const steps = [to.charCodeAt(0) - from.charCodeAt(0), to.slice(1) - from.slice(1)];

            if (this.is_walking) {
                const [land] = this.$refs.walk.children;
                const offset = steps.map((step) => step * this.$refs.scene.clientWidth / 3);

                land.classList.add('is-behind');

                return Promise.allSettled([
                    slide(land, [0, 0], offset.map((distance) => -distance)),
                    slide(this.$refs.nearby, offset, [0, 0]),
                ]);
            }

            if (this.zoom === 'map') {
                const cell = this.$refs.grid.querySelector(`[data-space='${to}']`);
                const offset = steps.map((step) => -step * cell.offsetWidth);

                return Promise.allSettled([...cell.querySelectorAll('.farm-you, .farm-halo')].map((part) => slide(part, offset, [0, 0])));
            }
        },
        pickpocket(id) {
            this.$wire.set('round_properties.{{ $actions_key }}.pickpocket_target_id', id, false);
            this.$wire.callClassAction('pickpocketOpponent', 'modifier', '{{ $actions_key }}');
        },
    }"
    x-on:component-refreshed.window="$nextTick(() => refreshed())"
    {{-- handled here, because what was tapped may be gone by the time the player arrives --}}
    x-on:farm-tap="tap($event.detail)"
    x-on:farm-move="move($event.detail)"
>
    <x-game-components.custom-form-elements.farm-styles />
    <x-game-components.custom-form-elements.farm-hud :hud="$element['hud']" />

    <div x-ref="stage" class="farm-stage" :class="{ 'is-moving': is_moving, 'is-zooming': is_zooming }">
        <div x-ref="picture" class="farm-picture" :class="{ 'is-away': zoom === 'map' && ! is_zooming }">
            <div x-ref="scene" class="farm-scene" :class="{ 'is-walking': is_walking }">
                <div x-ref="nearby" class="farm-nearby" :class="{ 'is-close': zoom === 'space' }">
                    @foreach ($element['nearby'] as $i => $nearby)
                        @php
                            $cell = $cells_by_label->get($nearby['label'] ?? null);
                        @endphp
                        @if ($cell === null)
                            <div wire:key="farm-edge-{{ $i }}" class="farm-edge"></div>
                        @else
                            <div
                                wire:key="farm-nearby-{{ $cell['label'] }}"
                                role="button"
                                tabindex="0"
                                aria-label="{{ $cell['label'] }}, {{ $type_names[$cell['type']] ?? 'Uncharted land' }}{{ $cell['is_here'] ? ', you are here' : ($cell['can_move'] ? ', move here for '.$cell['cost'].' '.str('action')->plural($cell['cost']) : '') }}"
                                data-nearby="{{ $cell['label'] }}"
                                x-on:click="$dispatch('farm-tap', '{{ $cell['label'] }}')"
                                x-on:keydown.enter="$dispatch('farm-tap', '{{ $cell['label'] }}')"
                                @class([
                                    'farm-cell' => true,
                                    'is-here' => $cell['is_here'],
                                    'is-unknown' => ! $cell['type'],
                                    'is-memory' => $cell['type'] && ! $cell['in_view'] && $cell['type'] !== 'town',
                                    'is-reachable' => $cell['can_move'],
                                ])
                            >
                                @if ($cell['is_here'])
                                    @include('components.game-components.custom-form-elements.farm-space', [
                                        'space' => [...$space, 'town_edges' => $cell['town_edges']],
                                        'label' => $cell['label'],
                                        'players' => $element['space_players'],
                                        'can_see_stash' => $element['can_see_stash'],
                                    ])
                                @elseif ($nearby['space'])
                                    @include('components.game-components.custom-form-elements.farm-space', [
                                        'space' => $nearby['space'],
                                        'label' => $cell['label'],
                                        'players' => $nearby['players'],
                                        'can_see_stash' => false,
                                    ])
                                @endif
                                <span class="farm-step is-label">{{ $cell['label'] }}</span>
                                @if ($emoji = $npc_emoji($cell))
                                    <span class="farm-emoji farm-announcer is-{{ $cell['npc'] }}">{{ $emoji }}</span>
                                @endif
                                @if ($cell['cost'] !== null)
                                    <span @class(['farm-step', 'is-too-far' => ! $cell['can_move']])>{{ $cell['cost'] === 0 ? 'free' : $cell['cost'].' 💪' }}</span>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>

                <div x-ref="walk" wire:ignore class="farm-walk"></div>

                <div class="farm-signs">
                    <div x-show="zoom === 'space'" class="farm-sign">You are on {{ $here['label'] }} ({{ $type_names[$space['type']] }})</div>
                    @if ($element['can_see_history'])
                        <a class="farm-sign" x-show="zoom === 'space'" href="{{ route('games.mods', ['game' => $this->player->game, 'modifier' => $this->player->game->modifiers->firstWhere('class_key', $map_key)]) }}">👣 History</a>
                    @endif
                </div>
            </div>
        </div>

        <div x-ref="map" class="farm-map is-away" :class="{ 'is-away': zoom !== 'map' && ! is_zooming }">
            <div x-ref="grid" class="farm-grid" x-on:click="choose($event.target.closest('[data-space]')?.dataset.space)" x-on:keydown.enter="choose($event.target.closest('[data-space]')?.dataset.space)">
                <div class="farm-axis is-column is-corner"></div>
                @for ($x = 0; $x <= $cells->max('x'); $x++)
                    <div class="farm-axis is-column">{{ chr(65 + $x) }}</div>
                @endfor
                @for ($y = 0; $y <= $cells->max('y'); $y++)
                    <div class="farm-axis is-row" style="grid-area: {{ $y + 2 }} / 1">{{ $y + 1 }}</div>
                @endfor

                @foreach ($cells as $cell)
                    @php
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
                            $cell['road'] ? ['road', '', 'left: 0; top: 29%; width: 100%; height: 42%; rotate: 90deg'] : null,
                            $cell['road'] ? ['road', 'Road', 'left: 0; top: 29%; width: 100%; height: 42%'] : null,
                            $cell['watchtower'] ? ['watchtower', 'Watchtower', 'left: 2%; top: 4%; width: 20%'] : null,
                            $cell['silo'] ? ['silo', 'Silo', 'left: '.($cell['mill'] ? 14 : 66).'%; top: 4%; width: 30%'] : null,
                            $cell['mill'] ? ['mill', 'Mill', 'right: 7%; top: 5%; width: 20%'] : null,
                            $cell['mill'] ? ['mill-blades', '', 'right: 2%; top: 1%; width: 30%'] : null,
                            $cell['field'] ? [$cell['field'] === 'mature' ? 'field-ripe' : 'field-plowed', 'Field', 'right: 2%; bottom: 2%; width: 34%'] : null,
                            $cell['field'] === 'sprouts' ? ['sprout', '', 'right: 10%; bottom: 10%; width: 18%'] : null,
                            $cell['npc'] === 'swamp_person' ? ['swamp-person', 'Swamp person', 'right: 2%; top: 34%; width: 28%'] : null,
                            $cell['npc'] === 'tax_collector' ? ['tax-collector', 'Tax collector', 'right: 2%; top: 34%; width: 28%'] : null,
                            $cell['rivals'] ? ['player-red', 'Rival', 'left: 2%; bottom: 10%; width: 24%'] : null,
                            $cell['teammates'] ? ['player-blue', 'Teammate', 'left: '.($cell['rivals'] ? 12 : 4).'%; bottom: 3%; width: 24%'] : null,
                            $cell['is_here'] ? ['leader-blue', 'You', 'left: 35%; top: 27%; width: 30%; z-index: 5'] : null,
                        ]);
                        $badges = array_filter([
                            $cell['field'] === 'mature' ? ['🌾', 'farm-emoji', 'right: 12%; bottom: 8%'] : null,
                            $npc_emoji($cell) ? [$npc_emoji($cell), 'farm-emoji', $cell['npc'] === 'crier' ? 'left: 4%; top: 4%' : 'right: 2%; top: 2%'] : null,
                            $cell['is_here'] ? ['', 'farm-halo', ''] : null,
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
                            'is-here' => $cell['is_here'],
                            'is-unknown' => ! $name,
                            'farm-'.$cell['type'] => $name,
                            'is-'.$cell['npc'] => $cell['npc'],
                            'is-memory' => $name && ! $cell['in_view'] && $cell['type'] !== 'town',
                            ...array_map(fn ($side) => 'has-edge-'.$side, $cell['town_edges']),
                        ])
                    >@foreach ($cell['rivers'] as $side => $crossing)<div class="farm-river farm-bank is-{{ $side }}"></div><div class="farm-river is-{{ $side }}" data-river="{{ $cell['label'] }}-{{ $side }}{{ $crossing === 'bridge' ? '-bridge' : '' }}"></div><div class="farm-{{ $crossing === 'bridge' ? 'bridge' : 'no-bridge' }} is-{{ $side }}"></div>@endforeach
                    @foreach ($sprites as [$image, $description, $style])<img src="{{ $art($image) }}" @class(['farm-you' => $description === 'You']) alt="{{ $description }}" title="{{ $description }}" style="{{ $style }}">@endforeach
                    @foreach ($badges as [$text, $class, $style])<span class="{{ $class }}" style="{{ $style }}">{{ $text }}</span>@endforeach</div>
                @endforeach

                <template x-if="chosen">
                    <div class="farm-chosen-cell" :style="`grid-area: ${chosen.y + 2} / ${chosen.x + 2}`"></div>
                </template>
            </div>
        </div>

        {{-- stays in reach while the map is taller than the screen --}}
        <div class="farm-controls-rail">
            <div class="farm-controls" :class="{ 'is-raised': chosen }">
                <button type="button" class="farm-sign" x-on:click="show_key = ! show_key" :aria-expanded="show_key">Map key</button>
                <div class="farm-zoom" role="group" aria-label="Zoom">
                    @foreach ([
                        'space' => ['Your space', '<rect x="4" y="4" width="16" height="16" rx="2" />'],
                        'nearby' => ['Nearby', '<path d="M3 3h5v5H3zM9.5 3h5v5h-5zM16 3h5v5h-5zM3 9.5h5v5H3zM9.5 9.5h5v5h-5zM16 9.5h5v5h-5zM3 16h5v5H3zM9.5 16h5v5h-5zM16 16h5v5h-5z" />'],
                        'map' => ['Full map', '<path d="M2 5l6-2v16l-6 2zM9 3l6 2v16l-6-2zM16 5l6-2v16l-6 2z" />'],
                    ] as $level => [$name, $icon])
                        <button type="button" title="{{ $name }}" aria-label="{{ $name }}" x-on:click="zoomTo('{{ $level }}')" :aria-pressed="zoom === '{{ $level }}'" :class="{ 'is-chosen': zoom === '{{ $level }}' }">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{!! $icon !!}</svg>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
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
        <div class="flex items-center gap-2"><span class="flex w-9 justify-center"><img src="{{ $art('leader-blue') }}" alt="" class="h-8"></span>You are here</div>
        @foreach ($symbols as [$image, $label])
            <div class="flex items-center gap-2"><span class="flex w-9 justify-center"><img src="{{ $art($image) }}" alt="" class="max-h-8" style="max-width: 2.25rem"></span>{{ $label }}</div>
        @endforeach
        @if ($sides->isNotEmpty())
            <div class="flex items-center gap-2"><span class="h-2 w-9 rounded-sm" style="background: #3f9be0"></span>River</div>
        @endif
        @if ($sides->contains('bridge'))
            <div class="flex items-center gap-2"><span class="relative h-4 w-9"><span class="farm-bridge" style="inset: 0"></span></span>Bridge</div>
        @endif
        <div class="col-span-full farm-note">Faded land is land you remember but can't see right now.</div>
    </div>

    <div x-show="problem" x-cloak x-text="problem" role="status" class="farm-chosen mt-3 p-2.5 text-sm font-medium" data-farm-problem></div>

    @if ($space['type'] === 'tunnel')
        <div class="farm-note mt-2">The secret tunnel leads anywhere, even diagonally.</div>
    @endif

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
                <div class="farm-note" x-show="chosen.is_in_reach && ! chosen.can_move">You're too tired to get here yet.</div>
                <div class="farm-note" x-show="! chosen.is_in_reach && ! chosen.blocked_by_river">Too far to reach from here.</div>
            </div>
            <template x-if="chosen.can_move">
                <button type="button" class="farm-button flex-shrink-0" x-on:click="$dispatch('farm-move', chosen.label)" wire:loading.attr="disabled" data-farm-move>
                    Move <span class="farm-cost" x-text="chosen.cost === 0 ? 'free' : `${chosen.cost} 💪`"></span>
                </button>
            </template>
            <button type="button" class="self-start px-1 text-lg leading-none" style="color: var(--ink-soft)" x-on:click="chosen = null" aria-label="Close">×</button>
        </div>
    </template>
    @if ($others->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Other players on your space">
            @foreach ($others as $other)
                <div class="farm-person" wire:key="farm-person-{{ $other['id'] }}">
                    <img src="{{ asset("images/farm/medieval-rts/{$other['image']}.png") }}" alt="">
                    <div>
                        <div class="font-bold">{{ $other['name'] }}{{ $other['is_leader'] ? ' 👑' : '' }}</div>
                        <div class="text-xs" style="color: var(--ink-soft)">{{ $other['is_teammate'] ? 'Your team' : $other['team'] }}</div>
                    </div>
                    @if ($other['can_pickpocket'])
                        <button type="button" class="farm-button is-danger is-small ml-1" x-on:click="pickpocket('{{ $other['id'] }}')" wire:loading.attr="disabled">Pickpocket</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
