<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;

class FarmBakersWeek extends FarmRound
{
    const NAME = 'The Bakers Feast';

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
