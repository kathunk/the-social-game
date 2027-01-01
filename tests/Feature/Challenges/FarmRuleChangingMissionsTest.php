<?php

use App\Challenges\Farm\FarmAlmsForThePoor;
use App\Challenges\Farm\FarmDrought;
use App\Challenges\Farm\FarmGleaners;
use App\Challenges\Farm\FarmGlut;
use App\Challenges\Farm\FarmHonorAmongThieves;
use App\Challenges\Farm\FarmNightSchool;
use App\Challenges\Farm\FarmPoachingSeason;
use App\Challenges\Farm\FarmRound;
use App\Challenges\Farm\FarmRumblingMountain;
use App\Events\Farm\PlayerGroundGrainInFarm;
use App\Events\Farm\PlayerJoinedFarmTeam;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerRequestedToJoinFarmTeam;
use App\Jobs\ProgressChallenge;
use App\Livewire\GameDashboard;
use App\Livewire\SecretsPage;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Exceptions\EventNotValidForCurrentState;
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
    $this->press = fn ($player, string $action, array $properties = []) => collect($properties)
        ->reduce(
            fn ($page, $value, $property) => $page->set('round_properties.'.FarmActions::key().'.'.$property, $value),
            ($this->dashboard)($player),
        )
        ->call('callClassAction', $action, 'modifier', FarmActions::key());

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
        ($this->goTo)($player, $this->game->fresh()->currentChallenge->challenge_data['crier_space']);

        return ($this->dashboard)($player);
    };

    $this->scores = fn () => $this->players->map(fn ($player) => $player->fresh()->team->score)->all();
    $this->give = function ($player, array $goods) {
        $state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
        $state->modifier_data[$player->id] = [...$state->modifier_data[$player->id], ...$goods];
        ($this->modifier)(FarmActions::key())->updateModelWithStateData();
    };

    $this->teach = function ($player, string $skill, int $level) {
        $state = ModifierState::load(($this->modifier)(FarmSkills::key())->id);
        $state->modifier_data[$player->id]['skills'][$skill] = $level;
        ($this->modifier)(FarmSkills::key())->updateModelWithStateData();
    };

    $this->goods = fn ($player) => ($this->modifier)(FarmActions::key())->modifier_data[$player->id];
});

