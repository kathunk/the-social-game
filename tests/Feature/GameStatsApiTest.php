<?php

use App\Models\Game;
use App\Models\GameMode;
use App\Models\GameTemplate;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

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

function attachAdmin(Game $game, string $email): void
{
    $user = User::firstOrCreate(['email' => $email], ['name' => $email]);

    DB::table('game_admins')->insert([
        'game_id' => $game->id,
        'user_id' => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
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

it('breaks down games created by mode across time windows, excluding games with no real players', function () {
    $peckingOrder = makeGameMode('Pecking Order');
    $farm = makeGameMode('Farm');

    $recentGame = makeGame($peckingOrder, now()->subDays(5));
    attachPlayer($recentGame, 'player1@example.com');

    $oldGame = makeGame($peckingOrder, now()->subDays(60));
    attachPlayer($oldGame, 'player2@example.com');

    $ancientGame = makeGame($farm, now()->subDays(200));
    attachPlayer($ancientGame, 'player3@example.com');

    // Pure bot/test games have no real player at all - excluded.
    $botGame = makeGame($peckingOrder, now()->subDays(2));
    attachPlayer($botGame, 'fake@bot.bot');

    $soloTestGame = makeGame($farm, now()->subDays(2));
    attachPlayer($soloTestGame, 'john@thunk.dev');

    // A real game John hosts (admin) for a real external player is not fake.
    $hostedGame = makeGame($peckingOrder, now()->subDays(3));
    attachAdmin($hostedGame, 'john@thunk.dev');
    attachPlayer($hostedGame, 'player4@example.com');

    // A real game bot-filled to top off empty seats still counts.
    $botFilledGame = makeGame($farm, now()->subDays(3));
    attachPlayer($botFilledGame, 'player5@example.com');
    attachPlayer($botFilledGame, 'filler@bot.bot');

    $response = $this->getJson('/api/stats/games-created', ['X-Stats-Api-Secret' => 'test-secret'])
        ->assertStatus(200);

    $response->assertJson([
        'created' => [
            'last_30_days' => ['Pecking Order' => 2, 'Farm' => 1],
            'last_90_days' => ['Pecking Order' => 3, 'Farm' => 1],
            'all_time' => ['Pecking Order' => 3, 'Farm' => 2],
        ],
    ]);
});

it('breaks down games completed by mode across time windows', function () {
    $peckingOrder = makeGameMode('Pecking Order');

    $recentlyEnded = makeGame($peckingOrder, now()->subDays(10));
    attachPlayer($recentlyEnded, 'player1@example.com');
    $recentlyEnded->update(['status' => 'ended', 'updated_at' => now()->subDays(5)]);

    $longAgoEnded = makeGame($peckingOrder, now()->subDays(120));
    attachPlayer($longAgoEnded, 'player2@example.com');
    $longAgoEnded->update(['status' => 'ended', 'updated_at' => now()->subDays(100)]);

    $stillUpcoming = makeGame($peckingOrder, now()->subDays(5));
    attachPlayer($stillUpcoming, 'player3@example.com');

    $response = $this->getJson('/api/stats/games-created', ['X-Stats-Api-Secret' => 'test-secret'])
        ->assertStatus(200);

    $response->assertJson([
        'completed' => [
            'last_30_days' => ['Pecking Order' => 1],
            'last_90_days' => ['Pecking Order' => 1],
            'all_time' => ['Pecking Order' => 2],
        ],
    ]);
});

it('rejects user-activity requests without the correct secret header', function () {
    $this->getJson('/api/stats/user-activity')
        ->assertStatus(401);

    $this->getJson('/api/stats/user-activity', ['X-Stats-Api-Secret' => 'wrong'])
        ->assertStatus(401);
});

it('lists recent signups with whether they fired a real game action, excluding bot and admin accounts', function () {
    $gameMode = makeGameMode('Morning Routine');
    $game = makeGame($gameMode, now()->subDays(1));

    $activeUser = User::factory()->create(['email' => 'real@example.com', 'created_at' => now()->subDays(1)]);
    $activePlayer = Player::create([
        'user_id' => $activeUser->id,
        'game_id' => $game->id,
        'name' => $activeUser->name,
        'status' => 'active',
    ]);

    DB::table('verb_events')->insert([
        'type' => 'App\\Events\\MorningRoutine\\PlayerEnteredRoom',
        'data' => json_encode(['player_id' => (string) $activePlayer->id, 'game_id' => (string) $game->id]),
        'metadata' => json_encode([]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $idleUser = User::factory()->create(['email' => 'idle@example.com', 'created_at' => now()->subDays(1)]);
    Player::create([
        'user_id' => $idleUser->id,
        'game_id' => $game->id,
        'name' => $idleUser->name,
        'status' => 'active',
    ]);

    User::factory()->create(['email' => 'fake@bot.bot', 'created_at' => now()->subDays(1)]);
    User::factory()->create(['email' => 'john@thunk.dev', 'created_at' => now()->subDays(1)]);
    User::factory()->create(['email' => 'too-old@example.com', 'created_at' => now()->subDays(60)]);

    $response = $this->getJson('/api/stats/user-activity?since='.now()->subDays(30)->toDateString(), ['X-Stats-Api-Secret' => 'test-secret'])
        ->assertStatus(200);

    $emails = collect($response->json())->pluck('email');

    expect($emails)->toContain('real@example.com', 'idle@example.com');
    expect($emails)->not->toContain('fake@bot.bot', 'john@thunk.dev', 'too-old@example.com');

    $byEmail = collect($response->json())->keyBy('email');

    expect($byEmail['real@example.com']['played_game_action'])->toBeTrue();
    expect($byEmail['idle@example.com']['played_game_action'])->toBeFalse();
});
