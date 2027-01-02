<?php

use App\Challenges\Farm\FarmRound;
use App\Events\Farm\PlayerBuiltSilo;
use App\Events\Farm\PlayerJoinedFarmTeam;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerUpgradedSkillInFarm;
use App\Livewire\GameDashboard;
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

    $this->mockGameTemplate(
        challenges: [
            ['challenge_keys' => [FarmRound::key()], 'duration' => 1000],
            ['challenge_keys' => [FarmRound::key()], 'duration' => 1000],
        ],
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $this->miller = $this->createPlayer();
    $this->rival = $this->createPlayer();
    $this->game->start();

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->sack = fn ($player) => collect(($this->modifier)(FarmActions::key())->modifier_data[$player->id])
        ->only(['grain', 'flour'])->toArray();
    $this->dashboard = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);

    // choose a value in a form field, then press its button
    $this->submit = fn ($player, $action, $property, $value) => ($this->dashboard)($player)
        ->set('round_properties.'.FarmActions::key().'.'.$property, $value)
        ->call('callClassAction', $action, 'modifier', FarmActions::key());

    $this->space = fn ($type) => collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('type', $type);

    // a null origin drops the player on any space for free
    $this->place = fn ($player, $space) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $player->id,
        origin_space: null,
        destination_space: $space,
    );

    $this->learn = fn ($player, $skill) => PlayerUpgradedSkillInFarm::fire(
        player_id: $player->id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmSkills::key())->id,
        skill_name: $skill,
        xp_cost: 1,
    );

    $this->setRiver = function (string $type, array $sides) {
        $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
        $map->modifier_data = collect($map->modifier_data)
            ->map(fn ($space) => $space['type'] === $type ? [...$space, 'river_sides' => $sides] : $space)
            ->toArray();
        ($this->modifier)(FarmMap::key())->updateModelWithStateData();
    };

    $this->give = function ($player, $goods) {
        $state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
        $state->modifier_data[$player->id] = [...$state->modifier_data[$player->id], ...$goods];
        ($this->modifier)(FarmActions::key())->updateModelWithStateData();
    };

    foreach ([[$this->miller, 'Turnips'], [$this->rival, 'Wombats']] as [$player, $noun]) {
        ($this->dashboard)($player)
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', $noun)
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    }
});

it('only allows mills on spaces with a river on their border', function () {
    ($this->setRiver)('grass', []);
    ($this->place)($this->miller, ($this->space)('grass'));
    ($this->learn)($this->miller, 'Builder');

    ($this->dashboard)($this->miller)
        ->assertSee('Build silo')
        ->assertDontSee('Build mill')
        ->call('callClassAction', 'buildMill', 'modifier', FarmActions::key())
        ->assertHasErrors()
        ->assertSee('A mill needs a river on the border of its space');
    expect(($this->space)('grass')['mill_exists'])->toBeFalse();

    ($this->setRiver)('grass', ['west']);
    ($this->dashboard)($this->miller)->assertSee('Build mill');
});

it('lets a builder build a mill where anyone can grind grain, even rivals', function () {
    ($this->setRiver)('grass', ['north']);
    $grass = ($this->space)('grass');
    ($this->place)($this->miller, $grass);
    ($this->place)($this->rival, $grass);

    ($this->dashboard)($this->miller)->assertDontSee('Build mill');
    ($this->learn)($this->miller, 'Builder');

    $actions = ($this->modifier)(FarmActions::key())->modifier_data[$this->miller->id]['actions'];

    ($this->dashboard)($this->miller)
        ->assertSee('Build mill')
        ->call('callClassAction', 'buildMill', 'modifier', FarmActions::key())
        ->assertHasNoErrors()
        ->assertDontSee('Build mill');

    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->miller->id]['actions'])->toBe($actions - 3);

    ($this->give)($this->rival, ['grain' => 7]);
    $rival_actions = ($this->modifier)(FarmActions::key())->modifier_data[$this->rival->id]['actions'];

    // 7 grain only makes 3 flour
    ($this->submit)($this->rival, 'grindGrain', 'grind_amount', 4)->assertHasErrors();
    ($this->submit)($this->rival, 'grindGrain', 'grind_amount', 3)
        ->assertHasNoErrors()
        ->assertSee('1 grain, 3 flour / 20');

    expect(($this->sack)($this->rival))->toBe(['grain' => 1, 'flour' => 3]);
    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->rival->id]['actions'])->toBe($rival_actions);
});

