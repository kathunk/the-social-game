<?php

use App\Challenges\Farm\FarmRound;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerUpgradedSkillInFarm;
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

    // 50 minute rounds, so a crop stage takes 20 minutes
    $this->mockGameTemplate(
        challenges: array_fill(0, 4, ['challenge_keys' => [FarmRound::key()], 'duration' => 50]),
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $this->farmer = $this->createPlayer();
    $this->game->start();

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->dashboard = fn () => Livewire::actingAs($this->farmer->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);
    $this->press = fn ($action) => ($this->dashboard)()
        ->call('callClassAction', $action, 'modifier', FarmActions::key())
        ->assertHasNoErrors();

    $this->endRound = fn () => ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);

    $this->editSpaces = function ($callback) {
        $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
        $map->modifier_data = collect($map->modifier_data)->map($callback)->toArray();
        ($this->modifier)(FarmMap::key())->updateModelWithStateData();
    };

    $this->stored = fn () => collect(($this->modifier)(FarmMap::key())->modifier_data)
        ->first(fn ($space) => in_array($this->farmer->id, $space['player_ids']));
    $this->field = fn () => ($this->modifier)(FarmMap::key())->handler()->playerSpace($this->farmer)['field_status'];

    $this->place = fn ($type) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $this->farmer->id,
        origin_space: null,
        destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere('type', $type),
    );

    ($this->dashboard)()
        ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
        ->set('round_properties.'.FarmTeams::key().'.noun', 'Turnips')
        ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
        ->assertHasNoErrors();

    PlayerUpgradedSkillInFarm::fire(
        player_id: $this->farmer->id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmSkills::key())->id,
        skill_name: 'Farmer',
        xp_cost: 1,
    );

    // no surprise eruptions
    ($this->editSpaces)(fn ($space) => $space['type'] === 'volcano' ? [...$space, 'erupts_at' => []] : $space);
});

it('grows crops with time instead of when rounds end', function () {
    ($this->place)('grass');
    $this->travel(5)->minutes();
    ($this->press)('plantField')->assertSee('Stage: seedlings')->assertSee('Ripe in');

    $this->travel(20)->minutes();
    expect(($this->field)()['stage'])->toBe('sprouts');

    $this->travel(19)->minutes();
    expect(($this->field)()['stage'])->toBe('sprouts');

    $this->travel(1)->minutes();
    ($this->dashboard)()->assertSee('Stage: mature')->assertSee('Grain: 5')->assertSee('Rots in')->assertSee('Harvest');

    // ripe for three stages, across the end of two rounds
    $this->travel(5)->minutes();
    ($this->endRound)();
    $this->travel(50)->minutes();
    ($this->endRound)();
    $this->travel(4)->minutes();
    expect(($this->field)())->toMatchArray(['stage' => 'mature', 'quantity' => 5]);

    $this->travel(1)->minutes();
    ($this->dashboard)()->assertSee('Stage: rotted')->assertDontSee('Harvest');

    // and then the land is free to plant again
    $this->travel(20)->minutes();
    ($this->dashboard)()->assertDontSee('Stage: rotted');
    ($this->press)('plantField')->assertSee('Stage: seedlings');
});

it('harvests only what the sack can hold, and leaves the rest', function () {
    ($this->place)('grass');
    ($this->press)('plantField');
    $this->travel(40)->minutes();

    $state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
    $state->modifier_data[$this->farmer->id]['grain'] = 17;
    ($this->modifier)(FarmActions::key())->updateModelWithStateData();

    ($this->press)('harvestField')->assertSee('Grain: 2');
    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->farmer->id]['grain'])->toBe(20);

    $state->modifier_data[$this->farmer->id]['grain'] = 0;
    ($this->modifier)(FarmActions::key())->updateModelWithStateData();

    ($this->press)('harvestField')->assertDontSee('Stage: mature');
    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->farmer->id]['grain'])->toBe(2);
});

