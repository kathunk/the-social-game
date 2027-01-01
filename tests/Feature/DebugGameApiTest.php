<?php

use App\Challenges\Farm\FarmRound;
use App\Livewire\GameDashboard;
use App\Models\Game;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    config(['services.debug_api.secret' => 'test-secret']);

    $this->startFarm = function () {
        $this->mockGameTemplate(
            challenges: [['challenge_keys' => [FarmRound::key()], 'duration' => 50]],
            type: 'team',
            modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        );

        $this->createGame();
        $this->player = $this->createPlayer();
        $this->game->start();

        Livewire::actingAs($this->player->user->fresh())
            ->test(GameDashboard::class, ['game' => $this->game->fresh()])
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', 'Turnips')
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    };

    $this->debug = fn (string $path) => $this->getJson("/api/debug/{$path}", ['X-Debug-Api-Secret' => 'test-secret']);
});

it('rejects requests without the correct secret header', function (string $path) {
    $this->getJson("/api/debug/{$path}")->assertUnauthorized();
    $this->getJson("/api/debug/{$path}", ['X-Debug-Api-Secret' => 'wrong'])->assertUnauthorized();

    config(['services.debug_api.secret' => null]);
    $this->getJson("/api/debug/{$path}", ['X-Debug-Api-Secret' => ''])->assertUnauthorized();
})->with(['games', 'games/1', 'games/1/events', 'games/1/snapshots', 'failed-jobs']);

it('returns every row for a game by id or join code', function () {
    ($this->startFarm)();

    $response = ($this->debug)("games/{$this->game->id}")->assertOk();

    expect($response->json('game.id'))->toBe((string) $this->game->id);
    expect($response->json('players.*.id'))->toContain((string) $this->player->id);
    expect(implode(' ', $response->json('teams.*.name')))->toContain('Turnips');
    expect($response->json('challenges.0.class_key'))->toBe(FarmRound::key());
    expect($response->json('modifiers.*.class_key'))->toContain(FarmMap::key());
    expect($response->json('modifiers.0.modifier_data'))->toBeArray();
    expect($response->json('users.*.name'))->toContain($this->player->user->name);

    expect(($this->debug)("games/{$this->game->code}")->json('game.id'))->toBe((string) $this->game->id);
    expect(($this->debug)('games')->json('games.*.id'))->toContain((string) $this->game->id);
    ($this->debug)('games/999999')->assertNotFound();
});

it('pages through and filters the events of only that game', function () {
    ($this->startFarm)();
    $first_game = $this->game;
    $first_player = $this->player;
    ($this->startFarm)();

    $all = ($this->debug)("games/{$first_game->id}/events?limit=1000")->assertOk();
    $types = $all->json('events.*.type');

    expect($types)->toContain('App\Events\GameCreated', 'App\Events\GameStarted', 'App\Events\TeamCreated');
    expect($all->json('has_more'))->toBeFalse();

    $other_ids = ($this->debug)("games/{$this->game->id}/events?limit=1000")->json('events.*.id');
    expect(array_intersect($all->json('events.*.id'), $other_ids))->toBeEmpty();

    $page = ($this->debug)("games/{$first_game->id}/events?limit=2");
    expect($page->json('has_more'))->toBeTrue();
    $next = ($this->debug)("games/{$first_game->id}/events?limit=2&after=".$page->json('events.1.id'));
    expect([...$page->json('events.*.id'), ...$next->json('events.*.id')])->toBe(array_slice($all->json('events.*.id'), 0, 4));

    $newest = ($this->debug)("games/{$first_game->id}/events?limit=1&order=desc");
    expect($newest->json('events.0.id'))->toBe(last($all->json('events.*.id')));

    expect(array_unique(($this->debug)("games/{$first_game->id}/events?type=TeamCreated")->json('events.*.type')))
        ->toBe(['App\Events\TeamCreated']);

    $player_events = ($this->debug)("games/{$first_game->id}/events?state_id={$first_player->id}")->json('events');
    expect($player_events)->not->toBeEmpty();
    expect(count($player_events))->toBeLessThan(count($types));
});

it('returns the saved state of a game and changes nothing', function () {
    ($this->startFarm)();
    DB::table('verb_snapshots')->where('type', 'App\States\PlayerState')->delete();

    $counts = fn () => collect(['verb_events', 'verb_snapshots', 'verb_state_events'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);
    $before = $counts();

    $response = ($this->debug)("games/{$this->game->id}/snapshots")->assertOk();

    expect($response->json('snapshots.*.type'))->toContain('App\States\GameState', 'App\States\ModifierState');
    expect($counts()->all())->toBe($before->all());
});

it('hides personal details and credentials', function () {
    ($this->startFarm)();

    DB::table('verb_events')->where('type', 'App\Events\GameCreated')->update([
        'data' => json_encode([
            'encrypted_password' => 'hash',
            'nested' => ['phone_number' => '5551234', 'note' => 'write to someone@example.com'],
            'notify_via_email' => true,
            'empty' => (object) [],
        ]),
    ]);

    $event = ($this->debug)("games/{$this->game->id}/events?type=GameCreated")->json('events.0.data');

    expect($event['encrypted_password'])->toBe('[hidden]');
    expect($event['nested'])->toBe(['phone_number' => '[hidden]', 'note' => 'write to [hidden]']);
    expect($event['notify_via_email'])->toBeTrue();

    $email = $this->player->user->email;

    foreach (['', '/events?limit=1000', '/snapshots'] as $path) {
        expect(($this->debug)("games/{$this->game->id}{$path}")->getContent())->not->toContain($email);
    }
});

it('still returns the events of a nuked game', function () {
    ($this->startFarm)();
    $admin = $this->game->admins->first();
    Game::find($this->game->id)->nuke($admin);

    ($this->debug)("games/{$this->game->id}")->assertNotFound();
    expect(($this->debug)("games/{$this->game->id}/events?limit=1000")->json('events.*.type'))
        ->toContain('App\Events\GameCreated', 'App\Events\GameNuked');
});

it('lists failed jobs without their payloads or query bindings', function () {
    DB::table('failed_jobs')->insert([
        'uuid' => 'abc',
        'connection' => 'redis',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\Jobs\ProgressChallenge', 'data' => ['command' => 'serialized']]),
        'exception' => "QueryException: Duplicate entry (Connection: mysql, SQL: insert into users values (private)) in /app/vendor/Connection.php:10\nStack trace:\n#0 /app/Jobs/ProgressChallenge.php(20)",
    ]);

    $response = ($this->debug)('failed-jobs')->assertOk();

    expect($response->json('failed_jobs.0.job'))->toBe('App\Jobs\ProgressChallenge');
    expect($response->json('failed_jobs.0.exception'))->toContain('Duplicate entry', 'ProgressChallenge.php(20)')->not->toContain('private');
    expect($response->getContent())->not->toContain('serialized');
});
