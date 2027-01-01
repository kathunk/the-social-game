<?php

use App\Challenges\Farm\FarmRound;
use App\Livewire\GameDashboard;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

it('lets a player create a team, see the map, and move', function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [FarmRound::key()], 'duration' => 1000]],
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $player = $this->createPlayer();
    $rival = $this->createPlayer();
    $this->game->start();

    foreach ([[$player, 'Turnips'], [$rival, 'Wombats']] as [$p, $noun]) {
        Livewire::actingAs($p->user->fresh())->test(GameDashboard::class, ['game' => $this->game->fresh()])
            ->assertSee('Create a team to continue')
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', $noun)
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    }

    $space = fn () => collect($this->game->fresh()->modifiers->firstWhere('class_key', FarmMap::key())->modifier_data)
        ->first(fn ($s) => in_array($player->id, $s['player_ids']));

    expect($space()['type'])->toBe('town');

    // The town is two spaces wide, so its other column is always a free move
    $x = $space()['x-index'] === 4 ? 5 : 4;
    $destination = chr(65 + $x).($space()['y-index'] + 1);

    Livewire::actingAs($player->user->fresh())->test(GameDashboard::class, ['game' => $this->game->fresh()])
        ->assertSee('Grain sack')
        ->assertSee('You are here')
        ->set('round_properties.'.FarmMap::key().'.selected_space', $destination)
        ->assertSee('Move')
        ->call('callClassAction', 'move', 'modifier', FarmMap::key(), ['elements' => []])
        ->assertHasNoErrors()
        ->assertSee('You are on '.$destination);

    expect($space()['x-index'])->toBe($x);
});
