<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;

class FarmTownHall extends FarmRound
{
    // round notifications include this name, so it must not hint at the mission
    const NAME = 'Farm round A';

    const DESCRIPTION = 'Teams with every member in town at the end of the round gain 5 bonus actions each.';

    public static function key(): string
    {
        return 'farm_town_hall';
    }

    const BONUS_ACTIONS = 5;

    public function mission(): ?string
    {
        return 'If every member of your team is in town when this round ends, each of you gains '.self::BONUS_ACTIONS.' bonus actions, even above the limit.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $map = $game_state->modifiers()->firstWhere('class_key', FarmMap::key());
        $actions = $game_state->modifiers()->firstWhere('class_key', FarmActions::key());

        $player_ids_in_town = collect($map->modifier_data)
            ->where('type', 'town')
            ->flatMap(fn ($space) => $space['player_ids']);

        // a farm time of the next round is the exact end of this one
        $farm_time = $game_state->currentChallenge()->round_number + 1;

        $game_state->player_ids
            ->map(fn ($player_id) => PlayerState::load($player_id))
            ->filter(fn ($player) => $player->status === 'active' && $player->team_id !== null)
            ->groupBy('team_id')
            ->filter(fn ($members) => $members->every(fn ($player) => $player_ids_in_town->contains($player->id)))
            ->flatten()
            ->each(function ($player) use ($actions, $farm_time) {
                $player_data = FarmActions::settle($actions->modifier_data[$player->id], $farm_time);
                $player_data['actions'] += self::BONUS_ACTIONS;

                $actions->modifier_data[$player->id] = $player_data;
            });
    }
}
