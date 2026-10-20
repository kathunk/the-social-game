<?php

use App\Models\Game;
use App\Models\GameMode;
use App\Models\GameTemplate;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeGameMode(string $name): GameMode
{
    return GameMode::create([
        'name' => $name,
        'type' => 'individual',
        'is_public' => true,
        'pre_game_lobby_message' => 'Welcome!',
        'is_archived' => false,
    ]);
}

function makeGame(GameMode $game_mode, \Illuminate\Support\Carbon $created_at): Game
{
    $template = GameTemplate::create([
        'name' => $game_mode->name,
        'type' => 'individual',
        'is_public' => true,
        'pre_game_lobby_message' => 'Welcome!',
        'is_archived' => false,
        'team_names' => [],
        'challenges' => [],
        'modifiers' => [],
        'game_mode_id' => $game_mode->id,
    ]);

    $game = Game::create([
        'name' => $game_mode->name,
        'status' => 'upcoming',
        'code' => random_int(1000, 9999),
        'starts_at' => $created_at,
        'ends_at' => $created_at->copy()->addHour(),
        'game_mode_id' => $game_mode->id,
        'game_template_id' => $template->id,
    ]);

    $game->created_at = $created_at;
    $game->save();

    return $game;
}

function attachPlayer(Game $game, string $email): void
{
    $user = User::factory()->create(['email' => $email]);

    Player::create([
        'user_id' => $user->id,
        'game_id' => $game->id,
        'name' => $user->name,
        'status' => 'active',
    ]);
}

beforeEach(function () {
    config(['services.stats_api.secret' => 'test-secret']);
});

it('rejects requests without the correct secret header', function () {
    $this->getJson('/api/stats/games-created')
        ->assertStatus(401);

    $this->getJson('/api/stats/games-created', ['X-Stats-Api-Secret' => 'wrong'])
        ->assertStatus(401);
});

it('breaks down games created by mode across time windows, excluding bot and admin games', function () {
    $peckingOrder = makeGameMode('Pecking Order');
    $farm = makeGameMode('Farm');

    $recentGame = makeGame($peckingOrder, now()->subDays(5));
    attachPlayer($recentGame, 'player1@example.com');

    $oldGame = makeGame($peckingOrder, now()->subDays(60));
    attachPlayer($oldGame, 'player2@example.com');

    $ancientGame = makeGame($farm, now()->subDays(200));
    attachPlayer($ancientGame, 'player3@example.com');

    $botGame = makeGame($peckingOrder, now()->subDays(2));
    attachPlayer($botGame, 'fake@bot.bot');

    $adminGame = makeGame($farm, now()->subDays(2));
    attachPlayer($adminGame, 'john@thunk.dev');

    $response = $this->getJson('/api/stats/games-created', ['X-Stats-Api-Secret' => 'test-secret'])
        ->assertStatus(200);

    $response->assertJson([
        'last_30_days' => ['Pecking Order' => 1],
        'last_90_days' => ['Pecking Order' => 2],
        'all_time' => ['Pecking Order' => 2, 'Farm' => 1],
    ]);
});
