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

class PlayerDestroyedBridge extends Event
{
    use HasActivePlayer, HasGame, HasModifier, HasTeam, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    public string $side;

    protected function actionCost(GameState $game): int
    {
        return 4 - $this->skillLevel($game, 'Brute');
    }

    public function validate()
    {
        $game = $this->state(GameState::class);

        $brute_level = $game->modifiers()->firstWhere('class_key', FarmSkills::key())
            ->modifier_data[$this->player_id]['skills']['Brute'];

        $this->assert(
            $brute_level > 0,
            'Only a Brute can destroy a bridge',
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
            in_array($this->side, FarmMap::smashableSides($player_space, $map_state->modifier_data)),
            'There is no bridge you can destroy on that side of the space',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $spaces = FarmMap::removeBridge($map_state->modifier_data, $this->x_index, $this->y_index, $this->side);

        $map_state->modifier_data = collect($spaces)->map(function ($space) use ($game) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['history'][] = [
                    'round_number' => $game->currentChallenge()->round_number,
                    'emoji' => '💥',
                    'message' => $this->state(PlayerState::class)->name.' destroyed the '.$this->side.' bridge',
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
