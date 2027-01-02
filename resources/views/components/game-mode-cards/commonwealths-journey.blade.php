@props(['tall' => false])

{{--
    One player wandering the farm forever. They stay in the middle and the land slides by under them, like in the game.

    The spaces are drawn by the game's own farm-space component, so this keeps looking like the game. The land is
    4 spaces wide and 3 tall, and wraps around at its edges. The stops below visit each space once, each one step
    from the last, and the last is one step from the first.

    "tall" fills a phone screen. That shows some of the spaces above and below, so the land is drawn twice, one copy
    under the other, or it would run out while the player walks up or down.
--}}
@php
    $blue = ['name' => '', 'image' => 'player-blue', 'is_viewer' => false];
    $red = ['name' => '', 'image' => 'player-red', 'is_viewer' => false];

    // "changes" is what appears once the player gets there, or disappears if they harvest it
    $stops = [
        ['at' => [1, 0], 'says' => '📣 Hear the news', 'space' => ['type' => 'town', 'npc' => 'crier', 'town_edges' => ['north', 'east', 'west']]],
        ['at' => [0, 0], 'says' => 'Build a silo', 'changes' => ['silo'], 'space' => ['type' => 'grass', 'silo_status' => ['level' => 1], 'road_exists' => true]],
        ['at' => [0, 2], 'says' => 'Plant a field', 'changes' => ['field-sprouts'], 'space' => ['type' => 'grass', 'field_status' => ['level' => 3, 'stage' => 'sprouts']]],
        ['at' => [1, 2], 'says' => 'Find your friends 👋', 'effect' => 'greet', 'players' => [$blue, $blue, $blue, $blue], 'space' => ['type' => 'grass', 'walls_exist' => true, 'road_exists' => true]],
        ['at' => [2, 2], 'says' => 'Bridge the river', 'changes' => ['bridge-east'], 'space' => ['type' => 'desert', 'river_sides' => ['east'], 'bridge_sides' => ['east']]],
        ['at' => [3, 2], 'says' => 'Keep a lookout', 'changes' => ['watchtower'], 'space' => ['type' => 'mountain', 'river_sides' => ['west'], 'bridge_sides' => ['west'], 'watchtower_exists' => true]],
        ['at' => [3, 0], 'says' => 'Grind some flour', 'space' => ['type' => 'grass', 'river_sides' => ['west'], 'bridge_sides' => ['west'], 'mill_exists' => true]],
        ['at' => [2, 0], 'says' => 'Rob your enemies 😈', 'effect' => 'rob', 'players' => [$red], 'space' => ['type' => 'desert', 'river_sides' => ['east'], 'bridge_sides' => ['east']]],
        ['at' => [2, 1], 'says' => 'Help the swamp people 💚', 'effect' => 'greet', 'space' => ['type' => 'swamp', 'npc' => 'swamp_person', 'river_sides' => ['east'], 'bridge_sides' => ['east']]],
        ['at' => [3, 1], 'says' => '🌋 RUN!', 'effect' => 'erupt', 'space' => ['type' => 'volcano', 'river_sides' => ['west'], 'bridge_sides' => ['west']]],
        ['at' => [0, 1], 'says' => 'Bring in the harvest', 'effect' => 'harvest', 'changes' => ['field-mature'], 'space' => ['type' => 'fertile_ashland', 'field_status' => ['level' => 3, 'stage' => 'mature']]],
        ['at' => [1, 1], 'says' => 'Sell it in town 💰', 'space' => ['type' => 'town', 'npc' => 'broker', 'town_edges' => ['east', 'south', 'west']]],
    ];

    $empty_space = [
        'npc' => null, 'town_edges' => [], 'river_sides' => [], 'bridge_sides' => [], 'road_exists' => false, 'walls_exist' => false,
        'watchtower_exists' => false, 'mill_exists' => false, 'silo_status' => null, 'field_status' => null, 'trap_status' => null,
    ];

    $script = array_map(fn ($stop) => [
        'x' => $stop['at'][0],
        'y' => $stop['at'][1],
        'says' => $stop['says'],
        'effect' => $stop['effect'] ?? '',
        'changes' => $stop['changes'] ?? [],
    ], $stops);
@endphp

