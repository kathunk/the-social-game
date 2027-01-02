<?php

namespace App\Challenges\Support\TierList;

use App\Modifiers\TierList\TierListModifier;
use Illuminate\Support\Collection;

trait WaitsForEveryone
{
    public function modifier()
    {
        return $this->challenge->game->modifiers->firstWhere('class_key', TierListModifier::key());
    }

    /**
     * Everyone the game still waits for. Players who were removed or left don't count.
     */
    protected function activePlayers(): Collection
    {
        return $this->challenge->game->players()->where('status', 'active')->get();
    }

    protected function everyoneIsIn(string $list): bool
    {
        $players = $this->activePlayers();
        $challenge = $this->challenge->fresh();

        return $challenge->status === 'active'
            && $players->isNotEmpty()
            && $players->whereNotIn('id', $challenge->challenge_data[$list])->isEmpty();
    }

    /**
     * Removing the last player everyone was waiting on leaves nobody to move the game along, so check now and then.
     */
    public function resolveMidRoundEvents(): void
    {
        $this->moveOnIfEveryoneIsDone();
    }

    abstract protected function moveOnIfEveryoneIsDone(): void;
}
