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
    wire:key="farm-hud-{{ $hud['actions'] }}-{{ $hud['next_action_at'] }}-{{ $hud['grain'] }}-{{ $hud['flour'] }}-{{ $hud['xp']['available'] }}"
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
        init() {
            this.celebrate({ grain: {{ $hud['grain'] }}, flour: {{ $hud['flour'] }}, xp: {{ $hud['xp']['available'] }} });
            this.tick();
            this.interval = setInterval(() => this.tick(), 1000);
        },
        destroy() {
            clearInterval(this.interval);
        },
        {{-- floats a +5 over whatever just went up --}}
        celebrate(now) {
            const before = window.farm_hud_before ?? now;
            window.farm_hud_before = now;
            Object.keys(now).forEach((thing) => this.gained[thing] = Math.max(0, now[thing] - before[thing]));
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
    <div class="flex items-start justify-between gap-3">
        <button type="button" class="min-w-0 flex-1 cursor-pointer text-left" x-on:click="show_help = ! show_help" :aria-expanded="show_help" aria-label="Actions available: {{ $hud['actions'] }} / {{ $hud['limit'] }}">
            <span class="flex items-baseline justify-between gap-2">
                <strong>💪 <span x-text="actions">{{ $hud['actions'] }}</span><span class="text-sm font-medium"> / {{ $hud['limit'] }}</span></strong>
                <small>
                    <span x-show="next_action_at">Next action in <span x-text="countdown"></span></span>
                    <span x-show="actions >= limit" x-cloak>Full. Spend some!</span>
                </small>
            </span>
            <span class="farm-pips mt-1.5">
                @for ($i = 0; $i < $hud['limit']; $i++)
                    <i :class="{ 'is-full': actions > {{ $i }} }" @class(['is-full' => $hud['actions'] > $i])></i>
                @endfor
            </span>
        </button>
    </div>

    <div class="mt-2.5 flex items-center justify-between gap-3">
        <div class="relative" role="group" aria-label="Grain sack: {{ $hud['grain'] }} grain, {{ $hud['flour'] }} flour / {{ $hud['capacity'] }}">
            <strong>🌾 {{ $hud['grain'] }}</strong><span class="text-sm"> grain</span>
            <strong class="ml-2">{{ $hud['flour'] }}</strong><span class="text-sm"> flour</span>
            <small>{{ $carried >= $hud['capacity'] ? 'Your sack is full' : 'Sack holds '.$carried.' of '.$hud['capacity'] }}</small>
            <template x-if="gained.grain + gained.flour > 0"><span class="farm-gain" x-text="`+${gained.grain + gained.flour}`"></span></template>
        </div>
        <a href="{{ $hud['skills_url'] }}" class="farm-button is-plain is-small relative" aria-label="XP to spend: {{ $hud['xp']['available'] }}. {{ $hud['xp']['progress'] }} / {{ $actions_per_xp }} actions spent towards your next XP. Upgrade skills">
            <span class="grid h-7 w-7 flex-shrink-0 place-items-center rounded-full" style="background: conic-gradient(#e0a100 {{ $hud['xp']['progress'] / $actions_per_xp * 100 }}%, #dcc79a 0)">
                <span class="grid h-5 w-5 place-items-center rounded-full text-xs" style="background: var(--straw)">⭐</span>
            </span>
            {{ $hud['xp']['available'] }} XP
            <template x-if="gained.xp > 0"><span class="farm-gain" style="color: #a16207" x-text="`+${gained.xp}`"></span></template>
        </a>
    </div>

    <div x-show="show_help" x-cloak class="mt-2 border-t border-white/20 pt-2 text-xs">
        You gain {{ $hud['per_round'] }} actions over the course of each round, and can hold up to {{ $hud['limit'] }} at a time.
        Every {{ $actions_per_xp }} actions you spend earn you 1 XP for your skills.
    </div>
</div>
