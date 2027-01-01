<?php

namespace App\Events\Farm;

use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasChallenge;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Events\Traits\HasTeam;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\States\ChallengeState;
use App\States\GameState;
use App\States\PlayerState;
use App\States\TeamState;
use Thunk\Verbs\Event;

class PlayerBankedGrainInFarm extends Event
{
    use HasActivePlayer, HasChallenge, HasGame, HasModifier, HasTeam;

    public int $amount;

    public string $good = 'grain';

    // points for each, saved because prices can change during a round
    public ?int $price = null;

    public function validate()
    {
        $game = $this->state(GameState::class);

        $this->assert(
            in_array($this->good, FarmActions::GOODS),
            'Only grain and flour can be moved',
        );

        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $map_state = $game->modifiers()->firstWhere('class_key', FarmMap::key());
        $player_space = collect($map_state->modifier_data)
            ->firstWhere(fn ($space) => in_array($this->player_id, $space['player_ids']));

        $this->assert(
            $player_space['npc'] === 'broker',
            'Player is not on the broker space',
        );

        $this->price ??= $this->state(ChallengeState::class)->handler()->merchantPrices()[$this->good] ?? null;

        $this->assert(
            $this->price !== null,
            'The merchant is not buying '.$this->good.' this round',
        );

        $player_amount = $actions_state->modifier_data[$this->player_id][$this->good];
        $this->assert(
            $player_amount >= $this->amount,
            'Player does not have enough '.$this->good.' to bank',
        );
    }

    public function apply(GameState $game)
    {
        $actions_state = $game->modifiers()->firstWhere('class_key', FarmActions::key());
        $actions_state->modifier_data = collect($actions_state->modifier_data)
            ->map(function ($data, $player_id) {
                if ($player_id !== $this->player_id) {
                    return $data;
                }

                $data[$this->good] -= $this->amount;

                return $data;
            })->toArray();
    }

    public function applyToTeam(TeamState $team)
    {
        $points = $this->amount * $this->price;

        $team->addToScoreHistory('🌾', $points, $this->state(PlayerState::class)->name.' banked '.$this->amount.' '.$this->good.'.');
    }

    public function applyToChallenge(ChallengeState $challenge)
    {
        $challenge->handler()->onGoodsSold($this->team_id, $this->good, $this->amount);
    }

    public function handle()
    {
        $this->game()->modifiers->each(fn ($modifier) => $modifier->updateModelWithStateData());
        $this->team()->updateModelWithStateData();
        $this->challenge()->updateModelWithStateData();
    }
}
