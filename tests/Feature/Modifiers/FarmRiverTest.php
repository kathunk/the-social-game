<?php

use App\Challenges\Farm\FarmRound;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerUpgradedSkillInFarm;
use App\Livewire\GameDashboard;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

function farmModifier($test, string $key)
{
    return $test->game->fresh()->modifiers->firstWhere('class_key', $key);
}

function farmSpaces($test)
{
    return collect(farmModifier($test, FarmMap::key())->modifier_data);
}

function farmSpaceAt($test, int $x, int $y): array
{
    return farmSpaces($test)->first(fn ($s) => $s['x-index'] === $x && $s['y-index'] === $y);
}

function farmCoordinate(array $space): string
{
    return chr(65 + $space['x-index']).($space['y-index'] + 1);
}

function farmDashboard($test, $player)
{
    return Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $test->game->fresh()]);
}

// a null origin drops the player on any space for free
function placeInFarm($test, $player, array $space): void
{
    PlayerMovedInFarm::fire(
        game_id: $test->game->id,
        modifier_id: farmModifier($test, FarmMap::key())->id,
        player_id: $player->id,
        origin_space: null,
        destination_space: $space,
    );
}

function startFarmGame($test): array
{
    Verbs::commitImmediately();

    $test->mockGameTemplate(
        challenges: [
            ['challenge_keys' => [FarmRound::key()], 'duration' => 1000],
            ['challenge_keys' => [FarmRound::key()], 'duration' => 1000],
        ],
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $test->createGame();
    $players = [$test->createPlayer(), $test->createPlayer()];
    $test->game->start();

    foreach ($players as $index => $player) {
        farmDashboard($test, $player)
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', ['Turnips', 'Wombats'][$index])
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    }

    return $players;
}

// a river side outside of town, seen from both of its spaces
function unbridgedCrossing($test): array
{
    $near = farmSpaces($test)->first(fn ($s) => $s['type'] !== 'tunnel' && FarmMap::blockedSides($s) !== []);
    $side = FarmMap::blockedSides($near)[0];
    $step = FarmMap::SIDES[$side];

    return [$near, farmSpaceAt($test, $near['x-index'] + $step['x'], $near['y-index'] + $step['y']), $side];
}

it('generates one river from west to east through the middle of town', function () {
    foreach (range(1, 25) as $i) {
        $path = FarmMap::generateRiverPath(columns: 10, rows: 20, town_center: [5, 11]);

        expect($path[0][0])->toBe(0);
        expect(end($path)[0])->toBe(10);
        expect($path)->toContain([5, 11]);
        expect(collect($path)->unique()->count())->toBe(count($path));
        expect(collect($path)->pluck(1)->min())->toBeGreaterThan(0);
        expect(collect($path)->pluck(1)->max())->toBeLessThan(20);
        expect(collect($path)->sliding(2)->every(function ($pair) {
            [$a, $b] = $pair->values();

            return abs($a[0] - $b[0]) + abs($a[1] - $b[1]) === 1;
        }))->toBeTrue();
    }
});

it('splits the map into two landmasses joined only by the bridges in town', function () {
    startFarmGame($this);

    $spaces = farmSpaces($this)->keyBy(fn ($s) => $s['x-index'].','.$s['y-index']);

    $reachable = function (string $start, string $blocking_sides) use ($spaces) {
        $seen = [$start => true];
        $queue = [$start];

        while ($key = array_pop($queue)) {
            $space = $spaces[$key];
            $blocked = $blocking_sides === 'river' ? $space['river_sides'] : FarmMap::blockedSides($space);

            foreach (FarmMap::SIDES as $side => $step) {
                $next = ($space['x-index'] + $step['x']).','.($space['y-index'] + $step['y']);

                if ($spaces->has($next) && ! in_array($side, $blocked) && ! isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return count($seen);
    };

    expect($reachable('0,0', 'river') + $reachable('0,19', 'river'))->toBe(200);
    expect($reachable('0,0', 'unbridged river'))->toBe(200);

    $town = $spaces->where('type', 'town');
    expect($town->flatMap(fn ($s) => $s['river_sides']))->not->toBeEmpty();
    expect($town->every(fn ($s) => FarmMap::blockedSides($s) === []))->toBeTrue();
    expect($spaces->where('type', '!=', 'town')->contains(fn ($s) => FarmMap::blockedSides($s) !== []))->toBeTrue();
});

it('stops players at the river until a builder bridges that side', function () {
    [$player, $rival] = startFarmGame($this);
    [$near, $far, $side] = unbridgedCrossing($this);
    placeInFarm($this, $player, $near);

    farmDashboard($this, $player)
        ->set('round_properties.'.FarmMap::key().'.selected_space', farmCoordinate($far))
        ->assertSeeHtml('data-space="'.farmCoordinate($far).'" data-blocked-by-river')
        ->assertDontSee('Build bridge')
        ->call('callClassAction', 'move', 'modifier', FarmMap::key())
        ->assertHasErrors('action_error')
        ->assertSee('You are on '.farmCoordinate($near));

    PlayerUpgradedSkillInFarm::fire(
        player_id: $player->id,
        game_id: $this->game->id,
        modifier_id: farmModifier($this, FarmSkills::key())->id,
        skill_name: 'Builder',
        xp_cost: 1,
    );

    $actions = farmModifier($this, FarmActions::key())->modifier_data[$player->id]['actions'];

    farmDashboard($this, $player)
        ->assertSee('Build bridge')
        ->call('callClassAction', 'buildBridge', 'modifier', FarmActions::key())
        ->assertHasErrors('round_properties.'.FarmActions::key().'.bridge_side');

    farmDashboard($this, $player)
        ->set('round_properties.'.FarmActions::key().'.bridge_side', $side)
        ->call('callClassAction', 'buildBridge', 'modifier', FarmActions::key())
        ->assertHasNoErrors();

    expect(farmModifier($this, FarmActions::key())->modifier_data[$player->id]['actions'])->toBe($actions - 3);

    // only the chosen side is bridged, and it is bridged from both spaces
    expect(farmSpaceAt($this, $near['x-index'], $near['y-index'])['bridge_sides'])->toBe([...$near['bridge_sides'], $side]);
    expect(farmSpaceAt($this, $far['x-index'], $far['y-index'])['bridge_sides'])->toContain(FarmMap::SIDES[$side]['opposite']);

    farmDashboard($this, $player)
        ->set('round_properties.'.FarmMap::key().'.selected_space', farmCoordinate($far))
        ->assertDontSeeHtml('data-space="'.farmCoordinate($far).'" data-blocked-by-river')
        ->call('callClassAction', 'move', 'modifier', FarmMap::key())
        ->assertHasNoErrors()
        ->assertSee('You are on '.farmCoordinate($far));

    // rivals can use it too, in the other direction
    placeInFarm($this, $rival, farmSpaceAt($this, $far['x-index'], $far['y-index']));

    farmDashboard($this, $rival)
        ->set('round_properties.'.FarmMap::key().'.selected_space', farmCoordinate($near))
        ->call('callClassAction', 'move', 'modifier', FarmMap::key())
        ->assertHasNoErrors()
        ->assertSee('You are on '.farmCoordinate($near));
});

it('only shows a river side on the map once the player has been next to it', function () {
    [$player, $rival] = startFarmGame($this);

    // the river always starts on the western border, out of scouting range from town
    $near = farmSpaces($this)->first(fn ($s) => $s['x-index'] === 0 && FarmMap::blockedSides($s) !== []);
    $side = FarmMap::blockedSides($near)[0];
    $step = FarmMap::SIDES[$side];
    $drawn_by = in_array($side, ['north', 'west'])
        ? farmCoordinate($near).'-'.$side
        : chr(65 + $near['x-index'] + $step['x']).($near['y-index'] + $step['y'] + 1).'-'.$step['opposite'];

    farmDashboard($this, $player)->assertDontSeeHtml('data-river="'.$drawn_by.'"');

    placeInFarm($this, $player, $near);
    farmDashboard($this, $player)->assertSeeHtml('data-river="'.$drawn_by.'"');

    // it stays revealed after they leave, but only for them
    placeInFarm($this, $player, farmSpaces($this)->firstWhere('type', 'town'));
    farmDashboard($this, $player)->assertSeeHtml('data-river="'.$drawn_by.'"');
    farmDashboard($this, $rival)->assertDontSeeHtml('data-river="'.$drawn_by.'"');
});

it('destroys bridges touching fertile ashland when the volcano erupts', function () {
    [$player] = startFarmGame($this);

    $map_state = ModifierState::load(farmModifier($this, FarmMap::key())->id);
    $ashland = collect($map_state->modifier_data)->firstWhere('type', 'fertile_ashland');
    $x = $ashland['x-index'];
    $y = $ashland['y-index'];

    $spaces = FarmMap::addToSide($map_state->modifier_data, $x, $y, 'east', 'river_sides');
    $spaces = FarmMap::addToSide($spaces, $x, $y, 'east', 'bridge_sides');
    $map_state->modifier_data = collect($spaces)->map(fn ($s) => $s['type'] === 'volcano'
        ? [...$s, 'erupts_at' => [1.0]]
        : $s
    )->toArray();
    $town_bridges = collect($spaces)->where('type', 'town')->pluck('bridge_sides')->values()->toArray();
    farmModifier($this, FarmMap::key())->updateModelWithStateData();

    $this->artisan('app:progress-games');

    expect(farmSpaceAt($this, $x, $y)['bridge_sides'])->toBe([]);
    expect(farmSpaceAt($this, $x + 1, $y)['bridge_sides'])->not->toContain('west');
    expect(farmSpaceAt($this, $x, $y)['river_sides'])->toContain('east');
    expect(farmSpaces($this)->where('type', 'town')->pluck('bridge_sides')->values()->toArray())->toBe($town_bridges);

    farmDashboard($this, $player)->assertOk();
});

it('lets a brute destroy any bridge except the ones in town', function () {
    [$builder, $brute] = startFarmGame($this);
    [$near, $far, $side] = unbridgedCrossing($this);
    $skills = farmModifier($this, FarmSkills::key())->id;
    PlayerUpgradedSkillInFarm::fire(player_id: $builder->id, game_id: $this->game->id, modifier_id: $skills, skill_name: 'Builder', xp_cost: 1);

    placeInFarm($this, $builder, $near);
    farmDashboard($this, $builder)
        ->set('round_properties.'.FarmActions::key().'.bridge_side', $side)
        ->call('callClassAction', 'buildBridge', 'modifier', FarmActions::key())
        ->assertHasNoErrors()
        ->assertDontSee('Destroy bridge');

    // the brute comes from the other side of the river
    placeInFarm($this, $brute, $far);
    farmDashboard($this, $brute)->assertDontSee('Destroy bridge');
    PlayerUpgradedSkillInFarm::fire(player_id: $brute->id, game_id: $this->game->id, modifier_id: $skills, skill_name: 'Brute', xp_cost: 1);

    $actions = farmModifier($this, FarmActions::key())->modifier_data[$brute->id]['actions'];
    $opposite = FarmMap::SIDES[$side]['opposite'];

    farmDashboard($this, $brute)
        ->assertSee('Destroy bridge')
        ->set('round_properties.'.FarmActions::key().'.smash_side', $opposite)
        ->call('callClassAction', 'destroyBridge', 'modifier', FarmActions::key())
        ->assertHasNoErrors();

    expect(farmModifier($this, FarmActions::key())->modifier_data[$brute->id]['actions'])->toBe($actions - 3);
    expect(FarmMap::blockedSides(farmSpaceAt($this, $near['x-index'], $near['y-index'])))->toContain($side);
    expect(FarmMap::blockedSides(farmSpaceAt($this, $far['x-index'], $far['y-index'])))->toContain($opposite);

    // town bridges are safe, both from inside town and from the spaces around it
    $spaces = farmSpaces($this);
    $town = $spaces->where('type', 'town');
    expect($town->every(fn ($s) => FarmMap::smashableSides($s, $spaces->all()) === []))->toBeTrue();
    expect($spaces->every(fn ($s) => FarmMap::smashableSides($s, $spaces->all()) === []))->toBeTrue();

    placeInFarm($this, $brute, $town->first(fn ($s) => $s['bridge_sides'] !== []));
    farmDashboard($this, $brute)->assertDontSee('Destroy bridge');
});

it('opens the map zoomed out to show all of it', function () {
    [$player] = startFarmGame($this);

    farmDashboard($this, $player)
        ->assertSeeHtml('class="farm-map-view is-whole"')
        ->assertSee('Close up');
});
