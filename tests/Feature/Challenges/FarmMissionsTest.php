<?php

use App\Challenges\ChallengeRegistry;
use App\Challenges\Farm\FarmBakersWeek;
use App\Challenges\Farm\FarmDayOfRest;
use App\Challenges\Farm\FarmHarvestFestival;
use App\Challenges\Farm\FarmRound;
use App\Challenges\Farm\FarmTaxDay;
use App\Challenges\Farm\FarmTownHall;
use App\Events\Farm\PlayerBankedGrainInFarm;
use App\Events\Farm\PlayerMovedInFarm;
use App\Jobs\ProgressChallenge;
use App\Livewire\GameDashboard;
use App\Livewire\ManageGameTemplatePage;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ChallengeState;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Exceptions\EventNotValidForCurrentState;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();
    $this->freezeSecond();

    $this->start = function (string $mission) {
        $this->mockGameTemplate(
            challenges: [
                ['challenge_keys' => [$mission], 'duration' => 50],
                ['challenge_keys' => [FarmRound::key()], 'duration' => 50],
            ],
            type: 'team',
            modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
            scoreboard_type: 'hide_until_end',
        );

        $this->createGame();
        $this->loner = $this->createPlayer();
        $this->leader = $this->createPlayer();
        $this->helper = $this->createPlayer();
        $this->game->start();

        foreach ([[$this->loner, 'Turnips'], [$this->leader, 'Wombats']] as [$player, $noun]) {
            ($this->dashboard)($player)
                ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
                ->set('round_properties.'.FarmTeams::key().'.noun', $noun)
                ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
                ->assertHasNoErrors();
        }

        // everyone starts in front of the merchant
        foreach ([$this->loner, $this->leader] as $player) {
            ($this->place)($player, 'npc', 'broker');
        }
    };

    $this->modifier = fn ($key) => $this->game->fresh()->modifiers->firstWhere('class_key', $key);
    $this->dashboard = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);

    $this->place = fn ($player, $key, $value) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $player->id,
        origin_space: null,
        destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)->firstWhere($key, $value),
    );

    $this->goTo = fn ($player, string $label) => PlayerMovedInFarm::fire(
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmMap::key())->id,
        player_id: $player->id,
        origin_space: null,
        destination_space: collect(($this->modifier)(FarmMap::key())->modifier_data)->first(fn ($space) => FarmMap::label($space) === $label),
    );

    $this->setCrier = function (string $label) {
        $challenge = $this->game->fresh()->currentChallenge;
        ChallengeState::load($challenge->id)->challenge_data['crier_space'] = $label;
        $challenge->updateModelWithStateData();
    };

    $this->news = function ($player) {
        ($this->goTo)($player, $this->game->fresh()->currentChallenge->challenge_data['crier_space']);

        return ($this->dashboard)($player);
    };

    $this->give = function ($player, array $goods) {
        $state = ModifierState::load(($this->modifier)(FarmActions::key())->id);
        $state->modifier_data[$player->id] = [...$state->modifier_data[$player->id], ...$goods];
        ($this->modifier)(FarmActions::key())->updateModelWithStateData();
    };

    $this->bank = fn ($player, string $goods) => ($this->dashboard)($player)
        ->set('round_properties.'.FarmActions::key().'.bank_amount', $goods)
        ->call('callClassAction', 'bankGrain', 'modifier', FarmActions::key());

    $this->actions = fn ($player) => ($this->modifier)(FarmActions::key())->handler()->playerActions($player->fresh())['actions'];
});

it('tells players about the round when they find the crier', function () {
    ($this->start)(FarmHarvestFestival::key());
    $crier_space = $this->game->fresh()->currentChallenge->challenge_data['crier_space'];

    ($this->dashboard)($this->loner)
        ->assertDontSee('Hear ye!')
        ->assertSee('(1 of 2)')
        ->assertDontSee('paying 1 extra point for grain');

    ($this->goTo)($this->loner, $crier_space);
    ($this->dashboard)($this->loner)
        ->assertSeeHtml('data-farm-opens-on=""')
        // below the map, like everyone else who talks
        ->assertSeeHtmlInOrder(['aria-label="Zoom"', 'class="farm-bubble"', 'The town crier', 'Hear ye! The merchant is paying 1 extra point for grain']);

    // they can't check again once they leave
    ($this->place)($this->loner, 'npc', 'broker');
    ($this->dashboard)($this->loner)->assertDontSee('paying 1 extra point for grain');
});