it('splits points among teams by how much grain they gave to the poor', function () {
    ($this->start)(FarmAlmsForThePoor::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('collecting grain for the poor');

    foreach ([12, 6] as $i => $grain) {
        ($this->goTo)($this->players[$i], ($this->town)());
        ($this->give)($this->players[$i], ['grain' => $grain, 'flour' => 1]);
        ($this->press)($this->players[$i], 'bankGrain', ['bank_amount' => $grain.'-grain'])->assertHasNoErrors();
    }

    // the merchant doesn't want flour, or pay for anything
    ($this->press)($this->players[0], 'bankGrain', ['bank_amount' => '1-flour']);
    expect(($this->goods)($this->players[0])['flour'])->toBe(1);
    expect(($this->scores)())->toBe([0, 0, 0]);

    ($this->endRound)();
    expect(($this->scores)())->toBe([33, 16, 0]);
});

it('drops prices to nothing over the round during the glut', function () {
    ($this->start)(FarmGlut::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('his prices keep dropping');

    ($this->goTo)($this->players[0], ($this->town)());
    ($this->give)($this->players[0], ['grain' => 5, 'flour' => 5]);
    ($this->dashboard)($this->players[0])->assertSee('Grain is worth 4 points each. Flour is worth 8 points each.')->assertSee('Prices drop in');

    // a quarter of the way through
    $this->travel(750)->seconds();
    ($this->dashboard)($this->players[0])->assertSee('Grain is worth 3 points each. Flour is worth 6 points each.');
    ($this->press)($this->players[0], 'bankGrain', ['bank_amount' => '5-grain']);
    expect(($this->scores)()[0])->toBe(15);

    // almost over
    $this->travel(36)->minutes();
    ($this->dashboard)($this->players[0])->assertSee('Flour is worth 1 point each.');

    $this->travel(90)->seconds();
    ($this->dashboard)($this->players[0])->assertSee('The merchant is closed this round.')->assertDontSee('Prices drop in');
});

it('rewards the team that pickpockets the most', function () {
    ($this->start)(FarmHonorAmongThieves::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('The team that pickpockets the most');
    ($this->goTo)($this->players[0], 'C3');

    ($this->teach)($this->players[0], 'Thief', 1);
    ($this->teach)($this->players[1], 'Thief', 1);

    // 4 flour counts for more than 7 grain
    ($this->give)($this->players[2], ['grain' => 7]);
    ($this->press)($this->players[0], 'pickpocketOpponent', ['pickpocket_target_id' => (string) $this->players[2]->id]);
    ($this->give)($this->players[2], ['flour' => 4]);
    ($this->press)($this->players[1], 'pickpocketOpponent', ['pickpocket_target_id' => (string) $this->players[2]->id]);
    expect(($this->goods)($this->players[0])['grain'])->toBe(7);
    expect(($this->goods)($this->players[1])['flour'])->toBe(4);

    ($this->endRound)();
    expect(($this->scores)())->toBe([0, 50, 0]);
});

it('rewards nobody when nobody pickpockets', function () {
    ($this->start)(FarmHonorAmongThieves::key(), teams: 1);
    ($this->endRound)();
    ($this->endRound)();

    expect(($this->scores)())->toBe([0]);
});

it('lets players walk across the river in a drought, but stops the mills', function () {
    ($this->start)(FarmDrought::key());

    $cross = function () {
        ($this->dashboard)($this->players[0])
            ->set('round_properties.'.FarmMap::key().'.selected_space', 'D3')
            ->call('callClassAction', 'move', 'modifier', FarmMap::key());

        return in_array($this->players[0]->id, ($this->space)('D3')['player_ids']);
    };

    ($this->editSpace)('C3', ['type' => 'grass', 'river_sides' => ['east'], 'bridge_sides' => [], 'mill_exists' => true]);
    ($this->editSpace)('D3', ['type' => 'grass', 'river_sides' => ['west'], 'bridge_sides' => []]);
    ($this->give)($this->players[0], ['grain' => 4]);
    expect($cross())->toBeFalse();
    ($this->dashboard)($this->players[0])->assertSee('Grind grain');

    ($this->endRound)();
    ($this->dashboard)($this->players[0])->assertSee('the mill is not working')->assertDontSee('Grind grain');
    expect(fn () => PlayerGroundGrainInFarm::fire(
        player_id: $this->players[0]->id,
        team_id: $this->players[0]->fresh()->team_id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        x_index: 2,
        y_index: 2,
        flour_amount: 1,
    ))->toThrow(EventNotValidForCurrentState::class, 'the river is dry');

    expect($cross())->toBeTrue();
    ($this->hear)($this->players[0])->assertSee('The river has dried up');
});

it('says exactly when the volcano will erupt', function () {
    ($this->start)(FarmRumblingMountain::key());
    $volcano = collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('type', 'volcano');
    ($this->editSpace)(FarmMap::label($volcano), ['erupts_at' => [2.5], 'eruptions' => 0]);
    ($this->endRound)();

    $erupts_at = $this->game->fresh()->currentChallenge->starts_at->copy()->addMinutes(25);
    ($this->hear)($this->players[0])
        ->assertSee('I know exactly when it will erupt next')
        ->assertSee('Erupts in')
        ->assertSeeHtml('moment: '.$erupts_at->getTimestampMs());

    $this->travel(25)->minutes();
    $this->artisan('app:progress-games');
    ($this->hear)($this->players[0])->assertSee('It will not erupt again')->assertDontSee('Erupts in');
});

it('lets anyone harvest any field', function () {
    ($this->start)(FarmGleaners::key());
    ($this->editSpace)('C3', ['type' => 'grass', 'field_status' => ['level' => 2, 'owner_team_id' => $this->players[1]->fresh()->team_id, 'planted_at' => 1.0, 'harvested' => 0]]);

    $this->travel(45)->minutes();
    ($this->dashboard)($this->players[0])->assertSee('Stage: mature')->assertDontSee('Harvest ');

    ($this->endRound)();
    ($this->press)($this->players[0], 'harvestField');
    expect(($this->goods)($this->players[0])['grain'])->toBe(10);
    ($this->hear)($this->players[0])->assertSee('anyone can harvest any ripe field');
});

it('pays teams for poaching players, once per player and team', function () {
    ($this->start)(FarmPoachingSeason::key());
    ($this->endRound)();

    $team_ids = $this->players->map(fn ($player) => $player->fresh()->team_id);
    $page = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => ($this->modifier)(FarmTeams::key())]);
    $component = fn ($player) => ($this->modifier)(FarmTeams::key())->handler()->frontendComponentForDedicatedPage($player->fresh());
    $poach = function (int $to) use ($team_ids, $page, $component) {
        $page($this->helper)
            ->set('round_properties.'.FarmTeams::key().'.team_id', (string) $team_ids[$to])
            ->call('callClassAction', 'requestToJoin', 'modifier', FarmTeams::key(), $component($this->helper));
        $page($this->players[$to])
            ->set('round_properties.'.FarmTeams::key().'.player_id', (string) $this->helper->id)
            ->call('callClassAction', 'acceptRequestToJoin', 'modifier', FarmTeams::key(), $component($this->players[$to]));
    };

    $poach(1);
    expect($this->helper->fresh()->team_id)->toBe($team_ids[1]);
    expect(($this->scores)())->toBe([0, 5, 0]);

    $poach(0);
    expect(($this->scores)())->toBe([5, 5, 0]);

    // they already joined this team
    $page($this->helper)->assertSee('Request to join')->assertSee('Jejune Zucchinis')->assertDontSee('Jejune Wombats');
    expect(fn () => PlayerRequestedToJoinFarmTeam::fire(
        player_id: $this->helper->id,
        team_id: $team_ids[1],
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmTeams::key())->id,
    ))->toThrow(EventNotValidForCurrentState::class, 'already joined this team');

    // until the next round, when it no longer pays
    ($this->hear)($this->players[2])->assertSee('Every player who leaves their team to join yours');
    ($this->endRound)();
    $poach(1);
    expect($this->helper->fresh()->team_id)->toBe($team_ids[1]);
    expect(($this->scores)())->toBe([5, 5, 0]);
});

