@props(['element'])

<div class="farm">
    <x-game-components.custom-form-elements.farm-styles />
    <div class="flex items-center gap-3">
        <div class="farm-portrait"><img src="{{ asset('images/farm/medieval-rts/leader-blue.png') }}" alt=""></div>
        <div class="min-w-0 flex-1">
            <div class="farm-note">Your team</div>
            <div class="farm-title">{{ $element['name'] }}</div>
        </div>
        <button type="button" class="farm-button is-plain" wire:click="callClassAction('seeTeams', 'modifier', '{{ $element['class_key'] }}')" wire:loading.attr="disabled">Manage team</button>
    </div>
    @foreach ($element['notices'] as $notice)
        <div class="mt-2 rounded-lg px-3 py-2 text-sm" style="background: #fdecb8">{{ $notice }}</div>
    @endforeach
</div>
