<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmActions;
use App\States\GameState;
use Illuminate\Support\Collection;

class FarmHonorAmongThieves extends FarmRound
{
    const NAME = 'Honor Among Thieves';

    const DESCRIPTION = 'The team that pickpockets the most goods this round gets 50 points. Flour counts as 2.';

    const POINTS = 50;

    public static function key(): string
    {
        return 'farm_honor_among_thieves';
    }

    public function missionData(Collection $spaces): array
    {
        return ['stolen' => []];
    }

    public function mission(): ?string
    {
        return 'The team that pickpockets the most this round gets '.self::POINTS.' points. Each flour counts as much as '.FarmActions::GRAIN_PER_FLOUR.' grain.';
    }

    public function onPickpocketed(int $team_id, int $grain, int $flour): void
    {
        $this->addToTally('stolen', $team_id, $grain + $flour * FarmActions::GRAIN_PER_FLOUR);
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $stolen = collect($this->data('stolen'))->filter()->intersectByKeys($this->playersByTeam($game_state));

        $stolen
            ->filter(fn ($amount) => $amount === $stolen->max())
            ->keys()
            ->each(fn ($team_id) => $this->awardPoints($team_id, self::POINTS, '🦹', 'Pickpocketed more than anyone else.'));
    }
}
