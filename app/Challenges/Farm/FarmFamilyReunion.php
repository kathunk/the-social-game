<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\States\GameState;

class FarmFamilyReunion extends FarmRound
{
    const NAME = 'The Family Reunion';

    const DESCRIPTION = 'Teams with every player on the same space at the end of the round get 10 points.';

    const POINTS = 10;

    public static function key(): string
    {
        return 'farm_family_reunion';
    }

    public function mission(): ?string
    {
        return 'If every player on your team is on the same space when this round ends, your team gets '.self::POINTS.' points.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $this->playersByTeam($game_state)
            ->filter(function ($members) use ($game_state) {
                $spaces = $members->map(fn ($player) => $this->spaceOf($game_state, $player));

                return ! $spaces->contains(null) && $spaces->map(fn ($space) => FarmMap::label($space))->unique()->count() === 1;
            })
            ->keys()
            ->each(fn ($team_id) => $this->awardPoints($team_id, self::POINTS, '🫂', 'The whole team was together.'));
    }
}
