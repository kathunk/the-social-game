<?php

namespace App\Challenges\Farm;

class FarmGleaners extends FarmRound
{
    const NAME = 'The Gleaners';

    const DESCRIPTION = 'Anyone can harvest any ripe field this round.';

    public static function key(): string
    {
        return 'farm_gleaners';
    }

    public function mission(): ?string
    {
        return 'Fences are down. This round, anyone can harvest any ripe field, no matter who owns it.';
    }

    public function anyoneCanHarvest(): bool
    {
        return true;
    }
}
