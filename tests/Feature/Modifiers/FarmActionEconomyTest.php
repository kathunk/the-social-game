<?php

use App\Challenges\Farm\FarmRound;
use App\Events\Farm\PlayerMovedInFarm;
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
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    $this->freezeSecond();

    // 100 minute rounds, so a player gains an action every 2 minutes
    $this->start = function (int $minutes = 100) {
        $this->mockGameTemplate(
            challenges: [
                ['challenge_keys' => [FarmRound::key()], 'duration' => $minutes],
                ['challenge_keys' => [FarmRound::key()], 'duration' => $minutes],
            ],
            type: 'team',
            modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
            scoreboard_type: 'hide_until_end',
        );

        $this->createGame();
        $this->farmer = $this->createPlayer();
        $this->game->start();

        ($this->dashboard)()
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', 'Turnips')
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();

        // two grass spaces to walk between, so that every step costs exactly one action
        $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
        $map->modifier_data = collect($map->modifier_data)->map(fn ($space) => $space['y-index'] === 0 && $space['x-index'] < 2
            ? [...$space, 'type' => 'grass', 'river_sides' => [], 'bridge_sides' => []]
            : $space
        )->toArray();
        ($this->modifier)(FarmMap::key())->updateModelWithStateData();

        ($this->place)(collect($map->modifier_data)->first(fn ($space) => $space['x-index'] === 0 && $space['y-index'] === 0));
    };

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->dashboard = fn () => Livewire::actingAs($this->farmer->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);

    $this->actions = fn () => ($this->modifier)(FarmActions::key())->handler()->playerActions($this->farmer->fresh())['actions'];

    $this->place = fn ($space) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $this->farmer->id,
        origin_space: null,
        destination_space: $space,
    );

    $this->here = fn () => collect(($this->modifier)(FarmMap::key())->modifier_data)
        ->first(fn ($space) => in_array($this->farmer->id, $space['player_ids']));

    // one step through the dashboard
    $this->step = fn () => ($this->dashboard)()
        ->set('round_properties.'.FarmMap::key().'.selected_space', ($this->here)()['x-index'] === 0 ? 'B1' : 'A1')
        ->call('callClassAction', 'move', 'modifier', FarmMap::key());

    // many steps, without rendering the map for each one
    $this->walk = function (int $steps) {
        foreach (range(1, $steps) as $step) {
            $here = ($this->here)();

            PlayerMovedInFarm::fire(
                game_id: $this->game->id,
                modifier_id: ($this->modifier)(FarmMap::key())->id,
                player_id: $this->farmer->id,
                origin_space: $here,
                destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)
                    ->first(fn ($space) => $space['y-index'] === 0 && $space['x-index'] === 1 - $here['x-index']),
            );
        }
    };
});

it('refills actions continuously, up to the cap', function () {
    ($this->start)();

    ($this->dashboard)()
        ->assertSeeInOrder(['Actions available:', '10', '/ 20', 'Next action in'])
        ->assertSee('You will gain 50 actions over the course of this round');

    $this->travel(119)->seconds();
    expect(($this->actions)())->toBe(10);

    $this->travel(1)->seconds();
    expect(($this->actions)())->toBe(11);

    // ten actions take 20 minutes, and the rest of the round adds nothing
    $this->travel(18)->minutes();
    expect(($this->actions)())->toBe(20);

    $this->travel(60)->minutes();
    expect(($this->actions)())->toBe(20);
});

it('keeps progress towards the next action when spending, but not while full', function () {
    ($this->start)();

    // 1 minute towards the next action is kept
    $this->travel(1)->minutes();
    ($this->walk)(2);
    expect(($this->actions)())->toBe(8);
    $this->travel(1)->minutes();
    expect(($this->actions)())->toBe(9);

    // a full player starts waiting when they spend
    $this->travel(61)->minutes();
    expect(($this->actions)())->toBe(20);
    ($this->walk)(1);
    expect(($this->actions)())->toBe(19);
    $this->travel(119)->seconds();
    expect(($this->actions)())->toBe(19);
    $this->travel(1)->seconds();
    expect(($this->actions)())->toBe(20);
});

