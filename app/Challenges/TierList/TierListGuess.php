<?php

namespace App\Challenges\TierList;

use App\Challenges\BaseChallengeClass;
use App\Challenges\Support\TierList\WaitsForEveryone;
use App\Events\GameUpdatedForReverb;
use App\Events\PlayerReadiedUp;
use App\Events\TierList\PlayerSubmittedTierListGuess;
use App\Models\Player;
use App\Modifiers\TierList\TierListModifier;
use Illuminate\Support\Str;
use Thunk\Verbs\Facades\Verbs;

class TierListGuess extends BaseChallengeClass
{
    use WaitsForEveryone;

    const NAME = 'Guess the tiers';

    const DESCRIPTION = 'description';

    const TYPE = 'individual';

    // Wording John approved. It has to match the points in PlayerSubmittedTierListGuess
    const SCORING = 'Get 2 points when you correctly match an item to its tier, or 1 if you\'re one tier off. Get 1 point when someone else correctly guesses yours. If a guess is 3 or more tiers off, you both lose points.';

    public static function key(): string
    {
        return 'guess_the_tiers';
    }

    public function isInvalidForTemplate(
        array $challenge_keys,
        array $modifier_keys,
        string $type,
        array $team_names
    ) {
        if (! in_array(TierListModifier::key(), $modifier_keys)) {
            return 'Tier list modifier is required to run this challenge';
        }

        return false;
    }

    public function dataArrayForState(): array
    {
        $answer_keys = $this->answerKeysForRound();
        $type = array_key_exists('opponent', collect($answer_keys)->first()) ? 'opponent' : 'category';

        return [
            'has_submitted' => [],
            'has_readied_up' => [],
            'assignments' => $this->answerKeysForRound(),
            'type' => $type,
            'results' => [],
        ];
    }

    public function answerKeysForRound(): array
    {
        $current_round_number = $this->challenge->round_number;
        $answer_keys = $this->modifier()->modifier_data['answer_keys'];

        $target_round_array_key = match ($current_round_number) {
            2 => 'single_opponent_round_1',
            3 => 'single_opponent_round_2',
            // only dealt when two people are left after the lists are in
            4 => isset($answer_keys['single_opponent_round_3']) ? 'single_opponent_round_3' : 'single_category',
        };

        return $answer_keys[$target_round_array_key];
    }

    public function frontendComponent(Player $player): array
    {
        $answers = $this->challenge->challenge_data['assignments'][$player->id];
        $type = $this->challenge->challenge_data['type'];
        $has_submitted = in_array($player->id, $this->challenge->challenge_data['has_submitted']);
        $has_readied_up = in_array($player->id, $this->challenge->challenge_data['has_readied_up']);

        $help_text = match ($type) {
            'opponent' => 'Below are 5 items submitted by '.$answers['opponent'].', in no particular order. Drag and drop the items from best to worst.',
            'category' => 'Below are 5 items submitted for '.Str::title(Str::replace('_', ' ', $answers['category'])).', in no particular order. Drag and drop the items from best to worst.',
        };

        // The last round has nothing to get ready for, so it ends once everyone has guessed
        $is_final_round = $this->isFinalRound();
        $is_waiting = $has_submitted && ($is_final_round || $has_readied_up);

        return $this->form()
            ->title(self::NAME)
            ->when(! $has_submitted, fn ($form) => $form
                ->subtitle($help_text)
                ->subtitle(self::SCORING)
                // The opponent or category has to come last. MySQL happens to store it that way, but SQLite doesn't.
                ->tierListGuess(collect($answers)->sortKeys()->all(), $type)
                ->buttonGroup()
                ->button('Submit', 'submitTierList')
                ->endGroup()
            )
            ->when($has_submitted, fn ($form) => $form
                ->tierListResults($this->challenge->challenge_data['results'][$player->id] ?? [])
                ->when(! $is_waiting, fn ($form) => $form
                    ->buttonGroup()
                    ->button('Ready for next round', 'readyUp')
                    ->endGroup()
                )
                ->when($is_waiting, fn ($form) => $form
                    ->divider()
                    ->tierListWaitingOn(
                        players: $this->activePlayers(),
                        done_player_ids: $this->challenge->challenge_data[$is_final_round ? 'has_submitted' : 'has_readied_up'],
                    )
                )
                ->tierListReactions($player, $this->challenge, polls: ! $is_waiting)
            )
            ->build();
    }

    protected function isFinalRound(): bool
    {
        return $this->challenge->next() === null;
    }

    public function submitTierList(Player $player, array $params)
    {
        PlayerSubmittedTierListGuess::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            challenge_id: $this->challenge->id,
            modifier_id: $this->modifier()->id,
            answer_key: $this->answerKeysForRound()[$player->id],
            guesses: $params['guesses_array'],
        );

        Verbs::commit();

        $this->moveOnIfEveryoneIsDone();

        return redirect()->route('game-dashboard', ['game' => $player->game]);
    }

    public function readyUp(Player $player, array $params)
    {
        $data = $this->challenge->fresh()->challenge_data;

        if (in_array($player->id, $data['has_submitted']) && ! in_array($player->id, $data['has_readied_up'])) {
            PlayerReadiedUp::fire(
                player_id: $player->id,
                game_id: $player->game_id,
                challenge_id: $this->challenge->id,
            );

            Verbs::commit();

            $this->moveOnIfEveryoneIsDone();
        }

        return redirect()->route('game-dashboard', ['game' => $player->game]);
    }

    protected function moveOnIfEveryoneIsDone(): void
    {
        if (! $this->everyoneIsIn($this->isFinalRound() ? 'has_submitted' : 'has_readied_up')) {
            return;
        }

        $this->challenge->fresh()->end();
        Verbs::commit();

        $this->isFinalRound()
            ? $this->challenge->game->end()
            : $this->challenge->next()->start();
        Verbs::commit();

        event(new GameUpdatedForReverb($this->challenge->game->fresh()));
    }
}
