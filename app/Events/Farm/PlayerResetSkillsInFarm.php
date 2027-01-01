<?php

namespace App\Events\Farm;

use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmSkills;
use App\States\GameState;
use App\States\ModifierState;
use Thunk\Verbs\Event;

class PlayerResetSkillsInFarm extends Event
{
    use HasActivePlayer, HasGame, HasModifier;

    public int $cost = 20;

    public function validate()
    {
        $game = $this->state(GameState::class);
        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $player_actions = $actions_state->modifier_data[$this->player_id];

        $player_grain = $player_actions['grain'];
        $this->cost = $game->currentChallenge()->handler()->skillResetCost();
        $this->assert(
            $player_grain >= $this->cost,
            'Player does not have '.$this->cost.' grain to reset skills',
        );
    }

    public function apply(ModifierState $modifier)
    {
        $modifier->modifier_data = collect($modifier->modifier_data)
            ->map(function ($data, $player_id) {
                if ($player_id !== $this->player_id) {
                    return $data;
                }

                $data['grain'] -= $this->cost;

                return $data;
            })
            ->toArray();

        $skills_state = $this->state(GameState::class)->modifiers()->firstWhere('class_key', FarmSkills::key());

        $skills_state->modifier_data = collect($skills_state->modifier_data)
            ->map(function ($data, $player_id) {
                if ($player_id !== $this->player_id) {
                    return $data;
                }

                // the XP spent on these skills becomes available again
                foreach ($data['skills'] as $skill_name => $skill_level) {
                    $data['skills'][$skill_name] = 0;
                }

                return $data;
            })
            ->toArray();
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
    }
}
