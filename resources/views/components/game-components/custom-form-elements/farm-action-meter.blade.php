@props(['element'])

@php
    $actions = $element['actions']['actions'];
    $actions_per_xp = \App\Modifiers\Farm\FarmSkills::ACTIONS_PER_XP;
@endphp

{{--
    The countdown runs in the browser, so waiting for actions doesn't need the server.
    No action in the farm costs more than 3, so after that a new action can't unlock any more buttons.
--}}
<div
    wire:key="farm-action-meter-{{ $actions }}-{{ $element['next_action_at'] }}"
    x-data="{
        actions: {{ $actions }},
        limit: {{ $element['limit'] }},
        next_action_at: {{ $element['next_action_at'] ?? 'null' }},
        ms_per_action: {{ ($element['seconds_per_action'] ?? 0) * 1000 }},
        countdown: '',
        interval: null,
        init() {
            this.tick();
            this.interval = setInterval(() => this.tick(), 1000);
        },
        destroy() {
            clearInterval(this.interval);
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
    <x-subheading>💪 Actions available: <span x-text="actions">{{ $actions }}</span> / {{ $element['limit'] }}</x-subheading>
    <x-subheading class="text-xs" x-show="next_action_at">Next action in <span x-text="countdown"></span></x-subheading>
    <x-subheading class="text-xs" x-show="actions >= limit">You're full. Spend some actions to start gaining more.</x-subheading>
</div>
<div>
    <x-subheading>⭐ XP to spend: {{ $element['xp']['available'] }}</x-subheading>
    <div class="mt-1 h-1.5 w-40 rounded-full bg-zinc-200 dark:bg-zinc-700">
        <div class="h-1.5 rounded-full bg-yellow-500" style="width: {{ $element['xp']['progress'] / $actions_per_xp * 100 }}%"></div>
    </div>
    <x-subheading class="text-xs">{{ $element['xp']['progress'] }} / {{ $actions_per_xp }} actions spent towards your next XP</x-subheading>
</div>
