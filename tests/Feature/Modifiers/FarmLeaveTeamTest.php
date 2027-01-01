<?php

use App\Challenges\Farm\FarmRound;
use App\Events\Farm\PlayerJoinedFarmTeam;
use App\Events\Farm\PlayerMovedInFarm;
use App\Livewire\GameDashboard;
use App\Livewire\SecretsPage;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ModifierState;
use App\States\TeamState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [FarmRound::key()], 'duration' => 1000]],
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $this->leader = $this->createPlayer();
    $this->member = $this->createPlayer();
    $this->game->start();

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);

    Livewire::actingAs($this->leader->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()])
        ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
        ->set('round_properties.'.FarmTeams::key().'.noun', 'Turnips')
        ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
        ->assertHasNoErrors();

    $this->team = $this->leader->fresh()->team;

    PlayerJoinedFarmTeam::fire(
        player_id: $this->member->id,
        team_id: $this->team->id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmTeams::key())->id,
    );

    // both stand on the leader's space, and the member is carrying unbanked grain
    PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $this->member->id,
        origin_space: null,
        destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)
            ->first(fn ($s) => in_array($this->leader->id, $s['player_ids'])),
    );

    $actions_state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
    $actions_state->modifier_data[$this->member->id]['grain'] = 15;
    ($this->modifier)(FarmActions::key())->updateModelWithStateData();

    TeamState::load($this->team->id)->addToScoreHistory('🌾', 40, 'Banked earlier.');

    $this->team_page = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => ($this->modifier)(FarmTeams::key())]);
});

afterEach(function () {
    expect($this->member->fresh()->team_id)->toBeNull();
    expect($this->team->fresh()->score)->toBe(40);
    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->member->id]['grain'])->toBe(15);
});

it('does not change the score when a player abandons the team with grain in their sack', function () {
    ($this->team_page)($this->member)
        ->assertSee('Abandon team')
        ->assertSee('👑 Leader')
        ->assertDontSee('Boot')
        ->set('round_properties.'.FarmTeams::key().'.team_id', (string) $this->team->id)
        ->call('callClassAction', 'requestToJoin', 'modifier', FarmTeams::key())
        ->assertSeeHtml('role="alert"')
        ->call('callClassAction', 'abandonTeam', 'modifier', FarmTeams::key())
        ->assertHasNoErrors();
});

it('does not change the score when a player is booted with grain in their sack', function () {
    ($this->team_page)($this->leader)
        ->assertSee('Boot')
        ->set('round_properties.'.FarmTeams::key().'.teammate_id', (string) $this->member->id)
        ->call('callClassAction', 'bootTeammate', 'modifier', FarmTeams::key())
        ->assertHasNoErrors();
});
