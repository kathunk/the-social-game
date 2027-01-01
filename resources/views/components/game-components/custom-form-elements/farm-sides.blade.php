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
    <div class="flex flex-1 flex-wrap items-center justify-between gap-2">
        <span class="text-sm font-bold">{{ $element['label'] }} <span class="farm-cost ml-1 text-white" style="background: var(--leaf)">{{ $element['cost'] }} 💪</span></span>
        <div class="flex flex-wrap gap-2">
            @foreach ($element['sides'] as $side)
                <button type="button" class="farm-button is-plain is-small" wire:key="farm-side-{{ $element['property_name'] }}-{{ $side }}" x-on:click="pick('{{ $side }}')" wire:loading.attr="disabled">
                    {{ $arrows[$side] }} {{ ucfirst($side) }}
                </button>
            @endforeach
        </div>
    </div>
</div>
