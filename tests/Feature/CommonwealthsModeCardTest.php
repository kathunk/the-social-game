<?php

use App\Events\GameModeAdded;
use App\Livewire\Home;
use App\Models\GameMode;
use App\Support\GameModeCardRegistry;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function addCommonwealthsMode(string $name = 'Commonwealths', bool $is_public = true): GameMode
{
    Verbs::commitImmediately();

    return GameMode::find(GameModeAdded::fire(
        name: $name,
        description: 'Farm together.',
        pre_game_lobby_message: 'welcome',
        type: 'team',
        min_players: 5,
        max_players: 1000,
        is_public: $is_public,
        players_can_join_late: false,
        scoreboard_type: 'none',
    )->game_mode_id);
}

it('shows the animated commonwealths card on the home page', function () {
    $mode = addCommonwealthsMode();

    $this->actingAs($this->createUser('Card Viewer', 'card-viewer@example.com', 'password'));

    Livewire::test(Home::class)
        ->assertSee('Commonwealths')
        ->assertSee('Up to 100 players')
        ->assertSee('5 days')
        ->assertSee('Start a game')
        ->assertDontSee('Hidden')
        ->assertSeeHtml('data-commonwealths-journey')
        ->assertSeeHtml("startGameFromMode('{$mode->id}')");
});

it('keeps a hidden commonwealths mode off the home page', function () {
    addCommonwealthsMode(is_public: false);

    $this->actingAs($this->createUser('Card Viewer', 'card-viewer@example.com', 'password'));

    Livewire::test(Home::class)->assertDontSeeHtml('data-commonwealths-journey');
});

it('puts every commonwealths mode on one card, each with its own button', function () {
    $modes = [addCommonwealthsMode(), addCommonwealthsMode('Commonwealths Blitz')];

    expect(GameModeCardRegistry::groupForDisplay(GameMode::all()))->toHaveCount(1);

    $this->actingAs($this->createUser('Card Viewer', 'card-viewer@example.com', 'password'));

    $home = Livewire::test(Home::class)->assertSee('Start Commonwealths Blitz');

    foreach ($modes as $mode) {
        $home->assertSeeHtml("startGameFromMode('{$mode->id}')");
    }
});

it('draws everything that the journey changes', function () {
    $html = Blade::render('<x-game-mode-cards.commonwealths-journey />');

    // the animation looks these up by name in the game's own drawing of a space
    foreach (['silo', 'field-sprouts', 'bridge-east', 'bridge-west', 'watchtower', 'field-mature'] as $part) {
        expect($html)->toContain("data-farm=\"{$part}\"");
    }
});
