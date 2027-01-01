<?php

namespace App\Challenges\Farm;

use App\States\GameState;
use App\States\TeamState;
use Illuminate\Support\Collection;

class FarmStrangeBedfellows extends FarmRound
{
    const NAME = 'Strange Bedfellows';

    const DESCRIPTION = 'Teams are paired up. If every player on a team is on a space with a player from its partner team at the end of the round, the team gets 50 points.';

    const POINTS = 50;

    public static function key(): string
    {
        return 'farm_strange_bedfellows';
    }

    /**
     * Teams are paired at random. With an odd number of teams, the 3 smallest are partners with each other.
     */
    public function missionData(Collection $spaces): array
    {
        $teams = $this->playersByTeam($this->challenge->game->state())
            ->shuffle()
            ->sortBy(fn ($members) => $members->count())
            ->map(fn ($members) => $members->first()->team_id)
            ->values();

        if ($teams->count() < 2) {
            return ['partners' => []];
        }

        $trio = $teams->count() % 2 === 1 ? $teams->splice(0, 3) : collect();

        return [
            'partners' => $teams->shuffle()->chunk(2)
                ->push($trio)
                ->filter(fn ($group) => $group->isNotEmpty())
                ->map(fn ($group) => $group->values()->toArray())
                ->values()
                ->toArray(),
        ];
    }

    public function mission(): ?string
    {
        $partners = collect($this->data('partners'))
            ->map(fn ($team_ids) => collect($team_ids)->map(fn ($team_id) => TeamState::load($team_id)->name)->join(', ', ' and '));

        if ($partners->isEmpty()) {
            return null;
        }

        return 'These teams are partners this round: '.$partners->implode('; ').'. If every player on your team is on a space with a player from a partner team when this round ends, your team gets '.self::POINTS.' points.';
    }

    public function onChallengeEnded(GameState $game_state)
    {
        $teams = $this->playersByTeam($game_state);

        foreach ($this->data('partners') as $team_ids) {
            foreach ($team_ids as $team_id) {
                $partner_player_ids = $teams->only(array_diff($team_ids, [$team_id]))->flatten()->pluck('id');

                $everyone_met_a_partner = $teams->get($team_id)?->every(fn ($player) => $partner_player_ids
                    ->intersect($this->spaceOf($game_state, $player)['player_ids'] ?? [])
                    ->isNotEmpty());

                if ($everyone_met_a_partner) {
                    $this->awardPoints($team_id, self::POINTS, '🤝', 'Everyone met up with a partner team.');
                }
            }
        }
    }
}
