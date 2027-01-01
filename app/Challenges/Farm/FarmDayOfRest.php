<?php

namespace App\Challenges\Farm;

class FarmDayOfRest extends FarmRound
{
    const NAME = 'The Day of Rest';

    const DESCRIPTION = 'The merchant is closed this round.';

    public static function key(): string
    {
        return 'farm_day_of_rest';
    }

    public function mission(): ?string
    {
        return 'The merchant is closed this round.';
    }

    public function merchantPrices(): array
    {
        return [];
    }
}
