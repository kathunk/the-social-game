<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;
use App\States\GameState;

class FarmBlight extends FarmRound
{
    const NAME = 'The Blight';

    const DESCRIPTION = 'At the end of the round, all grain and flour in players sacks and all unused actions disappear.';

    public static function key(): string
    {
        return 'farm_blight';
    }

    public function mission(): ?string
    {
        return 'A blight is coming. When this round ends, all the grain and flour in your sack will disappear, and you will lose all of your unused actions.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $actions = $game_state->modifiers()->firstWhere('class_key', FarmActions::key());

        $actions->modifier_data = collect($actions->modifier_data)
            ->map(fn ($player_data) => [
                ...FarmActions::settle($player_data, $this->endOfRound($game_state)),
                'actions' => 0,
                'grain' => 0,
                'flour' => 0,
            ])
            ->toArray();
    }
}
