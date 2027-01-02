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

function previewOf(string $url): string
{
    $html = test()->followingRedirects()->get($url)->assertOk()->getContent();

    expect($html)->toMatch('/property="og:title" content="[^"]+"/');
    preg_match('/property="og:image" content="([^"]+)"/', $html, $image);
    expect($html)->toContain('name="twitter:image" content="'.$image[1].'"');

    // Slack reads whichever set of tags comes first, and only Twitter's asks for a large image
    expect(strpos($html, 'twitter:card'))->toBeLessThan(strpos($html, 'og:title'));

    // the address changes when the picture does
    [$address, $version] = explode('?v=', $image[1]);
    expect(md5_file(public_path(parse_url($address, PHP_URL_PATH))))->toStartWith($version);

    return basename($address);
}

it('shows the picture of the game in previews of an invite link, which are fetched by guests', function (string $name, string $image) {
    $game = gameOfMode($name);
    auth()->logout();

    expect(previewOf(route('pre-game-lobby', $game)))->toBe($image);
    expect(previewOf(route('game-dashboard', $game)))->toBe($image);
    expect(public_path('images/'.($image === 'OG.png' ? '' : 'previews/').$image))->toBeFile();
})->with([
    ['Hot Takes', 'hot-takes.jpg'],
    ['Commonwealths', 'commonwealths.jpg'],
    ['Elephant in the Room', 'elephant.jpg'],
    ['Elephant in the Room (vs Bot)', 'elephant.jpg'],
    ['Pecking Order', 'pecking-order.jpg'],
    ['Blood Oaths', 'pecking-order.jpg'],
    ['King Maker', 'pecking-order.jpg'],
    ['Pyramid Scheme', 'pecking-order.jpg'],
    ['Some Other Game', 'OG.png'],
]);

it('shows the picture of the game in previews of a Play now link, and the site\'s own elsewhere', function () {
    $this->get(route('play', 'hot-takes'))->assertRedirect(route('register', ['play' => 'hot-takes']));
    $this->get(route('register', ['play' => 'hot-takes']))
        ->assertSee('property="og:url" content="'.route('register', ['play' => 'hot-takes']).'"', false);

    expect(previewOf(route('play', 'hot-takes')))->toBe('hot-takes.jpg');
    expect(previewOf(route('play', 'nonsense')))->toBe('OG.png');
    expect(previewOf(route('register', ['play' => '../OG'])))->toBe('OG.png');
    expect(previewOf(route('register', ['play' => ['a']])))->toBe('OG.png');
    expect(previewOf('/'))->toBe('OG.png');
});
