<?php

use App\Challenges\PeckingOrder\IndividualLowScoreQuiz;
use App\Models\Game;
use App\Models\GameMode;
use App\Models\GameTemplate;
use App\Support\GameTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

function gameOfMode(string $name): Game
{
    Verbs::commitImmediately();

    test()->mockGameTemplate(
        challenges: [['challenge_keys' => [IndividualLowScoreQuiz::key()], 'duration' => 10]],
        type: 'individual',
    );
    GameMode::first()->forceFill(['name' => $name])->save();

    $host = test()->createUser('Host', 'host@example.com', 'password');
    test()->actingAs($host);

    return Game::fromTemplate(
        template: GameTemplate::first(),
        game_mode: GameMode::first(),
        user: $host,
        is_public: false,
        requires_admin_approval_to_join: false,
    );
}

it('dresses the lobby and the game like the game', function (string $name, string $theme) {
    $game = gameOfMode($name);

    $this->get(route('pre-game-lobby', $game))
        ->assertOk()
        ->assertSee('data-game-theme="'.$theme.'"', false)
        ->assertSee('game-masthead')
        ->assertSee('Invite your friends');

    $game->fresh()->start();

    $this->get(route('game-dashboard', $game))
        ->assertOk()
        ->assertSee('data-game-theme="'.$theme.'"', false)
        ->assertSee('game-nameplate');

    $this->get(route('settings.profile'))->assertOk()->assertDontSee('data-game-theme');
})->with([['Hot Takes', 'hot-takes'], ['Commonwealths', 'commonwealths'], ['Pecking Order', 'pecking-order'], ['Blood Oaths', 'pecking-order'], ['Elephant in the Room', 'elephant']]);

it('wears the look on the home page, in the list of games and on the card', function (string $name, string $theme) {
    gameOfMode($name);

    $html = $this->get('/dashboard')->assertOk()->assertSee('game-plaque')->getContent();

    expect(substr_count($html, 'data-game-theme="'.$theme.'"'))->toBe(2);
})->with([['Hot Takes', 'hot-takes'], ['Pecking Order', 'pecking-order'], ['Elephant in the Room', 'elephant']]);

it('asks Bunny Fonts for no empty families, and leaves the Elephant typeface to the CSS', function () {
    $this->get('/')->assertOk()->assertSee(GameTheme::fontUrl())->assertDontSee('dela-gothic-one');

    expect(GameTheme::fontUrl())->not->toContain('||');
    expect(GameTheme::fontUrl('elephant'))->toBeNull();
    expect(file_get_contents(resource_path('css/game-themes.css')))->toContain('dela-gothic-one-latin-400-normal.woff2');
});

it('leaves other games alone', function () {
    $this->get(route('pre-game-lobby', gameOfMode('Some Other Game')))
        ->assertOk()
        ->assertDontSee('data-game-theme');
});

it('draws the Elephant name letter by letter, and still gives screen readers the whole name', function () {
    $elephant = (string) $this->blade('<x-game-themes.name look="elephant" name="Elephant in the Room" />');

    expect($elephant)
        ->toContain('<span class="sr-only">Elephant in the Room</span>')
        ->toContain('<span class="elephant-name" aria-hidden="true">')
        ->and(substr_count($elephant, '<b data-letter='))->toBe(17);

    expect(trim((string) $this->blade('<x-game-themes.name look="hot-takes" name="Hot Takes" />')))->toBe('Hot Takes');
});
