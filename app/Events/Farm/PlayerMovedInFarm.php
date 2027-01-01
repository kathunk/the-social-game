<?php

namespace App\Events\Farm;

use App\Events\Farm\Concerns\SpendsFarmActions;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\PlayerState;
use Thunk\Verbs\Event;

class PlayerMovedInFarm extends Event
{
    use HasActivePlayer, HasGame, HasModifier, SpendsFarmActions;

    public ?array $origin_space = null;

    public array $destination_space;

    protected function actionCost(GameState $game): int
    {
        return FarmMap::costToMove($this->origin_space, $this->destination_space, $this->state(PlayerState::class)->team_id);
    }

    /**
     * Springing a rival's trap costs extra actions, even if the player can't afford them.
     */
    protected function actionsLost(GameState $game): int
    {
        $trap_status = $this->destination_space['trap_status'];
        $is_rival_trap = $trap_status['owner_team_id'] !== $this->state(PlayerState::class)->team_id;

        return $trap_status['status'] === 'set' && $is_rival_trap ? $trap_status['level'] : 0;
    }

    public function validate()
    {
        $farm_map_state = $this->state(GameState::class)->modifiers()->firstWhere('class_key', FarmMap::key());
        $real_spaces = $farm_map_state->modifier_data;
        $space_containing_player = collect($real_spaces)
            ->filter(fn ($s) => in_array($this->player_id, $s['player_ids']))
            ->first();

        if ($this->origin_space === null) {
            return;
        }

        $this->assert(
            $space_containing_player['x-index'] === $this->origin_space['x-index'] && $space_containing_player['y-index'] === $this->origin_space['y-index'],
            'Player is not in the origin space',
        );

        // the origin space is adjacent to the destination space, or the origin space is a tunnel
        $origin_is_tunnel = $this->origin_space['type'] === 'tunnel';
        $origin_is_adjacent_to_destination =
            ($this->origin_space['x-index'] === $this->destination_space['x-index'] && abs($this->origin_space['y-index'] - $this->destination_space['y-index']) === 1) ||
            ($this->origin_space['y-index'] === $this->destination_space['y-index'] && abs($this->origin_space['x-index'] - $this->destination_space['x-index']) === 1);

        $this->assert(
            $origin_is_tunnel || $origin_is_adjacent_to_destination,
            'Origin space is not adjacent to destination space',
        );

        // check the river against the real space, since bridges can change after the player loaded the page
        $side = FarmMap::sideBetween($this->origin_space, $this->destination_space);

        $this->assert(
            $origin_is_tunnel || $this->state(GameState::class)->currentChallenge()->handler()->riverIsDry() || ! in_array($side, FarmMap::blockedSides($space_containing_player)),
            'The river is in the way, and there is no bridge',
        );
    }

    public function apply(GameState $game)
    {
        // this is just to handle old events :/
        if (! isset($this->destination_space)) {
            return;
        }

        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $player_team_id = $this->state(PlayerState::class)->team_id;

        // look around before leaving too, in case they leveled up or built a watchtower since they got here
        $scout_level = $this->skillLevel($game, 'Scout');

        foreach ([$this->origin_space, $this->destination_space] as $seen_from) {
            $map_state->modifier_data = FarmMap::markSeenFrom($map_state->modifier_data, $seen_from, $this->player_id, $scout_level);
        }

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) use ($player_team_id) {
            if ($space['x-index'] === $this->destination_space['x-index'] && $space['y-index'] === $this->destination_space['y-index']) {
                $space['player_ids'][] = $this->player_id;

                if ($space['trap_status']['status'] === 'set' && $space['trap_status']['owner_team_id'] !== $player_team_id) {
                    $space['trap_status']['status'] = 'sprung';
                    $space['trap_status']['sprung_at'] = $this->farm_time;
                }

                // Only add to visited array if not already visited
                if (! in_array($this->player_id, $space['visited_by_player_ids'] ?? [])) {
                    $space['visited_by_player_ids'][] = $this->player_id;
                }
            } else {
                $space['player_ids'] = array_values(array_diff($space['player_ids'], [$this->player_id]));
            }

            return $space;
        })->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }
}
