<?php

namespace Database\Seeders\Farm;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use App\Challenges\Farm\FarmAlmsForThePoor;
use App\Challenges\Farm\FarmBakersWeek;
use App\Challenges\Farm\FarmBlight;
use App\Challenges\Farm\FarmDayOfRest;
use App\Challenges\Farm\FarmDrought;
use App\Challenges\Farm\FarmEagleEye;
use App\Challenges\Farm\FarmFamilyReunion;
use App\Challenges\Farm\FarmFlood;
use App\Challenges\Farm\FarmFourWinds;
use App\Challenges\Farm\FarmGleaners;
use App\Challenges\Farm\FarmGlut;
use App\Challenges\Farm\FarmHarvestFestival;
use App\Challenges\Farm\FarmHonorAmongThieves;
use App\Challenges\Farm\FarmKingsGranary;
use App\Challenges\Farm\FarmLocusts;
use App\Challenges\Farm\FarmNightSchool;
use App\Challenges\Farm\FarmPilgrimage;
use App\Challenges\Farm\FarmPoachingSeason;
use App\Challenges\Farm\FarmRumblingMountain;
use App\Challenges\Farm\FarmStrangeBedfellows;
use App\Challenges\Farm\FarmTaxDay;
use App\Challenges\Farm\FarmThreesACrowd;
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

        $missions = [
            FarmAlmsForThePoor::key(),
            FarmBakersWeek::key(),
            FarmEagleEye::key(),
            FarmFamilyReunion::key(),
            FarmFourWinds::key(),
            FarmGlut::key(),
            FarmHonorAmongThieves::key(),
            FarmKingsGranary::key(),
            FarmThreesACrowd::key(),
        ];

        $early_missions = [
            FarmHarvestFestival::key(),
        ];

        // these only matter if there is another round to play, so they never come up in the last one
        $lasting_missions = [
            FarmDayOfRest::key(),
            FarmDrought::key(),
            FarmNightSchool::key(),
            FarmPilgrimage::key(),
            FarmRumblingMountain::key(),
            FarmTownHall::key(),
        ];

        // and these need teams that have had time to build something
        $middle_missions = [
            FarmBlight::key(),
            FarmFlood::key(),
            FarmGleaners::key(),
            FarmLocusts::key(),
            FarmPoachingSeason::key(),
            FarmStrangeBedfellows::key(),
            FarmTaxDay::key(),
        ];

        $template_id = GameTemplateAdded::fire(
            game_mode_id: $mode_id,
            name: 'Farm Template 1',
            type: 'team',
            is_public: true,
            team_names: [],
            // each round gets a random mission from its list, and only repeats one once the whole list has come up
            challenges: collect([
                [...$missions, ...$early_missions],
                ...array_fill(0, 2, [...$missions, ...$early_missions, ...$lasting_missions]),
                ...array_fill(0, 6, [...$missions, ...$middle_missions, ...$lasting_missions]),
                [...$missions, FarmStrangeBedfellows::key()],
            ])->map(fn ($missions) => [
                'challenge_keys' => $missions,
                'duration' => 12 * 60,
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
