<?php

use App\Challenges\Farm\FarmRound;
use App\Challenges\Support\Farm\SwampPeople;
use App\Events\Farm\PlayerHelpedSwampPerson;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerPickpocketedTaxCollector;
use App\Jobs\ProgressChallenge;
use App\Livewire\GameDashboard;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Exceptions\EventNotValidForCurrentState;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    $this->freezeSecond();

    $this->mockGameTemplate(
        challenges: array_fill(0, 3, ['challenge_keys' => [FarmRound::key()], 'duration' => 50]),
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $this->helper = $this->createPlayer();
    $this->rival = $this->createPlayer();
    $this->game->start();

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->dashboard = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);

    foreach ([[$this->helper, 'Turnips'], [$this->rival, 'Wombats']] as [$player, $noun]) {
        ($this->dashboard)($player)
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', $noun)
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    }

    $this->edit = function (string $key, callable $change) {
        $state = ModifierState::load(($this->modifier)($key)->id);
        $state->modifier_data = $change($state->modifier_data);
        ($this->modifier)($key)->updateModelWithStateData();
    };

    // the only swamp person is in E5, with an open swamp around them and the tax collector in E6
    $this->need = fn (string $need, array $person = []) => ($this->edit)(FarmMap::key(), fn ($spaces) => collect($spaces)
        ->map(fn ($space) => in_array($space['type'], ['town', 'tunnel', 'volcano']) ? [...$space, 'swamp_person' => null] : [
            ...$space,
            'type' => 'swamp',
            'river_sides' => [],
            'bridge_sides' => [],
            'road_exists' => false,
            'swamp_person' => FarmMap::label($space) !== 'E5' ? null : [
                'round' => 1,
                'need' => $need,
                'clue' => 'column',
                'tax_collector_space' => $need === 'purse' ? 'E6' : null,
                'purse_player_ids' => [],
                'helped_by_team_id' => null,
                ...$person,
            ],
        ])
        ->toArray());

    $this->level = fn ($player, string $skill, int $level) => ($this->edit)(FarmSkills::key(), function ($data) use ($player, $skill, $level) {
        $data[$player->id]['skills'][$skill] = $level;

        return $data;
    });

    $this->give = fn ($player, array $goods) => ($this->edit)(FarmActions::key(), fn ($data) => array_replace($data, [
        $player->id => [...$data[$player->id], ...$goods],
    ]));

    $this->goTo = function ($player, string $place) {
        PlayerMovedInFarm::fire(
            game_id: $this->game->id,
            modifier_id: ($this->modifier)(FarmMap::key())->id,
            player_id: $player->id,
            origin_space: null,
            destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)
                ->first(fn ($space) => $space['npc'] === $place || FarmMap::label($space) === $place),
        );

        return ($this->dashboard)($player);
    };

    $this->press = fn ($player, string $action) => ($this->dashboard)($player)
        ->call('callClassAction', $action, 'modifier', FarmActions::key())
        ->assertHasNoErrors();

    $this->score = fn ($player) => $player->fresh()->team->state()->score();
    $this->actions = fn ($player) => ($this->modifier)(FarmActions::key())->handler()->playerActions($player->fresh())['actions'];
    $this->cell = fn ($player, string $label) => collect(
        ($this->dashboard)($player)->get('modifier_components')[FarmActions::key()]['elements'][0]['cells']
    )->firstWhere('label', $label);
});

it('puts one person in need on a different swamp each round', function () {
    $game = $this->game->fresh();

    foreach (range(1, 20) as $try) {
        $spaces = collect((new FarmMap)->dataArrayForState($game))->keyBy(fn ($space) => FarmMap::label($space));
        $people = $spaces->whereNotNull('swamp_person');

        expect($people->pluck('swamp_person.round')->sort()->values()->all())->toBe([1, 2, 3]);
        expect($people->pluck('type')->unique()->all())->toHaveCount(1)->toContain('swamp');

        // the tax collector is always one step away, and not across the river
        foreach ($people->where('swamp_person.need', 'purse') as $space) {
            $side = FarmMap::sideBetween($space, $spaces[$space['swamp_person']['tax_collector_space']]);
            expect($side)->not->toBeNull();
            expect($space['river_sides'])->not->toContain($side);
        }
    }
});

