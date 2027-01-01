@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmActions::key();
    $max = $element['max'];
    // start with whichever good is worth the trip: as much as they can move
    $first = array_key_first($max);
@endphp

<div
    class="farm farm-goods mt-2"
    wire:key="farm-goods-{{ $element['property_name'] }}-{{ json_encode($max) }}"
    role="group"
    aria-label="{{ $element['label'] }}"
    x-data="{
        max: @js($max),
        points: @js((object) $element['points']),
        good: '{{ $first }}',
        amount: {{ $max[$first] }},
        pick(good) {
            this.good = good;
            this.amount = this.max[good];
        },
        go() {
            const choice = {{ $element['grain_per_flour'] ? 'this.amount' : '`${this.amount}-${this.good}`' }};
            this.$wire.set('round_properties.{{ $class_key }}.{{ $element['property_name'] }}', choice, false);
            this.$wire.callClassAction('{{ $element['buttons'][0]['action'] }}', 'modifier', '{{ $class_key }}');
        },
    }"
>
    @if (count($max) > 1)
        <div class="farm-choice">
            @foreach ($max as $good => $most)
                <button type="button" x-on:click="pick('{{ $good }}')" :class="{ 'is-chosen': good === '{{ $good }}' }" :aria-pressed="good === '{{ $good }}'">{{ ucfirst($good) }}</button>
            @endforeach
        </div>
    @else
        <span class="farm-chip">{{ ucfirst($first) }}</span>
    @endif
    <div class="farm-stepper">
        <button type="button" x-on:click="amount--" :disabled="amount <= 1" aria-label="Less">−</button>
        <output x-text="amount">{{ $max[$first] }}</output>
        <button type="button" x-on:click="amount++" :disabled="amount >= max[good]" aria-label="More">+</button>
    </div>
    <button type="button" class="farm-button" x-on:click="go()" wire:loading.attr="disabled">
        <span>{{ $element['verb'] }}@if ($element['cost'] > 0) {{ $element['cost'] }} 💪@endif</span>
        @if ($element['grain_per_flour'])
            <small x-text="`${amount * {{ $element['grain_per_flour'] }}} grain → ${amount} flour`"></small>
        @elseif ($element['points'])
            <small x-text="`+${amount * points[good]} points`"></small>
        @endif
    </button>
</div>