it('resets skills for free', function () {
    ($this->start)(FarmNightSchool::key());
    ($this->endRound)();
    ($this->hear)($this->players[0])->assertSee('reset your skills for free');

    ($this->teach)($this->players[0], 'Scout', 1);
    ($this->give)($this->players[0], ['grain' => 3]);
    ($this->goTo)($this->players[0], FarmMap::label(collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('npc', 'professor')));
    ($this->press)($this->players[0], 'resetSkills');

    expect(($this->modifier)(FarmSkills::key())->modifier_data[$this->players[0]->id]['skills']['Scout'])->toBe(0);
    expect(($this->goods)($this->players[0])['grain'])->toBe(3);

    ($this->endRound)();
    ($this->dashboard)($this->players[0])->assertSee('In exchange for 20 grain')->assertDontSee('Reset skills');
});

it('can handle a verbs replay', function () {
    ($this->start)(FarmGlut::key(), teams: 1);
    ($this->endRound)();
    ($this->goTo)($this->players[0], ($this->town)());
    ($this->give)($this->players[0], ['grain' => 5]);
    $this->travel(750)->seconds();
    ($this->press)($this->players[0], 'bankGrain', ['bank_amount' => '5-grain']);
    $crier_space = $this->game->fresh()->currentChallenge->challenge_data['crier_space'];
    expect(($this->scores)())->toBe([15]);

    // the price has dropped since, but the replay uses the one they were paid
    $this->travel(30)->minutes();
    $this->artisan('db:reset-data');
    $this->artisan('verbs:replay');

    expect(($this->scores)())->toBe([15]);
    expect($this->game->fresh()->currentChallenge->challenge_data['crier_space'])->toBe($crier_space);
});
