@props(['phoneFirst' => false])

<x-landing.game name="Hot Takes" slug="hot-takes" :pills="['2–10 players', '~15 minutes']" look="hot-takes" :phone-first="$phoneFirst">
    <x-slot:phone>
        <div class="p-3 bg-white">
            <div class="text-center mb-3">
                <div class="text-xs font-bold text-zinc-500 uppercase tracking-wide">Round 2 of 4</div>
                <div class="text-sm font-semibold mt-1 text-zinc-900">Rank Jed's<br />favorite snacks</div>
            </div>
            <x-game-mode-cards.hot-takes-preview large />
        </div>
    </x-slot:phone>

    <p>
        Build your perfect tier list. Then guess how <em>your friends</em> ranked theirs.
        The closer your guess, the more you score.
    </p>
    <p>
        Start arguments about why velvet is an A-tier texture, or why Newsies should not be
        on anyone's top movie list.
    </p>
</x-landing.game>