it('banks flour for twice the points of grain', function () {
    $broker = collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('npc', 'broker');
    ($this->place)($this->miller, $broker);
    ($this->give)($this->miller, ['grain' => 4, 'flour' => 5]);

    ($this->submit)($this->miller, 'bankGrain', 'bank_amount', '5-flour')->assertHasNoErrors();
    expect($this->miller->fresh()->team->score)->toBe(10);

    ($this->submit)($this->miller, 'bankGrain', 'bank_amount', '4-grain')->assertHasNoErrors();
    expect($this->miller->fresh()->team->score)->toBe(14);
    expect(($this->sack)($this->miller))->toBe(['grain' => 0, 'flour' => 0]);
});

it('stores grain and flour in the same silo space', function () {
    $grass = ($this->space)('grass');
    ($this->place)($this->miller, $grass);
    ($this->learn)($this->miller, 'Builder');

    PlayerBuiltSilo::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        player_id: $this->miller->id,
        team_id: $this->miller->fresh()->team_id,
        x_index: $grass['x-index'],
        y_index: $grass['y-index'],
        level: 1,
    );

    ($this->give)($this->miller, ['grain' => 8, 'flour' => 12]);
    ($this->submit)($this->miller, 'depositSilo', 'deposit_amount', '12-flour')->assertHasNoErrors();
    ($this->give)($this->miller, ['grain' => 20]);

    // a level 1 silo holds 20 in total, so only 8 more fit
    ($this->submit)($this->miller, 'depositSilo', 'deposit_amount', '9-grain')->assertHasErrors();
    ($this->submit)($this->miller, 'depositSilo', 'deposit_amount', '8-grain')
        ->assertHasNoErrors()
        ->assertSee('8 grain and 12 flour / 20');

    // the sack has room for 8 more
    ($this->submit)($this->miller, 'withdrawSilo', 'withdraw_amount', '9-flour')->assertHasErrors();
    ($this->submit)($this->miller, 'withdrawSilo', 'withdraw_amount', '8-flour')->assertHasNoErrors();
    expect(($this->sack)($this->miller))->toBe(['grain' => 12, 'flour' => 8]);
});

it('lets thieves pickpocket flour first, for free, up to the room in their sack', function () {
    $grass = ($this->space)('grass');
    ($this->place)($this->miller, $grass);
    ($this->place)($this->rival, $grass);
    ($this->learn)($this->rival, 'Thief');
    ($this->give)($this->miller, ['grain' => 10, 'flour' => 6]);
    ($this->give)($this->rival, ['grain' => 5, 'flour' => 5]);
    $actions = ($this->modifier)(FarmActions::key())->modifier_data[$this->rival->id]['actions'];

    ($this->dashboard)($this->rival)
        ->assertSee('Pickpocket')
        ->set('round_properties.'.FarmActions::key().'.pickpocket_target_id', (string) $this->miller->id)
        ->call('callClassAction', 'pickpocketOpponent', 'modifier', FarmActions::key())
        ->assertHasNoErrors();

    expect(($this->sack)($this->rival))->toBe(['grain' => 9, 'flour' => 11]);
    expect(($this->sack)($this->miller))->toBe(['grain' => 6, 'flour' => 0]);
    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->rival->id]['actions'])->toBe($actions);
});

