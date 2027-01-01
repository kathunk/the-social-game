<?php

namespace App\Events\Farm\Concerns;

use App\Challenges\Support\Farm\FarmClock;
use App\States\GameState;

/**
 * Stores when a farm event happened, so that replaying it later gives the same result.
 */
trait HasFarmTime
{
    public ?float $farm_time = null;

    public function validateFarmTime()
    {
        $this->farm_time ??= FarmClock::now($this->state(GameState::class));
    }
}
