<?php

namespace App\Challenges\Support\Farm;

use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\States\GameState;
use App\States\ModifierState;
use App\States\PlayerState;
use App\States\TeamState;
use Illuminate\Support\Collection;

/**
 * What farm missions need in onChallengeEnded. These change state directly, so only call them
 * from hooks that run while an event is being applied.
 */
trait ResolvesFarmMissions
{
    /**
     * Farm time at the end of the current round, which is also the start of the next one.
     */
    protected function endOfRound(GameState $game): float
    {
        return $game->currentChallenge()->round_number + 1;
    }

    protected function mapState(GameState $game): ModifierState
    {
        return $game->modifiers()->firstWhere('class_key', FarmMap::key());
    }

    /**
     * Active players, grouped by the id of their team.
     */
    protected function playersByTeam(GameState $game): Collection
    {
        return $game->player_ids
            ->map(fn ($player_id) => PlayerState::load($player_id))
            ->filter(fn ($player) => $player->status === 'active' && $player->team_id !== null)
            ->groupBy('team_id');
    }

    protected function spaceOf(GameState $game, PlayerState $player): ?array
    {
        return collect($this->mapState($game)->modifier_data)
            ->first(fn ($space) => in_array($player->id, $space['player_ids']));
    }

    protected function awardPoints(int $team_id, int $points, string $icon, string $description): void
    {
        TeamState::load($team_id)->addToScoreHistory($icon, $points, $description);
    }

    /**
     * Bonus actions can go above the limit, and then the player gains no more until they are back under it.
     */
    protected function giveBonusActions(GameState $game, PlayerState $player, int $bonus): void
    {
        $actions = $game->modifiers()->firstWhere('class_key', FarmActions::key());

        $player_data = FarmActions::settle($actions->modifier_data[$player->id], $this->endOfRound($game));
        $player_data['actions'] += $bonus;

        $actions->modifier_data[$player->id] = $player_data;
    }

    protected function updateSpaces(GameState $game, callable $callback): void
    {
        $map = $this->mapState($game);

        $map->modifier_data = collect($map->modifier_data)->map($callback)->toArray();
    }

    protected function withHistory(GameState $game, array $space, string $emoji, string $message): array
    {
        $space['history'][] = [
            'farm_time' => $this->endOfRound($game),
            'emoji' => $emoji,
            'message' => $message,
        ];

        return $space;
    }
}
