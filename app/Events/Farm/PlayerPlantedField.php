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

class PlayerPlantedField extends Event
{
    use HasActivePlayer, HasGame, HasModifier, HasTeam, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    public int $level;

    protected function actionCost(GameState $game): int
    {
        return 4 - $this->level;
    }

    public function validate()
    {
        $game = $this->state(GameState::class);

        // Player is in correct space
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $player_space = collect($map_state->modifier_data)
            ->firstWhere(fn ($space) => in_array($this->player_id, $space['player_ids']));

        $this->assert(
            $player_space['x-index'] === $this->x_index && $player_space['y-index'] === $this->y_index,
            'Player is not on the specified space',
        );

        // $this->level matches player's farmer level
        $skills_state = $game->modifiers()->firstWhere('class_key', \App\Modifiers\Farm\FarmSkills::key());
        $player_farmer_level = $skills_state->modifier_data[$this->player_id]['skills']['Farmer'];

        $this->assert(
            $player_farmer_level === $this->level,
            'Field level does not match player\'s Farmer skill level',
        );

        // Space had no field
        $this->assert(
            FarmMap::spaceAt($player_space, FarmClock::now($game))['field_status']['level'] === null,
            'Space already has a field',
        );

        // Space was not swamp, volcano, or ash heap
        // $invalid_types = ['swamp', 'volcano', 'ash_heap'];
        // $this->assert(
        //     ! in_array($player_space['type'], $invalid_types),
        //     'Cannot plant field on '.$player_space['type'].' terrain',
        // );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['field_status'] = [
                    'owner_team_id' => $this->team_id,
                    'level' => $this->level,
                    'planted_at' => $this->farm_time,
                    'harvested' => 0,
                ];
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '🌱',
                    'message' => $this->state(PlayerState::class)->name.' planted a level '.$this->level.' field',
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
