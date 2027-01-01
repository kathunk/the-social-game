<?php

namespace App\Challenges\Farm;

use App\States\GameState;

class FarmTaxDay extends FarmRound
{
    const NAME = 'Tax Day';

    const DESCRIPTION = 'At the end of the round, every silo loses half of what is in it.';

    public static function key(): string
    {
        return 'farm_tax_day';
    }

    public function mission(): ?string
    {
        return 'The tax collector is coming. When this round ends, every silo will lose half of its grain and half of its flour.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $this->updateSpaces($game_state, function ($space) use ($game_state) {
            $grain = intdiv($space['silo_status']['amount'], 2);
            $flour = intdiv($space['silo_status']['flour'], 2);

            if ($grain + $flour === 0) {
                return $space;
            }

            $space['silo_status']['amount'] -= $grain;
            $space['silo_status']['flour'] -= $flour;

            return $this->withHistory($game_state, $space, '💰', 'The tax collector took '.$grain.' grain and '.$flour.' flour from the silo.');
        });
    }
}
