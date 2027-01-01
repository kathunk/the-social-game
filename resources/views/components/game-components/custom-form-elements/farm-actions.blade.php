@props(['element'])

@php
    $space = $element['player_space'];
    $news = $element['news'];
    $actions_key = \App\Modifiers\Farm\FarmActions::key();
    $others = collect($element['space_players'])->where('is_viewer', false);
@endphp

<div
    class="farm -mt-4 sm:mt-0"
    data-farm-wide
    x-data="{
        pickpocket(id) {
            this.$wire.set('round_properties.{{ $actions_key }}.pickpocket_target_id', id, false);
            this.$wire.callClassAction('pickpocketOpponent', 'modifier', '{{ $actions_key }}');
        },
    }"
>
    <x-game-components.custom-form-elements.farm-styles />

    <div class="farm-stage">
        <div @class(['has-news' => $news])>
            @if ($news)
                <div class="farm-news" role="group" aria-label="{{ $news['speaker'] }}">
                    <div class="font-bold">{{ $news['speaker'] }}</div>
                    "{{ $news['text'] }}"
                    @if ($news['countdown'])
                        <x-game-components.custom-form-elements.farm-countdown :element="$news['countdown']" />
                    @endif
                    @if ($news['offers'])
                        <div class="mt-2 flex flex-wrap gap-2 pb-1">
                            @foreach ($news['offers'] as $offer)
                                <button type="button" class="farm-button is-small" wire:click="callClassAction('{{ $offer['action'] }}', 'challenge', '{{ $news['class_key'] }}')" wire:loading.attr="disabled">{{ $offer['label'] }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <svg class="farm-news-tail" viewBox="0 0 24 16" aria-hidden="true"><path d="M1 0L12 14L23 0" /></svg>
            @endif

            <div class="farm-scene">
                <div class="farm-signs">
                    <div class="farm-sign">You are on {{ \App\Modifiers\Farm\FarmMap::label($space) }} ({{ \App\Support\FormBuilderElements\Farm\FarmFormElements::TYPE_NAMES[$space['type']] }})</div>
                    @if ($element['can_see_history'])
                        <a class="farm-sign" href="{{ route('games.mods', ['game' => $this->player->game, 'modifier' => $this->player->game->modifiers->firstWhere('class_key', \App\Modifiers\Farm\FarmMap::key())]) }}">👣 {{ $news ? 'History' : 'See space history' }}</a>
                    @endif
                </div>

                @include('components.game-components.custom-form-elements.farm-space', [
                    'space' => $space,
                    'players' => $element['space_players'],
                    'can_see_stash' => $element['can_see_stash'],
                ])
            </div>
        </div>
    </div>

    @if ($others->isNotEmpty())
        <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Other players on your space">
            @foreach ($others as $other)
                <div class="farm-person" wire:key="farm-person-{{ $other['id'] }}">
                    <img src="{{ asset("images/farm/medieval-rts/{$other['image']}.png") }}" alt="">
                    <div>
                        <div class="font-bold">{{ $other['name'] }}{{ $other['is_leader'] ? ' 👑' : '' }}</div>
                        <div class="text-xs" style="color: var(--ink-soft)">{{ $other['is_teammate'] ? 'Your team' : $other['team'] }}</div>
                    </div>
                    @if ($other['can_pickpocket'])
                        <button type="button" class="farm-button is-danger is-small ml-1" x-on:click="pickpocket('{{ $other['id'] }}')" wire:loading.attr="disabled">Pickpocket</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
