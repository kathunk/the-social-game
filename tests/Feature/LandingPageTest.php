<?php

use App\Challenges\ElephantInTheRoom\ElephantMatch;
use App\Challenges\ElephantInTheRoom\Support\BoardLogic;
use App\Events\GameModeAdded;
use App\Events\GameTemplateAdded;
use App\Models\Game;
use Thunk\Verbs\Facades\Verbs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

it('shows every game to guests, even before any has been played', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Brainy social games for groups of any size')
        ->assertSeeInOrder([
            'data-landing-game="Hot Takes"',
            'data-landing-game="Elephant in the Room"',
            'data-landing-game="Commonwealths"',
            'data-landing-game="Pecking Order"',
        ], false)
        ->assertSee('data-elephant-bot-match', false)
        ->assertSee('data-commonwealths-journey', false)
        ->assertDontSee('—')
        // the previews need the Alpine that comes with Livewire
        ->assertSee('livewire.', false);
});

it('puts the most popular game first and keeps alternating backgrounds', function () {
    Verbs::commitImmediately();

    $mode_id = GameModeAdded::fire(
        name: 'Pecking Order',
        description: 'A game.',
        pre_game_lobby_message: 'welcome',
        type: 'individual',
        min_players: 4,
        max_players: 12,
        is_public: true,
        players_can_join_late: false,
        scoreboard_type: 'none',
    )->game_mode_id;

    $template_id = GameTemplateAdded::fire(
        game_mode_id: $mode_id,
        name: 'Template',
        type: 'individual',
        is_public: true,
        team_names: [],
        challenges: [['challenge_keys' => [ElephantMatch::key()], 'duration' => 20]],
        modifiers: [],
    )->game_template_id;

    Game::forceCreate([
        'name' => 'Pecking Order',
        'status' => 'ended',
        'code' => 1234,
        'game_template_id' => $template_id,
        'game_mode_id' => $mode_id,
        'starts_at' => now()->subDays(2),
        'ends_at' => now()->subDay(),
    ]);

    $html = $this->get('/')->assertOk()->getContent();

    preg_match_all('/<section\s+class="[^"]*(bg-pale|bg-bold-orange|game-surface)[^"]*"\s+data-landing-game="([^"]+)"/', $html, $sections);

    expect($sections[2])->toBe(['Pecking Order', 'Hot Takes', 'Elephant in the Room', 'Commonwealths']);
    // Hot Takes and Commonwealths wear their own look, and the rest alternate
    expect($sections[1])->toBe(['bg-pale', 'game-surface', 'bg-bold-orange', 'game-surface']);
    expect($html)->toContain('data-game-theme="hot-takes"')->toContain('data-game-theme="commonwealths"');
});

it('only shows bot matches that are legal and end in a win', function () {
    $html = view('components.landing.elephant-bot-match')->render();

    preg_match('/elephantBotMatch\(JSON\.parse\(\'(.*?)\'\)/', $html, $found);
    $matches = json_decode(json_decode('"'.$found[1].'"'), true);

    expect($matches)->not->toBeEmpty();

    foreach ($matches as $match) {
        $board = BoardLogic::emptyBoard();
        $hands = ['a' => 8, 'b' => 8];
        $elephant = 6;
        $last = count($match['turns']) - 1;

        foreach ($match['turns'] as $i => $turn) {
            $bot = $i % 2 ? 'b' : 'a';

            expect($hands[$bot])->toBeGreaterThan(0);
            expect(BoardLogic::slideIsBlockedByElephant($board, $elephant, $turn[0], $turn[1]))->toBeFalse();

            $result = BoardLogic::applySlide($board, $turn[0], $turn[1], $bot);
            $board = $result['board'];
            $hands[$bot]--;

            if ($result['pushed_off_owner']) {
                $hands[$result['pushed_off_owner']]++;
            }

            expect(BoardLogic::isVictorious($board, $bot, $match['shape']))->toBe($i === $last);
            expect(BoardLogic::isVictorious($board, $bot === 'a' ? 'b' : 'a', $match['shape']))->toBeFalse();

            if ($i < $last) {
                expect(BoardLogic::validElephantMoves($elephant))->toContain($turn[2]);
                $elephant = $turn[2];
            }
        }
    }
});
