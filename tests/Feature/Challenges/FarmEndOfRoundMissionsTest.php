<?php

use App\Challenges\Farm\FarmBlight;
use App\Challenges\Farm\FarmEagleEye;
use App\Challenges\Farm\FarmFamilyReunion;
use App\Challenges\Farm\FarmFlood;
use App\Challenges\Farm\FarmFourWinds;
use App\Challenges\Farm\FarmKingsGranary;
use App\Challenges\Farm\FarmLocusts;
use App\Challenges\Farm\FarmPilgrimage;
use App\Challenges\Farm\FarmRound;
use App\Challenges\Farm\FarmStrangeBedfellows;
use App\Challenges\Farm\FarmTaxDay;
use App\Challenges\Farm\FarmThreesACrowd;
use App\Events\Farm\PlayerJoinedFarmTeam;
use App\Events\Farm\PlayerMovedInFarm;
use App\Jobs\ProgressChallenge;
use App\Livewire\GameDashboard;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\Notifications\ChallengeStartedNotification;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    $this->freezeSecond();

    // one plain round for everyone to set up in, and then the mission
    $this->start = function (string $mission, int $teams = 3) {
        $this->mockGameTemplate(
            challenges: [
                ['challenge_keys' => [FarmRound::key()], 'duration' => 50],
                ['challenge_keys' => [$mission], 'duration' => 50],
                ['challenge_keys' => [FarmRound::key()], 'duration' => 50],
            ],
            type: 'team',
            modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
            scoreboard_type: 'hide_until_end',
        );

        $this->createGame();
        $this->players = collect(range(0, $teams - 1))->map(fn () => $this->createPlayer());
        $this->helper = $this->createPlayer();
        $this->game->start();

        foreach ($this->players as $i => $player) {
            ($this->dashboard)($player)
                ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
                ->set('round_properties.'.FarmTeams::key().'.noun', ['Turnips', 'Wombats', 'Zucchinis', 'Plums'][$i])
                ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
                ->assertHasNoErrors();
        }

        // the helper is on the first team, and everyone waits in the same far field
        PlayerJoinedFarmTeam::fire(
            player_id: $this->helper->id,
            team_id: $this->players[0]->fresh()->team_id,
            game_id: $this->game->id,
            modifier_id: ($this->modifier)(FarmTeams::key())->id,
        );
        $this->players->push($this->helper)->each(fn ($player) => ($this->goTo)($player, 'C3'));
        $this->players->pop();
    };

    $this->endRound = function () {
        $this->travelTo($this->game->fresh()->currentChallenge->ends_at);
        ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    };

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->dashboard = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);
    $this->space = fn (string $label) => collect(($this->modifier)(FarmMap::key())->modifier_data)->first(fn ($space) => FarmMap::label($space) === $label);
    $this->town = fn () => FarmMap::label(collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('npc', 'broker'));
    $this->target = fn () => $this->game->fresh()->currentChallenge->challenge_data['target_space'];

    $this->goTo = fn ($player, string $label) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $player->id,
        origin_space: null,
        destination_space: ($this->space)($label),
    );

    $this->editSpace = function (string $label, array $changes) {
        $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
        $map->modifier_data = collect($map->modifier_data)
            ->map(fn ($space) => FarmMap::label($space) === $label ? [...$space, ...$changes] : $space)
            ->toArray();
        ($this->modifier)(FarmMap::key())->updateModelWithStateData();
    };

    $this->hear = function ($player) {
        ($this->goTo)($player, FarmMap::label(collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('npc', 'crier')));

        return ($this->dashboard)($player);
    };

    $this->scores = fn () => $this->players->map(fn ($player) => $player->fresh()->team->score)->all();
    $this->goods = fn ($player) => ($this->modifier)(FarmActions::key())->modifier_data[$player->id];
    $this->actions = fn ($player) => ($this->modifier)(FarmActions::key())->handler()->playerActions($player->fresh())['actions'];
});

