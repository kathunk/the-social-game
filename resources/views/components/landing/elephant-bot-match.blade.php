{{--
    Two bots playing Elephant in the Room forever, on a board like the one in the game.

    These are recordings of real matches between the game's own bots (Support/BotLogic.php). Each turn is where the tile
    came in, which way it slid, and where the elephant went next. The last slide wins, so it has no elephant move.

    The dashboard card shows only the board.
--}}
@props(['boardOnly' => false])

@php
    $matches = [
        ['shape' => 'line', 'turns' => [[14, 'up', 5], [16, 'left', 6], [14, 'up', 5], [12, 'left', 6], [2, 'down', 5], [4, 'down', 6], [4, 'left', 7], [4, 'left', 11], [1, 'right', 15], [4, 'left', 15], [1, 'right', 11], [1, 'right', 10], [2, 'down']]],
        ['shape' => 'square', 'turns' => [[12, 'left', 10], [5, 'right', 11], [16, 'left', 12], [16, 'left', 16], [12, 'left', 12], [16, 'left', 8], [16, 'left', 4], [15, 'up', 3], [12, 'left', 3], [12, 'left', 7], [9, 'right', 3], [9, 'right', 7], [12, 'left', 11], [16, 'left', 7], [8, 'left']]],
        ['shape' => 'line', 'turns' => [[16, 'left', 6], [16, 'left', 7], [15, 'up', 8], [16, 'up', 7], [3, 'down', 8], [4, 'down', 7], [13, 'right', 8], [3, 'down', 7], [4, 'left', 6], [4, 'down', 7], [16, 'up', 6], [16, 'up', 7], [4, 'down', 8], [13, 'up', 7], [4, 'left']]],
        ['shape' => 'square', 'turns' => [[16, 'up', 10], [4, 'down', 14], [16, 'up', 14], [4, 'down', 14], [12, 'left', 15], [12, 'left', 16], [14, 'up', 12], [15, 'up', 11], [13, 'up', 7], [16, 'left', 6], [13, 'right', 2], [14, 'up', 6], [5, 'right', 2], [9, 'right', 6], [12, 'left']]],
    ];

    $victories = [
        'line' => \App\Challenges\ElephantInTheRoom\Support\BoardLogic::victorySets('line'),
        'square' => \App\Challenges\ElephantInTheRoom\Support\BoardLogic::victorySets('square'),
    ];
@endphp

@once
    <style>
        @keyframes bot-match-enter { from { transform: translate(var(--enter-x), var(--enter-y)); } }
        @media (prefers-reduced-motion: no-preference) {
            .bot-match-tile { animation: bot-match-enter .7s ease-in-out; }
        }
    </style>
    <script>
        window.elephantBotMatch = function (matches, victories) {
            const THINK = 700;
            const SLIDE = 900;
            const CELEBRATE = 3500;
            const STEPS = { up: [0, -1], down: [0, 1], left: [-1, 0], right: [1, 0] };

            return {
                match: 0,
                turn: 0,
                // 0 is orange and 1 is blue, and they take turns to go first
                bot: 0,
                tiles: [],
                hands: [8, 8],
                elephant: 6,
                winning: [],
                next_id: 1,
                timer: null,

                get shape() {
                    return matches[this.match].shape;
                },

                get winner() {
                    return this.winning.length ? this.bot : null;
                },

                init() {
                    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        // a still of how the first match ended
                        while (! this.winning.length) {
                            this.slide();
                            this.moveElephant();
                        }

                        return;
                    }

                    this.wait(THINK, () => this.play());
                },

                destroy() {
                    clearTimeout(this.timer);
                },

                wait(time, next) {
                    // don't play while nobody can see it
                    this.timer = setTimeout(() => document.hidden ? this.wait(time, next) : next(), time);
                },

                play() {
                    this.slide();

                    if (this.winning.length) {
                        return this.wait(CELEBRATE, () => this.startNextMatch());
                    }

                    this.wait(SLIDE, () => {
                        this.moveElephant();
                        this.wait(THINK + 300, () => this.play());
                    });
                },

                startNextMatch() {
                    this.match = (this.match + 1) % matches.length;
                    this.turn = 0;
                    this.bot = this.match % 2;
                    this.tiles = [];
                    this.hands = [8, 8];
                    this.elephant = 6;
                    this.winning = [];
                    this.wait(SLIDE, () => this.play());
                },

                tileAt(column, row) {
                    return this.tiles.find((tile) => ! tile.is_gone && tile.column === column && tile.row === row);
                },

                slide() {
                    const [space, direction] = matches[this.match].turns[this.turn];
                    const [step_x, step_y] = STEPS[direction];
                    const column = (space - 1) % 4;
                    const row = Math.floor((space - 1) / 4);

                    // the tiles that touch each other, starting from where the new one comes in
                    const pushed = [];
                    for (let i = 0; i < 4; i++) {
                        const tile = this.tileAt(column + step_x * i, row + step_y * i);
                        if (! tile) break;
                        pushed.push(tile);
                    }

                    pushed.forEach((tile) => {
                        tile.column += step_x;
                        tile.row += step_y;
                    });

                    if (pushed.length === 4) {
                        pushed[3].is_gone = true;
                        this.hands[pushed[3].bot]++;
                        const id = pushed[3].id;
                        setTimeout(() => this.tiles = this.tiles.filter((tile) => tile.id !== id), 700);
                    }

                    this.tiles.push({ id: this.next_id++, bot: this.bot, column, row, from: [-step_x * 100, -step_y * 100], is_gone: false });
                    this.hands[this.bot]--;

                    this.winning = victories[this.shape].find((spaces) => spaces.every(
                        (space) => this.tileAt((space - 1) % 4, Math.floor((space - 1) / 4))?.bot === this.bot
                    )) ?? [];
                },

                moveElephant() {
                    if (this.winning.length) return;

                    this.elephant = matches[this.match].turns[this.turn][2];
                    this.turn++;
                    this.bot = 1 - this.bot;
                },

                isWinning(tile) {
                    return this.winning.includes(tile.row * 4 + tile.column + 1);
                },

                place(column, row) {
                    return `transform: translate(${column * 100}%, ${row * 100}%);`;
                },
            };
        };
    </script>
