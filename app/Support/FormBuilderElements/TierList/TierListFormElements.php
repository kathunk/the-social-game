<?php

namespace App\Support\FormBuilderElements\TierList;

use App\Models\Challenge;
use App\Models\Player;
use App\Support\FormBuilder;
use App\Support\FormElementProvider;
use Illuminate\Support\Collection;

class TierListFormElements implements FormElementProvider
{
    public function tierListGuess(FormBuilder $form, array $answer_keys, string $type): void
    {
        $header = collect($answer_keys)->values()->last();
        $shuffled = collect($answer_keys)->values()->slice(0, -1)->shuffle()->values()->toArray();

        $form->addElement([
            'type' => 'tier_list_guess',
            'property_name' => 'guesses_array',
            'answer_keys' => $shuffled,
            'round_type' => $type,
            'header' => $header,
        ]);
    }

    /**
     * Names the players who aren't in $done_player_ids yet. Only people who are
     * waiting should see this, because it keeps refreshing their page.
     */
    public function tierListWaitingOn(FormBuilder $form, Collection $players, array $done_player_ids): void
    {
        $names = $players->whereNotIn('id', $done_player_ids)->pluck('name');

        $form->addElement([
            'type' => 'tier_list_waiting_on',
            'names' => $names->join(', ', $names->count() > 2 ? ', and ' : ' and '),
        ]);
    }

    public function tierListResults(FormBuilder $form, array $results): void
    {
        $form->table(
            headers: ['Guess', 'Correct Tier', 'Points', 'Item'],
            rows: collect($results)->map(fn ($result) => [
                $result['guessed_tier'],
                $result['correct_tier'],
                $result['points'] > -1 ? '+'.$result['points'] : $result['points'],
                $result['original_submission_value'],
            ])->all(),
        );
    }

    /**
     * How other players have guessed the items this player submitted, in one round. Set $polls where more
     * guesses may still come in and nothing else on the page refreshes it.
     */
    public function tierListReactions(FormBuilder $form, Player $player, Challenge $round, bool $polls = false): void
    {
        $form->addElement([
            'type' => 'tier_list_reactions',
            'polls' => $polls,
            'reactions' => collect($round->challenge_data['results'] ?? [])
                ->flatten(1)
                ->where('opponent_id', $player->id)
                ->map(fn ($result) => [
                    'emoji' => $result['emoji'],
                    'text' => $result['opponent_score_description'],
                ])
                ->values()
                ->all(),
        ]);
    }
}
