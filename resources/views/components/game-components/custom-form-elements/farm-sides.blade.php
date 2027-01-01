@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmActions::key();
    $arrows = ['north' => '↑', 'east' => '→', 'south' => '↓', 'west' => '←'];
@endphp

<div
    class="farm farm-panel"
    x-data="{
        pick(side) {
            this.$wire.set('round_properties.{{ $class_key }}.{{ $element['property_name'] }}', side, false);
            this.$wire.callClassAction('{{ $element['buttons'][0]['action'] }}', 'modifier', '{{ $class_key }}');
        },
    }"
>
    <div class="farm-portrait"><img src="{{ \App\Support\FormBuilderElements\Farm\FarmFormElements::image($element['image']) }}" alt=""></div>
    <div class="flex-1">
        <span class="farm-title">{{ $element['label'] }}</span>
        <span class="farm-cost ml-1 text-white" style="background: var(--leaf)">{{ $element['cost'] }} 💪</span>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach ($element['sides'] as $side)
                <button type="button" class="farm-button is-plain" wire:key="farm-side-{{ $element['property_name'] }}-{{ $side }}" x-on:click="pick('{{ $side }}')" wire:loading.attr="disabled">
                    {{ $arrows[$side] }} {{ ucfirst($side) }}
                </button>
            @endforeach
        </div>
    </div>
</div>
