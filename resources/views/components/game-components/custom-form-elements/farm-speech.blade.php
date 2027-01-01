@props(['element'])

<div class="farm mt-3 mb-1 flex items-start gap-2.5">
    <x-game-components.custom-form-elements.farm-styles />
    <div class="farm-portrait"><img src="{{ asset("images/farm/medieval-rts/{$element['image']}.png") }}" alt=""></div>
    <div class="farm-bubble">
        <div class="font-bold">{{ $element['speaker'] }}</div>
        {{-- **like this** is bold --}}
        {!! preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', e($element['text'])) !!}
    </div>
</div>
