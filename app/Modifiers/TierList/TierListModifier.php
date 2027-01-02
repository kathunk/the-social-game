<?php

namespace App\Modifiers\TierList;

use App\Challenges\TierList\TierListGuess;
use App\Models\Game;
use App\Models\Player;
use App\Modifiers\BaseModifierClass;

class TierListModifier extends BaseModifierClass
{
    const NAME = 'Tier lists';

    const TYPE = 'individual';

    public function isInvalidForTemplate(
        array $challenges,
        array $modifiers,
        string $type,
        array $team_names
    ) {
        // @todo require tier list challenges
        return false;
    }

    public static function key(): string
    {
        return 'tier_list_modifier';
    }

    public function dataArrayForState(?Game $game = null): array
    {
        $player_ids = $game->players->pluck('id');

        $round_3_data = $player_ids->count() === 2
            ? ['single_opponent_round_3' => $player_ids->mapWithKeys(fn ($player_id) => [
                $player_id => [
                    'opponent' => null,
                    'A' => null,
                    'B' => null,
                    'C' => null,
                    'D' => null,
                    'F' => null,
                ],
            ])->toArray()]
            : ['single_category' => $player_ids->mapWithKeys(fn ($player_id) => [
                $player_id => [
                    'category' => null,
                    'A' => null,
                    'B' => null,
                    'C' => null,
                    'D' => null,
                    'F' => null,
                ],
            ])->toArray()];

        return [
            'submissions' => [],
            'answer_keys' => array_merge([
                'single_opponent_round_1' => $player_ids->mapWithKeys(fn ($player_id) => [
                    $player_id => [
                        'opponent' => null,
                        'A' => null,
                        'B' => null,
                        'C' => null,
                        'D' => null,
                        'F' => null,
                    ],
                ])->toArray(),
                'single_opponent_round_2' => $player_ids->mapWithKeys(fn ($player_id) => [
                    $player_id => [
                        'opponent' => null,
                        'A' => null,
                        'B' => null,
                        'C' => null,
                        'D' => null,
                        'F' => null,
                    ],
                ])->toArray(),
            ], $round_3_data),
        ];
    }

    /**
     * The game ends with the last guess, so this is where that player sees how they did.
     */
    public function postGameComponent(Player $player): array
    {
        $last_round = $this->modifier->game->challenges->sortBy('round_number')->last();

        return $this->form()
            ->title(TierListGuess::NAME)
            ->tierListResults($last_round->challenge_data['results'][$player->id] ?? [])
            ->tierListReactions($player, $last_round)
            ->build();
    }
}
