<?php

namespace App\Events\Farm;

use App\Challenges\Support\Farm\SwampPeople;
use App\Events\Farm\Concerns\SpendsFarmActions;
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

class PlayerHelpedSwampPerson extends Event
{
    use HasActivePlayer, HasGame, HasModifier, HasTeam, SpendsFarmActions;

    public int $x_index;

    public int $y_index;

    protected function actionCost(GameState $game): int
    {
        return SwampPeople::actionCost(
            $this->playerSpace($game)['swamp_person'] ?? null,
            $game->modifiers()->firstWhere('class_key', FarmSkills::key())->modifier_data[$this->player_id]['skills'],
        );
    }

    public function validate()
    {
        $game = $this->state(GameState::class);
        $player_space = $this->playerSpace($game);
        $person = $player_space['swamp_person'] ?? null;

        $this->assert(
            $person !== null && $player_space['x-index'] === $this->x_index && $player_space['y-index'] === $this->y_index,
            'Nobody needs help here',
        );

        $this->assert($person['helped_by_team_id'] === null, 'Someone else already helped');

        $need = SwampPeople::NEEDS[$person['need']];

        if (isset($need['good'])) {
            $this->assert(
                $game->modifiers()->firstWhere('class_key', FarmActions::key())->modifier_data[$this->player_id][$need['good']] >= $need['amount'],
                'Player does not have enough '.$need['good'],
            );
        } elseif ($person['need'] === 'purse') {
            $this->assert(in_array($this->player_id, $person['purse_player_ids']), 'Player does not have the purse');
        } else {
            $this->assert($this->skillLevel($game, $need['skill']) > 0, 'Only a '.$need['skill'].' can help');
        }
    }

    public function apply(GameState $game)
    {
        $need = SwampPeople::NEEDS[$this->playerSpace($game)['swamp_person']['need']];

        if (isset($need['good'])) {
            $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
            $actions_state->modifier_data[$this->player_id][$need['good']] -= $need['amount'];
        }

        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());

        $map_state->modifier_data = collect($map_state->modifier_data)->map(function ($space) {
            if ($space['x-index'] === $this->x_index && $space['y-index'] === $this->y_index) {
                $space['swamp_person']['helped_by_team_id'] = $this->team_id;
                $space['history'][] = [
                    'farm_time' => $this->farm_time,
                    'emoji' => '💚',
                    'message' => $this->state(PlayerState::class)->name.' helped the swamp person',
                ];
            }

            return $space;
        })->toArray();
    }

    public function applyToTeam(TeamState $team)
    {
        $team->addToScoreHistory('💚', SwampPeople::POINTS, $this->state(PlayerState::class)->name.' helped a person in need.');
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
        $this->team()->updateModelWithStateData();
    }

    protected function playerSpace(GameState $game): ?array
    {
        $this->validateFarmTime();

        return collect(FarmMap::spacesAt($game->modifiers()->firstWhere('class_key', FarmMap::key())->modifier_data, $this->farm_time))
            ->first(fn ($space) => in_array($this->player_id, $space['player_ids']));
    }
}
