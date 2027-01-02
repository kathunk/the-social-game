<?php

use App\Challenges\ElephantInTheRoom\ElephantMatch;
use App\Events\GameModeAdded;
use App\Events\GameTemplateAdded;
use App\Jobs\SubscribeUserToNewsletter;
use App\Livewire\GameDashboard;
use App\Livewire\PreGameLobby;
use App\Models\Game;
use App\Models\User;
use App\Services\CatacombianNewsletterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    Bus::fake([SubscribeUserToNewsletter::class]);
});

function addMode(string $name, int $min = 2, int $max = 12, bool $is_public = true): int
{
    $mode_id = GameModeAdded::fire(
        name: $name,
        description: 'A game.',
        pre_game_lobby_message: 'welcome',
        type: 'individual',
        min_players: $min,
        max_players: $max,
        is_public: $is_public,
        players_can_join_late: false,
        scoreboard_type: 'none',
    )->game_mode_id;

    GameTemplateAdded::fire(
        game_mode_id: $mode_id,
        name: $name.' template',
        type: 'individual',
        is_public: true,
        team_names: [],
        challenges: [['challenge_keys' => [ElephantMatch::key()], 'duration' => 20]],
        modifiers: [],
    );

    return $mode_id;
}

function hostedGame(): Game
{
    $mode = App\Models\GameMode::find(addMode('Hot Takes'));

    return $mode->startGameFor(test()->createUser('Host', 'host@example.com', 'password'));
}

function continueWithGoogle(string $email = 'friend@example.com')
{
    $google_user = (new \Laravel\Socialite\Two\User)->map([
        'id' => 'google-'.$email,
        'email' => $email,
        'name' => 'Friend',
        'avatar' => null,
    ]);

    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn($google_user);

    return test()->get('/auth/google/callback');
}

it('shows guests with an invite link the lobby, with ways to sign up and log in', function () {
    $game = hostedGame();

    $this->get($game->url)->assertRedirect(route('pre-game-lobby', $game));

    $this->get(route('pre-game-lobby', $game))
        ->assertOk()
        ->assertSee(route('register', ['game' => $game->id]))
        ->assertSee(route('login', ['game' => $game->id]))
        ->assertSee(route('auth.social.redirect', 'google').'?game='.$game->id);
});

it('keeps the game when switching between signing up and logging in', function () {
    $this->get(route('login', ['game' => 5]))->assertSee(route('register', ['game' => 5]));
    $this->get(route('register', ['game' => 5]))->assertSee(route('login', ['game' => 5]));
});

it('brings invited friends back to the game', function (Closure $sign_in) {
    $game = hostedGame();
    User::factory()->create(['email' => 'friend@example.com', 'password' => bcrypt('password')]);

    $this->get($game->url);

    $sign_in()->assertRedirect($game->url);

    Livewire::actingAs(User::firstWhere('email', 'friend@example.com'))
        ->test(GameDashboard::class, ['game' => $game])
        ->assertRedirect(route('pre-game-lobby', $game));
})->with([
    'logging in by email' => fn () => Volt::test('auth.login')
        ->set('email', 'friend@example.com')
        ->set('password', 'password')
        ->call('login'),
    'logging in with Google' => fn () => continueWithGoogle(),
]);

it('asks new Google and Discord users about the mailing list, then brings them to their game', function (bool $wants_mail) {
    $game = hostedGame();

    $this->get($game->url);
    continueWithGoogle()->assertRedirect(route('newsletter-choice'));

    $user = User::firstWhere('email', 'friend@example.com');

    Bus::assertNotDispatched(SubscribeUserToNewsletter::class);
    expect($user->subscribed_to_newsletter)->toBeFalsy();

    $this->get(route('newsletter-choice'))->assertOk()->assertSee('releases a new game');

    Volt::test('auth.newsletter-choice')
        ->set('subscribed_to_newsletter', $wants_mail)
        ->call('save')
        ->assertRedirect($game->url);

    expect((bool) $user->fresh()->subscribed_to_newsletter)->toBe($wants_mail);
    Bus::assertDispatchedTimes(SubscribeUserToNewsletter::class, $wants_mail ? 1 : 0);

    Livewire::test(PreGameLobby::class, ['game' => $game])->assertSee('Join');
})->with([true, false]);

