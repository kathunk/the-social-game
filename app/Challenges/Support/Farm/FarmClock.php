<?php

namespace App\Challenges\Support\Farm;

use App\States\ChallengeState;
use App\States\GameState;
use Illuminate\Support\Carbon;

/**
 * Farm time is measured in rounds: 1.0 is the start of round 1, and 2.5 is halfway through round 2.
 * Everything in the farm that happens over time is a fraction of a round, so it scales to any round length.
 */
class FarmClock
{
    public static function now(GameState $game): float
    {
        $round = $game->currentChallenge();
        $length = self::roundLengthInSeconds($round);

        // time stands still in a round with no end time, and moves on when the next round starts
        if ($length === null) {
            return (float) $round->round_number;
        }

        $elapsed = $round->starts_at->diffInSeconds(now()) / $length;

        return $round->round_number + min(1, max(0, $elapsed));
    }

    /**
     * When the given farm time will come, or null if the game will be over by then.
     */
    public static function momentOf(GameState $game, float $time): ?Carbon
    {
        $round = $game->challenges()->firstWhere('round_number', (int) floor($time));
        $length = $round ? self::roundLengthInSeconds($round) : null;

        if ($length === null) {
            return null;
        }

        return $round->starts_at->copy()->addMilliseconds((int) round(($time - floor($time)) * $length * 1000));
    }

    public static function roundLengthInSeconds(ChallengeState $round): ?float
    {
        if (! $round->starts_at || ! $round->ends_at) {
            return null;
        }

        return max(1, $round->starts_at->diffInSeconds($round->ends_at));
    }
}
