<?php

namespace App\Challenges\Farm;

use App\States\GameState;
use Illuminate\Support\Collection;

class FarmAlmsForThePoor extends FarmRound
{
    const NAME = 'Alms for the Poor';

    const DESCRIPTION = 'The merchant takes grain as charity and pays nothing. At the end of the round, 50 points are split among teams by how much they gave.';

    const POINTS = 50;

    public static function key(): string
    {
        return 'farm_alms_for_the_poor';
    }

    public function missionData(Collection $spaces): array
    {
        return ['donations' => []];
    }

    public function mission(): ?string
    {
        return 'The merchant is collecting grain for the poor. He pays nothing for it, and he does not want flour. When this round ends, '.self::POINTS.' points will be split among the teams that gave, by how much each one gave.';
    }

    public function merchantPrices(): array
    {
        return ['grain' => 0];
    }

    public function onGoodsSold(int $team_id, string $good, int $amount): void
    {
        $this->addToTally('donations', $team_id, $amount);
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $donations = collect($this->data('donations'))->intersectByKeys($this->playersByTeam($game_state));

        $donations->each(fn ($amount, $team_id) => $this->awardPoints(
            $team_id,
            intdiv(self::POINTS * $amount, $donations->sum()),
            '🕊️',
            'Gave '.$amount.' grain to the poor.',
        ));
    }
}
