<?php

namespace App\Challenges\Support\Farm;

use App\Modifiers\Farm\FarmMap;
use Illuminate\Support\Collection;

/**
 * Every round, someone in need appears on a swamp, and the priest in town says roughly where.
 * They are all placed when the map is made, and stay hidden until their round starts.
 */
class SwampPeople
{
    const POINTS = 10;

    // what they need, and the good or the skill that gets it for them
    const NEEDS = [
        'grain' => ['good' => 'grain', 'amount' => 4],
        'flour' => ['good' => 'flour', 'amount' => 2],
        'home' => ['skill' => 'Builder'],
        'protection' => ['skill' => 'Brute'],
        'information' => ['skill' => 'Scout'],
        'purse' => ['skill' => 'Thief'],
    ];

    // what the priest says when this round's person has been helped
    const BEATITUDES = [
        'Blessed are the poor in spirit, for theirs is the kingdom of heaven.',
        'Blessed are they that mourn, for they shall be comforted.',
        'Blessed are the meek, for they shall inherit the earth.',
        'Blessed are they which do hunger and thirst after righteousness, for they shall be filled.',
        'Blessed are the merciful, for they shall obtain mercy.',
        'Blessed are the pure in heart, for they shall see God.',
        'Blessed are the peacemakers, for they shall be called the children of God.',
    ];

    // setup

    /**
     * What the swamp person of each round needs. Every need comes up about equally often, nobody asks
     * for food in the first round, and flour is saved for the second half of the game.
     *
     * @return array<int, string> keyed by round number
     */
    public static function needsByRound(int $rounds): array
    {
        do {
            $left = collect(range(1, (int) ceil($rounds / count(self::NEEDS))))
                ->flatMap(fn () => collect(self::NEEDS)->keys()->shuffle())
                ->take($rounds)
                ->shuffle();
            $needs = [];

            foreach (range(1, $rounds) as $round) {
                $position = $left->search(fn ($need) => $need !== ($needs[$round - 1] ?? null)
                    && ($round > 1 || ! in_array($need, ['grain', 'flour']))
                    && ($round > $rounds / 2 || $need !== 'flour'));

                // what's left doesn't fit any more, so start over
                if ($position === false) {
                    continue 2;
                }

                $needs[$round] = $left->pull($position);
            }

            return $needs;
        } while (true);
    }

    /**
     * Puts one person on a different swamp for each round. The map must have its river already.
     */
    public static function place(array $spaces, int $rounds): array
    {
        $spaces = collect($spaces)->keyBy(fn ($space) => FarmMap::label($space));

        // there are usually plenty of swamps, but make sure
        $missing = $rounds - $spaces->where('type', 'swamp')->count();
        $spaces->whereIn('type', ['grass', 'desert', 'mountain'])->keys()->shuffle()->take(max(0, $missing))
            ->each(fn ($label) => $spaces->put($label, [...$spaces[$label], 'type' => 'swamp']));

        $swamps = $spaces->where('type', 'swamp')->keys()->shuffle();
        $taken = collect();
        $needs = collect(self::needsByRound($rounds));

        // the tax collectors need room next to the swamp, so find those spaces first
        foreach ($needs->sortBy(fn ($need) => $need === 'purse' ? 0 : 1) as $round => $need) {
            $tax_collector_space = null;

            $label = $swamps->diff($taken)->first(function ($label) use ($need, $spaces, $taken, &$tax_collector_space) {
                $tax_collector_space = $need === 'purse'
                    ? self::walkableNeighbors($spaces, $label)->diff($taken)->shuffle()->first()
                    : null;

                return $need !== 'purse' || $tax_collector_space !== null;
            });

            $taken->push($label, $tax_collector_space);

            $spaces->put($label, [...$spaces[$label], 'swamp_person' => [
                'round' => $round,
                'need' => $need,
                'clue' => collect(['column', 'row'])->random(),
                'tax_collector_space' => $tax_collector_space,
                'purse_player_ids' => [],
                'helped_by_team_id' => null,
            ]]);
        }

        return $spaces->values()->all();
    }

    /**
     * Ordinary spaces next to this one that aren't across the river. Swamps are left for the people in need.
     */
    protected static function walkableNeighbors(Collection $spaces, string $label): Collection
    {
        $space = $spaces[$label];

        return collect(FarmMap::SIDES)
            ->except($space['river_sides'])
            ->map(fn ($step) => $spaces->first(fn ($other) => $other['x-index'] === $space['x-index'] + $step['x']
                && $other['y-index'] === $space['y-index'] + $step['y']))
            ->filter(fn ($other) => $other !== null && in_array($other['type'], ['grass', 'desert', 'mountain']))
            ->map(fn ($other) => FarmMap::label($other))
            ->values();
    }

