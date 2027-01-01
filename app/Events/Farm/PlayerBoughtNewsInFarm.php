<?php

namespace App\Events\Farm;

use App\Challenges\Farm\FarmRound;
use App\Events\Traits\HasActivePlayer;
use App\Events\Traits\HasChallenge;
use App\Events\Traits\HasGame;
use App\Events\Traits\HasModifier;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\States\ChallengeState;
use App\States\GameState;
use App\States\ModifierState;
use Thunk\Verbs\Event;

class PlayerBoughtNewsInFarm extends Event
{
    use HasActivePlayer, HasChallenge, HasGame, HasModifier;

    public string $good;

    public function validate()
    {
        $this->assert(
            isset(FarmRound::NEWS_PRICE[$this->good]),
            'The companion only takes grain or flour',
        );

        $this->assert(
            $this->state(GameState::class)->current_challenge_id === $this->challenge_id,
            'That news is old',
        );

        $map_state = $this->state(GameState::class)->modifiers()->firstWhere('class_key', FarmMap::key());
        $player_space = collect($map_state->modifier_data)
            ->firstWhere(fn ($space) => in_array($this->player_id, $space['player_ids']));

        $this->assert(
            ($player_space['npc'] ?? null) === 'gossip',
            'Player is not with the crier\'s companion',
        );

        $this->assert(
            ! in_array($this->player_id, $this->state(ChallengeState::class)->challenge_data['informed_player_ids']),
            'Player already bought the news this round',
        );

        $actions_state = $this->state(GameState::class)->modifiers()->firstWhere('class_key', FarmActions::key());

        $this->assert(
            $actions_state->modifier_data[$this->player_id][$this->good] >= FarmRound::NEWS_PRICE[$this->good],
            'Player does not have enough '.$this->good,
        );
    }

    public function applyToModifier(ModifierState $actions)
    {
        $actions->modifier_data[$this->player_id][$this->good] -= FarmRound::NEWS_PRICE[$this->good];
    }

    public function applyToChallenge(ChallengeState $challenge)
    {
        $challenge->challenge_data['informed_player_ids'][] = $this->player_id;
    }

    public function handle()
    {
        $this->modifier()->updateModelWithStateData();
        $this->challenge()->updateModelWithStateData();
    }
}
