<?php

namespace App\Support;

use App\Models\Game;
use App\Models\GameMode;
use Illuminate\Support\Collection;

/**
 * Registry that maps game modes (or families of game modes) to the
 * blade components used to showcase them on the home page.
 *
 * Each entry describes:
 *  - slug:        the family identifier
 *  - keywords:    substrings that indicate a mode belongs to this family.
 *                 Match is case-insensitive and ignores spaces/punctuation,
 *                 so "Blood Oaths", "BloodOath", and "blood-oath" all match
 *                 the keyword "bloodoath". Pick keywords specific enough that
 *                 they won't accidentally match unrelated game modes.
 *  - component:   blade component name (under x-game-mode-cards.*) to render
 *  - landing:     blade component that showcases the family on the landing page
 *  - sort:        breaks ties between equally popular families (lower = first)
 *
 * Modes that don't match any family render with the generic card.
 *
 * Families and unmatched modes are always shown most popular first, here and on
 * the landing page. Popularity is how many of their games were completed lately.
 */
class GameModeCardRegistry
{
    public const POPULARITY_WEEKS = 6;

    /**
     * Per-variant metadata for families that have multiple variants
     * (e.g. the pecking-order family). Each variant has its own keywords,
     * emoji, tagline, and a sort weight controlling display order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function families(): array
    {
        return [
            [
                'slug' => 'hot-takes',
                'keywords' => ['hottake', 'tierlist'],
                'component' => 'game-mode-cards.hot-takes',
                'landing' => 'landing.hot-takes',
                'sort' => 10,
                'variants' => [],
            ],
            [
                'slug' => 'elephant',
                'keywords' => ['elephant'],
                'component' => 'game-mode-cards.elephant',
                'landing' => 'landing.elephant',
                'sort' => 15,
                'variants' => [],
            ],
            [
                'slug' => 'commonwealths',
                'keywords' => ['commonwealth'],
                'component' => 'game-mode-cards.commonwealths',
                'landing' => 'landing.commonwealths',
                'sort' => 17,
                'variants' => [],
            ],
            [
                'slug' => 'pecking-order',
                'keywords' => ['peckingorder', 'bloodoath', 'kingmaker', 'pyramidscheme'],
                'component' => 'game-mode-cards.pecking-order',
                'landing' => 'landing.pecking-order',
                'sort' => 20,
                // Variants are matched in array order, so put the most-specific
                // ones FIRST. Any mode in this family that doesn't match a
                // specific variant (e.g. the canonical base game, regardless of
                // what it's named) gets the family fallback below.
                //
                // IMPORTANT: keywords must NOT be substrings of "peckingorder".
                // "king" and "maker" both appear inside "pecKINGorderMAKER" - so
                // they would falsely match the canonical Pecking Order itself.
                'variants' => [
                    [
                        'keywords' => ['bloodoath'],
                        'emoji' => '🩸',
                        'sort' => 1,
                    ],
                    [
                        'keywords' => ['kingmaker', 'crown'],
                        'emoji' => '👑',
                        'sort' => 2,
                    ],
                    [
                        'keywords' => ['pyramidscheme', 'pyramid'],
                        'emoji' => '🔺',
                        'sort' => 3,
                    ],
                    [
                        'keywords' => ['peckingorder'],
                        'emoji' => '🐔',
                        'sort' => 0,
                    ],
                ],
                // Fallback for modes in the family that don't match any
                // variant keyword. Treats them as the base game.
                'fallback_variant' => [
                    'emoji' => '🐔',
                    'sort' => 0,
                ],
            ],
        ];
    }

    /**
     * Look up the variant metadata for a mode within a family. Returns just
     * the emoji and sort weight; the card uses $mode->description for the
     * subtitle so it always reflects what was set in prod.
     *
     * @return array{emoji: string, sort: int}
     */
    public static function variantMetaForMode(string $familySlug, GameMode $mode): array
    {
        $family = collect(self::families())->firstWhere('slug', $familySlug);

        if (! $family || empty($family['variants'])) {
            return ['emoji' => '🎯', 'sort' => 99];
        }

        $normalizedName = self::normalize($mode->name);

        foreach ($family['variants'] as $variant) {
            foreach ($variant['keywords'] as $keyword) {
                if (str_contains($normalizedName, self::normalize($keyword))) {
                    return [
                        'emoji' => $variant['emoji'],
                        'sort' => $variant['sort'] ?? 99,
                    ];
                }
            }
        }

        // Family-level fallback - any mode in the family that didn't match
        // a specific variant keyword gets the "base" treatment.
        if (isset($family['fallback_variant'])) {
            return [
                'emoji' => $family['fallback_variant']['emoji'] ?? '🎯',
                'sort' => $family['fallback_variant']['sort'] ?? 99,
            ];
        }

        return ['emoji' => '🎯', 'sort' => 99];
    }

