@props(['element'])

@php
    $best = max(1, collect($element['teams'])->max('score'));
@endphp

<div class="farm mt-5">
    <div class="farm-title">Victory points</div>
    <div class="farm-note mb-2">The merchant keeps the books. You can only see this while you're here.</div>
    <ol class="space-y-2">
        @foreach ($element['teams'] as $team)
            <li @class(['rounded-lg px-3 py-2', 'font-bold' => $team['is_yours']]) style="background: linear-gradient(90deg, #f5d98b {{ $team['score'] / $best * 100 }}%, var(--straw) 0)">
                <div class="flex justify-between gap-2"><span>{{ $team['name'] }}{{ $team['is_yours'] ? ' (you)' : '' }}</span><span class="tabular-nums">{{ $team['score'] }}</span></div>
                <div class="farm-note font-normal">{{ $team['players'] }}</div>
            </li>
        @endforeach
    </ol>
</div>