it('makes enough swamps if the map has too few', function () {
    $spaces = collect(range(0, 19))->map(fn ($i) => [
        'x-index' => $i % 5, 'y-index' => intdiv($i, 5), 'type' => 'grass', 'river_sides' => [], 'bridge_sides' => [], 'swamp_person' => null,
    ])->all();

    expect(collect(SwampPeople::place($spaces, 10))->whereNotNull('swamp_person')->where('type', 'swamp'))->toHaveCount(10);
});

it('rotates through the needs, and saves food for later', function (int $rounds) {
    foreach (range(1, 50) as $try) {
        $needs = collect(SwampPeople::needsByRound($rounds));

        expect($needs)->toHaveCount($rounds);
        expect($needs->countBy()->max())->toBeLessThanOrEqual((int) ceil($rounds / 6));
        expect(['grain', 'flour'])->not->toContain($needs[1]);
        expect($needs->filter(fn ($need, $round) => $need === 'flour' && $round <= $rounds / 2))->toBeEmpty();
    }
})->with([1, 2, 3, 10, 40]);

it('has the priest give a clue, and only about this round', function () {
    ($this->need)('protection');

    ($this->goTo)($this->helper, 'priest')
        ->assertSee('The priest')
        ->assertSee('need help defending themselves from thugs')
        ->assertSeeHtml('<b>Column E</b>')
        ->assertSeeHtml('<b>Brute</b>')
        ->assertDontSee('in E5');

    // nobody is new in this round, and the priest doesn't mention the one from the last round again
    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    ($this->dashboard)($this->helper)->assertDontSee('thugs')->assertSee('Blessed are');

    // but they still need help
    ($this->level)($this->helper, 'Brute', 1);
    ($this->goTo)($this->helper, 'E5')->assertSee('Drive off the thugs');
});

it('hides people until their round starts, and shows them only within scouting range', function () {
    ($this->need)('grain', ['round' => 2]);
    ($this->goTo)($this->helper, 'E6');
    expect(($this->cell)($this->helper, 'E5'))->npc->toBeNull()->needs_help->toBeFalse();

    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    expect(($this->cell)($this->helper, 'E5'))->npc->toBe('swamp_person')->needs_help->toBeTrue();
    ($this->dashboard)($this->helper)->assertSee('🆘');

    // remembering the land isn't enough to see who is there now
    ($this->goTo)($this->helper, 'E5');
    ($this->goTo)($this->helper, 'E8');
    expect(($this->cell)($this->helper, 'E5'))->type->toBe('swamp')->npc->toBeNull()->details->toBe([]);

    $sent = json_encode(($this->dashboard)($this->helper)->get('modifier_components'));
    foreach (['purse_player_ids', 'tax_collector_space', 'helped_by_team_id'] as $secret) {
        expect($sent)->not->toContain($secret);
    }
});

it('lets anyone give food, for 10 points', function (string $good, int $amount) {
    ($this->need)($good);

    ($this->give)($this->helper, [$good => $amount - 1]);
    ($this->goTo)($this->helper, 'E5')
        ->assertSee('Could you spare '.$amount.' '.$good.'?')
        ->assertSee('You have '.($amount - 1))
        ->assertDontSeeHtml("callClassAction('helpSwampPerson'");

    ($this->give)($this->helper, [$good => $amount + 1]);
    $actions = ($this->actions)($this->helper);
    ($this->press)($this->helper, 'helpSwampPerson')->assertSee('Thanks to the help of the Jejune Turnips');

    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->helper->id][$good])->toBe(1);
    expect(($this->actions)($this->helper))->toBe($actions);
    expect(($this->score)($this->helper))->toBe(10);
})->with([['grain', 4], ['flour', 2]]);

it('needs the right skill for other jobs', function (string $need, string $skill, string $button) {
    ($this->need)($need);

    ($this->goTo)($this->helper, 'E5')
        ->assertSeeHtml('I need a <b>'.$skill.'</b>')
        ->assertDontSee($button);

    expect(fn () => PlayerHelpedSwampPerson::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        player_id: $this->helper->id,
        team_id: $this->helper->fresh()->team_id,
        x_index: 4,
        y_index: 4,
    ))->toThrow(EventNotValidForCurrentState::class, 'Only a '.$skill);

    ($this->level)($this->helper, $skill, 2);
    $actions = ($this->actions)($this->helper);
    ($this->dashboard)($this->helper)->assertSee($button);
    ($this->press)($this->helper, 'helpSwampPerson')->assertDontSee($button);

    expect(($this->actions)($this->helper))->toBe($actions - 2);
    expect(($this->score)($this->helper))->toBe(10);
})->with([
    ['home', 'Builder', 'Build them a home'],
    ['protection', 'Brute', 'Drive off the thugs'],
    ['information', 'Scout', 'Tell them what'],
]);

