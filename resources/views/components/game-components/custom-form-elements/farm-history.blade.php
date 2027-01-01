@props(['element'])

<div class="farm mt-4 space-y-5">
    <x-game-components.custom-form-elements.farm-styles />
    @foreach ($element['rounds'] as $round)
        <section>
            <div class="farm-title mb-2">Round {{ $round['number'] }}</div>
            @if ($round['events'])
                <ol class="farm-timeline">
                    @foreach ($round['events'] as $event)
                        <li><span aria-hidden="true">{{ $event['emoji'] }}</span>{{ $event['message'] }}</li>
                    @endforeach
                </ol>
            @else
                <p class="farm-note">All was quiet here.</p>
            @endif
        </section>
    @endforeach
</div>
