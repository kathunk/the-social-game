<?php

use App\Challenges\ElephantInTheRoom\ElephantMatch;
use App\Livewire\GameDashboard;
use App\Livewire\Home;
use App\Livewire\PreGameLobby;
use App\Models\Game;
use App\Modifiers\ElephantInTheRoom\ElephantRematch;
use App\States\GameState;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;
use Thunk\Verbs\Lifecycle\StateManager;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function nukeStuckElephantGameMigration(?int $game_id = null)
{
    $migration = require database_path('migrations/2027_01_02_000001_nuke_stuck_elephant_game.php');

    if ($game_id) {
        $migration->game_id = $game_id;
    }

    return $migration;
}

/**
 * An Elephant match left the way the double start left it in production: two
 * snapshots for its challenge and its modifier, and a game snapshot that is
 * older than the last ChallengeStarted, so loading the game loads them too.
 */
beforeEach(function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [ElephantMatch::key()], 'duration' => 0]],
        type: 'individual',
        modifiers: [ElephantRematch::key()],
    );

    $this->createGame();
    $this->createPlayer();
    $this->game->start();

    $challenge_started_id = DB::table('verb_events')->where('type', 'like', '%ChallengeStarted')->value('id');

    DB::table('verb_snapshots')
        ->where('type', GameState::class)
        ->where('state_id', $this->game->id)
        ->update(['last_event_id' => $challenge_started_id - 1]);

    $state_ids = [$this->game->challenges()->value('id'), $this->game->modifiers()->value('id')];

    foreach (DB::table('verb_snapshots')->whereIn('state_id', $state_ids)->get() as $snapshot) {
        DB::table('verb_snapshots')->insert(['id' => snowflake_id()] + (array) $snapshot);
    }

    // The admin has since moved on, so opening the game switches back to it
    $this->game_admin->fresh()->update(['current_game_id' => null, 'current_player_id' => null]);

    app(StateManager::class)->reset();
    $this->actingAs($this->game_admin->fresh());
});

it('cannot open or nuke a game whose states have two snapshots', function () {
    $home = Livewire::test(Home::class);

    expect(fn () => $home->call('goToGame', (string) $this->game->id))
        ->toThrow(MultipleRecordsFoundException::class);

    app(StateManager::class)->reset();

    $lobby = Livewire::test(PreGameLobby::class, ['game' => $this->game->fresh()]);

    expect(fn () => $lobby->call('nukeGame'))
        ->toThrow(MultipleRecordsFoundException::class);
});

it('nukes the stuck game and leaves other games alone', function () {
    $stuck_game_id = $this->game->id;

    $other_game = $this->createGame();
    $this->createPlayer();
    $other_game->start();

    app(StateManager::class)->reset();

    nukeStuckElephantGameMigration($stuck_game_id)->up();

    expect(Game::find($stuck_game_id))->toBeNull();

    foreach (['players', 'challenges', 'modifiers', 'game_applications', 'game_admins'] as $table) {
        expect(DB::table($table)->where('game_id', $stuck_game_id)->count())->toBe(0)
            ->and(DB::table($table)->where('game_id', $other_game->id)->count())->toBeGreaterThan(0);
    }

    Livewire::test(Home::class)
        ->assertOk()
        ->assertDontSee("goToGame('{$stuck_game_id}')", false)
        ->assertSee("goToGame('{$other_game->id}')", false);

    Livewire::test(GameDashboard::class, ['game' => $other_game->fresh()])->assertOk();
});

it('does nothing where the game does not exist', function () {
    nukeStuckElephantGameMigration()->up();

    expect(Game::find($this->game->id))->not->toBeNull();
});