@once
    <style>
        .journey { position: relative; overflow: hidden; container-type: inline-size; pointer-events: none; user-select: none; }
        /* the land is 4 spaces wide, and one of them may be on its way in, so at most 3 fit in the picture */
        .journey-scene { --tile: max(15rem, 34cqw); position: relative; height: calc(var(--tile) * .87); background: #27ae60; }
        .journey-scene.is-tall { --tile: 15rem; height: 24rem; }
        .journey-land, .journey-space { position: absolute; width: var(--tile); height: var(--tile); }
        .journey-land { left: calc(50% - var(--tile) / 2); top: calc(50% - var(--tile) / 2); will-change: transform; }
        .journey-land.is-walking { transition: transform 1.1s ease-in-out; }
        .journey-space { left: 0; top: 0; }
        .journey-space text { display: none; }
        .journey-space .is-missing { opacity: 0; }
        /* bridges and roads are already rotated into place, which these would throw off */
        .journey-space :is(.farm-other, [data-farm="silo"], [data-farm="watchtower"], [data-farm^="field"]) { transform-box: fill-box; transform-origin: 50% 100%; }
        .journey-space :is([data-farm="silo"], [data-farm="watchtower"], [data-farm^="field"]).is-missing { transform: scale(.3); }
        .journey-space .farm-other { transform: var(--spot, translate(0, 0)) scale(1.5); }
        .journey-space.has-rob .farm-other { --spot: translate(215px, 20px); }

        .journey-player { position: absolute; left: 50%; top: 50%; width: calc(var(--tile) * .12); translate: -50% calc(var(--tile) * -.055); }
        .journey-player img { position: relative; display: block; width: 100%; max-width: none; transform-origin: 50% 100%; }
        .journey-halo { position: absolute; left: -12%; right: -12%; bottom: -9%; height: 30%; border-radius: 50%; background: #facc15; border: 1.5px solid #a16207; }
        .journey-says { position: absolute; left: .5rem; bottom: .5rem; white-space: nowrap; padding: .25rem .75rem; border-radius: .5rem; font-size: .875rem; font-weight: 700; color: #fff6e0; background: #7a4b24; box-shadow: 0 2px 0 #59351a; transform-origin: 0 100%; transition: transform .25s cubic-bezier(.3, 1.6, .6, 1), opacity .15s; }
        .journey-says.is-quiet { opacity: 0; transform: scale(.6); }
        .journey-loot { position: absolute; left: 50%; top: 50%; margin: -.6rem; font-size: 1.2rem; line-height: 1; opacity: 0; }

        @media (prefers-reduced-motion: no-preference) {
            .journey-space [data-farm] { transition: transform .45s cubic-bezier(.3, 1.8, .5, 1), opacity .15s; }
            .journey .is-walking img { animation: journey-walk .36s ease-in-out infinite; }
            @keyframes journey-walk { 0%, 100% { rotate: -9deg; } 25%, 75% { translate: 0 -5%; } 50% { rotate: 9deg; } }
            .journey .farm-blades { animation: journey-blades 9s linear infinite; transform-box: fill-box; transform-origin: center; }
            @keyframes journey-blades { to { transform: rotate(360deg); } }
            .journey-space.is-active.has-greet .farm-other { animation: journey-hop .4s ease-out 4 alternate; }
            .journey-space.is-active.has-greet .farm-other:nth-of-type(even) { animation-delay: .15s; }
            @keyframes journey-hop { to { transform: translateY(-28%) scale(1.5); } }
            .journey-space.is-active.has-rob .farm-other { animation: journey-shake .12s linear 10 alternate; }
            @keyframes journey-shake { from { transform: var(--spot) scale(1.5) rotate(-10deg); } to { transform: var(--spot) scale(1.5) rotate(10deg); } }
            .journey-land.is-rumbling { animation: journey-rumble .09s linear 18 alternate; }
            @keyframes journey-rumble { from { margin: -2px 0 0 -2px; } to { margin: 2px 0 0 2px; } }
            .journey-space.is-active.has-erupt image[href*="fire"] { animation: journey-flame .25s ease-in-out infinite alternate; transform-box: fill-box; transform-origin: 50% 100%; }
            @keyframes journey-flame { from { transform: scale(1.3); } to { transform: scale(1.8, 2.3); } }
            .journey-loot.is-rob { --from: calc(var(--tile) * -.13), 0px; }
            .journey-loot.is-harvest { --from: calc(var(--tile) * .26), calc(var(--tile) * .24); }
            .journey-loot.is-rob, .journey-loot.is-harvest { animation: journey-loot .55s ease-in calc(var(--i) * .2s) 2; }
            @keyframes journey-loot { from { transform: translate(var(--from)); opacity: 1; } 50% { opacity: 1; } to { transform: translate(0, 0) scale(.6); opacity: 0; } }
        }
    </style>
    <script>
        window.commonwealthsJourney = function (stops) {
            const COLUMNS = 4;
            const ROWS = 3;
            const WALK = 1100;
            const STAY = 2100;

            // the same column or row, but in the copy of the land that starts at "from"
            const wrap = (value, from, size) => from + (((value - from) % size) + size) % size;

            return {
                stops,
                current: 0,
                // where the player is. This keeps counting, and the spaces are moved along to wherever they are.
                x: stops[0].x,
                y: stops[0].y,
                left: stops[0].x - 1,
                top: stops[0].y - 1,
                is_walking: false,
                is_acting: true,
                timer: null,

                init() {
                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        // a still of the finished silo, between the mill and the town
                        this.current = 1;
                        this.x = stops[1].x;
                        this.left = this.x - 1;

                        return;
                    }

                    stops.forEach((stop, i) => this.change(i, false));
                    this.wait(STAY, () => this.walk());
                },

                destroy() {
                    clearTimeout(this.timer);
                },

                wait(time, next) {
                    // stand still while nobody can see it
                    this.timer = setTimeout(() => document.hidden ? this.wait(time, next) : next(), time);
                },

                walk() {
                    const next = (this.current + 1) % stops.length;
                    // one step in some direction, maybe over the edge of the land
                    const step_x = wrap(stops[next].x - this.x, -1, COLUMNS);
                    const step_y = wrap(stops[next].y - this.y, -1, ROWS);

                    this.left = Math.min(this.x, this.x + step_x) - 1;
                    this.top = Math.min(this.y, this.y + step_y) - 1;
                    this.x += step_x;
                    this.y += step_y;
                    this.current = next;
                    this.is_walking = true;
                    this.is_acting = false;

                    this.wait(WALK, () => this.act());
                },

                act() {
                    this.is_walking = false;
                    this.is_acting = true;
                    this.change(this.current, true);
                    // undo what they did last time around, while it's still out of sight
                    this.change((this.current + 4) % stops.length, false);

                    this.wait(STAY, () => this.walk());
                },

                change(i, is_done) {
                    const is_harvest = stops[i].effect === 'harvest';

                    stops[i].changes.forEach((part) => {
                        this.toggle(i, part, is_done === is_harvest);

                        // the far end of the bridge is drawn on the next space
                        if (part === 'bridge-east') {
                            this.toggle(i + 1, 'bridge-west', ! is_done);
                        }
                    });
                },

                toggle(i, part, is_missing) {
                    this.$root.querySelectorAll(`[data-stop="${i}"] [data-farm="${part}"]`)
                        .forEach((element) => element.classList.toggle('is-missing', is_missing));
                },

                place(x, y) {
                    return `transform: translate(calc(var(--tile) * ${x}), calc(var(--tile) * ${y}))`;
                },

                placeStop(i, copy) {
                    return this.place(wrap(stops[i].x, this.left, COLUMNS), wrap(stops[i].y, this.top, ROWS) + copy * ROWS);
                },
            };
        };
    </script>
@endonce

<div
    {{ $attributes->class('journey') }}
    x-data="commonwealthsJourney({{ Js::from($script) }})"
    wire:ignore
    aria-hidden="true"
    data-commonwealths-journey
>
    <div @class(['journey-scene', 'is-tall' => $tall])>
        <div class="journey-land" :class="{ 'is-walking': is_walking, 'is-rumbling': is_acting && stops[current].effect === 'erupt' }" :style="place(-x, -y)">
            @foreach ($tall ? [0, 1] : [0] as $copy)
                @foreach ($stops as $i => $stop)
                    <div
                        class="journey-space has-{{ $stop['effect'] ?? 'nothing' }}"
                        :class="{ 'is-active': is_acting && current === {{ $i }} }"
                        :style="placeStop({{ $i }}, {{ $copy }})"
                        data-stop="{{ $i }}"
                    >
                        <x-game-components.custom-form-elements.farm-space
                            :space="[...$empty_space, ...$stop['space']]"
                            :label="'journey-'.$copy.'-'.$i"
                            :players="$stop['players'] ?? []"
                        />
                    </div>
                @endforeach
            @endforeach
        </div>

        <div class="journey-player" :class="{ 'is-walking': is_walking }">
            <div class="journey-halo"></div>
            <img src="{{ asset('images/farm/medieval-rts/leader-blue.png') }}" alt="">
        </div>
        @foreach (range(0, 2) as $i)
            <span class="journey-loot" style="--i: {{ $i }}" :class="is_acting && `is-${stops[current].effect}`">🌾</span>
        @endforeach
        <div class="journey-says" :class="{ 'is-quiet': ! is_acting }" x-text="stops[current].says">{{ $stops[0]['says'] }}</div>
    </div>
</div>
