<?php

namespace App\Challenges\Farm;

use App\States\GameState;

class FarmFourWinds extends FarmRound
{
    const NAME = 'The Four Winds';

    const DESCRIPTION = 'Each player in a far corner of the map at the end of the round earns their team 10 points divided by the size of the team.';

    const POINTS = 10;

    public static function key(): string
    {
        return 'farm_four_winds';
    }

    public function mission(): ?string
    {
        return 'Every player standing in one of the 4 far corners of the map when this round ends earns points for their team: '.self::POINTS.' divided by the number of players on the team, rounded down.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $spaces = collect($this->mapState($game_state)->modifier_data);
        $columns = [0, $spaces->max('x-index')];
        $rows = [0, $spaces->max('y-index')];

        $this->playersByTeam($game_state)->each(function ($members, $team_id) use ($game_state, $columns, $rows) {
            $in_corners = $members->filter(function ($player) use ($game_state, $columns, $rows) {
                $space = $this->spaceOf($game_state, $player);

                return $space !== null && in_array($space['x-index'], $columns) && in_array($space['y-index'], $rows);
            });

            $points = $in_corners->count() * intdiv(self::POINTS, $members->count());

            if ($points > 0) {
                $this->awardPoints($team_id, $points, '🧭', $in_corners->pluck('name')->implode(', ').' reached the far corners of the map.');
            }
        });
    }
}
