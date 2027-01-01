<?php

namespace App\Challenges\Farm;

class FarmDrought extends FarmRound
{
    const NAME = 'The Drought';

    const DESCRIPTION = 'Players can cross the river without bridges this round, but mills do not work.';

    public static function key(): string
    {
        return 'farm_drought';
    }

    public function mission(): ?string
    {
        return 'The river has dried up. You can walk across it anywhere this round, but mills do not work.';
    }

    public function riverIsDry(): bool
    {
        return true;
    }
}
