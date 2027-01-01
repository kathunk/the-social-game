@props(['element'])

<div
    class="farm mt-2"
    wire:key="farm-countdown-{{ $element['label'] }}-{{ $element['moment'] }}"
    x-data="{
        moment: {{ $element['moment'] ?? 'null' }},
        countdown: '',
        interval: null,
        init() {
            if (! this.moment) {
                return;
            }

            this.tick();
            this.interval = setInterval(() => this.tick(), 1000);
        },
        destroy() {
            clearInterval(this.interval);
        },
        tick() {
            const seconds = Math.max(0, Math.ceil((this.moment - Date.now()) / 1000));

            if (seconds === 0) {
                clearInterval(this.interval);
                this.$wire.refreshGame();
            }

            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor(seconds / 60) % 60;

            this.countdown = hours > 0 ? `${hours}h ${minutes}m` : minutes > 0 ? `${minutes}m ${seconds % 60}s` : `${seconds}s`;
        },
    }"
>
    @if ($element['moment'])
        <span class="farm-chip">{{ $element['label'] }} <span x-text="countdown"></span>@if ($element['show_time'] ?? false)
                (<span x-text="new Date(moment).toLocaleString([], { weekday: 'long', hour: 'numeric', minute: '2-digit', second: '2-digit' })"></span>)
            @endif</span>
    @else
        <span class="farm-chip">⏳ {{ $element['never'] }}</span>
    @endif
</div>
