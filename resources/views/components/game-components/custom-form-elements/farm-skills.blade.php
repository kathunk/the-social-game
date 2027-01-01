@props(['element'])

@php
    $class_key = \App\Modifiers\Farm\FarmSkills::key();
    $actions_per_xp = \App\Modifiers\Farm\FarmSkills::ACTIONS_PER_XP;
    $xp = $element['xp'];
@endphp

<div
    class="farm"
    x-data="{
        open: null,
        upgrade(skill) {
            this.$wire.set('round_properties.{{ $class_key }}.{{ $element['property_name'] }}', skill, false);
            // a modifier's own page can't look its buttons up, so it has to be told
            this.$wire.callClassAction('upgradeSkill', 'modifier', '{{ $class_key }}', { elements: @js($element['buttons']) });
        },
    }"
>
    <x-game-components.custom-form-elements.farm-styles />

    <div class="farm-meter mt-2"><i style="width: {{ $xp['progress'] / $actions_per_xp * 100 }}%"></i></div>
    <p class="farm-note mt-1.5">
        {{ $actions_per_xp - $xp['progress'] }} more actions until your next XP. You gain 1 XP for every {{ $actions_per_xp }} actions you spend.
        You can only learn {{ \App\Modifiers\Farm\FarmSkills::MAX_SKILLS }} skills, so choose them well.
    </p>

    <div class="mt-4 space-y-3">
        @foreach ($element['skills'] as $skill)
            <div
                wire:key="farm-skill-{{ $skill['name'] }}"
                class="rounded-xl p-3"
                style="background: var(--straw); {{ $skill['is_locked'] ? 'opacity: .6' : '' }}"
            >
                <div class="flex items-center gap-3">
                    <div class="farm-portrait"><img src="{{ asset("images/farm/medieval-rts/{$skill['image']}.png") }}" alt=""></div>
                    <div class="min-w-0 flex-1">
                        <div class="farm-title">{{ $skill['name'] }}</div>
                        <div class="farm-skill-level" role="img" aria-label="Level {{ $skill['level'] }} of 3">
                            @for ($i = 1; $i <= 3; $i++)<i @class(['is-full' => $i <= $skill['level']])></i>@endfor
                        </div>
                    </div>
                    @if ($skill['is_locked'])
                        <span class="text-sm">🔒 Locked</span>
                    @elseif ($skill['cost'] === null)
                        <span class="text-sm font-bold">🏅 Mastered</span>
                    @else
                        <button type="button" class="farm-button is-small min-h-11 flex-shrink-0" x-on:click="upgrade('{{ $skill['name'] }}')" wire:loading.attr="disabled" @disabled(! $skill['can_upgrade'])>
                            {{ $skill['level'] === 0 ? 'Learn' : 'Upgrade' }} <span class="farm-cost">{{ $skill['cost'] }} XP</span>
                        </button>
                    @endif
                </div>

                @unless ($skill['is_locked'])
                <ol class="mt-3 space-y-1.5 text-sm">
                    @foreach ($skill['levels'] as $level => $perk)
                        @if ($level === max(1, min(3, $skill['level'] + 1)) || $level <= $skill['level'])
                            <li class="flex gap-2">
                                <span class="w-5 flex-shrink-0 text-center font-bold" style="color: {{ $level <= $skill['level'] ? 'var(--leaf)' : 'var(--ink-soft)' }}">{{ $level <= $skill['level'] ? '✓' : $level }}</span>
                                <span @if ($level > $skill['level']) style="color: var(--ink-soft)" @endif>{{ $perk }}</span>
                            </li>
                        @endif
                    @endforeach
                </ol>

                {{-- always shown for the player's own skills, and a tap away for the others --}}
                @if ($skill['level'] === 0)
                    <button type="button" class="mt-2 min-h-9 cursor-pointer text-sm font-bold underline" x-on:click="open = open === '{{ $skill['name'] }}' ? null : '{{ $skill['name'] }}'" :aria-expanded="open === '{{ $skill['name'] }}'">
                        How it works with other skills
                    </button>
                @endif
                <div class="text-sm" @if ($skill['level'] === 0) x-show="open === '{{ $skill['name'] }}'" x-cloak @endif>
                    <p class="mt-2">{{ $skill['about'] }}</p>
                    <div class="mt-3 border-t-2 border-dashed pt-3" style="border-color: var(--straw-dark)">
                        <div class="font-bold">With other skills</div>
                        <p class="farm-note">The other skill can be a teammate's on your space, or your own.</p>
                        <ul class="mt-2 list-disc space-y-2 pl-5">
                            @foreach ($skill['together'] as $together)
                                <li>
                                    When on a space with a <strong>{{ $together['skill'] }}</strong>@if ($together['is_yours']) <span class="font-bold" style="color: var(--leaf)">(that's you!)</span>@endif, {{ $together['perk'] }}.
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                @endunless
            </div>
        @endforeach
    </div>
</div>