@endonce

<div
    {{ $attributes->class(['bg-white p-3 text-zinc-900' => ! $boardOnly]) }}
    x-data="elephantBotMatch({{ Js::from($matches) }}, {{ Js::from($victories) }})"
    aria-hidden="true"
    data-elephant-bot-match
>
    @unless ($boardOnly)
        <div class="flex h-7 items-center justify-center gap-2 mb-2">
            <span class="text-[10px] font-semibold text-zinc-500 uppercase tracking-wide">Target shape</span>
            <div class="grid gap-px" :class="shape === 'line' ? 'grid-cols-4' : 'grid-cols-2'">
                @for ($i = 0; $i < 4; $i++)
                    <div class="w-2.5 h-2.5 rounded-sm bg-zinc-800"></div>
                @endfor
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2 mb-3">
            @foreach (['Hiron' => '#FF6857', 'Ivan' => '#007393'] as $name => $color)
                <div
                    class="flex items-center gap-1.5 rounded-lg bg-slate-100 p-1.5 ring-2 transition-shadow"
                    :class="winner === {{ $loop->index }} ? 'ring-yellow-400' : (bot === {{ $loop->index }} ? 'ring-slate-400' : 'ring-transparent')"
                >
                    <span
                        class="inline-flex w-5 h-5 shrink-0 items-center justify-center rounded text-xs font-bold text-white"
                        style="background-color: {{ $color }};"
                        x-text="hands[{{ $loop->index }}]"
                    >8</span>
                    <span class="text-xs font-medium truncate">{{ $name }}</span>
                </div>
            @endforeach
        </div>
    @endunless

    <div @class(['@container relative aspect-square overflow-hidden', 'mx-4' => ! $boardOnly])>
        <div class="grid h-full grid-cols-4 grid-rows-4">
            @for ($i = 0; $i < 16; $i++)
                <div class="p-1"><div @class(['h-full rounded-[3.5cqw]', $boardOnly ? 'bg-white/15' : 'bg-zinc-100'])></div></div>
            @endfor
        </div>

        <template x-for="tile in tiles" :key="tile.id">
            <div
                class="absolute left-0 top-0 h-1/4 w-1/4 transition-all duration-700 ease-in-out"
                :class="{ 'opacity-0': tile.is_gone }"
                :style="place(tile.column, tile.row)"
            >
                <div class="bot-match-tile h-full p-1" :style="`--enter-x: ${tile.from[0]}%; --enter-y: ${tile.from[1]}%;`">
                    <div
                        class="h-full rounded-[3.5cqw]"
                        :class="{ 'ring-4 ring-inset ring-yellow-400': isWinning(tile) }"
                        :style="`background-color: ${tile.bot === 0 ? '#FF6857' : '#007393'};`"
                    ></div>
                </div>
            </div>
        </template>

        {{-- starts in its place, so that it doesn't slide there when the page loads --}}
        <div
            class="absolute left-0 top-0 flex h-1/4 w-1/4 items-center justify-center text-[13cqw] leading-none transition-transform duration-700 ease-in-out"
            style="transform: translate(100%, 100%);"
            :style="place((elephant - 1) % 4, Math.floor((elephant - 1) / 4))"
        >🐘</div>
    </div>

    @unless ($boardOnly)
        <div class="mt-2 h-5 text-center text-xs font-medium text-zinc-600">
            <span x-text="winner === null ? `${['Hiron', 'Ivan'][bot]} is thinking…` : ''"></span>
        </div>
    @endunless
</div>
