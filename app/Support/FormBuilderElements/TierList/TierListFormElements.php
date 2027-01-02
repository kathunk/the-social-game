<?php

namespace App\Support\FormBuilderElements\TierList;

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
}