    // during the game

    /**
     * Shows everyone who has appeared by now, and keeps the rest out of sight.
     */
    public static function appear(array $spaces, float $farm_time): array
    {
        $spaces = collect($spaces)->map(fn ($space) => [
            ...$space,
            'swamp_person' => isset($space['swamp_person']) && $farm_time >= $space['swamp_person']['round'] ? $space['swamp_person'] : null,
        ]);

        $tax_collector_spaces = $spaces->pluck('swamp_person')->filter()
            ->whereNull('helped_by_team_id')
            ->pluck('tax_collector_space')->filter();

        return $spaces->map(fn ($space) => match (true) {
            $space['swamp_person'] !== null => [...$space, 'npc' => 'swamp_person'],
            $tax_collector_spaces->contains(FarmMap::label($space)) => [...$space, 'npc' => 'tax_collector'],
            default => $space,
        })->all();
    }

    /**
     * The space of the person whose purse the tax collector on this space took.
     */
    public static function victimSpace(array $current_spaces, array $tax_collector_space): ?array
    {
        return ($tax_collector_space['npc'] ?? null) !== 'tax_collector' ? null : collect($current_spaces)->first(
            fn ($space) => ($space['swamp_person']['tax_collector_space'] ?? null) === FarmMap::label($tax_collector_space)
                && $space['swamp_person']['helped_by_team_id'] === null
        );
    }

    /**
     * The space of the person who is still waiting for the purse that this player stole back.
     */
    public static function purseOwnerSpace(array $current_spaces, int $player_id): ?array
    {
        return collect($current_spaces)->first(
            fn ($space) => in_array($player_id, $space['swamp_person']['purse_player_ids'] ?? [])
                && $space['swamp_person']['helped_by_team_id'] === null
        );
    }

    /**
     * The actions it costs to help. Food is free to hand over, and for a purse only the theft costs actions.
     */
    public static function actionCost(?array $person, array $player_skills): int
    {
        $skill = self::NEEDS[$person['need'] ?? null]['skill'] ?? null;

        return $skill === null || $person['need'] === 'purse' ? 0 : 4 - $player_skills[$skill];
    }

    // what they say

    public static function priestSays(array $current_spaces, int $round): string
    {
        $space = collect($current_spaces)->first(fn ($space) => ($space['swamp_person']['round'] ?? null) === $round);

        if ($space === null || $space['swamp_person']['helped_by_team_id'] !== null) {
            return self::BEATITUDES[$round % count(self::BEATITUDES)];
        }

        $person = $space['swamp_person'];

        [$rumor, $plea] = match ($person['need']) {
            'grain' => ['are going hungry', 'If someone could bring them 4 grain'],
            'flour' => ['have nothing to bake with', 'If someone could bring them 2 flour'],
            'home' => ['have lost their home', 'If a **Builder** could make their way over there'],
            'protection' => ['need help defending themselves from thugs', 'If a **Brute** could make their way over there'],
            'information' => ['have lost their way', 'If a **Scout** could make their way over there'],
            'purse' => ['had their purse taken by an evil tax collector', 'If a **Thief** could make their way over there'],
        };

        $clue = $person['clue'] === 'column' ? 'Column '.chr(65 + $space['x-index']) : 'Row '.($space['y-index'] + 1);

        return 'I\'ve heard tell of some swamp people who '.$rumor.'. Somewhere in **'.$clue.'**. '.$plea.', it would be good news for a needy person.';
    }

    public static function swampPersonSays(array $person, ?int $team_id, ?string $helper_name): string
    {
        if ($person['helped_by_team_id'] !== null) {
            return $person['helped_by_team_id'] === $team_id
                ? 'Thanks to the help of the '.$helper_name.', I\'ll help you through here for free.'
                : 'The '.$helper_name.' helped me when I needed it. I let all of them through here for free.';
        }

        return match ($person['need']) {
            'grain' => 'I haven\'t eaten in days. Could you spare 4 grain?',
            'flour' => 'I have an oven, but nothing to bake. Could you spare 2 flour?',
            'home' => 'The swamp swallowed my house. I need a **Builder** to make me a new home.',
            'protection' => 'Thugs come every night and take what little I have. I need a **Brute** to drive them off.',
            'information' => 'I\'ve lost my way, and I don\'t know what\'s out there any more. I need a **Scout** to tell me.',
            'purse' => 'An evil tax collector took my purse, and now he\'s over in '.$person['tax_collector_space'].'. I need a **Thief** to pickpocket him and bring it back to me.',
        }.' Whoever helps me first earns '.self::POINTS.' points for their team, and I\'ll let all of them through here for free.';
    }
}
