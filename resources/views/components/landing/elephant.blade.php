@props(['onOrange' => false, 'phoneFirst' => false])

<x-landing.game name="Elephant in the Room" slug="elephant" :pills="['1–2 players', '~3 minutes']" :on-orange="$onOrange" :phone-first="$phoneFirst">
    <x-slot:phone>
        <x-landing.elephant-bot-match />
    </x-slot:phone>

    <p>Slide tiles, block with the elephant, and be the first to make your shape.</p>
    <p>Play against a friend, or test your skills against the bot.</p>
</x-landing.game>
