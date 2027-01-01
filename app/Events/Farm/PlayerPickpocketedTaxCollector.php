<?php

namespace App\Events\Farm;

use App\Challenges\Support\Farm\SwampPeople;
use App\Events\Farm\Concerns\SpendsFarmActions;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

/**
 * The thief has to take the purse back to its owner before it's worth anything. Every thief
 * can take one, so that nobody can spoil it for the rest by walking off with it.
 */
class PlayerPickpocketedTaxCollector extends Event
{
    use HasActivePlayer, HasGame, HasModifier, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    protected function actionCost(GameState $game): int
    {
        return 4 - $this->skillLevel($game, 'Thief');
    }

    public function validate()
    {
        $game = $this->state(GameState::class);
        $spaces = $this->currentSpaces($game);
        $player_space = collect($spaces)->first(fn ($space) => in_array($this->player_id, $space['player_ids']));

        $this->assert(
            $player_space !== null && $player_space['x-index'] === $this->x_index && $player_space['y-index'] === $this->y_index,
            'Player is not on the specified space',
        );

        $victim_space = SwampPeople::victimSpace($spaces, $player_space);

        $this->assert($victim_space !== null, 'There is no tax collector here');

        $this->assert($this->skillLevel($game, 'Thief') > 0, 'Only a Thief can pickpocket the tax collector');

        $this->assert(
            ! in_array($this->player_id, $victim_space['swamp_person']['purse_player_ids']),
            'Player already has the purse',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $tax_collector_space = FarmMap::label(['x-index' => $this->x_index, 'y-index' => $this->y_index]);
        $victim_space = FarmMap::label(SwampPeople::victimSpace(
            $this->currentSpaces($game),
            ['x-index' => $this->x_index, 'y-index' => $this->y_index, 'npc' => 'tax_collector'],
        ));

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) use ($tax_collector_space, $victim_space) {
            if (FarmMap::label($space) === $victim_space) {
                $space['swamp_person']['purse_player_ids'][] = $this->player_id;
            }

            if (FarmMap::label($space) === $tax_collector_space) {
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '👛',
                    'message' => $this->state(PlayerState::class)->name.' pickpocketed the tax collector',
                ];
            }

            return $space;
        })->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }

    protected function currentSpaces(GameState $game): array
    {
        $this->validateFarmTime();

        return FarmMap::spacesAt($game->modifiers()->firstWhere('class_key', FarmMap::key())->modifier_data, $this->farm_time);
    }
}
