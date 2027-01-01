@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmActions::key();
    $max = $element['max'];
    // start with whichever good is worth the trip: as much as they can move
    $first = array_key_first($max);
@endphp

<div
    class="farm mt-3"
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
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
        <div class="flex items-center gap-2">
            @if (count($max) > 1)
                <div class="farm-choice">
                    @foreach ($max as $good => $most)
                        <button type="button" x-on:click="pick('{{ $good }}')" :class="{ 'is-chosen': good === '{{ $good }}' }" :aria-pressed="good === '{{ $good }}'">{{ ucfirst($good) }}</button>
                    @endforeach
                </div>
            @else
                <span class="farm-chip">{{ ucfirst($first) }}</span>
            @endif
        </div>
        <div class="farm-stepper">
            <button type="button" x-on:click="amount--" :disabled="amount <= 1" aria-label="Less">−</button>
            <output x-text="amount">{{ $max[$first] }}</output>
            <button type="button" x-on:click="amount++" :disabled="amount >= max[good]" aria-label="More">+</button>
        </div>
    </div>
    <button type="button" class="farm-button mt-2 w-full" x-on:click="go()" wire:loading.attr="disabled">
        {{ $element['verb'] }}
        @if ($element['grain_per_flour'])
            <span class="farm-cost" x-text="`${amount * {{ $element['grain_per_flour'] }}} grain → ${amount} flour`"></span>
        @elseif ($element['points'])
            <span class="farm-cost" x-text="`+${amount * points[good]} points`"></span>
        @else
            <span class="farm-cost" x-text="`${amount} ${good}`"></span>
        @endif
        @if ($element['cost'] > 0)
            <span class="farm-cost">{{ $element['cost'] }} 💪</span>
        @endif
    </button>
</div>
