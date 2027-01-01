<?php

namespace App\Events\Farm;

use App\Events\Farm\Concerns\HasFarmTime;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\States\GameState;
use App\States\PlayerState;
use App\States\TeamState;
use Thunk\Verbs\Event;

class PlayerPickpocketedOpponent extends Event
{
    use HasActivePlayer, HasFarmTime, HasGame, HasModifier, HasTeam;

    public int $x_index;

    public int $y_index;

    public int $amount;

    public int $flour_amount = 0;

    public int $target_player_id;

    public function validate()
    {
        $game = $this->state(GameState::class);
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $skills_state = $game->modifiers()->firstWhere('class_key', FarmSkills::key());
        $player_data = $actions_state->modifier_data[$this->player_id];
        $player_skills = $skills_state->modifier_data[$this->player_id]['skills'];
        $target_player = PlayerState::load($this->target_player_id);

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

        // Player has enough capacity
        $player_carried = FarmActions::carried($player_data);
        $stolen = $this->amount + $this->flour_amount;
        $player_capacity = $player_data['grain_capacity'];
        $this->assert(
            $player_carried + $stolen <= $player_capacity,
            'Player does not have enough capacity (has '.$player_carried.'/'.$player_capacity.', trying to take '.$stolen.')',
        );

        // Opponent is on space
        $this->assert(
            in_array($this->target_player_id, $player_space['player_ids']),
            'Opponent is not on the same space',
        );

        // Opponent is on a different team
        $this->assert(
            $target_player->team_id !== $this->team_id,
            'Opponent is on the same team',
        );

        // opponent has that much
        $target_data = $actions_state->modifier_data[$this->target_player_id];
        $this->assert(
            $target_data['grain'] >= $this->amount && $target_data['flour'] >= $this->flour_amount,
            'Opponent does not have enough to pickpocket',
        );
    }

    public function apply(GameState $game)
    {
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $thief_state = $this->state(PlayerState::class);
        $target_state = PlayerState::load($this->target_player_id);

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) use ($thief_state, $target_state) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '🦹',
                    'message' => $thief_state->name.' pickpocketed '.$target_state->name.' and stole '.$this->amount.' grain and '.$this->flour_amount.' flour',
                ];
            }

            return $space;
        })->toArray();

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $actions_state->modifier_data = collect($actions_state->modifier_data)
            ->map(function ($data, $player_id) {
                $is_thief = $player_id === $this->player_id;
                $is_target = $player_id === $this->target_player_id;

                if (! $is_thief && ! $is_target) {
                    return $data;
                }

                if ($is_thief) {
                    $data['grain'] += $this->amount;
                    $data['flour'] += $this->flour_amount;
                }

                if ($is_target) {
                    $data['grain'] -= $this->amount;
                    $data['flour'] -= $this->flour_amount;
                }

                return $data;
            })->toArray();

        $game->currentChallenge()->handler()->onPickpocketed($this->team_id, $this->amount, $this->flour_amount);

        // $thief_team = $this->state(TeamState::class);
        // $target_team = $target_state->team();

        // $thief_team_description = 'One of you scoundrels pickpocketed '.$target_state->name;
        // $target_team_description = 'Some scoundrel pickpocketed '.$target_state->name;

        // if ($this->amount === 0) {
        //     $thief_team_description .= ' but they had empty pockets.';
        //     $target_team_description .= ' but they had empty pockets.';
        // }

        // $thief_team->addToScoreHistory(
        //     icon: '🦹',
        //     points: $this->amount,
        //     description: $thief_team_description,
        // );

        // $target_team->addToScoreHistory(
        //     icon: '🦹',
        //     points: -$this->amount,
        //     description: $target_team_description,
        // );
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());

        $this->game()->currentChallenge->updateModelWithStateData();

        $this->game()->teams->each(fn ($team) => $team->updateModelWithStateData());
    }
}
