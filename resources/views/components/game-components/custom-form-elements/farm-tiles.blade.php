@props(['element'])

<div class="farm farm-tiles mt-3">
    @foreach ($element['buttons'] as $tile)
        <button
            type="button"
            class="farm-tile"
            wire:key="farm-tile-{{ $tile['action'] }}"
            wire:click="callClassAction('{{ $tile['action'] }}', '{{ $element['class_type'] }}', '{{ $element['class_key'] }}')"
            wire:loading.attr="disabled"
        >
            <img src="{{ \App\Support\FormBuilderElements\Farm\FarmFormElements::image($tile['image']) }}" alt="">
            {{ $tile['label'] }}
            @if ($tile['cost'] !== null)
                <span class="farm-cost">{{ $tile['cost'] === 0 ? 'free' : $tile['cost'].' 💪' }}</span>
            @endif
        </button>
    @endforeach
    @foreach ($element['locked'] as $tile)
        <div class="farm-tile is-locked" wire:key="farm-tile-locked-{{ $tile['label'] }}">
            <img src="{{ \App\Support\FormBuilderElements\Farm\FarmFormElements::image($tile['image']) }}" alt="">
            {{ $tile['label'] }}
            <span class="text-xs font-medium">{{ $tile['needs'] }}</span>
        </div>
    @endforeach
</div>
