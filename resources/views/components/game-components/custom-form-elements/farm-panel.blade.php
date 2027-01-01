@props(['element'])

@php
    $stages = ['seedlings', 'sprouts', 'mature', 'rotted'];
    $stage = array_search($element['stage'], $stages);
    $storage = $element['storage'];
@endphp

<div class="farm farm-panel">
    <div class="farm-portrait">
        <img src="{{ \App\Support\FormBuilderElements\Farm\FarmFormElements::image($element['image']) }}" alt="">
    </div>
    <div class="min-w-0 flex-1 space-y-1">
        <div class="flex flex-wrap items-center gap-x-2">
            <span class="farm-title">{{ $element['title'] }}</span>
            @if ($element['level'])
                <span class="farm-level" role="img" aria-label="Level: {{ $element['level'] }}">
                    @for ($i = 1; $i <= max(3, $element['level']); $i++)<i @class(['is-full' => $i <= $element['level']])></i>@endfor
                </span>
            @endif
            @if ($element['owner'])
                <span class="farm-note"><span class="sr-only">Owner:</span> {{ $element['owner'] }}</span>
            @endif
        </div>
        @if ($element['facts'] || $element['countdown'])
            <div class="flex flex-wrap gap-1.5">
                @foreach ($element['facts'] as $fact)
                    <span class="farm-chip">{{ $fact }}</span>
                @endforeach
                @if ($element['countdown'])
                    <x-game-components.custom-form-elements.farm-countdown :element="$element['countdown']" />
                @endif
            </div>
        @endif
        @if ($element['stage'])
            <div class="farm-stages" role="img" aria-label="Stage: {{ $element['stage'] }}">
                @foreach ($stages as $i => $name)
                    <span @class(['is-past' => $i < $stage, 'is-now' => $i === $stage])>{{ ucfirst($name) }}</span>
                @endforeach
            </div>
        @endif
        @if ($storage)
            <div class="farm-meter">
                <i style="width: {{ $storage['grain'] / $storage['capacity'] * 100 }}%"></i>
                <i style="width: {{ $storage['flour'] / $storage['capacity'] * 100 }}%"></i>
            </div>
            <div class="text-sm">{{ $storage['grain'] }} grain and {{ $storage['flour'] }} flour / {{ $storage['capacity'] }}</div>
        @endif
        @foreach ($element['notes'] as $note)
            <div class="farm-note">{{ $note }}</div>
        @endforeach
    </div>
</div>