    /**
     * Normalize a string for comparison: lowercase, ASCII-only, alphanumerics.
     * "Blood Oaths!" -> "bloodoaths"
     * "King-Maker"   -> "kingmaker"
     */
    protected static function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($value));
    }

    /**
     * Group a collection of game modes into an ordered list of "card payloads"
     * ready to render on the home page. Each payload is:
     *  [
     *      'component' => 'game-mode-cards.foo',
     *      'modes'     => Collection<GameMode>,  // one or more
     *      'popularity' => int,                  // games completed lately
     *      'sort'      => int,                   // breaks ties
     *  ]
     *
     * Modes not matched by any family are returned individually under the
     * generic component.
     *
     * @param  Collection<int, GameMode>  $modes
     * @return Collection<int, array{component: string, modes: Collection<int, GameMode>, popularity: int, sort: int}>
     */
    public static function groupForDisplay(Collection $modes): Collection
    {
        $payloads = collect();
        $unmatched = $modes->keyBy('id');
        $completed = self::completedGamesByMode();
        $popularity = self::popularityByFamily($completed);

        foreach (self::families() as $family) {
            $matched = $modes->filter(fn (GameMode $mode) => self::belongsToFamily($mode, $family));

            if ($matched->isEmpty()) {
                continue;
            }

            $payloads->push([
                'component' => $family['component'],
                'modes' => $matched->values(),
                'popularity' => $popularity[$family['slug']],
                'sort' => $family['sort'],
            ]);

            foreach ($matched as $matched_mode) {
                $unmatched->forget($matched_mode->id);
            }
        }

        // Each unmatched mode renders as its own generic card. When tied,
        // they go after the families (preserving the modes' original order).
        $unmatchedIndex = 100;
        foreach ($unmatched as $mode) {
            $payloads->push([
                'component' => 'game-mode-cards.generic',
                'modes' => collect([$mode]),
                'popularity' => $completed[$mode->id] ?? 0,
                'sort' => $unmatchedIndex++,
            ]);
        }

        return self::mostPopularFirst($payloads);
    }

    /**
     * The landing page component of every family, most popular first.
     *
     * @return Collection<int, string>
     */
    public static function landingComponents(): Collection
    {
        $popularity = self::popularityByFamily(self::completedGamesByMode());

        $families = collect(self::families())
            ->map(fn ($family) => [...$family, 'popularity' => $popularity[$family['slug']]]);

        return self::mostPopularFirst($families)->pluck('landing');
    }

    /** The mode that a family's "Play now" button starts, if the public can play one */
    public static function modeToPlay(string $familySlug): ?GameMode
    {
        $family = collect(self::families())->firstWhere('slug', $familySlug);

        if (! $family) {
            return null;
        }

        // Single-player modes have no lobby, so they come last
        return GameMode::where('is_public', true)->get()
            ->filter(fn (GameMode $mode) => self::belongsToFamily($mode, $family))
            ->sortBy(fn (GameMode $mode) => ($mode->max_players === 1 ? 1000 : 0) + self::variantMetaForMode($familySlug, $mode)['sort'])
            ->first();
    }

    protected static function mostPopularFirst(Collection $items): Collection
    {
        return $items->sortBy([['popularity', 'desc'], ['sort', 'asc']])->values();
    }

    protected static function belongsToFamily(GameMode $mode, array $family): bool
    {
        $normalizedName = self::normalize($mode->name);

        return collect($family['keywords'])
            ->contains(fn ($keyword) => str_contains($normalizedName, self::normalize($keyword)));
    }

    /**
     * How many games each mode completed lately, by mode id. Games don't record
     * when they ended, so this goes by their schedule. Games with no time limit
     * have none, but ending is the last thing that updates them.
     *
     * @return Collection<int, int>
     */
    protected static function completedGamesByMode(): Collection
    {
        return Game::query()
            ->where('status', 'ended')
            ->whereNotNull('game_mode_id')
            ->whereRaw('COALESCE(ends_at, updated_at) >= ?', [now()->subWeeks(self::POPULARITY_WEEKS)])
            ->groupBy('game_mode_id')
            ->selectRaw('game_mode_id, COUNT(*) as completed')
            ->toBase()
            ->pluck('completed', 'game_mode_id')
            ->map(fn ($completed) => (int) $completed);
    }

    /**
     * Archived and hidden modes count too: their games were still that game.
     *
     * @param  Collection<int, int>  $completed
     * @return Collection<string, int>
     */
    protected static function popularityByFamily(Collection $completed): Collection
    {
        $modes = GameMode::withoutGlobalScope('not_archived')->findMany($completed->keys());

        return collect(self::families())->mapWithKeys(fn ($family) => [
            $family['slug'] => $modes
                ->filter(fn (GameMode $mode) => self::belongsToFamily($mode, $family))
                ->sum(fn (GameMode $mode) => $completed[$mode->id]),
        ]);
    }
}
