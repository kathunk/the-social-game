<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;

class FarmRumblingMountain extends FarmRound
{
    const NAME = 'The Rumbling Mountain';

    const DESCRIPTION = 'The crier says exactly when the volcano will erupt next.';

    public static function key(): string
    {
        return 'farm_rumbling_mountain';
    }

    public function mission(): ?string
    {
        return $this->nextEruption() === null
            ? 'I have been up the volcano, and it has gone to sleep. It will not erupt again.'
            : 'I have been up the volcano, and I know exactly when it will erupt next.';
    }

    public function newsMoment(): ?array
    {
        return $this->nextEruption() === null ? null : ['label' => '🌋 Erupts in', 'moment' => $this->nextEruption()];
    }

    protected function nextEruption(): ?float
    {
        return $this->challenge->game->modifiers->firstWhere('class_key', FarmMap::key())->handler()->nextEruptionAt();
    }
}
