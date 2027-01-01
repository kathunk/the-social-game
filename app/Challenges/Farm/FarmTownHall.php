<?php

namespace App\Challenges\Farm;

use App\States\GameState;

class FarmTownHall extends FarmRound
{
    const NAME = 'The Town Hall';

    const DESCRIPTION = 'Teams with every member in town at the end of the round gain 5 bonus actions each.';

    const BONUS_ACTIONS = 5;

    public static function key(): string
    {
        return 'farm_town_hall';
    }

    public function mission(): ?string
    {
        return 'If every member of your team is in town when this round ends, each of you gains '.self::BONUS_ACTIONS.' bonus actions, even above the limit.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $this->playersByTeam($game_state)
            ->filter(fn ($members) => $members->every(
                fn ($player) => ($this->spaceOf($game_state, $player)['type'] ?? null) === 'town',
            ))
            ->flatten()
            ->each(fn ($player) => $this->giveBonusActions($game_state, $player, self::BONUS_ACTIONS));
    }
}
