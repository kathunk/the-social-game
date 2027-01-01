@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmTeams::key();
@endphp

<div
    class="farm mt-3"
    x-data="{
        adjectives: @js($element['adjectives']),
        nouns: @js($element['nouns']),
        adjective: '',
        noun: '',
        init() {
            this.shuffle();
        },
        shuffle() {
            const any = (words) => words[Math.floor(Math.random() * words.length)];
            this.adjective = any(this.adjectives);
            this.noun = any(this.nouns);
        },
        create() {
            this.$wire.set('round_properties.{{ $class_key }}.adjective', this.adjective, false);
            this.$wire.set('round_properties.{{ $class_key }}.noun', this.noun, false);
            this.$wire.callClassAction('createTeam', 'modifier', '{{ $class_key }}');
        },
    }"
>
    <x-game-components.custom-form-elements.farm-styles />
    <div class="farm-hud flex min-h-24 items-center justify-center rounded-b-xl px-4 py-5 text-center" aria-live="polite">
        <span class="text-2xl leading-tight" style="font-family: var(--font-fredoka-one)">The <span x-text="adjective"></span> <span x-text="noun"></span></span>
    </div>
    <div class="mt-3 grid grid-cols-2 gap-2">
        @foreach (['adjective' => 'Adjective', 'noun' => 'Noun'] as $word => $label)
            <select class="farm-select" x-model="{{ $word }}" aria-label="{{ $label }}">
                <template x-for="option in {{ $word }}s" :key="option"><option :value="option" x-text="option" :selected="option === {{ $word }}"></option></template>
            </select>
        @endforeach
    </div>
    <div class="mt-3 flex gap-2">
        <button type="button" class="farm-button is-plain" x-on:click="shuffle()">🎲 Shuffle</button>
        <button type="button" class="farm-button flex-1" x-on:click="create()" wire:loading.attr="disabled">Create team</button>
    </div>
</div>
