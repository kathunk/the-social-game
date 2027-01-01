@props(['button', 'id' => '', 'on_straw' => false])

<button
    type="button"
    class="farm-button is-small min-h-11 {{ $button['style'] }}"
    @if ($on_straw && $button['style'] === 'is-plain') style="background: #fff" @endif
    x-on:click="press('{{ $button['action'] }}', '{{ $id }}', {{ $button['needs_confirmation'] ? 'true' : 'false' }})"
    wire:loading.attr="disabled"
>
    @if ($button['needs_confirmation'])
        <span x-text="confirming === '{{ $button['action'].$id }}' ? 'Tap again to confirm' : '{{ $button['label'] }}'">{{ $button['label'] }}</span>
    @else
        {{ $button['label'] }}
    @endif
</button>