it('doubles crops on fertile ashland once, however long they wait', function () {
    ($this->place)('fertile_ashland');
    ($this->press)('plantField');

    $this->travel(40)->minutes();
    expect(($this->field)()['quantity'])->toBe(10);

    $this->travel(10)->minutes();
    ($this->endRound)();
    $this->travel(40)->minutes();
    expect(($this->field)()['quantity'])->toBe(10);
});

it('clears a sprung trap after two fifths of a round', function () {
    ($this->editSpaces)(fn ($space) => $space['type'] === 'grass'
        ? [...$space, 'trap_status' => ['status' => 'set', 'level' => 1, 'owner_team_id' => 1, 'sprung_at' => null]]
        : $space);
    ($this->place)('grass');

    ($this->dashboard)()->assertSee('Trap sprung');
    $this->travel(20)->minutes();
    ($this->dashboard)()->assertDontSee('Trap sprung');
});

it('picks 2 to 4 eruption times within the game', function () {
    foreach (range(1, 30) as $i) {
        $times = FarmMap::randomEruptionTimes(rounds: 5);

        expect(count($times))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(4);
        expect(min($times))->toBeGreaterThanOrEqual(1);
        expect(max($times))->toBeLessThan(6);
        expect($times)->toBe(collect($times)->sort()->values()->all());
    }
});

it('erupts in the middle of a round', function () {
    ($this->editSpaces)(fn ($space) => $space['type'] === 'volcano' ? [...$space, 'erupts_at' => [1.9, 2.25]] : $space);

    ($this->place)('fertile_ashland');
    ($this->press)('plantField');

    $this->travel(44)->minutes();
    $this->artisan('app:progress-games');
    ($this->dashboard)()->assertSee('Stage: mature');

    $this->travel(1)->minutes();
    $this->artisan('app:progress-games');
    ($this->dashboard)()->assertDontSee('Stage: mature');
    expect(collect(($this->stored)()['history'])->pluck('message'))
        ->toContain('Volcano destroyed a level 1 field with 10 grain owned by Jejune Turnips.');

    // once per eruption, not once per check
    ($this->press)('plantField');
    $this->artisan('app:progress-games');
    ($this->dashboard)()->assertSee('Stage: seedlings');

    $this->travel(5)->minutes();
    ($this->endRound)();
    $this->travel(15)->minutes();
    $this->artisan('app:progress-games');
    ($this->dashboard)()->assertDontSee('Stage: seedlings')->assertDontSee('Stage: sprouts');
});

it('never tells the browser when the volcano will erupt', function () {
    ($this->place)('tunnel');

    expect(json_encode(($this->dashboard)()->get('modifier_components')))->not->toContain('erupts_at');
});

it('shows scouts 4/5 of a round, 2 rounds, or all of the history of their space', function () {
    ($this->place)('grass');
    ($this->press)('plantField');

    $history_for = function (int $scout_level) {
        $skills = ModifierState::load(($this->modifier)(FarmSkills::key())->id);
        $skills->modifier_data[$this->farmer->id]['skills']['Scout'] = $scout_level;
        ($this->modifier)(FarmSkills::key())->updateModelWithStateData();

        return Livewire::actingAs($this->farmer->user->fresh())
            ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => ($this->modifier)(FarmMap::key())]);
    };

    $this->travel(39)->minutes();
    $history_for(1)->assertSee('planted a level 1 field');

    $this->travel(2)->minutes();
    $history_for(1)->assertDontSee('planted a level 1 field');
    $history_for(2)->assertSee('planted a level 1 field');

    $this->travel(9)->minutes();
    ($this->endRound)();
    $this->travel(50)->minutes();
    ($this->endRound)();
    $this->travel(1)->minutes();
    $history_for(2)->assertSee('Round 3')->assertDontSee('planted a level 1 field');
    $history_for(3)->assertSee('Round 1')->assertSee('planted a level 1 field');
});
