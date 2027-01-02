@props(['element'])

<div wire:key="tier-list-reactions" @if ($element['polls']) wire:poll.3s="refreshGame" @endif>
    @if ($element['reactions'])
        <flux:separator class="my-4" />
        <ul class="flex flex-col gap-2">
            @foreach ($element['reactions'] as $reaction)
                <li class="flex gap-2 text-sm">
                    <span>{{ $reaction['emoji'] }}</span>
                    <span class="break-words min-w-0">{{ $reaction['text'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
