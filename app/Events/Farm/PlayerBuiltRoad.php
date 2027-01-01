<?php

namespace App\Events\Farm;

use App\Events\Farm\Concerns\SpendsFarmActions;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

class PlayerBuiltRoad extends Event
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

        // Space had no road
        $this->assert(
            ($player_space['road_exists'] ?? false) === false,
            'Space already has a road',
        );

        // Space was not swamp, mountain, volcano, or ash heap
        $valid_types = ['grass', 'fertile_ashland', 'mountain', 'desert'];
        $this->assert(
            in_array($player_space['type'], $valid_types),
            'Can only build road on '.implode(', ', $valid_types).', not '.$player_space['type'],
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) use ($game) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['road_exists'] = true;
                $space['history'][] = [
                    'round_number' => $game->currentChallenge()->round_number,
                    'emoji' => '🛣️',
                    'message' => $this->state(PlayerState::class)->name.' built a road',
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
