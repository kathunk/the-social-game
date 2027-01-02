<?php

use App\Challenges\ElephantInTheRoom\ElephantMatch;
use App\Events\GameModeAdded;
use App\Events\GameTemplateAdded;
use App\Livewire\Home;
use App\Models\Game;
use App\Models\GameMode;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function addPopularityMode(string $name): GameMode
{
    Verbs::commitImmediately();

    return GameMode::find(GameModeAdded::fire(
        name: $name,
        description: 'A game.',
        pre_game_lobby_message: 'welcome',
        type: 'individual',
        min_players: 2,
        max_players: 10,
        is_public: true,
        players_can_join_late: false,
        scoreboard_type: 'none',
    )->game_mode_id);
}

function addGames(GameMode $mode, int $count, string $status = 'ended', mixed $ends_at = null): void
{
    $template_id = $mode->gameTemplates()->value('id') ?? GameTemplateAdded::fire(
        game_mode_id: $mode->id,
        name: "{$mode->name} Template",
        type: 'individual',
        is_public: true,
        team_names: [],
        challenges: [['challenge_keys' => [ElephantMatch::key()], 'duration' => 20]],
        modifiers: [],
    )->game_template_id;

    for ($i = 0; $i < $count; $i++) {
        Game::forceCreate([
            'name' => $mode->name,
            'status' => $status,
            'code' => 1000 + $i,
            'game_template_id' => $template_id,
            'game_mode_id' => $mode->id,
            'starts_at' => now()->subYear(),
            'ends_at' => $ends_at,
        ]);
    }
}

it('puts the games completed most in the last 6 weeks first on the dashboard', function () {
    $hot_takes = addPopularityMode('Hot Takes');
    $elephant = addPopularityMode('Elephant in the Room');
    $pecking_order = addPopularityMode('Pecking Order');
    $blood_oaths = addPopularityMode('Blood Oaths');
    $chess = addPopularityMode('Chess');

    // None of these count
    addGames($hot_takes, 9, ends_at: now()->subWeeks(7));
    addGames($hot_takes, 9, status: 'active', ends_at: now()->addHour());
    addGames($hot_takes, 9, status: 'canceled', ends_at: now()->subDay());

    addGames($elephant, 2, ends_at: now()->subWeeks(5));
    // Variants count toward their family
    addGames($pecking_order, 2, ends_at: now()->subDay());
    addGames($blood_oaths, 2, ends_at: now()->subDay());
    // No time limit, and not in any family
    addGames($chess, 3);

    $this->actingAs($this->createUser('Viewer', 'viewer@example.com', 'password'));

    Livewire::test(Home::class)->assertSeeInOrder([
        'A popularity contest for the truly devious',
        'Chess',
        'Slide tiles, block with the elephant',
        'Build your perfect tier list',
    ]);
});

it('still counts the games of an archived mode', function () {
    addPopularityMode('Hot Takes');
    addPopularityMode('Pecking Order');
    $old = addPopularityMode('Pecking Order Classic');
    addGames($old, 1, ends_at: now()->subDay());
    $old->update(['is_archived' => true]);

    $this->actingAs($this->createUser('Viewer', 'viewer@example.com', 'password'));

    Livewire::test(Home::class)
        ->assertSeeInOrder(['A popularity contest for the truly devious', 'Build your perfect tier list'])
        ->assertDontSee('Pecking Order Classic');
});