it('shows the crier on the map only when he is in scouting range', function () {
    ($this->start)(FarmHarvestFestival::key());
    ($this->setCrier)('E5');

    ($this->goTo)($this->loner, 'E6');
    ($this->dashboard)($this->loner)->assertSee('title="Town Crier"', false);

    ($this->goTo)($this->loner, 'E7');
    ($this->dashboard)($this->loner)->assertDontSee('title="Town Crier"', false);

    // a watchtower helps
    $map = ModifierState::load(($this->modifier)(FarmMap::key())->id);
    $map->modifier_data = collect($map->modifier_data)->map(fn ($space) => [...$space, 'watchtower_exists' => true])->toArray();
    ($this->modifier)(FarmMap::key())->updateModelWithStateData();
    ($this->dashboard)($this->loner)->assertSee('title="Town Crier"', false);
});

it('sells the news in town, along with a free hint', function (string $good, int $price) {
    ($this->start)(FarmHarvestFestival::key());
    ($this->place)($this->loner, 'npc', 'gossip');

    $data = $this->game->fresh()->currentChallenge->challenge_data;
    expect($data['crier_hint'])->toBeIn(['column '.$data['crier_space'][0], 'row '.substr($data['crier_space'], 1)]);

    $button = 'Pay '.$price.' '.$good;
    ($this->dashboard)($this->loner)
        ->assertSee('He is somewhere in '.$data['crier_hint'])
        ->assertDontSee($button)
        ->assertDontSee('paying 1 extra point for grain');

    ($this->give)($this->loner, [$good => $price + 1]);
    ($this->dashboard)($this->loner)
        ->assertSee($button)
        ->call('callClassAction', 'buyNewsWith'.ucfirst($good), 'challenge', FarmHarvestFestival::key())
        ->assertHasNoErrors()
        ->assertSee('paying 1 extra point for grain')
        ->assertDontSee($button);

    expect(($this->modifier)(FarmActions::key())->modifier_data[$this->loner->id][$good])->toBe(1);

    // only for the player who paid, and only for this round
    ($this->place)($this->leader, 'npc', 'gossip');
    ($this->dashboard)($this->leader)->assertDontSee('paying 1 extra point for grain');

    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);
    ($this->dashboard)($this->loner)->assertSee('He is somewhere in');
})->with([['grain', 4], ['flour', 2]]);

it('sends the crier somewhere outside of town every round', function () {
    ($this->start)(FarmHarvestFestival::key());

    $spaces = collect(($this->modifier)(FarmMap::key())->modifier_data)->keyBy(fn ($space) => FarmMap::label($space));
    $challenge = $this->game->fresh()->currentChallenge;
    $labels = collect()->times(40, fn () => $challenge->handler()->dataArrayForState()['crier_space']);

    expect($labels->map(fn ($label) => $spaces[$label]['type']))->not->toContain('town');
    expect($labels->unique()->count())->toBeGreaterThan(1);
});

it('pays 1 extra point for grain during the harvest festival, and only then', function () {
    ($this->start)(FarmHarvestFestival::key());
    ($this->give)($this->loner, ['grain' => 10, 'flour' => 2]);

    ($this->dashboard)($this->loner)->assertSee('Grain is worth 2 points each. Flour is worth 2 points each.');
    ($this->bank)($this->loner, '5-grain')->assertHasNoErrors();
    expect($this->loner->fresh()->team->state()->score())->toBe(10);

    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);

    ($this->dashboard)($this->loner)
        ->assertSee('Grain is worth 1 point each.');
    ($this->bank)($this->loner, '5-grain')->assertHasNoErrors();
    expect($this->loner->fresh()->team->state()->score())->toBe(15);
});

