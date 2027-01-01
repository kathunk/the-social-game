<?php

namespace App\Challenges\Farm;

use App\States\PlayerState;
use Illuminate\Support\Collection;

class FarmPoachingSeason extends FarmRound
{
    const NAME = 'Poaching Season';

    const DESCRIPTION = 'Each player who joins a team this round brings it 5 points. Nobody can join the same team twice.';

    const POINTS = 5;

    public static function key(): string
    {
        return 'farm_poaching_season';
    }

    public function missionData(Collection $spaces): array
    {
        return ['recruits' => []];
    }

    public function mission(): ?string
    {
        return 'Every player who leaves their team to join yours this round brings you '.self::POINTS.' extra points. Nobody can join the same team twice before the round ends.';
    }

    public function canJoinTeam(int $player_id, int $team_id): bool
    {
        return ! in_array($team_id, $this->data('recruits')[$player_id] ?? []);
    }

    public function onPlayerRecruited(PlayerState $player, int $team_id): void
    {
        $this->challenge_state->challenge_data['recruits'][$player->id][] = $team_id;

        $this->awardPoints($team_id, self::POINTS, '🎣', 'Poached '.$player->name.'.');
    }
}