it('rewards the team with a silo where the king wants it', function () {
    ($this->start)(FarmKingsGranary::key());
    ($this->endRound)();

    $target = ($this->target)();
    expect(FarmMap::allowsSilos(($this->space)($target)))->toBeTrue();
    ($this->hear)($this->players[0])->assertSee('The king wants grain kept at '.$target);

    ($this->editSpace)($target, ['silo_status' => ['level' => 1, 'owner_team_id' => $this->players[1]->fresh()->team_id, 'amount' => 0, 'flour' => 0, 'capacity' => 20]]);
    ($this->endRound)();

    expect(($this->scores)())->toBe([0, 20, 0]);
});

it('gives pilgrims bonus actions in the next round', function () {
    ($this->start)(FarmPilgrimage::key());
    ($this->endRound)();

    ($this->hear)($this->players[0])->assertSee('Make a pilgrimage to '.($this->target)());
    ($this->goTo)($this->players[1], ($this->target)());
    ($this->endRound)();

    expect(($this->actions)($this->players[0]))->toBe(20);
    expect(($this->actions)($this->players[1]))->toBe(25);
});

it('pays by team size for players in the four far corners', function () {
    ($this->start)(FarmFourWinds::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('one of the 4 far corners');
    ($this->goTo)($this->players[0], 'C3');

    // half of a team of 2, all of a team of 1, and somebody on an edge
    ($this->goTo)($this->helper, 'A1');
    ($this->goTo)($this->players[1], 'J20');
    ($this->goTo)($this->players[2], 'A19');
    ($this->endRound)();

    expect(($this->scores)())->toBe([15, 30, 0]);
});

it('pays depending on how many teams are in town', function (int $teams_in_town, array $scores) {
    ($this->start)(FarmThreesACrowd::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('If town is empty when this round ends');
    ($this->goTo)($this->players[0], 'C3');

    $this->players->take($teams_in_town)->each(fn ($player) => ($this->goTo)($player, ($this->town)()));
    ($this->endRound)();

    expect(($this->scores)())->toBe($scores);
})->with([
    [0, [5, 5, 5]],
    [1, [20, 0, 0]],
    [2, [20, 20, 0]],
    [3, [-10, -10, -10]],
]);

it('rewards teams that are all together', function () {
    ($this->start)(FarmFamilyReunion::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('every player on your team is on the same space');
    ($this->goTo)($this->players[0], 'H8');
    ($this->endRound)();

    // the first player is away from their teammate, and the other teams only have one player
    expect(($this->scores)())->toBe([0, 10, 10]);
});

it('rewards a bigger team for being together too', function () {
    ($this->start)(FarmFamilyReunion::key(), teams: 1);
    ($this->endRound)();
    ($this->endRound)();

    expect(($this->scores)())->toBe([10]);
});

it('takes everything players are holding in the blight', function () {
    ($this->start)(FarmBlight::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('A blight is coming');

    $state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
    $state->modifier_data[$this->players[0]->id] = [...$state->modifier_data[$this->players[0]->id], 'grain' => 7, 'flour' => 3];
    ($this->endRound)();

    expect(($this->goods)($this->players[0]))->toMatchArray(['grain' => 0, 'flour' => 0]);
    expect(($this->actions)($this->players[0]))->toBe(0);

    // they refill as usual afterwards
    $this->travel(4)->minutes();
    expect(($this->actions)($this->players[0]))->toBe(2);
});

it('washes away bridges, except in town', function () {
    ($this->start)(FarmFlood::key());

    $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
    foreach ($map->modifier_data as $space) {
        foreach ($space['river_sides'] as $side) {
            $map->modifier_data = FarmMap::addToSide($map->modifier_data, $space['x-index'], $space['y-index'], $side, 'bridge_sides');
        }
    }
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('A flood is coming');
    ($this->endRound)();

    $bridges = collect(($this->modifier)(FarmMap::key())->modifier_data)->filter(fn ($space) => $space['bridge_sides'] !== []);
    $in_town = $bridges->where('type', 'town');
    $outside = $bridges->where('type', '!=', 'town');

    expect($in_town)->not->toBeEmpty();
    $outside->each(fn ($space) => collect($space['bridge_sides'])->each(
        fn ($side) => expect($in_town->contains(fn ($town) => FarmMap::sideBetween($space, $town) === $side))->toBeTrue(),
    ));
});

it('rewards the player who has seen the most spaces', function () {
    ($this->start)(FarmEagleEye::key());

    // exploring before the mission counts
    ($this->goTo)($this->players[1], 'F10');
    ($this->goTo)($this->players[1], 'F15');
    ($this->goTo)($this->players[1], 'C3');
    ($this->endRound)();
    ($this->hear)($this->players[1])->assertSee('seen the most of the map');

    // and so does leveling up without moving: a level 3 scout sees 40 spaces besides their own
    ($this->goTo)($this->players[2], 'E10');
    $skills = ModifierState::load(($this->modifier)(FarmSkills::key())->id);
    $skills->modifier_data[$this->players[2]->id]['skills']['Scout'] = 3;
    ($this->endRound)();

    expect(($this->scores)())->toBe([0, 0, 30]);
});

it('takes half of what is in every silo', function () {
    ($this->start)(FarmTaxDay::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('The tax collector is coming');

    ($this->editSpace)('D4', ['silo_status' => ['level' => 1, 'owner_team_id' => $this->players[1]->fresh()->team_id, 'amount' => 9, 'flour' => 4, 'capacity' => 20]]);
    ($this->endRound)();

    expect(($this->space)('D4')['silo_status'])->toMatchArray(['amount' => 5, 'flour' => 2]);
    expect(collect(($this->space)('D4')['history'])->last()['message'])->toBe('The tax collector took 4 grain and 2 flour from the silo.');
});

it('feeds fields that touch each other to the locusts', function () {
    ($this->start)(FarmLocusts::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('Locusts are coming');

    // D4 and E4 touch, F5 only touches E4 at a corner
    foreach (['D4' => 0, 'E4' => 1, 'F5' => 0] as $label => $owner) {
        ($this->editSpace)($label, ['field_status' => ['level' => 1, 'owner_team_id' => $this->players[$owner]->fresh()->team_id, 'planted_at' => 2.5, 'harvested' => 0]]);
    }
    ($this->endRound)();

    expect(($this->space)('D4')['field_status']['level'])->toBeNull();
    expect(($this->space)('E4')['field_status']['level'])->toBeNull();
    expect(($this->space)('F5')['field_status']['level'])->toBe(1);
});

it('rewards teams when every player is with a partner', function () {
    ($this->start)(FarmStrangeBedfellows::key(), teams: 2);
    ($this->endRound)();
    ($this->hear)($this->players[0])
        ->assertSee('These teams are partners this round')
        ->assertSee('Jejune Turnips')
        ->assertSee('Jejune Wombats');
    ($this->goTo)($this->players[0], 'H8');
    ($this->endRound)();

    // the helper is with the other team, but their teammate is somewhere else
    expect(($this->scores)())->toBe([0, 50]);
});

it('puts the 3 smallest teams together when there is an odd number of teams', function () {
    ($this->start)(FarmStrangeBedfellows::key(), teams: 3);
    ($this->endRound)();

    $partners = $this->game->fresh()->currentChallenge->challenge_data['partners'];
    expect($partners)->toHaveCount(1);
    expect($partners[0])->toEqualCanonicalizing($this->players->map(fn ($player) => $player->fresh()->team_id)->all());

    // any partner will do
    ($this->goTo)($this->players[2], 'H8');
    ($this->endRound)();
    expect(($this->scores)())->toBe([50, 50, 0]);
});

it('keeps the name of the mission out of notifications', function () {
    ($this->start)(FarmFlood::key(), teams: 1);
    ($this->endRound)();

    $notification = new ChallengeStartedNotification($this->game->fresh()->currentChallenge, $this->game->fresh(), $this->players[0]->fresh());
    $user = $this->players[0]->user;

    $messages = [
        json_encode($notification->toDiscord($user)),
        $notification->toTelegram($user),
        json_encode($notification->toWebPush($user)),
        (string) $notification->toMail($user)->render(),
    ];

    foreach ($messages as $message) {
        expect($message)->toContain('The next challenge starts now: Round 2')->not->toContain('Flood');
    }
});
