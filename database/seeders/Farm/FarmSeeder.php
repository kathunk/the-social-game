<?php

namespace Database\Seeders\Farm;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use App\Challenges\Farm\FarmBakersWeek;
use App\Challenges\Farm\FarmDayOfRest;
use App\Challenges\Farm\FarmHarvestFestival;
use App\Challenges\Farm\FarmRound;
use App\Challenges\Farm\FarmTownHall;
use App\Events\GameModeAdded;
use App\Events\GameTemplateAdded;
use App\Models\Game;
use App\Models\GameMode;
use App\Models\GameTemplate;
use App\Models\User;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use Illuminate\Database\Seeder;
use Thunk\Verbs\Facades\Verbs;

class FarmSeeder extends Seeder
{
    public function run(): void
    {
        Verbs::commitImmediately();

        $mode_id = GameModeAdded::fire(
            name: 'Farm',
            description: 'Farm stuff',
            pre_game_lobby_message: '<h1>Farm stuff</h1><p>Farm stuff</p>',
            type: 'team',
            min_players: 0,
            max_players: 10000,
            is_public: true,
            players_can_join_late: false,
            scoreboard_type: 'hide_until_end',
        )->game_mode_id;

        $mode = GameMode::find($mode_id);

        $template_id = GameTemplateAdded::fire(
            game_mode_id: $mode_id,
            name: 'Farm Template 1',
            type: 'team',
            is_public: true,
            team_names: [],
            // each round gets a random mission from its list, with no repeats if possible.
            // bonus actions or a closed merchant would be pointless or cruel in the final round.
            challenges: collect([
                [FarmTownHall::key(), FarmHarvestFestival::key()],
                [FarmTownHall::key(), FarmHarvestFestival::key(), FarmDayOfRest::key()],
                [FarmTownHall::key(), FarmDayOfRest::key(), FarmBakersWeek::key()],
                [FarmTownHall::key(), FarmDayOfRest::key(), FarmBakersWeek::key()],
                [FarmRound::key()],
            ])->map(fn ($missions) => [
                'challenge_keys' => $missions,
                'duration' => 24 * 60,
            ])->toArray(),
            modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
            players_can_join_late: false,
        )->game_template_id;

        $template = GameTemplate::find($template_id);

        $john = User::firstWhere('email', 'john@thunk.dev');

        $game = Game::fromTemplate(
            template: $template,
            game_mode: $mode,
            user: $john,
            is_public: false,
            requires_admin_approval_to_join: false,
        );

        $game->refresh();

        $users = User::where('email', '!=', 'john@thunk.dev')->take(10)->get();

        foreach ($users as $user) {
            $user->requestToJoinGame($game);
        }

        $game->start();
    }
}
