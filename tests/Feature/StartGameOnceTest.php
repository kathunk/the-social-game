<?php

use App\Challenges\ElephantInTheRoom\ElephantMatch;
use App\Jobs\StartGameIfReady;
use App\Livewire\GameDashboard;
use App\Livewire\PreGameLobby;
use App\Models\Game;
use App\Modifiers\ElephantInTheRoom\ElephantRematch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [ElephantMatch::key()], 'duration' => 0]],
        type: 'individual',
        modifiers: [ElephantRematch::key()],
        scoreboard_type: 'none',
    );

    $this->createGame();
    $this->createPlayer();
    $this->actingAs($this->game_admin);
});

/**
 * Something else is starting the game already: it holds the lock, and finishes
 * while the next start is waiting its turn.
 */
function whileAnotherStartFinishes(Game $game, callable $start): void
{
    $lock = Cache::lock("start-game:{$game->id}", 60);
    expect($lock->get())->toBeTrue();

    $finished = false;

    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($lock, $game, &$finished) {
        if (! $finished) {
            $finished = true;
            $lock->release();
            Game::find($game->id)->start();
        }
    });

    $start();

    expect($finished)->toBeTrue();
}

function expectStartedOnce(Game $game): void
{
    expect($game->fresh()->status)->toBe('active')
        ->and($game->challenges()->count())->toBe(1)
        ->and($game->modifiers()->count())->toBe(1)
        ->and(DB::table('verb_events')->where('type', 'like', '%GameStarted')->count())->toBe(1)
        ->and(DB::table('verb_events')->where('type', 'like', '%ChallengeStarted')->count())->toBe(1);
}

it('starts once when the lobby and the scheduler start a game together', function () {
    $lobby = Livewire::test(PreGameLobby::class, ['game' => $this->game->fresh()]);

    whileAnotherStartFinishes($this->game, fn () => $lobby
        ->call('startGame')
        ->assertRedirect(route('game-dashboard', $this->game->id)));

    expectStartedOnce($this->game);

    Livewire::test(GameDashboard::class, ['game' => $this->game->fresh()])->assertOk();
});

it('starts once when the scheduler is the one that waited', function () {
    $job = new StartGameIfReady($this->game->fresh());

    whileAnotherStartFinishes($this->game, fn () => $job->handle());

    expectStartedOnce($this->game);
});

it('returns the game when it has already started', function () {
    $stale = $this->game->fresh();

    $this->game->start();

    expect($stale->start()->status)->toBe('active');
    expectStartedOnce($this->game);
});
