<?php

namespace App\Challenges\Farm;

class FarmNightSchool extends FarmRound
{
    const NAME = 'Night School';

    const DESCRIPTION = 'The professor resets skills for free this round.';

    public static function key(): string
    {
        return 'farm_night_school';
    }

    public function mission(): ?string
    {
        return 'The academy is open to everyone. This round, the professor in town will reset your skills for free, and you can spend your XP again.';
    }

    public function skillResetCost(): int
    {
        return 0;
    }
}
