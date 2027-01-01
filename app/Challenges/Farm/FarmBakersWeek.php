<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;

class FarmBakersWeek extends FarmRound
{
    // round notifications include this name, so it must not hint at the mission
    const NAME = 'Farm round D';

    const DESCRIPTION = 'The merchant only buys flour this round.';

    public static function key(): string
    {
        return 'farm_bakers_week';
    }

    public function mission(): ?string
    {
        return 'The merchant is only buying flour this round.';
    }

    public function merchantPrices(): array
    {
        return ['flour' => FarmActions::POINTS['flour']];
    }
}
