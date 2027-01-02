@props(['phoneFirst' => false])

<x-landing.game name="Commonwealths" slug="commonwealths" :pills="['Up to 100 players', '5 days']" look="commonwealths" :phone-first="$phoneFirst">
    <x-slot:phone>
        <style>
            /* run up behind the notch */
            .landing-journey { margin-top: -18px; }
        </style>
        <x-game-mode-cards.commonwealths-journey tall class="landing-journey" />
    </x-slot:phone>

    <p>An asynchronous online board game that 100 people can play together.</p>
    <p>Build an empire. Specialize your skills. Coordinate, betray, and steal.</p>
</x-landing.game>
