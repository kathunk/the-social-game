<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;

class FarmHarvestFestival extends FarmRound
{
    const NAME = 'The Harvest Festival';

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