it('does not ask people who already have an account', function () {
    User::factory()->create(['email' => 'friend@example.com']);

    continueWithGoogle()->assertRedirect(route('dashboard'));
});

it('respects the mailing list checkbox on the signup form', function (bool $wants_mail) {
    Volt::test('auth.register')
        ->set('name', 'Friend')
        ->set('email', 'friend@example.com')
        ->set('password', 'password')
        ->set('subscribed_to_newsletter', $wants_mail)
        ->call('register')
        ->assertHasNoErrors();

    expect((bool) User::firstWhere('email', 'friend@example.com')->subscribed_to_newsletter)->toBe($wants_mail);
    Bus::assertDispatchedTimes(SubscribeUserToNewsletter::class, $wants_mail ? 1 : 0);
})->with([true, false]);

it('retries a mailing list signup until it gives up', function () {
    config(['services.catacombian.newsletter_token' => 'test-token']);
    Http::fake(['catacombian.com/*' => Http::sequence()->push([], 500)->push([], 201)->push([], 500)]);

    $try = function (int $attempt) {
        $job = (new SubscribeUserToNewsletter('friend@example.com'))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;
        $job->handle(new CatacombianNewsletterService);

        return $job;
    };

    $try(1)->assertReleased(60);
    $try(2)->assertNotReleased()->assertNotFailed();
    $try(6)->assertFailed();
});

it('takes guests from Play now through signup to a lobby of that game', function () {
    addMode('Blood Oaths');
    addMode('Pecking Order');
    $this->withoutVite();

    $this->get('/')->assertSee(route('play', 'pecking-order'))->assertDontSee(route('play', 'hot-takes'));
    $this->get(route('play', 'pecking-order'))->assertRedirect(route('register', ['play' => 'pecking-order']));

    Volt::test('auth.register')
        ->set('name', 'Friend')
        ->set('email', 'friend@example.com')
        ->set('password', 'password')
        ->call('register')
        ->assertRedirect(route('play', 'pecking-order'));

    $response = $this->get(route('play', 'pecking-order'));
    $game = Game::sole();

    expect($game->name)->toBe('Pecking Order');
    $response->assertRedirect(route('pre-game-lobby', $game));

    // going back doesn't open a second lobby
    $this->get(route('play', 'pecking-order'))->assertRedirect(route('pre-game-lobby', $game));
    expect(Game::count())->toBe(1);
});

it('plays a friend rather than the bot, and never a hidden game', function () {
    addMode('Elephant in the Room (vs Bot)', 1, 1);
    $versus = addMode('Elephant in the Room', 2, 2);
    addMode('Commonwealths', is_public: false);
    $this->actingAs($this->createUser('Friend', 'friend@example.com', 'password'));

    $this->get(route('play', 'commonwealths'))->assertRedirect(route('dashboard'));
    $this->get(route('play', 'nonsense'))->assertRedirect(route('dashboard'));
    $this->get(route('play', 'elephant'))->assertRedirect(route('pre-game-lobby', Game::sole()));
    expect(Game::sole()->game_mode_id)->toBe($versus);
});

it('links to Catacombian on the landing page and after a game', function () {
    $this->withoutVite();
    $this->get('/')->assertSee('href="https://catacombian.com"', false)->assertSee('font-grenze')
        ->assertSee('your name and email are saved at catacombian.com');

    $game = hostedGame();
    $host = User::firstWhere('email', 'host@example.com');
    $guest = $this->createUser('Guest', 'guest@example.com', 'password');
    $guest->requestToJoinGame($game);
    $game->fresh()->start();

    Livewire::actingAs($host)->test(GameDashboard::class, ['game' => $game->fresh()])->assertDontSee('https://catacombian.com');

    $game->fresh()->end();

    Livewire::actingAs($host)->test(GameDashboard::class, ['game' => $game->fresh()])
        ->assertSee('https://catacombian.com')
        ->assertSee('Catacombian');
});
