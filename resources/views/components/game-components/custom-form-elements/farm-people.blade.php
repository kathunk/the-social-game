@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmTeams::key();
    $property = $element['property_name'] ?? null;
@endphp

<div
    class="farm mt-4 border-t-2 border-dashed pt-4"
    style="border-color: var(--straw-dark)"
    wire:key="farm-people-{{ $element['title'] }}"
    x-data="{
        confirming: null,
        press(action, id, needs_confirmation) {
            if (needs_confirmation && this.confirming !== action + id) {
                this.confirming = action + id;

                return;
            }

            this.confirming = null;
            @if ($property)
                this.$wire.set('round_properties.{{ $class_key }}.{{ $property }}', id, false);
            @endif
            this.$wire.callClassAction(action, 'modifier', '{{ $class_key }}');
        },
    }"
    x-on:click.outside="confirming = null"
>
    <x-game-components.custom-form-elements.farm-styles />

    @once
        @error('action_error')
            <p class="mb-3 rounded-lg px-3 py-2 text-sm text-white" style="background: var(--brick)" role="alert">{{ $message }}</p>
        @enderror
    @endonce

    <div class="farm-title">{{ $element['title'] }}</div>
    @foreach ($element['notes'] as $note)
        <p class="farm-note mt-1">{{ $note }}</p>
    @endforeach

    @if ($element['people'])
        <ul class="mt-3 space-y-2">
            @foreach ($element['people'] as $person)
                <li wire:key="farm-people-{{ $person['id'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl p-2.5" style="background: var(--straw)">
                    <img src="{{ asset("images/farm/medieval-rts/{$person['image']}.png") }}" alt="" class="h-9 w-auto">
                    <div class="min-w-28 flex-1">
                        <div class="font-bold leading-tight">{{ $person['name'] }}</div>
                        @if ($person['note'])
                            <div class="farm-note">{{ $person['note'] }}</div>
                        @endif
                    </div>
                    @if ($person['buttons'])
                        <div class="flex gap-2">
                            @foreach ($person['buttons'] as $button)
                                <x-game-components.custom-form-elements.farm-people-button :button="$button" :id="$person['id']" :on_straw="true" />
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($element['buttons'])
        <div class="mt-3 flex gap-2">
            @foreach ($element['buttons'] as $button)
                <x-game-components.custom-form-elements.farm-people-button :button="$button" />
            @endforeach
        </div>
    @endif
</div>
