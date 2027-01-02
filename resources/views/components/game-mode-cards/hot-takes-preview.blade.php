@props(['large' => false])

@once
    <script>
        // The mini tier list preview keeps re-ranking itself: every beat two
        // rows trade places, the snack chips gliding between tiers.
        window.hotTakesPreview = function (rowPitch) {
            return {
                items: [
                    { id: 1, label: 'Hot Cheetos', row: 0 },
                    { id: 2, label: 'Trail mix', row: 1 },
                    { id: 3, label: 'Sour gummies', row: 2 },
                    { id: 4, label: 'Apple slices', row: 3 },
                    { id: 5, label: 'Rice cake', row: 4 },
                ],
                timer: null,

                init() {
                    if (! window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        this.timer = setInterval(() => this.swapTwo(), 1500);
                    }
                },

                swapTwo() {
                    const a = Math.floor(Math.random() * this.items.length);
                    let b = Math.floor(Math.random() * this.items.length);
                    if (a === b) b = (b + 1) % this.items.length;
                    const rowA = this.items[a].row;
                    this.items[a].row = this.items[b].row;
                    this.items[b].row = rowA;
                },

                styleFor(item) {
                    return `transform: translateY(${item.row * rowPitch}px);`;
                },
            };
        };
    </script>
@endonce

@php
    // row height + gap, px
    $row_pitch = $large ? 46 : 22;
@endphp

{{-- Mini tier list: fixed tier letters, snack chips that keep trading places --}}
<div
    {{ $attributes->class(['rounded-lg bg-gradient-to-b from-green-200 via-yellow-100 to-red-100', $large ? 'p-3' : 'p-1.5']) }}
    x-data="hotTakesPreview({{ $row_pitch }})"
>
    <div class="relative" style="height: {{ $row_pitch * 5 - ($large ? 8 : 4) }}px;">
        @foreach (['A', 'B', 'C', 'D', 'F'] as $index => $letter)
            <span
                @class([
                    'absolute left-0 inline-flex items-center justify-center rounded font-bold bg-zinc-800 text-white',
                    $large ? 'w-6 h-6 text-xs' : 'w-3.5 h-3.5 text-[7px]',
                ])
                style="top: {{ $index * $row_pitch + ($large ? 7 : 3) }}px;"
            >{{ $letter }}</span>
        @endforeach

        <template x-for="item in items" :key="item.id">
            <div
                @class([
                    'absolute right-0 top-0 flex items-center rounded transition-transform duration-500 ease-in-out',
                    $large ? 'left-8 h-[38px] px-3 bg-white shadow-sm' : 'left-5 h-5 px-1.5 bg-white/70',
                ])
                :style="styleFor(item)"
            >
                <span class="{{ $large ? 'text-sm' : 'text-[9px]' }} font-medium text-zinc-800 truncate" x-text="item.label"></span>
            </div>
        </template>
    </div>
</div>
