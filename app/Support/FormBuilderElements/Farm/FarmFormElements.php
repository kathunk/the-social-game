<?php

namespace App\Support\FormBuilderElements\Farm;

use App\Challenges\Support\Farm\SwampPeople;
use App\Models\Player;
use App\Models\Team;
use App\Modifiers\Farm\FarmActions;
use App\Modifiers\Farm\FarmMap;
use App\Support\FormBuilder;
use App\Support\FormElementProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FarmFormElements implements FormElementProvider
{
    const TYPE_NAMES = [
        'ash_heap' => 'Ash Heap',
        'desert' => 'Desert',
        'fertile_ashland' => 'Fertile Ashland',
        'grass' => 'Grass',
        'mountain' => 'Mountain',
        'swamp' => 'Swamp',
        'tunnel' => 'Secret Tunnel',
        'town' => 'Town',
        'volcano' => 'Volcano',
    ];

    // what Kenney's pack has no picture of
    const ICONS = ['bridge', 'stash', 'trap'];

    public static function image(string $name): string
    {
        return asset(in_array($name, self::ICONS) ? "images/farm/icons/{$name}.svg" : "images/farm/medieval-rts/{$name}.png");
    }

    /**
     * What this player knows about each space. This is sent to the browser, so it must
     * never include anything that the player hasn't discovered.
     */
    protected function mapCells(
        array $spaces,
        Player $player,
        array $accessible_spaces,
        array $scoutable_spaces,
        array $player_space,
        int $actions,
    ): array {
        $scoutable_spaces = collect($scoutable_spaces)->keyBy(fn ($space) => FarmMap::label($space));
        $all_spaces = collect($spaces)->keyBy(fn ($space) => FarmMap::label($space));
        $players = $player->game->players->keyBy('id');
        $team_names = $player->game->teams->pluck('name', 'id');
        $here = FarmMap::label($player_space);
        $blocked_sides = FarmMap::blockedSides($player_space);

        // a team always knows where the swamp people it helped are
        $has_helped = fn ($space) => $player->team_id !== null && ($space['swamp_person']['helped_by_team_id'] ?? null) === $player->team_id;
        $has_visited = fn ($space) => in_array($player->id, $space['visited_by_player_ids']) || $has_helped($space);
        $knows = fn ($space) => $space !== null && ($has_visited($space) || $scoutable_spaces->has(FarmMap::label($space)));

        return $all_spaces->map(function ($space, $label) use ($player, $accessible_spaces, $scoutable_spaces, $player_space, $actions, $all_spaces, $players, $team_names, $here, $blocked_sides, $has_visited, $has_helped, $knows) {
            $is_here = $label === $here;
            $in_view = $is_here ? $player_space : $scoutable_spaces->get($label);
            $is_known = $in_view !== null || $has_visited($space);
            // townspeople never move, but anyone else has to be in sight
            $npc = $in_view !== null || $has_helped($space) || ($is_known && $space['type'] === 'town') ? $space['npc'] : null;
            $is_accessible = in_array($label, $accessible_spaces);
            $cost = $is_accessible ? FarmMap::costToMove($player_space, $space, $player->team_id) : null;
            $side = FarmMap::sideBetween($player_space, $space);

            $field = $space['field_status'];
            $silo = $space['silo_status'];
            $shows_field = ($field['level'] ?? 0) > 0 && ($in_view !== null || $field['owner_team_id'] === $player->team_id);
            $shows_silo = ($silo['level'] ?? 0) > 0 && ($in_view !== null || $silo['owner_team_id'] === $player->team_id);
            $others = collect($space['player_ids'])->reject(fn ($id) => $id === $player->id)->map(fn ($id) => $players->get($id))->filter();
            $teammates = $others->where('team_id', $player->team_id);

            // each river side is drawn once, by the space south or east of it
            $rivers = collect($space['river_sides'])
                ->intersect(['north', 'west'])
                ->filter(fn ($river_side) => $knows($space) || $knows($all_spaces->get(FarmMap::label([
                    'x-index' => $space['x-index'] + FarmMap::SIDES[$river_side]['x'],
                    'y-index' => $space['y-index'] + FarmMap::SIDES[$river_side]['y'],
                ]))))
                ->mapWithKeys(fn ($river_side) => [$river_side => in_array($river_side, $space['bridge_sides']) ? 'bridge' : 'river'])
                ->toArray();

            return [
                'label' => $label,
                'x' => $space['x-index'],
                'y' => $space['y-index'],
                'type' => $is_known ? $space['type'] : null,
                'npc' => $npc,
                'needs_help' => $npc === 'swamp_person' && $space['swamp_person']['helped_by_team_id'] === null,
                'is_here' => $is_here,
                'in_view' => $in_view !== null,
                'field' => $shows_field ? $field['stage'] : null,
                'silo' => $shows_silo,
                'mill' => $in_view !== null && $space['mill_exists'],
                'watchtower' => $in_view !== null && $space['watchtower_exists'],
                // like rivers and bridges, roads stay on the map once the player has visited the space
                'road' => $is_known && $space['road_exists'],
                'teammates' => $teammates->isNotEmpty(),
                'rivals' => $in_view !== null && $others->count() > $teammates->count(),
                'rivers' => $rivers,
                // the town is drawn as one place, with a border around all 4 of its spaces
                'town_edges' => $is_known && $space['type'] === 'town'
                    ? collect(FarmMap::SIDES)->filter(function ($step) use ($space, $all_spaces, $knows) {
                        $neighbor = $all_spaces->get(FarmMap::label(['x-index' => $space['x-index'] + $step['x'], 'y-index' => $space['y-index'] + $step['y']]));

                        return $knows($neighbor) && $neighbor['type'] !== 'town';
                    })->keys()->all()
                    : [],
                'cost' => $cost,
                'can_move' => $is_accessible && $actions >= $cost,
                'blocked_by_river' => ! $is_accessible && in_array($side, $blocked_sides),
                'details' => collect([
                    $shows_field ? '🌾 Level '.$field['level'].' field, '.$field['stage'].' ('.$team_names->get($field['owner_team_id'], 'no owner').')' : null,
                    $shows_silo ? '🛖 Level '.$silo['level'].' silo ('.$team_names->get($silo['owner_team_id'], 'no owner').')' : null,
                    match ($npc) {
                        'crier' => '📣 Town crier',
                        'priest' => '⛪ Church',
                        'tax_collector' => '💰 Tax collector',
                        'swamp_person' => match ($space['swamp_person']['helped_by_team_id']) {
                            null => '🆘 Someone in need',
                            $player->team_id => '💚 Your team helped someone here, and can enter for free',
                            default => '💚 Someone who was helped',
                        },
                        default => null,
                    },
                    $is_known && $space['road_exists'] ? '🛤️ Road' : null,
                    ...($in_view === null ? [] : [
                        $space['mill_exists'] ? '⚙️ Mill' : null,
                        $space['watchtower_exists'] ? '🔭 Watchtower' : null,
                        $space['walls_exist'] ? '🧱 Walls' : null,
                    ]),
                    ...($in_view === null ? $teammates : $others)->map(fn ($p) => '👤 '.$p->name),
                ])->filter()->values()->toArray(),
            ];
        })->values()->toArray();
    }

    /**
     * The 3x3 block of spaces around the player, row by row, with everything needed to draw each one.
     * Spaces past the edge of the map are null, and undiscovered ones only have a label. This is
     * sent to the browser too, so it's based on the map cells, which only hold what the player knows.
     */
    protected function nearbySpaces(array $cells, array $spaces, Player $player, array $player_space, array $leader_ids): array
    {
        $cells = collect($cells)->keyBy('label');
        $spaces = collect($spaces)->keyBy(fn ($space) => FarmMap::label($space));

        return collect([-1, 0, 1])->crossJoin([-1, 0, 1])->map(function ($step) use ($cells, $spaces, $player, $player_space, $leader_ids) {
            $label = FarmMap::label(['x-index' => $player_space['x-index'] + $step[1], 'y-index' => $player_space['y-index'] + $step[0]]);
            $cell = $cells->get($label);

            if ($cell === null || $cell['type'] === null || $cell['is_here']) {
                return $cell === null ? null : ['label' => $label, 'space' => null, 'players' => []];
            }

            $space = $spaces[$label];
            $visible_ids = $player->game->players
                ->whereIn('id', $space['player_ids'])
                ->filter(fn ($p) => $cell['in_view'] || $p->team_id === $player->team_id)
                ->pluck('id')->all();

            return [
                'label' => $label,
                'space' => [
                    'type' => $cell['type'],
                    'npc' => $cell['npc'],
                    'needs_help' => $cell['needs_help'],
                    'river_sides' => $space['river_sides'],
                    'bridge_sides' => $space['bridge_sides'],
                    'town_edges' => $cell['town_edges'],
                    'road_exists' => $cell['road'],
                    'walls_exist' => $cell['in_view'] && $space['walls_exist'],
                    'watchtower_exists' => $cell['watchtower'],
                    'mill_exists' => $cell['mill'],
                    'field_status' => $cell['field'] === null ? null : ['level' => $space['field_status']['level'], 'stage' => $cell['field']],
                    'silo_status' => $cell['silo'] ? ['level' => $space['silo_status']['level']] : null,
                ],
                'players' => $visible_ids === [] ? [] : $this->playersOnSpace(['player_ids' => $visible_ids], $player, $leader_ids, collect()),
            ];
        })->toArray();
    }

    /**
     * A townsperson saying something.
     */
    public function farmSpeech(FormBuilder $form, string $image, string $speaker, string $text): void
    {
        $form->addElement([
            'type' => 'farm_speech',
            'image' => $image,
            'speaker' => $speaker,
            'text' => $text,
        ]);
    }

    /**
     * The priest, a swamp person or a tax collector, with a button for players who can help.
     */
    protected function farmTownsperson(FormBuilder $form, array $townsperson): void
    {
        [$image, $name] = match ($townsperson['npc']) {
            'priest' => ['priest', 'The priest'],
            'swamp_person' => ['swamp-person', 'A swamp person'],
            'tax_collector' => ['tax-collector', 'An evil tax collector'],
            default => [null, null],
        };

        if ($name !== null) {
            $this->farmSpeech($form, $image, $name, $townsperson['says']);
        }

        $need = SwampPeople::NEEDS[$townsperson['need']] ?? null;
        $cost = fn ($skill) => 4 - $townsperson['skills'][$skill];

        $tile = match (true) {
            $townsperson['can_rob'] => ['action' => 'pickpocketTaxCollector', 'label' => 'Pickpocket the tax collector', 'image' => 'stash', 'cost' => $cost('Thief')],
            $need === null => null,
            isset($need['good']) => [
                'action' => 'helpSwampPerson',
                'label' => 'Give '.$need['amount'].' '.$need['good'],
                'image' => $need['good'] === 'grain' ? 'field-ripe' : 'mill',
                'needs' => $townsperson['goods'][$need['good']] < $need['amount'] ? 'You have '.$townsperson['goods'][$need['good']] : null,
            ],
            $townsperson['need'] === 'purse' => $townsperson['has_purse']
                ? ['action' => 'helpSwampPerson', 'label' => 'Return the purse', 'image' => 'stash']
                : null,
            $townsperson['skills'][$need['skill']] < 1 => null,
            default => ['action' => 'helpSwampPerson', 'cost' => $cost($need['skill']), ...match ($townsperson['need']) {
                'home' => ['label' => 'Build them a home', 'image' => 'house'],
                'protection' => ['label' => 'Drive off the thugs', 'image' => 'fire'],
                'information' => ['label' => 'Tell them what\'s out there', 'image' => 'watchtower'],
            }],
        };

        if (($tile['cost'] ?? 0) > $townsperson['actions']) {
            $tile['needs'] = 'Needs '.$tile['cost'].' 💪';
        }

        if ($tile !== null) {
            $is_locked = isset($tile['needs']);
            $this->farmTiles($form, $is_locked ? [] : [$tile], FarmActions::key(), locked: $is_locked ? [$tile] : []);
        }

        // a reminder for a thief on the way back
        if ($townsperson['purse_owner_space'] !== null && ! $townsperson['has_purse']) {
            $this->farmPanel($form, title: 'Stolen purse', image: 'stash', notes: ['Take it back to the swamp person in '.$townsperson['purse_owner_space'].'.']);
        }
    }

    /**
     * Something on the player's space, introduced by its picture.
     */
    public function farmPanel(
        FormBuilder $form,
        string $title,
        string $image,
        ?int $level = null,
        ?string $owner = null,
        array $facts = [],
        array $notes = [],
        ?string $stage = null,
        ?array $storage = null,
        ?array $countdown = null,
    ): void {
        $form->addElement([
            'type' => 'farm_panel',
            'title' => $title,
            'image' => $image,
            'level' => $level,
            'owner' => $owner,
            'facts' => $facts,
            'notes' => array_values(array_filter($notes)),
            'stage' => $stage,
            'storage' => $storage,
            'countdown' => $countdown,
        ]);
    }

    /**
     * Illustrated buttons, two to a row. A cost of null is not shown. Locked tiles can't be pressed, and say what they need.
     *
     * @param  array<array{action: string, label: string, image: string, cost: ?int}>  $tiles
     * @param  array<array{label: string, image: string, needs: string}>  $locked
     */
    public function farmTiles(FormBuilder $form, array $tiles, string $class_key, string $class_type = 'modifier', array $locked = []): void
    {
        if ($tiles === [] && $locked === []) {
            return;
        }

        $form->addElement([
            'type' => 'farm_tiles',
            'class_type' => $class_type,
            'class_key' => $class_key,
            'buttons' => array_map(fn ($tile) => ['type' => 'button', 'cost' => null, ...$tile], array_values($tiles)),
            'locked' => $locked,
        ]);
    }

    /**
     * Picks a side of the space, and acts on it right away.
     */
    public function farmSides(FormBuilder $form, string $label, string $image, string $action, string $property_name, array $sides, int $cost): void
    {
        $form->addElement([
            'type' => 'farm_sides',
            'label' => $label,
            'image' => $image,
            'property_name' => $property_name,
            'sides' => $sides,
            'cost' => $cost,
            'validation_rules' => 'required|in:'.implode(',', $sides),
            'validation_messages' => ['required' => 'Side is required', 'in' => 'Side is invalid'],
            'buttons' => [[
                'type' => 'button',
                'action' => $action,
                'properties_to_validate' => [$property_name],
            ]],
        ]);
    }

    /**
     * Picks an amount of grain or flour to move somewhere.
     *
     * @param  array<string, int>  $max  the most of each good the player can move
     * @param  array<string, int>  $points  what each good is worth, if it's being sold
     */
    public function farmGoods(
        FormBuilder $form,
        string $label,
        string $verb,
        string $action,
        string $property_name,
        array $max,
        int $cost = 0,
        array $points = [],
        ?int $grain_per_flour = null,
    ): void {
        $max = array_filter($max, fn ($amount) => $amount > 0);

        // making flour only needs an amount, since there's just one thing to make
        $options = $grain_per_flour === null
            ? array_keys($this->goodsOptions($max['grain'] ?? 0, $max['flour'] ?? 0))
            : range(1, $max['flour']);

        $form->addElement([
            'type' => 'farm_goods',
            'label' => $label,
            'verb' => $verb,
            'property_name' => $property_name,
            'max' => $max,
            'cost' => $cost,
            'points' => $points,
            'grain_per_flour' => $grain_per_flour,
            'validation_rules' => 'required|in:'.implode(',', $options),
            'validation_messages' => ['required' => 'Amount is required', 'in' => 'Amount is invalid'],
            'buttons' => [[
                'type' => 'button',
                'action' => $action,
                'properties_to_validate' => [$property_name],
            ]],
        ]);
    }

    public function farmSkills(FormBuilder $form, array $skills, array $xp): void
    {
        $form->addElement([
            'type' => 'farm_skills',
            'property_name' => 'selected_skill_to_upgrade',
            'validation_rules' => 'required|in:'.collect($skills)->pluck('name')->implode(','),
            'validation_messages' => ['required' => 'Must select a skill', 'in' => 'Must select a valid skill'],
            'skills' => $skills,
            'xp' => $xp,
            'buttons' => [['type' => 'button', 'action' => 'upgradeSkill']],
        ]);
    }

    /**
     * Builds a team name from an adjective and a noun. Each word is its own property.
     */
    public function farmTeamName(FormBuilder $form, array $adjectives, array $nouns): void
    {
        $form
            ->addElement([
                'type' => 'farm_team_name',
                'property_name' => 'adjective',
                'validation_rules' => 'required|min:1',
                'validation_messages' => ['required' => 'Must select an adjective'],
                'adjectives' => $adjectives,
                'nouns' => $nouns,
                'buttons' => [['type' => 'button', 'action' => 'createTeam']],
            ])
            // this one isn't drawn: it only registers the second word
            ->addElement([
                'type' => 'farm_team_noun',
                'property_name' => 'noun',
                'validation_rules' => 'required|min:1',
                'validation_messages' => ['required' => 'Must select a noun'],
            ]);
    }

    /**
     * The player's team and anything that's waiting for them on the team page.
     */
    public function farmTeamBanner(FormBuilder $form, string $name, array $notices, string $class_key): void
    {
        $form->addElement([
            'type' => 'farm_team_banner',
            'name' => $name,
            'notices' => $notices,
            'class_key' => $class_key,
            'buttons' => [['type' => 'button', 'action' => 'seeTeams']],
        ]);
    }

    /**
     * People on the team page, with what can be done about each of them.
     *
     * @param  iterable<array{id: int, name: string, note: ?string, image: string, buttons: array}>  $people
     */
    public function farmPeople(
        FormBuilder $form,
        string $title,
        array $notes = [],
        iterable $people = [],
        ?string $property_name = null,
        array $buttons = [],
    ): void {
        $as_buttons = fn (array $buttons) => array_map(
            fn ($button) => ['type' => 'button', 'style' => '', 'needs_confirmation' => false, ...$button],
            $buttons,
        );

        $form->addElement([
            'type' => 'farm_people',
            'title' => $title,
            ...($property_name === null ? [] : ['property_name' => $property_name]),
            'notes' => array_values(array_filter($notes)),
            // ids are strings, because JavaScript can't hold numbers this long
            'people' => collect($people)->map(fn ($person) => [
                ...$person,
                'id' => (string) $person['id'],
                'buttons' => $as_buttons($person['buttons']),
            ])->values()->toArray(),
            'buttons' => $as_buttons($buttons),
        ]);
    }

    /**
     * What happened on a space, as a timeline with the newest round first.
     *
     * @param  array<int, array<array{emoji: string, message: string}>>  $rounds  events by round number
     */
    public function farmHistory(FormBuilder $form, array $rounds): void
    {
        $form->addElement([
            'type' => 'farm_history',
            'rounds' => collect($rounds)
                ->map(fn ($events, $number) => ['number' => $number, 'events' => $events])
                ->sortByDesc('number')
                ->values()
                ->toArray(),
        ]);
    }

    protected function merchantDescription(array $prices): string
    {
        if ($prices === []) {
            return 'The merchant is closed this round.';
        }

        $offers = collect($prices)
            ->map(fn ($points, $good) => ucfirst($good).' is worth '.$points.' '.str('point')->plural($points).' each.')
            ->implode(' ');

        return $offers.' Once you bank your goods, those points are yours for good.'
            .(count($prices) < count(FarmActions::GOODS) ? ' The merchant is not buying anything else this round.' : '');
    }

    /**
     * Counts down to a moment, then refreshes the dashboard. A moment of null is after the game ends.
     */
    public function farmCountdown(FormBuilder $form, string $label, ?Carbon $moment, string $never, bool $show_time = false): void
    {
        $form->addElement($this->countdown($label, $moment, $never, $show_time));
    }

    protected function countdown(string $label, ?Carbon $moment, string $never, bool $show_time = false): array
    {
        return [
            'type' => 'farm_countdown',
            'label' => $label,
            'moment' => $moment?->getTimestampMs(),
            'never' => $never,
            'show_time' => $show_time,
        ];
    }

    public function farmActions(
        FormBuilder $form,
        array $map,
        bool $can_bank_grain,
        array $merchant_prices,
        ?Carbon $merchant_prices_drop_at,
        int $skill_reset_cost,
        ?array $news,
        array $townsperson,
        bool $river_is_dry,
        array $player_actions,
        ?Carbon $field_ripens_at,
        ?Carbon $field_rots_at,
        array $player_space,
        array $player_skills,
        array $teams_modifier_data,
        bool $can_plant_field,
        bool $can_harvest_field,
        bool $can_burn_field,
        bool $can_build_silo,
        bool $can_build_mill,
        bool $can_grind_grain,
        bool $silo_exists,
        bool $can_upgrade_silo,
        bool $can_withdraw_silo,
        bool $can_deposit_silo,
        bool $can_build_road,
        array $bridgeable_sides,
        array $smashable_sides,
        bool $can_build_wall,
        bool $can_build_trap,
        bool $can_build_watchtower,
        array $builds_missing_an_ally,
        bool $can_reset_skills,
        bool $can_create_stash,
        bool $can_see_stash,
        bool $can_deposit_stash,
        Collection $pickpocketable_opponents,
        Player $player,
        array $all_leader_ids,
        array $silo_seize_data,
        bool $can_see_history,
    ): void {
        $class_key = FarmActions::key();
        $build_cost = 4 - $player_skills['Builder'];

        $cells = $this->mapCells($map['spaces'], $player, $map['accessible_spaces'], $map['scoutable_spaces'], $player_space, $player_actions['actions']);

        $form->addElement([
            'type' => 'farm_world',
            'hud' => $map['hud'],
            'cells' => $cells,
            'nearby' => $this->nearbySpaces($cells, $map['spaces'], $player, $player_space, $all_leader_ids),
            // this is sent to the browser, so leave out anything that should stay hidden
            'player_space' => collect($player_space)->only([
                'x-index', 'y-index', 'type', 'npc', 'road_exists', 'walls_exist', 'watchtower_exists',
                'mill_exists', 'river_sides', 'bridge_sides', 'field_status', 'silo_status', 'trap_status',
            ])->toArray(),
            'space_players' => $this->playersOnSpace($player_space, $player, $all_leader_ids, $pickpocketable_opponents),
            'can_see_history' => $can_see_history,
            'can_see_stash' => $can_see_stash,
            'buttons' => [['type' => 'button', 'action' => 'pickpocketOpponent']],
        ]);

        if ($news !== null) {
            $form
                ->farmSpeech('leader-gray', 'The town crier', $news['text'])
                ->when($news['countdown'] !== null, fn ($builder) => $builder->addElement($news['countdown']));
        }

        $this->farmTownsperson($form, $townsperson);

        if ($player_space['npc'] === 'professor') {
            $form
                ->farmSpeech('school', 'The professor', 'Welcome to the academy. '.($skill_reset_cost > 0 ? 'In exchange for '.$skill_reset_cost.' grain' : 'For free, this round only').', you can reset your skills, and reallocate your XP to other skills.')
                ->farmTiles($can_reset_skills ? [
                    ['action' => 'resetSkills', 'label' => 'Reset skills', 'image' => 'school'],
                ] : [], $class_key);
        }

        if ($player_space['npc'] === 'broker') {
            $teams = $player->game->teams()->with('players')->get();

            $form
                ->farmSpeech('market-stall', 'The merchant', $this->merchantDescription($merchant_prices))
                ->when($merchant_prices_drop_at !== null, fn ($builder) => $builder->farmCountdown('📉 Prices drop in', $merchant_prices_drop_at, ''))
                ->when($can_bank_grain, fn ($builder) => $builder->farmGoods(
                    label: 'Bank amount',
                    verb: 'Bank',
                    action: 'bankGrain',
                    property_name: 'bank_amount',
                    max: array_intersect_key(['grain' => $player_actions['grain'], 'flour' => $player_actions['flour']], $merchant_prices),
                    points: $merchant_prices,
                ))
                ->addElement([
                    'type' => 'farm_standings',
                    'teams' => $teams->sortByDesc(fn ($t) => $t->score)->map(fn ($team) => [
                        'name' => $team->name,
                        'is_yours' => $team->id === $player->team_id,
                        'score' => $team->score,
                        'players' => $team->players
                            ->sortByDesc(fn ($p) => in_array($p->id, $teams_modifier_data['leaders']))
                            ->map(fn ($p) => (in_array($p->id, $teams_modifier_data['leaders']) ? '👑 ' : '').$p->name)
                            ->implode(', '),
                    ])->values()->toArray(),
                ]);
        }

        if ($player_space['field_status']['level'] > 0) {
            $field = $player_space['field_status'];
            $is_mature = $field['stage'] === 'mature';

            $form
                ->farmPanel(
                    title: 'Field',
                    image: $is_mature ? 'field-ripe' : 'field-plowed',
                    level: $field['level'],
                    owner: Team::find($field['owner_team_id'])->name,
                    facts: $is_mature ? ['🌾 Grain: '.$field['quantity']] : [],
                    stage: $field['stage'],
                    countdown: match ($field['stage']) {
                        'seedlings', 'sprouts' => $this->countdown('⏳ Ripe in', $field_ripens_at, 'Won\'t ripen before the game ends'),
                        'mature' => $this->countdown('⏳ Rots in', $field_rots_at, 'Won\'t rot before the game ends'),
                        default => null,
                    },
                )
                ->farmTiles([
                    ...($is_mature && $can_harvest_field ? [['action' => 'harvestField', 'label' => 'Harvest', 'image' => 'field-ripe', 'cost' => 3 - $player_skills['Farmer']]] : []),
                    ...($can_burn_field ? [['action' => 'burnField', 'label' => 'Burn', 'image' => 'fire', 'cost' => 4 - max($player_skills['Thief'], $player_skills['Brute'])]] : []),
                ], $class_key);
        }

        if ($silo_exists) {
            $silo = $player_space['silo_status'];
            $is_yours = $silo['owner_team_id'] === $player->team_id;
            $room_in_sack = $player_actions['grain_capacity'] - FarmActions::carried($player_actions);
            $room_in_silo = $silo['capacity'] - FarmActions::stored($silo);

            $form
                ->farmPanel(
                    title: 'Silo',
                    image: 'silo',
                    level: $silo['level'],
                    owner: Team::find($silo['owner_team_id'])->name,
                    notes: [$silo_seize_data['defense_description'], $is_yours ? null : '⚔️ '.$silo_seize_data['attack_description']],
                    storage: ['grain' => $silo['amount'], 'flour' => $silo['flour'], 'capacity' => $silo['capacity']],
                )
                ->when($can_withdraw_silo, fn ($builder) => $builder->farmGoods(
                    label: 'Withdraw amount',
                    verb: 'Withdraw',
                    action: 'withdrawSilo',
                    property_name: 'withdraw_amount',
                    max: ['grain' => min($silo['amount'], $room_in_sack), 'flour' => min($silo['flour'], $room_in_sack)],
                    cost: $is_yours ? 0 : 4 - $player_skills['Thief'],
                ))
                ->when($can_deposit_silo, fn ($builder) => $builder->farmGoods(
                    label: 'Deposit amount',
                    verb: 'Deposit',
                    action: 'depositSilo',
                    property_name: 'deposit_amount',
                    max: ['grain' => min($player_actions['grain'], $room_in_silo), 'flour' => min($player_actions['flour'], $room_in_silo)],
                ))
                ->farmTiles([
                    ...($can_upgrade_silo ? [['action' => 'upgradeSilo', 'label' => 'Upgrade silo', 'image' => 'silo', 'cost' => 1]] : []),
                    ...($silo_seize_data['can_seize'] ? [['action' => 'seizeSilo', 'label' => 'Seize silo', 'image' => 'silo', 'cost' => 4 - $player_skills['Brute']]] : []),
                ], $class_key);
        }

        if ($player_space['mill_exists']) {
            $form
                ->farmPanel(
                    title: 'Mill',
                    image: 'mill',
                    notes: $river_is_dry
                        ? ['The river is dry, so the mill is not working.']
                        : ['Anyone can grind '.FarmActions::GRAIN_PER_FLOUR.' grain into 1 flour here. It takes up less room, and is worth just as much in town.'],
                )
                ->when($can_grind_grain, fn ($builder) => $builder->farmGoods(
                    label: 'Flour to make',
                    verb: 'Grind grain',
                    action: 'grindGrain',
                    property_name: 'grind_amount',
                    max: ['flour' => intdiv($player_actions['grain'], FarmActions::GRAIN_PER_FLOUR)],
                    grain_per_flour: FarmActions::GRAIN_PER_FLOUR,
                ));
        }

        if ($player_space['trap_status']['level'] > 0) {
            $trap = $player_space['trap_status'];

            $form->farmPanel(
                title: 'Trap',
                image: 'trap',
                level: $trap['status'] === 'set' ? $trap['level'] : null,
                owner: $trap['status'] === 'set' ? Team::find($trap['owner_team_id'])->name : null,
                notes: [$trap['status'] === 'set'
                    ? '🪤 Set. The next opponent to step here loses '.$trap['level'].' '.str('action')->plural($trap['level']).'.'
                    : 'Trap sprung, and will disappear soon.'],
            );
        }

        if ($can_see_stash) {
            $stash = $player_space['stash_status'];

            $form
                ->farmPanel(
                    title: 'Hidden stash',
                    image: 'stash',
                    owner: Player::find($stash['player_owner_id'])?->name ?: 'A brave wanderer',
                    facts: ['🌾 '.$stash['amount'].' grain and '.$stash['flour'].' flour'],
                )
                ->farmTiles(FarmActions::stored($stash) > 0 ? [
                    ['action' => 'stealStash', 'label' => 'Take stash', 'image' => 'stash'],
                ] : [], $class_key)
                ->when($can_deposit_stash, fn ($builder) => $builder->farmGoods(
                    label: 'Deposit amount',
                    verb: 'Stash',
                    action: 'depositStash',
                    property_name: 'deposit_stash_amount',
                    max: ['grain' => $player_actions['grain'], 'flour' => $player_actions['flour']],
                ));
        }

        $builds = [
            ...($can_plant_field ? [['action' => 'plantField', 'label' => 'Plant field', 'image' => 'field-plowed', 'cost' => 4 - $player_skills['Farmer']]] : []),
            ...($can_build_silo ? [['action' => 'buildSilo', 'label' => 'Build silo', 'image' => 'silo', 'cost' => $build_cost]] : []),
            ...($can_build_mill ? [['action' => 'buildMill', 'label' => 'Build mill', 'image' => 'mill', 'cost' => $build_cost]] : []),
            ...($can_build_road ? [['action' => 'buildRoad', 'label' => 'Build road', 'image' => 'road', 'cost' => $build_cost]] : []),
            ...($can_build_wall ? [['action' => 'buildWall', 'label' => 'Build wall', 'image' => 'rocks', 'cost' => $build_cost]] : []),
            ...($can_build_trap ? [['action' => 'buildTrap', 'label' => 'Build trap', 'image' => 'trap', 'cost' => $build_cost]] : []),
            ...($can_build_watchtower ? [['action' => 'buildWatchtower', 'label' => 'Build watchtower', 'image' => 'watchtower', 'cost' => $build_cost]] : []),
            ...($can_create_stash ? [['action' => 'createStash', 'label' => 'Create hidden stash', 'image' => 'stash', 'cost' => 4 - max($player_skills['Thief'], $player_skills['Scout'])]] : []),
        ];

        $images = ['Road' => 'road', 'Wall' => 'rocks', 'Trap' => 'trap', 'Watchtower' => 'watchtower'];
        $locked = collect($builds_missing_an_ally)->map(fn ($skill, $build) => [
            'label' => 'Build '.strtolower($build),
            'image' => $images[$build],
            'needs' => 'Needs a '.$skill.' here',
        ])->values()->all();

        if ($builds !== [] || $locked !== []) {
            $form
                ->addElement(['type' => 'farm_divider'])
                ->farmTiles($builds, $class_key, locked: $locked);
        }

        $form
            ->when(count($bridgeable_sides) > 0, fn ($builder) => $builder->farmSides(
                label: 'Build bridge',
                image: 'bridge',
                action: 'buildBridge',
                property_name: 'bridge_side',
                sides: $bridgeable_sides,
                cost: $build_cost,
            ))
            ->when(count($smashable_sides) > 0, fn ($builder) => $builder->farmSides(
                label: 'Destroy bridge',
                image: 'fire',
                action: 'destroyBridge',
                property_name: 'smash_side',
                sides: $smashable_sides,
                cost: 4 - $player_skills['Brute'],
            ));
    }

    /**
     * Options for moving goods around, keyed the way FarmActions::parseGoods() reads them
     */
    protected function goodsOptions(int $max_grain, int $max_flour): array
    {
        return collect(['grain' => $max_grain, 'flour' => $max_flour])
            ->filter()
            ->flatMap(fn ($max, $good) => collect(range(1, $max))->mapWithKeys(fn ($amount) => [
                $amount.'-'.$good => $amount.' '.$good,
            ]))
            ->toArray();
    }

    /**
     * Everyone standing on the space, with the viewer first and a color for each team
     */
    protected function playersOnSpace(array $player_space, Player $player, array $leader_ids, Collection $pickpocketable_opponents): array
    {
        $players = Player::with('team')->findMany($player_space['player_ids']);

        $rival_colors = $player->game->teams->pluck('id')
            ->reject(fn ($team_id) => $team_id === $player->team_id)
            ->values()
            ->mapWithKeys(fn ($team_id, $index) => [$team_id => ['red', 'green', 'gray'][$index % 3]]);

        return $players
            ->sortByDesc(fn ($p) => $p->id === $player->id)
            ->map(fn ($p) => [
                // a string, because JavaScript can't hold a number this long
                'id' => (string) $p->id,
                'name' => $p->name,
                'team' => $p->team?->name ?? 'No team',
                'is_viewer' => $p->id === $player->id,
                'is_teammate' => $p->team_id === $player->team_id,
                'is_leader' => in_array($p->id, $leader_ids),
                'can_pickpocket' => $pickpocketable_opponents->contains('id', $p->id),
                'image' => (in_array($p->id, $leader_ids) ? 'leader-' : 'player-').($rival_colors[$p->team_id] ?? 'blue'),
            ])
            ->values()
            ->toArray();
    }
}
