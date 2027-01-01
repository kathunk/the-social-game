<?php

namespace App\Events\Farm;

use App\Events\Farm\Concerns\HasFarmTime;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

class PlayerGroundGrainInFarm extends Event
{
    use HasActivePlayer, HasFarmTime, HasGame, HasModifier, HasTeam;

    public int $x_index;

    public int $y_index;

    public int $flour_amount;

    public function validate()
    {
        $game = $this->state(GameState::class);

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());

        // Player is in correct space
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $player_space = collect($map_state->modifier_data)
            ->firstWhere(fn ($space) => in_array($this->player_id, $space['player_ids']));

        $this->assert(
            $player_space !== null,
            'Player is not currently on any space',
        );

        $this->assert(
            $player_space['x-index'] === $this->x_index && $player_space['y-index'] === $this->y_index,
            'Player is not on the specified space',
        );

        $this->assert(
            $player_space['mill_exists'],
            'There is no mill in this space',
        );

        $this->assert(
            ! $game->currentChallenge()->handler()->riverIsDry(),
            'The mill is not working, because the river is dry',
        );

        $this->assert(
            $this->flour_amount > 0,
            'Must grind at least 1 flour',
        );

        $this->assert(
            $actions_state->modifier_data[$this->player_id]['grain'] >= $this->flour_amount * FarmActions::GRAIN_PER_FLOUR,
            'Player does not have enough grain to grind',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '⚙️',
                    'message' => $this->state(PlayerState::class)->name.' ground '.$this->flour_amount.' flour at the mill',
                ];
            }

            return $space;
        })->toArray();

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $actions_state->modifier_data = collect($actions_state->modifier_data)
            ->map(function ($data, $player_id) {
                if ($player_id !== $this->player_id) {
                    return $data;
                }

                $data['grain'] -= $this->flour_amount * FarmActions::GRAIN_PER_FLOUR;
                $data['flour'] += $this->flour_amount;

                return $data;
            })->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }
}
