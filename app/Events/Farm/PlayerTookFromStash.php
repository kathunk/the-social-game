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
use App\States\TeamState;
use Thunk\Verbs\Event;

class PlayerTookFromStash extends Event
{
    use HasActivePlayer, HasFarmTime, HasGame, HasModifier, HasTeam;

    public int $x_index;

    public int $y_index;

    public function validate()
    {
        $game = $this->state(GameState::class);
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $player_data = $actions_state->modifier_data[$this->player_id];

        // Player is in correct space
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

        // Stash is in space
        $stash_exists = FarmActions::stored($player_space['stash_status']) > 0 || $player_space['stash_status']['player_owner_id'] !== null;
        $this->assert(
            $stash_exists,
            'There is no stash in this space',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $player_state = $this->state(PlayerState::class);
        $team_state = $this->state(TeamState::class);
        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $player_data = $actions_state->modifier_data[$this->player_id];
        $stash_data = collect($map_state->modifier_data)
            ->filter(fn ($space) => $space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index)
            ->first()['stash_status'];

        $stash_owner_player_id = $stash_data['player_owner_id'];
        if ($stash_owner_player_id) {
            $stash_owner_player = PlayerState::load($stash_owner_player_id);
        } else {
            $stash_owner_player = null;
        }

        $room_in_sack = $player_data['grain_capacity'] - FarmActions::carried($player_data);

        // flour is worth more, so it goes first
        $flour_to_take = min($room_in_sack, $stash_data['flour']);
        $grain_to_take = min($room_in_sack - $flour_to_take, $stash_data['amount']);

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) use ($grain_to_take, $flour_to_take) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['stash_status']['amount'] -= $grain_to_take;
                $space['stash_status']['flour'] -= $flour_to_take;
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '📉',
                    'message' => $this->state(PlayerState::class)->name.' took '.$grain_to_take.' grain and '.$flour_to_take.' flour from a hidden stash',
                ];
            }

            return $space;
        })->toArray();

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $actions_state->modifier_data = collect($actions_state->modifier_data)
            ->map(function ($data, $player_id) use ($grain_to_take, $flour_to_take) {
                if ($player_id !== $this->player_id) {
                    return $data;
                }

                $data['grain'] += $grain_to_take;
                $data['flour'] += $flour_to_take;

                return $data;
            })->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
        $this->game()->teams->each(fn ($team) => $team->updateModelWithStateData());
    }
}
