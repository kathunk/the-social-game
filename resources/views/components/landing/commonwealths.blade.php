@props(['onOrange' => false])

<x-landing.game name="Commonwealths" :pills="['Up to 100 players', '5 days']" :on-orange="$onOrange">
    <x-slot:phone>
        <style>
            /* run up behind the notch */
            .landing-journey { margin-top: -18px; }
        </style>
        <x-game-mode-cards.commonwealths-journey tall class="landing-journey" />
    </x-slot:phone>

    <p>An asynchronous online board game that 100 people can play together.</p>
    <p>Grow grain, build with your team, and watch your back. Alliances can break at any moment.</p>
</x-landing.game>
