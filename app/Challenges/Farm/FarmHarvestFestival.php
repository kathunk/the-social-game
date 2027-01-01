<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;

class FarmHarvestFestival extends FarmRound
{
    // round notifications include this name, so it must not hint at the mission
    const NAME = 'Farm round B';

    const DESCRIPTION = 'Grain sells for 1 extra point this round.';

    public static function key(): string
    {
        return 'farm_harvest_festival';
    }

    public function mission(): ?string
    {
        return 'The merchant is paying 1 extra point for grain this round.';
    }

    public function merchantPrices(): array
    {
        return [...FarmActions::POINTS, 'grain' => FarmActions::POINTS['grain'] + 1];
    }
}
