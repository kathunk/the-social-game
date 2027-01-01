<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\States\GameState;

class FarmEagleEye extends FarmRound
{
    const NAME = 'Eagle Eye';

    const DESCRIPTION = 'The player who has seen the most spaces by the end of the round earns their team 30 points.';

    const POINTS = 30;

    public static function key(): string
    {
        return 'farm_eagle_eye';
    }

    public function mission(): ?string
    {
        return 'The player who has seen the most of the map when this round ends earns '.self::POINTS.' points for their team. Every space you have visited or scouted since the start of the game counts.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $players = $this->playersByTeam($game_state)->flatten();
        $spaces = $this->mapState($game_state)->modifier_data;
        $skills = $game_state->modifiers()->firstWhere('class_key', FarmSkills::key())->modifier_data;

        // include what they can see right now, in case they leveled up since they got there
        foreach ($players as $player) {
            $spaces = FarmMap::markSeenFrom($spaces, $this->spaceOf($game_state, $player), $player->id, $skills[$player->id]['skills']['Scout']);
        }

        $seen = $players->mapWithKeys(fn ($player) => [
            $player->id => collect($spaces)->filter(fn ($space) => in_array($player->id, $space['seen_by_player_ids']))->count(),
        ]);

        $players
            ->filter(fn ($player) => $seen[$player->id] > 0 && $seen[$player->id] === $seen->max())
            ->unique('team_id')
            ->each(fn ($player) => $this->awardPoints($player->team_id, self::POINTS, '🦅', $player->name.' has seen '.$seen[$player->id].' spaces, the most of anyone.'));
    }
}