it('closes the merchant on the day of rest', function () {
    ($this->start)(FarmDayOfRest::key());
    ($this->give)($this->loner, ['grain' => 10, 'flour' => 2]);

    ($this->dashboard)($this->loner)
        ->assertSee('The merchant is closed this round.')
        ->assertSee('Victory points')
        ->assertDontSee('Bank amount');

    expect(fn () => PlayerBankedGrainInFarm::fire(
        player_id: $this->loner->id,
        team_id: $this->loner->fresh()->team_id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmActions::key())->id,
        challenge_id: $this->game->fresh()->current_challenge_id,
        amount: 5,
    ))->toThrow(EventNotValidForCurrentState::class, 'not buying grain');
});

it('only buys flour during bakers week', function () {
    ($this->start)(FarmBakersWeek::key());

    ($this->give)($this->loner, ['grain' => 10]);
    ($this->dashboard)($this->loner)->assertSee('not buying anything else this round')->assertDontSee('Bank amount');

    ($this->give)($this->loner, ['flour' => 2]);
    ($this->dashboard)($this->loner)->assertSee('Bank amount');

    ($this->bank)($this->loner, '5-grain');
    expect($this->loner->fresh()->team->state()->score())->toBe(0);

    ($this->bank)($this->loner, '2-flour')->assertHasNoErrors();
    expect($this->loner->fresh()->team->state()->score())->toBe(4);
});

it('gives bonus actions to teams that are all in town when the round ends', function () {
    ($this->start)(FarmTownHall::key());

    App\Events\Farm\PlayerJoinedFarmTeam::fire(
        player_id: $this->helper->id,
        team_id: $this->leader->fresh()->team_id,
        game_id: $this->game->id,
        modifier_id: ($this->modifier)(FarmTeams::key())->id,
        player_grain: 0,
    );
    ($this->place)($this->helper, 'type', 'grass');

    ($this->news)($this->leader)->assertSee('each of you gains 5 bonus actions');
    ($this->place)($this->leader, 'npc', 'broker');

    $this->travel(50)->minutes();
    ProgressChallenge::dispatchSync($this->game->fresh()->currentChallenge);

    // a team of one counts, and the bonus goes over the limit
    expect(($this->actions)($this->loner))->toBe(25);
    ($this->dashboard)($this->loner)->assertSeeInOrder(['Actions available:', '25', '/ 20']);

    // one member was out in the fields
    expect(($this->actions)($this->leader))->toBe(20);
    expect(($this->actions)($this->helper))->toBe(20);

    // no refill until they're back under the limit
    $this->travel(10)->minutes();
    expect(($this->actions)($this->loner))->toBe(25);
});

test('a template with any farm mission must have all four farm modifiers', function () {
    $modifiers = [FarmMap::class, FarmActions::class, FarmSkills::class, FarmTeams::class];
    $missions = collect(ChallengeRegistry::getAll())->filter(fn ($class) => is_a($class, FarmRound::class, true));
    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [FarmTaxDay::key()], 'duration' => 50]],
        type: 'team',
        modifiers: collect($modifiers)->map(fn ($modifier) => $modifier::key())->all(),
    );

    $save = fn (string $mission, array $keys) => Livewire::test(ManageGameTemplatePage::class, ['game_mode' => $this->game_mode])
        ->set('name', 'Template for '.$mission)
        ->set('challenges', [['challenge_keys' => [$mission::key()], 'duration' => 50]])
        ->set('modifiers', $keys)
        ->call('saveTemplate');

    expect($missions)->not->toBeEmpty();

    foreach ($missions as $mission) {
        expect((new $mission)->isInvalidForTemplate([], [], 'team', []))
            ->toBe('Farm Map, Farm Actions, Farm Skills and Farm Teams required to run '.$mission::NAME);
    }

    foreach ($modifiers as $missing) {
        $keys = collect($modifiers)->reject(fn ($modifier) => $modifier === $missing)->map(fn ($modifier) => $modifier::key())->values()->all();

        $save(FarmTaxDay::class, $keys)->assertHasErrors('error')->assertSee($missing::NAME.' required to run Tax Day');
    }

    $save(FarmTaxDay::class, collect($modifiers)->map(fn ($modifier) => $modifier::key())->all())->assertHasNoErrors()->assertRedirect();
});
