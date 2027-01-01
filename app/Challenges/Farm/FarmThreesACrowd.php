<?php

namespace App\Challenges\Farm;

use App\States\GameState;

class FarmThreesACrowd extends FarmRound
{
    const NAME = 'Three Is a Crowd';

    const DESCRIPTION = 'Nobody in town at the end of the round: each team gets 5 points. 1 or 2 teams in town: they get 20 each. 3 or more: they lose 10 each.';

    const POINTS_IF_EMPTY = 5;

    const POINTS_IF_QUIET = 20;

    const POINTS_IF_CROWDED = -10;

    public static function key(): string
    {
        return 'farm_threes_a_crowd';
    }

    public function mission(): ?string
    {
        return 'If town is empty when this round ends, every team gets '.self::POINTS_IF_EMPTY.' points. If only 1 or 2 teams have a player in town, each of them gets '.self::POINTS_IF_QUIET.' points. If 3 or more teams do, each of them loses '.abs(self::POINTS_IF_CROWDED).' points.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $teams = $this->playersByTeam($game_state);
        $in_town = $teams->filter(fn ($members) => $members->contains(
            fn ($player) => ($this->spaceOf($game_state, $player)['type'] ?? null) === 'town',
        ));

        [$winners, $points, $description] = match (true) {
            $in_town->isEmpty() => [$teams, self::POINTS_IF_EMPTY, 'Everyone stayed out of town.'],
            $in_town->count() <= 2 => [$in_town, self::POINTS_IF_QUIET, 'Had town almost to themselves.'],
            default => [$in_town, self::POINTS_IF_CROWDED, 'Was in town with too many other teams.'],
        };

        $winners->keys()->each(fn ($team_id) => $this->awardPoints($team_id, $points, '🏘️', $description));
    }
}
