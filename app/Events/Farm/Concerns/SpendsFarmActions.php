<?php

namespace App\Events\Farm\Concerns;

use App\Challenges\Support\Farm\FarmClock;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmSkills;
use App\States\GameState;

/**
 * For any farm event that costs actions. The cost and the farm time are stored on the event,
 * so that replaying it later gives the same result.
 */
trait SpendsFarmActions
{
    public ?int $action_cost = null;

    public int $actions_lost = 0;

    public ?float $farm_time = null;

    abstract protected function actionCost(GameState $game): int;

    /**
     * Actions taken from the player on top of the cost. Unlike the cost, these don't earn XP.
     */
    protected function actionsLost(GameState $game): int
    {
        return 0;
    }

    public function validateFarmActions()
    {
        $game = $this->state(GameState::class);

        $this->action_cost = $this->actionCost($game);
        $this->actions_lost = $this->actionsLost($game);
        $this->farm_time = FarmClock::now($game);

        $player_data = $game->modifiers()->firstWhere('class_key', FarmActions::key())->modifier_data[$this->player_id];

        $this->assert(
            FarmActions::settle($player_data, $this->farm_time)['actions'] >= $this->action_cost,
            'Player does not have enough actions',
        );
    }

    public function applyFarmActions(GameState $game)
    {
        // events from before actions were spent this way don't know their cost
        if ($this->farm_time === null) {
            return;
        }

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());

        $actions_state->modifier_data[$this->player_id] = FarmActions::spend(
            $actions_state->modifier_data[$this->player_id],
            $this->action_cost,
            $this->actions_lost,
            $this->farm_time,
        );
    }

    protected function skillLevel(GameState $game, string $skill): int
    {
        return $game->modifiers()->firstWhere('class_key', FarmSkills::key())
            ->modifier_data[$this->player_id]['skills'][$skill];
    }
}
