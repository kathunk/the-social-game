<?php

use App\Challenges\Farm\FarmRound;
use App\Livewire\GameDashboard;
use App\Livewire\SecretsPage;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Modifiers\Farm\FarmSkills;
use App\Modifiers\Farm\FarmTeams;
use App\States\ModifierState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [FarmRound::key()], 'duration' => 1000]],
        type: 'team',
        modifiers: [FarmMap::key(), FarmActions::key(), FarmSkills::key(), FarmTeams::key()],
        scoreboard_type: 'hide_until_end',
    );

    $this->createGame();
    $this->viewer = $this->createPlayer();
    $this->rival = $this->createPlayer();
    $this->game->start();

    $this->dashboard = fn ($player) => Livewire::actingAs($player->user->fresh())
        ->test(GameDashboard::class, ['game' => $this->game->fresh()]);

    foreach ([[$this->viewer, 'Turnips'], [$this->rival, 'Wombats']] as [$player, $noun]) {
        ($this->dashboard)($player)
            ->set('round_properties.'.FarmTeams::key().'.adjective', 'Jejune')
            ->set('round_properties.'.FarmTeams::key().'.noun', $noun)
            ->call('callClassAction', 'createTeam', 'modifier', FarmTeams::key())
            ->assertHasNoErrors();
    }

    // put both players on one space with the given contents
    $this->look = function (array $contents) {
        $map = $this->game->fresh()->modifiers->firstWhere('class_key', FarmMap::key());
        $state = ModifierState::load($map->id);
        $state->modifier_data = collect($state->modifier_data)->map(fn ($s) => $s['x-index'] === 0 && $s['y-index'] === 0
            ? [...$s, 'river_sides' => [], 'bridge_sides' => [], 'type' => 'grass', ...$contents, 'player_ids' => [$this->viewer->id, $this->rival->id]]
            : [...$s, 'river_sides' => [], 'bridge_sides' => [], 'player_ids' => []]
        )->toArray();
        $map->updateModelWithStateData();

        return ($this->dashboard)($this->viewer);
    };
});

it('draws the river and bridges on the correct sides of the space', function () {
    ($this->look)(['river_sides' => ['north', 'east'], 'bridge_sides' => ['east']])
        ->assertSeeHtml('data-farm="river-north"')
        ->assertSeeHtml('data-farm="river-east"')
        ->assertSeeHtml('data-farm="bridge-east"')
        ->assertDontSeeHtml('data-farm="bridge-north"')
        ->assertDontSeeHtml('data-farm="river-south"')
        ->assertDontSeeHtml('data-farm="river-west"');
});

it('draws everything built on the space, and who is there', function () {
    $team_id = $this->rival->fresh()->team_id;

    ($this->look)([])
        ->assertSeeHtml('data-farm="viewer"')
        ->assertSeeHtml('>You</text>')
        ->assertSeeHtml('data-farm="leader-red"')
        ->assertDontSeeHtml('data-farm="mill"')
        ->assertDontSeeHtml('data-farm="silo"');

    ($this->look)([
        'road_exists' => true,
        'walls_exist' => true,
        'watchtower_exists' => true,
        'mill_exists' => true,
        'silo_status' => ['level' => 2, 'owner_team_id' => $team_id, 'amount' => 0, 'flour' => 0, 'capacity' => 40],
        'field_status' => ['level' => 3, 'owner_team_id' => $team_id, 'planted_at' => 0.5, 'harvested' => 0],
        'trap_status' => ['level' => 1, 'owner_team_id' => $team_id, 'status' => 'set'],
        'stash_status' => ['player_owner_id' => $this->rival->id, 'amount' => 5, 'flour' => 0],
    ])
        ->assertSeeHtml('data-farm="road-north-south"')
        ->assertSeeHtml('data-farm="road-east-west"')
        ->assertSeeHtml('data-farm="walls"')
        ->assertSeeHtml('data-farm="watchtower"')
        ->assertSeeHtml('data-farm="mill"')
        ->assertSeeHtml('data-farm="silo"')
        ->assertSeeHtml('data-farm="field-sprouts"')
        ->assertSeeHtml('data-farm="trap"')
        ->assertDontSeeHtml('data-farm="stash"'); // hidden from a player who can't spot it
});

it('draws every kind of terrain with images that exist', function (string $type) {
    $html = ($this->look)(['type' => $type])->assertSeeHtml('data-farm-space="'.$type.'"')->html();

    preg_match_all('#images/farm/medieval-rts/[a-z-]+\.png#', $html, $images);

    expect($images[0])->not->toBeEmpty();
    foreach ($images[0] as $image) {
        expect(file_exists(public_path($image)))->toBeTrue("{$image} is missing");
    }
})->with(['grass', 'desert', 'swamp', 'mountain', 'volcano', 'fertile_ashland', 'tunnel', 'town']);

