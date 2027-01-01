@props(['element'])

<div>
    @php
        $skills_modifier_id = $this->player->game->modifiers->firstWhere('class_key', \App\Modifiers\Farm\FarmSkills::key())->id;
        $teams_modifier_id = $this->player->game->modifiers->firstWhere('class_key', \App\Modifiers\Farm\FarmTeams::key())->id;
        $map_modifier_id = $this->player->game->modifiers->firstWhere('class_key', \App\Modifiers\Farm\FarmMap::key())->id;
    @endphp

    {{-- Space Information --}}
    <div class="mb-4">
        <div class="mt-4 flex justify-between">
            <div class="flex flex-col gap-1">
                <x-subheading>💪 Actions available : {{ $element['actions']['actions'] }} / {{ $element['limit'] }}</x-subheading>
                <x-subheading>🌾 Grain sack: {{ $element['actions']['grain'] }} grain, {{ $element['actions']['flour'] }} flour / {{ $element['actions']['grain_capacity'] }}</x-subheading>
            </div>
            <div class="flex flex-col gap-1">
                <flux:link variant="ghost" class="text-sm" href="{{ route('games.mods', ['game' => $this->player->game, 'modifier' => $skills_modifier_id]) }}">Upgrade skills</flux:link>
                <flux:link variant="ghost" class="text-sm" href="{{ route('games.mods', ['game' => $this->player->game, 'modifier' => $teams_modifier_id]) }}">Manage team</flux:link>
            </div>
        </div>
        @if(collect($element['player_space']['player_ids'])->count() > 1)
            <div class="mt-4"></div>
            <x-heading class="mt-4">Other players on your space:</x-heading>
            <x-subheading>
                <div class="overflow-x-auto text-xs">
                    <flux:table class="w-full">
                        <flux:table.columns>
                            <flux:table.column class="whitespace-normal break-words">Name</flux:table.column>
                            <flux:table.column class="whitespace-normal break-words">Team</flux:table.column>
                            @if(collect($element['pickpocketable_opponents'])->count() > 0)
                                <flux:table.column class="whitespace-normal break-words"></flux:table.column>
                            @endif
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach (collect($element['player_space']['player_ids'])->reject(fn ($id) => $id === $this->player->id) as $id)
                                @php
                                    $other_player = App\Models\Player::find($id);
                                    $team = App\Models\Player::find($id)->team;
                                @endphp
                                <flux:table.row>
                                    <flux:table.cell class="whitespace-normal break-words align-top">
                                        <div class="flex items-start gap-1 flex-wrap">
                                            <span class="break-words text-xs">{{ $other_player->name }}</span>
                                            @if(collect($element['leader_ids'])->contains($id))
                                                <x-icons.crown class="text-yellow-500 w-4 h-4 flex-shrink-0" />
                                            @endif
                                        </div>
                                    </flux:table.cell>
                                        <flux:table.cell class="whitespace-normal break-words align-top">
                                            <div class="flex items-start gap-1 flex-wrap">
                                                <span class="break-words text-xs">{{ $team->name ?? 'No team' }}</span>
                                                @if($other_player->team_id === $this->player->team_id)
                                                    <flux:icon.user-group class="text-green-500 w-4 h-4 flex-shrink-0" />
                                                @endif
                                            </div>
                                        </flux:table.cell>
                                    @if($element['pickpocketable_opponents']->contains($other_player))
                                        <flux:table.cell class="whitespace-normal break-words align-top">
                                            <flux:button
                                                variant="ghost"
                                                size="xs"
                                                class="text-xs"
                                                wire:click="$set('round_properties.{{ \App\Modifiers\Farm\FarmActions::key() }}.pickpocket_target_id', '{{ $other_player->id }}'); $wire.callClassAction('pickpocketOpponent', 'modifier', '{{ \App\Modifiers\Farm\FarmActions::key() }}', null)"
                                            >
                                                Pickpocket
                                            </flux:button>
                                        </flux:table.cell>
                                    @endif
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>
            </x-subheading>
        @endif
    </div>

    <flux:separator />

    <div class="mt-4 mb-2 flex justify-between">
        <x-heading>You are on {{ chr(65 + $element['player_space']['x-index']) }}{{ $element['player_space']['y-index'] + 1 }} ({{ match($element['player_space']['type']) {
            'ash_heap' => 'Ash Heap',
            'desert' => 'Desert',
            'fertile_ashland' => 'Fertile Ashland',
            'grass' => 'Grass',
            'mountain' => 'Mountain',
            'swamp' => 'Swamp',
            'tunnel' => 'Secret Tunnel',
            'town' => 'Town',
            'volcano' => 'Volcano',
        } }})</x-heading>
        @if ($element['can_see_history'])
            <flux:link variant="ghost" class="text-sm" href="{{ route('games.mods', ['game' => $this->player->game, 'modifier' => $map_modifier_id]) }}">See space history</flux:link>
        @endif
    </div>

    @include('components.game-components.custom-form-elements.farm-space', [
        'space' => $element['player_space'],
        'players' => $element['space_players'],
        'can_see_stash' => $element['can_see_stash'],
    ])
</div>