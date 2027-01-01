<?php

namespace App\Challenges\Farm;

class FarmDayOfRest extends FarmRound
{
    // round notifications include this name, so it must not hint at the mission
    const NAME = 'Farm round C';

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