it('scales to the length of the round and carries on into the next one', function () {
    ($this->start)(minutes: 10);
    ($this->walk)(10);
    expect(($this->actions)())->toBe(0);

    // 12 seconds each
    $this->travel(36)->seconds();
    expect(($this->actions)())->toBe(3);

    ($this->walk)(3);
    $this->travel(9)->minutes();
    ($this->walk)(20);
    expect(($this->actions)())->toBe(0);

    // the round ends 24 seconds later, and the next one is already 12 seconds in when it starts
    $this->travel(36)->seconds();
    expect(($this->actions)())->toBe(2);
    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    expect($this->game->fresh()->currentChallenge->round_number)->toBe(2);
    expect(($this->actions)())->toBe(3);

    ($this->dashboard)()->assertSee('This is the final round');
});

it('refuses a move the player has no actions for', function () {
    ($this->start)();
    ($this->walk)(10);

    $before = ($this->here)()['x-index'];
    ($this->step)();
    expect(($this->here)()['x-index'])->toBe($before);
    expect(($this->actions)())->toBe(0);

    $this->travel(2)->minutes();
    ($this->step)();
    expect(($this->here)()['x-index'])->not->toBe($before);
});

it('earns 1 XP for every 10 actions spent', function () {
    ($this->start)();
    ($this->walk)(8);
    ($this->step)()->assertSee('XP to spend: 2')->assertSee('9 / 10 actions spent towards your next XP');

    // waiting and ending rounds earn nothing
    $this->travel(100)->minutes();
    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    ($this->dashboard)()->assertSee('XP to spend: 2');

    ($this->step)()->assertSee('XP to spend: 3')->assertSee('0 / 10 actions spent towards your next XP');

    $skills = Livewire::actingAs($this->farmer->user->fresh())
        ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => ($this->modifier)(FarmSkills::key())])
        ->assertSee('Current XP: 3')
        ->assertSee('You gain 1 XP for every 10 actions you spend');

    $skills->set('round_properties.'.FarmSkills::key().'.selected_skill_to_upgrade', 'Farmer')
        ->call('callClassAction', 'upgradeSkill', 'modifier', FarmSkills::key(), ($this->modifier)(FarmSkills::key())->handler()->frontendComponentForDedicatedPage($this->farmer->fresh()));

    expect(($this->modifier)(FarmSkills::key())->modifier_data[$this->farmer->id]['skills']['Farmer'])->toBe(1);
    ($this->dashboard)()->assertSee('XP to spend: 2');
});

it('takes extra actions for springing a trap, without earning XP for them', function () {
    ($this->start)();

    $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
    $map->modifier_data = collect($map->modifier_data)->map(fn ($space) => $space['y-index'] === 0 && $space['x-index'] === 1
        ? [...$space, 'trap_status' => ['status' => 'set', 'level' => 3, 'owner_team_id' => 1]]
        : $space
    )->toArray();
    ($this->modifier)(FarmMap::key())->updateModelWithStateData();

    ($this->step)()->assertSee('1 / 10 actions spent towards your next XP');
    expect(($this->actions)())->toBe(6);
});

it('can handle a verbs replay', function () {
    ($this->start)();

    $this->travel(5)->minutes();
    ($this->walk)(1);

    $player_data = ($this->modifier)(FarmActions::key())->modifier_data[$this->farmer->id];
    expect($player_data['actions'])->toBe(11);

    // the clock has moved on, but the replay uses the time each event happened
    $this->travel(50)->minutes();
    $this->artisan('db:reset-data');
    $this->artisan('verbs:replay');

    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->farmer->id])->toBe($player_data);
});
