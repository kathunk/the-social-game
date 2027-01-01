@props(['hud'])

@php
    $actions_per_xp = \App\Modifiers\Farm\FarmSkills::ACTIONS_PER_XP;
    $carried = $hud['grain'] + $hud['flour'];
@endphp

{{--
    The countdown runs in the browser, so waiting for actions doesn't need the server.
    No action in the farm costs more than 3, so after that a new action can't unlock any more buttons.
--}}
<div
    wire:key="farm-hud-{{ $hud['actions'] }}-{{ $hud['next_action_at'] }}-{{ $hud['grain'] }}-{{ $hud['flour'] }}-{{ $hud['xp']['available'] }}-{{ $hud['xp']['progress'] }}"
    class="farm-hud p-3"
    x-data="{
        actions: {{ $hud['actions'] }},
        limit: {{ $hud['limit'] }},
        next_action_at: {{ $hud['next_action_at'] ?? 'null' }},
        ms_per_action: {{ ($hud['seconds_per_action'] ?? 0) * 1000 }},
        countdown: '',
        interval: null,
        show_help: false,
        gained: { grain: 0, flour: 0, xp: 0 },
        earned_from: Infinity,
        init() {
            this.celebrate({ grain: {{ $hud['grain'] }}, flour: {{ $hud['flour'] }}, xp: {{ $hud['xp']['available'] }}, progress: {{ $hud['xp']['progress'] }} });
            this.tick();
            this.interval = setInterval(() => this.tick(), 1000);
        },
        destroy() {
            clearInterval(this.interval);
        },
        {{-- floats a +5 over whatever just went up, and lights up new progress to the next XP --}}
        celebrate(now) {
            const before = window.farm_hud_before ?? now;
            window.farm_hud_before = now;
            Object.keys(this.gained).forEach((thing) => this.gained[thing] = Math.max(0, now[thing] - before[thing]));
            this.earned_from = now.progress < before.progress ? 0 : before.progress;
        },
        tick() {
            let unlocked_something = false;

            while (this.next_action_at && Date.now() >= this.next_action_at) {
                this.actions++;
                this.next_action_at = this.actions < this.limit ? this.next_action_at + this.ms_per_action : null;
                unlocked_something = unlocked_something || this.actions <= 3;
            }

            if (unlocked_something) {
                this.$wire.refreshGame();
            }

            this.countdown = this.next_action_at ? this.format(Math.ceil((this.next_action_at - Date.now()) / 1000)) : '';
        },
        format(seconds) {
            const pad = (number) => number.toString().padStart(2, '0');
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor(seconds / 60) % 60;

            return hours > 0 ? `${hours}:${pad(minutes)}:${pad(seconds % 60)}` : `${minutes}:${pad(seconds % 60)}`;
        },
    }"
>
    {{-- The two meters line up, because spending from the first one fills the second --}}
    <div class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-2">
        <button type="button" class="col-span-2 cursor-pointer text-left" x-on:click="show_help = ! show_help" :aria-expanded="show_help" aria-label="Actions available: {{ $hud['actions'] }} / {{ $hud['limit'] }}">
            <span class="flex items-baseline justify-between gap-2">
                <strong>💪 <span x-text="actions">{{ $hud['actions'] }}</span><span class="text-sm font-medium"> / {{ $hud['limit'] }} actions</span></strong>
                <small>
                    <span x-show="next_action_at">Next action in <span x-text="countdown"></span></span>
                    <span x-show="actions >= limit" x-cloak>Full. Spend some!</span>
                </small>
            </span>
            <span class="farm-pips mt-1">
                @for ($i = 0; $i < $hud['limit']; $i++)
                    <i :class="{ 'is-full': actions > {{ $i }} }" @class(['is-full' => $hud['actions'] > $i])></i>
                @endfor
            </span>
        </button>

        <div class="relative" role="group" aria-label="XP to spend: {{ $hud['xp']['available'] }}. {{ $hud['xp']['progress'] }} / {{ $actions_per_xp }} actions spent towards your next XP.">
            <span class="flex items-baseline justify-between gap-2">
                <strong>⭐ {{ $hud['xp']['available'] }} XP</strong>
                <small class="whitespace-nowrap">Next XP in {{ $actions_per_xp - $hud['xp']['progress'] }} {{ str('action')->plural($actions_per_xp - $hud['xp']['progress']) }}</small>
            </span>
            <span class="farm-pips is-xp mt-1">
                @for ($i = 0; $i < $actions_per_xp; $i++)
                    <i :class="{ 'is-new': {{ $i }} >= earned_from && {{ $i }} < {{ $hud['xp']['progress'] }} }" @class(['is-full' => $hud['xp']['progress'] > $i])></i>
                @endfor
            </span>
            <template x-if="gained.xp > 0"><span class="farm-gain" x-text="`+${gained.xp} XP`"></span></template>
        </div>
        <a href="{{ $hud['skills_url'] }}" class="farm-button is-plain is-small">{{ $hud['xp']['available'] > 0 ? 'Spend XP' : 'Skills' }}</a>
    </div>

    <div class="relative mt-2 flex items-baseline justify-between gap-3" role="group" aria-label="Grain sack: {{ $hud['grain'] }} grain, {{ $hud['flour'] }} flour / {{ $hud['capacity'] }}">
        <span>
            <strong>🌾 {{ $hud['grain'] }}</strong><span class="text-sm"> grain</span>
            <strong class="ml-2">{{ $hud['flour'] }}</strong><span class="text-sm"> flour</span>
        </span>
        <small>{{ $carried >= $hud['capacity'] ? 'Your sack is full' : 'Sack holds '.$carried.' of '.$hud['capacity'] }}</small>
        <template x-if="gained.grain + gained.flour > 0"><span class="farm-gain" x-text="`+${gained.grain + gained.flour}`"></span></template>
    </div>

    <div x-show="show_help" x-cloak class="mt-2 border-t border-white/20 pt-2 text-xs">
        You gain {{ $hud['per_round'] }} actions over the course of each round, and can hold up to {{ $hud['limit'] }} at a time.
        Every {{ $actions_per_xp }} actions you spend earn you 1 XP for your skills.
    </div>
</div>