it('never sends the browser anything that the player has not discovered', function () {
    $page = ($this->look)(['stash_status' => ['player_owner_id' => $this->rival->id, 'amount' => 7, 'flour' => 0]]);
    $sent = json_encode($page->get('modifier_components'));

    foreach (['stash_status', 'erupts_at', 'visited_by_player_ids', '"history"'] as $secret) {
        expect($sent)->not->toContain($secret);
    }

    // the player has only been to town, and can see 1 space away
    $cells = collect($page->get('modifier_components')[FarmActions::key()]['elements'][0]['cells'])->keyBy('label');
    expect($cells['B1']['type'])->not->toBeNull();
    expect($cells['J20'])->type->toBeNull()->details->toBe([]);
});

it('draws the spaces around the player, without giving away what they have not discovered', function () {
    $component = fn () => ($this->look)([])->get('modifier_components');
    $nearby = collect($component()[FarmActions::key()]['elements'][0]['nearby']);

    // the player is in the top left corner of the map, so 5 of the 9 spaces don't exist
    expect($nearby->pluck('label')->all())->toBe([null, null, null, null, 'A1', 'B1', null, 'A2', 'B2']);
    $nearby = $nearby->filter()->keyBy('label');
    expect($nearby['B1']['space']['type'])->not->toBeNull();
    expect($nearby['B2']['space'])->toBeNull(); // they can't see diagonally

    ($this->look)([])
        ->assertSeeHtml('data-nearby="B1"')
        ->assertSee('B2, Uncharted land')
        ->assertSee('Map key')
        ->assertDontSeeHtml('data-nearby="C1"');

    // the map and the actions are one card
    expect($component()[FarmMap::key()])->toBe([]);
});

it('hides a trap on the next space, but shows who is there', function () {
    ($this->look)([]);
    $map = $this->game->fresh()->modifiers->firstWhere('class_key', FarmMap::key());
    $state = ModifierState::load($map->id);
    $state->modifier_data = collect($state->modifier_data)->map(fn ($s) => match (FarmMap::label($s)) {
        'A1' => [...$s, 'player_ids' => [$this->viewer->id]],
        'B1' => [...$s, 'player_ids' => [$this->rival->id], 'trap_status' => ['level' => 2, 'owner_team_id' => $this->rival->fresh()->team_id, 'status' => 'set']],
        default => $s,
    })->toArray();
    $map->updateModelWithStateData();

    ($this->dashboard)($this->viewer)
        ->assertSeeHtml('data-farm="leader-red"')
        ->assertDontSeeHtml('data-farm="trap"');

    $nearby = ($this->dashboard)($this->viewer)->get('modifier_components')[FarmActions::key()]['elements'][0]['nearby'];
    expect(json_encode($nearby))->not->toContain('trap');
});

it('keeps roads on the map once the player has visited the space, but hides other buildings they cannot see', function () {
    // B2 is diagonal from the player on A1, so it's out of their scouting range
    $look_at_diagonal = function (array $visited_by) {
        ($this->look)([]);
        $map = $this->game->fresh()->modifiers->firstWhere('class_key', FarmMap::key());
        $state = ModifierState::load($map->id);
        $state->modifier_data = collect($state->modifier_data)->map(fn ($s) => FarmMap::label($s) === 'B2'
            ? [...$s, 'type' => 'grass', 'road_exists' => true, 'mill_exists' => true, 'visited_by_player_ids' => $visited_by]
            : $s
        )->toArray();
        $map->updateModelWithStateData();

        return ($this->dashboard)($this->viewer);
    };

    $page = $look_at_diagonal([$this->viewer->id])
        ->assertSeeHtml('data-farm="road-north-south"')
        ->assertDontSeeHtml('data-farm="mill"');
    $cell = collect($page->get('modifier_components')[FarmActions::key()]['elements'][0]['cells'])->firstWhere('label', 'B2');
    expect($cell)->in_view->toBeFalse()->road->toBeTrue()->mill->toBeFalse()->details->toBe(['🛤️ Road']);

    $page = $look_at_diagonal([$this->rival->id])->assertDontSeeHtml('data-farm="road-north-south"');
    $cell = collect($page->get('modifier_components')[FarmActions::key()]['elements'][0]['cells'])->firstWhere('label', 'B2');
    expect($cell)->type->toBeNull()->road->toBeFalse()->details->toBe([]);
});

it('draws the town as one place, with a landmark on each of its spaces', function () {
    $town = collect($this->game->fresh()->modifiers->firstWhere('class_key', FarmMap::key())->modifier_data)->where('type', 'town');
    $page = ($this->dashboard)($this->viewer);
    $cells = collect($page->get('modifier_components')[FarmActions::key()]['elements'][0]['cells'])->keyBy('label');
    $here = $cells->firstWhere('is_here', true);
    $is_left = $here['x'] === $town->min('x-index');
    $is_top = $here['y'] === $town->min('y-index');

    // the border is only on the 2 sides that face out of town
    expect($here['town_edges'])->toEqualCanonicalizing([$is_top ? 'north' : 'south', $is_left ? 'west' : 'east']);
    expect($cells->where('type', '!=', 'town')->pluck('town_edges')->flatten())->toBeEmpty();

    foreach (['professor' => 'school', 'crier' => 'inn-gold', 'broker' => 'market-stall-red', 'priest' => 'church'] as $npc => $landmark) {
        ($this->look)(['type' => 'town', 'npc' => $npc])->assertSeeHtml('medieval-rts/'.$landmark.'.png');
        expect(file_exists(public_path('images/farm/medieval-rts/'.$landmark.'.png')))->toBeTrue();
    }
});

