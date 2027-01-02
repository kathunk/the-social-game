@props(['onOrange' => false, 'phoneFirst' => false])

<x-landing.game name="Pecking Order" :pills="['4–12 players', '~30 minutes']" :on-orange="$onOrange" :phone-first="$phoneFirst">
    <x-slot:phone>
        <div class="p-3 bg-white text-zinc-900">
            <div class="text-center mb-3">
                <div class="text-xs font-bold text-zinc-400 uppercase tracking-wide">Round 3 of 11</div>
                <div class="text-sm font-semibold mt-1">Cast your votes</div>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="block text-[10px] font-semibold text-zinc-500 uppercase mb-1">Upvote</label>
                    <div class="border-2 border-green-500 rounded-lg p-2 flex items-center justify-between bg-green-50">
                        <span class="font-semibold text-sm">Mira</span>
                        <span class="text-green-600 text-base">▲</span>
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-semibold text-zinc-500 uppercase mb-1">Downvote</label>
                    <div class="border-2 border-red-500 rounded-lg p-2 flex items-center justify-between bg-red-50">
                        <span class="font-semibold text-sm">Theo</span>
                        <span class="text-red-600 text-base">▼</span>
                    </div>
                </div>

                <button class="w-full mt-2 bg-zinc-900 text-white font-bold py-2 rounded-lg text-xs">
                    Submit votes
                </button>
            </div>

            <div class="mt-4 pt-3 border-t border-zinc-100">
                <div class="text-[10px] font-semibold text-zinc-500 uppercase mb-1">Pecking order</div>
                <div class="space-y-1">
                    <div class="flex justify-between text-xs"><span>1. Sasha</span><span class="text-zinc-400">+12</span></div>
                    <div class="flex justify-between text-xs"><span>2. Mira</span><span class="text-zinc-400">+8</span></div>
                    <div class="flex justify-between text-xs"><span>3. You</span><span class="text-zinc-400">+5</span></div>
                    <div class="flex justify-between text-xs"><span>4. Theo</span><span class="text-zinc-400">−3</span></div>
                </div>
            </div>
        </div>
    </x-slot:phone>

    <p>A popularity contest for the truly devious.</p>
    <p>
        Each round, you upvote and downvote your opponents, but you also predict how
        everyone <em>else</em> will vote. Outsmart the room and you'll quietly accumulate hidden points
        that get revealed at the end.
    </p>

    <div class="space-y-3 pt-2">
        @foreach ([
            ['🩸', 'Blood Oaths', 'A variant where you can secretly ally with one player. Sniff out secret alliances with your one true friend.'],
            ['👑', 'King Maker', 'Resign early to give your points away. Anoint a new king or nuke your opponents. Great for large groups.'],
        ] as [$emoji, $variant, $description])
            <div class="flex items-start gap-3">
                <span class="text-xl leading-none">{{ $emoji }}</span>
                <div>
                    <div class="font-bold text-sm">{{ $variant }}</div>
                    <div class="text-sm opacity-80">{{ $description }}</div>
                </div>
            </div>
        @endforeach
    </div>
</x-landing.game>
