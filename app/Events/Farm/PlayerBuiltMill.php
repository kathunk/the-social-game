<?php

namespace App\Events\Farm;

use App\Events\Farm\Concerns\SpendsFarmActions;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

class PlayerBuiltMill extends Event
{
    use HasActivePlayer, HasGame, HasModifier, HasTeam, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    protected function actionCost(GameState $game): int
    {
        return 4 - $this->skillLevel($game, 'Builder');
    }

    public function validate()
    {
        $game = $this->state(GameState::class);

        $builder_level = $game->modifiers()->firstWhere('class_key', FarmSkills::key())
            ->modifier_data[$this->player_id]['skills']['Builder'];

        $this->assert(
            $builder_level > 0,
            'Only a Builder can build a mill',
        );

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
            ! $player_space['mill_exists'],
            'Space already has a mill',
        );

        $this->assert(
            ! in_array($player_space['type'], ['swamp', 'volcano', 'ash_heap', 'town']),
            'Cannot build mill on '.$player_space['type'].' terrain',
        );

        $this->assert(
            $player_space['river_sides'] !== [],
            'A mill needs a river on the border of its space',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['mill_exists'] = true;
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '⚙️',
                    'message' => $this->state(PlayerState::class)->name.' built a mill',
                ];
            }

            return $space;
        })->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }
}
