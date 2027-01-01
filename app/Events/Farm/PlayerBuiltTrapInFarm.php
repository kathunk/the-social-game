<?php

namespace App\Events\Farm;

use App\Challenges\Support\Farm\FarmClock;
use App\Events\Farm\Concerns\SpendsFarmActions;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

class PlayerBuiltTrapInFarm extends Event
{
    use HasActivePlayer, HasGame, HasModifier, HasTeam, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    public int $level;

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

        $this->assert(
            FarmMap::spaceAt($player_space, FarmClock::now($game))['trap_status']['level'] === null,
            'Space already has a trap',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['trap_status']['level'] = $this->level;
                $space['trap_status']['owner_team_id'] = $this->team_id;
                $space['trap_status']['status'] = 'set';
                $space['trap_status']['sprung_at'] = null;
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '🪤',
                    'message' => $this->state(PlayerState::class)->name.' built a trap',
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