it('opens the whole map in the secret tunnel, since it leads anywhere', function () {
    ($this->look)([])->assertSeeHtml('data-farm-opens-on=""');
    ($this->look)(['type' => 'tunnel'])->assertSeeHtml('data-farm-opens-on="map"');
});

it('only moves diagonally out of the secret tunnel, and says why a move was refused', function () {
    $move = fn ($page, $to) => $page
        ->set('round_properties.'.FarmMap::key().'.selected_space', $to)
        ->call('callClassAction', 'move', 'modifier', FarmMap::key(), ['elements' => []]);
    $reachable = fn ($page) => preg_match_all('/data-nearby="[A-Z]\d+"[^>]*is-reachable/', $page->html());

    // from A1, so there are 2 spaces next to it and 1 diagonal one
    $page = ($this->look)([])->assertSeeHtml('data-farm-refusal=""')->assertDontSee('leads anywhere');
    expect($reachable($page))->toBe(2);
    $move($page, 'B2')
        ->assertHasErrors('action_error')
        ->assertSeeHtml('data-farm-here="A1"')
        ->assertSeeHtml('data-farm-refusal="Origin space is not adjacent to destination space"');

    $page = ($this->look)(['type' => 'tunnel'])->assertSee('leads anywhere');
    expect($reachable($page))->toBe(3);

    // and every way out is free, even into land that costs extra
    $costs = collect($page->get('modifier_components.'.FarmActions::key().'.elements'))->pluck('cells')->filter()->first();
    expect(collect($costs)->where('is_here', false)->pluck('cost')->unique()->all())->toBe([0]);
    $actions = fn () => $this->game->fresh()->modifiers->firstWhere('class_key', FarmActions::key())->modifier_data[$this->viewer->id]['actions_spent'];
    $spent = $actions();
    $move($page, 'B2')->assertHasNoErrors()->assertSeeHtml('data-farm-here="B2"');
    expect($actions())->toBe($spent);
});

it('offers skills that the player can afford, and locks the rest after two', function () {
    $skills = $this->game->fresh()->modifiers->firstWhere('class_key', FarmSkills::key());
    $page = fn () => Livewire::actingAs($this->viewer->user->fresh())
        ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => $skills->fresh()]);

    foreach (['Farmer', 'Scout'] as $skill) {
        $page()
            ->assertDontSee('Locked')
            ->set('round_properties.'.FarmSkills::key().'.selected_skill_to_upgrade', $skill)
            ->call('callClassAction', 'upgradeSkill', 'modifier', FarmSkills::key(), ['elements' => [['type' => 'button', 'action' => 'upgradeSkill']]])
            ->assertHasNoErrors();
    }

    expect($skills->fresh()->modifier_data[$this->viewer->id]['skills'])->toMatchArray(['Farmer' => 1, 'Scout' => 1, 'Thief' => 0]);
    $page()->assertSee('Current XP: 0')->assertSee('Locked')->assertSee('3 XP')->assertDontSee('Learn');
});

it('lists how skills work together, and marks the ones the player has', function () {
    $skills = $this->game->fresh()->modifiers->firstWhere('class_key', FarmSkills::key());
    $page = fn () => Livewire::actingAs($this->viewer->user->fresh())
        ->test(SecretsPage::class, ['game' => $this->game->fresh(), 'modifier' => $skills->fresh()]);
    $learn = function (string $skill) use ($page) {
        $page()
            ->set('round_properties.'.FarmSkills::key().'.selected_skill_to_upgrade', $skill)
            ->call('callClassAction', 'upgradeSkill', 'modifier', FarmSkills::key(), ['elements' => [['type' => 'button', 'action' => 'upgradeSkill']]])
            ->assertHasNoErrors();

        return $page();
    };

    // open for the skill they have, and behind a button for the 4 they could learn
    $farmer = $learn('Farmer')
        ->assertSeeHtml('When on a space with a <strong>Brute</strong>')
        ->assertSee('and they can build roads')
        ->assertDontSeeHtml("open === 'Farmer'");
    expect(substr_count($farmer->html(), 'How it works with other skills'))->toBe(4);

    // both of their skills point at each other, and the other 3 are locked
    $both = $learn('Builder')->assertSee('and you can build roads');
    expect(substr_count($both->html(), '(that\'s you!)'))->toBe(2);
});