it('only pays the thief once the purse is back with its owner', function () {
    ($this->need)('purse');

    ($this->goTo)($this->helper, 'E5')->assertSee('he\'s over in E6')->assertDontSee('Return the purse');
    ($this->goTo)($this->helper, 'E6')
        ->assertSee('An evil tax collector')
        ->assertDontSee('Pickpocket the tax collector');

    ($this->level)($this->helper, 'Thief', 1);
    $actions = ($this->actions)($this->helper);
    ($this->press)($this->helper, 'pickpocketTaxCollector')
        ->assertSee('Take it back to the swamp person in E5')
        ->assertDontSee('Pickpocket the tax collector');
    expect(($this->actions)($this->helper))->toBe($actions - 3);
    expect(($this->score)($this->helper))->toBe(0);

    // another thief can still beat them to it
    ($this->level)($this->rival, 'Thief', 1);
    ($this->goTo)($this->rival, 'E6')->assertSee('Pickpocket the tax collector');

    ($this->goTo)($this->helper, 'E5')->assertSee('Return the purse');
    ($this->press)($this->helper, 'helpSwampPerson');
    expect(($this->score)($this->helper))->toBe(10);

    // and then the tax collector is gone
    ($this->dashboard)($this->rival)->assertDontSee('tax collector');
    expect(fn () => PlayerPickpocketedTaxCollector::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        player_id: $this->rival->id,
        x_index: 4,
        y_index: 5,
    ))->toThrow(EventNotValidForCurrentState::class, 'no tax collector');
});

it('only rewards the first team, and lets all of them through for free', function () {
    ($this->need)('grain');
    ($this->give)($this->helper, ['grain' => 4]);
    ($this->give)($this->rival, ['grain' => 4]);
    ($this->goTo)($this->helper, 'E5');
    ($this->goTo)($this->rival, 'E5');
    ($this->press)($this->helper, 'helpSwampPerson');

    ($this->dashboard)($this->rival)->assertSee('The Jejune Turnips helped me')->assertDontSee('Give 4 grain');
    expect(fn () => PlayerHelpedSwampPerson::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        player_id: $this->rival->id,
        team_id: $this->rival->fresh()->team_id,
        x_index: 4,
        y_index: 4,
    ))->toThrow(EventNotValidForCurrentState::class, 'already helped');
    expect(($this->score)($this->rival))->toBe(0);

    ($this->goTo)($this->helper, 'E6');
    ($this->goTo)($this->rival, 'E6');
    expect(($this->cell)($this->helper, 'E5')['cost'])->toBe(0);
    expect(($this->cell)($this->rival, 'E5')['cost'])->toBe(2);

    $actions = ($this->actions)($this->helper);
    ($this->dashboard)($this->helper)
        ->set('round_properties.'.FarmMap::key().'.selected_space', 'E5')
        ->call('callClassAction', 'move', 'modifier', FarmMap::key(), ['elements' => []])
        ->assertHasNoErrors()
        ->assertSee('Thanks to the help of the Jejune Turnips');
    expect(($this->actions)($this->helper))->toBe($actions);

    // they stay on that team's map, wherever its players are
    ($this->goTo)($this->helper, 'A20');
    ($this->goTo)($this->rival, 'A20');
    expect(($this->cell)($this->helper, 'E5')['npc'])->toBe('swamp_person');
    expect(($this->cell)($this->rival, 'E5')['npc'])->toBeNull();
});

it('can handle a verbs replay', function () {
    $people = collect(($this->modifier)(FarmMap::key())->modifier_data)->whereNotNull('swamp_person');
    $first = $people->firstWhere('swamp_person.round', 1);

    PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $this->helper->id,
        origin_space: null,
        destination_space: $first,
    );

    $this->artisan('db:reset-data');
    $this->artisan('verbs:replay');

    expect(collect(($this->modifier)(FarmMap::key())->modifier_data)->whereNotNull('swamp_person')->pluck('swamp_person')->all())
        ->toBe($people->pluck('swamp_person')->all());
});
