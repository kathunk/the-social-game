<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\States\GameState;

class FarmFlood extends FarmRound
{
    const NAME = 'The Flood';

    const DESCRIPTION = 'At the end of the round, every bridge outside of town is destroyed.';

    public static function key(): string
    {
        return 'farm_flood';
    }

    public function mission(): ?string
    {
        return 'A flood is coming. When this round ends, every bridge outside of town will be washed away.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $spaces = $this->mapState($game_state)->modifier_data;

        $this->updateSpaces($game_state, function ($space) use ($game_state, $spaces) {
            foreach (FarmMap::smashableSides($space, $spaces) as $side) {
                $space['bridge_sides'] = array_values(array_diff($space['bridge_sides'], [$side]));
                $space = $this->withHistory($game_state, $space, '🌊', 'A flood washed away the '.$side.' bridge.');
            }

            return $space;
        });
    }
}
