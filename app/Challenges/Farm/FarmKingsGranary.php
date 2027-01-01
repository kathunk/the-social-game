<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use Illuminate\Support\Collection;

class FarmKingsGranary extends FarmRound
{
    const NAME = 'The King\'s Granary';

    const DESCRIPTION = 'The team that controls a silo on a chosen space at the end of the round gets 20 points.';

    const POINTS = 20;

    public static function key(): string
    {
        return 'farm_kings_granary';
    }

    public function missionData(Collection $spaces): array
    {
        $space = $spaces
            ->filter(fn ($space) => $space['silo_status']['level'] === null && FarmMap::allowsSilos($space))
            ->random();

        return ['target_space' => FarmMap::label($space)];
    }

    public function mission(): ?string
    {
        return 'The king wants grain kept at '.$this->data('target_space').'. Whichever team controls a silo there when this round ends gets '.self::POINTS.' points.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $owner_team_id = collect($this->mapState($game_state)->modifier_data)
            ->first(fn ($space) => FarmMap::label($space) === $this->data('target_space'))['silo_status']['owner_team_id'];

        if ($owner_team_id !== null) {
            $this->awardPoints($owner_team_id, self::POINTS, '👑', 'Controlled the silo at '.$this->data('target_space').' for the king.');
        }
    }
}