it('hides flour in a stash and takes it back', function () {
    $grass = ($this->space)('grass');
    $map_state = ModifierState::load(($this->modifier)(FarmMap::key())->id);
    $map_state->modifier_data = collect($map_state->modifier_data)->map(fn ($s) => $s['x-index'] === $grass['x-index'] && $s['y-index'] === $grass['y-index']
        ? [...$s, 'stash_status' => ['player_owner_id' => $this->miller->id, 'amount' => 0, 'flour' => 0]]
        : $s
    )->toArray();
    ($this->place)($this->miller, $grass);
    ($this->give)($this->miller, ['grain' => 3, 'flour' => 4]);

    ($this->submit)($this->miller, 'depositStash', 'deposit_stash_amount', '4-flour')
        ->assertHasNoErrors()
        ->assertSee('0 grain and 4 flour');
    expect(($this->sack)($this->miller))->toBe(['grain' => 3, 'flour' => 0]);

    ($this->dashboard)($this->miller)
        ->call('callClassAction', 'stealStash', 'modifier', FarmActions::key())
        ->assertHasNoErrors();
    expect(($this->sack)($this->miller))->toBe(['grain' => 3, 'flour' => 4]);
});

it('keeps flour between rounds and destroys mills when the volcano erupts', function () {
    ($this->give)($this->miller, ['flour' => 4]);

    $map_state = ModifierState::load(($this->modifier)(FarmMap::key())->id);
    $map_state->modifier_data = collect($map_state->modifier_data)->map(fn ($s) => match ($s['type']) {
        'volcano' => [...$s, 'erupts_at' => [1.0]],
        'fertile_ashland', 'grass' => [...$s, 'mill_exists' => true],
        default => $s,
    })->toArray();
    ($this->modifier)(FarmMap::key())->updateModelWithStateData();

    $this->artisan('app:progress-games');
    $this->game->fresh()->currentChallenge->end();

    expect(($this->sack)($this->miller))->toBe(['grain' => 0, 'flour' => 4]);
    expect(($this->space)('fertile_ashland')['mill_exists'])->toBeFalse();
    expect(($this->space)('grass')['mill_exists'])->toBeTrue();
});

it('tells builders which teammate they are missing', function () {
    ($this->place)($this->miller, ($this->space)('grass'));
    ($this->dashboard)($this->miller)->assertDontSee('Needs a');

    ($this->learn)($this->miller, 'Builder');
    ($this->dashboard)($this->miller)
        ->assertSeeInOrder(['Build road', 'Needs a Farmer here', 'Build wall', 'Needs a Brute here', 'Build trap', 'Needs a Thief here', 'Build watchtower', 'Needs a Scout here'])
        ->assertSeeHtml('images/farm/icons/trap.svg')
        ->assertDontSeeHtml("callClassAction('buildRoad'");

    // a farmer on another team is no help
    ($this->learn)($this->rival, 'Farmer');
    ($this->place)($this->rival, ($this->space)('grass'));
    ($this->dashboard)($this->miller)->assertSee('Needs a Farmer here');

    PlayerJoinedFarmTeam::fire(
        player_id: $this->rival->id,
        team_id: $this->miller->fresh()->team_id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmTeams::key())->id,
    );
    ($this->dashboard)($this->miller)
        ->assertDontSee('Needs a Farmer here')
        ->assertSee('Needs a Brute here')
        ->call('callClassAction', 'buildRoad', 'modifier', FarmActions::key())
        ->assertHasNoErrors()
        ->assertSeeHtml('data-farm="road"')
        ->assertDontSee('Build road');

    // the secret tunnel has room for a road, but not for walls or a watchtower
    foreach ([$this->miller, $this->rival] as $player) {
        ($this->place)($player, ($this->space)('tunnel'));
    }
    ($this->dashboard)($this->miller)
        ->assertSee('Build road')
        ->assertDontSee('Build wall')
        ->assertDontSee('Build watchtower')
        ->call('callClassAction', 'buildRoad', 'modifier', FarmActions::key())
        ->assertHasNoErrors()
        ->assertSeeHtml('data-farm="road"');
    expect(($this->space)('tunnel')['road_exists'])->toBeTrue();

    // and town has no room for any of them
    ($this->place)($this->miller, ($this->space)('town'));
    ($this->dashboard)($this->miller)->assertDontSee('Needs a');
});
