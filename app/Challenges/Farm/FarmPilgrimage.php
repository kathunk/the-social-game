<?php

namespace App\Challenges\Farm;

use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Illuminate\Support\Collection;

class FarmPilgrimage extends FarmRound
{
    const NAME = 'The Pilgrimage';

    const DESCRIPTION = 'Players on a chosen space at the end of the round start the next one with 5 bonus actions.';

    const BONUS_ACTIONS = 5;

    public static function key(): string
    {
        return 'farm_pilgrimage';
    }

    public function missionData(Collection $spaces): array
    {
        return ['target_space' => FarmMap::label($spaces->reject(fn ($space) => $space['type'] === 'town')->random())];
    }

    public function mission(): ?string
    {
        return 'Make a pilgrimage to '.$this->data('target_space').'. Every player who is there when this round ends starts the next one with '.self::BONUS_ACTIONS.' bonus actions, even above the limit.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $this->playersByTeam($game_state)->flatten()
            ->filter(fn ($player) => $this->isOn($game_state, $player, $this->data('target_space')))
            ->each(fn ($player) => $this->giveBonusActions($game_state, $player, self::BONUS_ACTIONS));
    }

    protected function isOn(GameState $game, PlayerState $player, string $label): bool
    {
        $space = $this->spaceOf($game, $player);

        return $space !== null && FarmMap::label($space) === $label;
    }
}
