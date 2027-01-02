@props(['element'])

{{-- Broadcasting every submission would clear what others are still typing, so only the people waiting refresh --}}
<div wire:key="tier-list-waiting-on" wire:poll.3s="refreshGame">
    <x-forms.subheading class="text-black">Waiting on {{ $element['names'] }}...</x-forms.subheading>
</div>
