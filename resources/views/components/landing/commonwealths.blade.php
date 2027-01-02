@props(['onOrange' => false])

<x-landing.game name="Commonwealths" :pills="['Up to 100 players', '5 days']" :on-orange="$onOrange">
    <x-slot:phone>
        {{-- Bigger spaces than on the dashboard, to fill the phone. Never make it taller than one space: see the journey. --}}
        <style>
            .landing-journey .journey-scene { --tile: 24rem; height: var(--tile); }
            /* run up behind the notch */
            .landing-journey { margin-top: -18px; }
        </style>
        <x-game-mode-cards.commonwealths-journey class="landing-journey" />
    </x-slot:phone>

    <p>An asynchronous online board game that 100 people can play together.</p>
    <p>Grow grain, build with your team, and watch your back. Alliances can break at any moment.</p>
</x-landing.game>
