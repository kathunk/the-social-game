<?php

namespace App\Support\FormBuilderElements\Farm;

use App\Models\Player;
use App\Models\Team;
use App\Modifiers\Farm\FarmActions;
use App\Support\FormBuilder;
use App\Support\FormElementProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FarmFormElements implements FormElementProvider
{
    public function farmMap(
        FormBuilder $form,
        array $spaces,
        Player $player,
        array $accessible_spaces,
        array $scoutable_spaces,
        int $actions,
        ?array $player_space = null,
    ): void {
        $form->addElement([
            'type' => 'farm_map',
            'property_name' => 'farm_map',
            'spaces' => $spaces,
            'player_space' => $player_space,
            'accessible_spaces' => $accessible_spaces,
            'property_name' => 'selected_space',
            'validation_rules' => 'required|in:'.implode(',', $accessible_spaces),
            'validation_messages' => ['required' => 'Space is required', 'in' => 'Space is invalid'],
            'scoutable_spaces' => $scoutable_spaces,
            'actions' => $actions,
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

        return 'Permanently bank your goods in exchange for victory points. '.$offers
            .(count($prices) < count(FarmActions::GOODS) ? ' The merchant is not buying anything else this round.' : '');
    }

    /**
     * Counts down to a moment, then refreshes the dashboard. A moment of null is after the game ends.
     */
    public function farmCountdown(FormBuilder $form, string $label, ?Carbon $moment, string $never, bool $show_time = false): void
    {
        $form->addElement([
            'type' => 'farm_countdown',
            'label' => $label,
            'moment' => $moment?->getTimestampMs(),
            'never' => $never,
            'show_time' => $show_time,
        ]);
    }

    public function farmActions(
        FormBuilder $form,
        bool $can_bank_grain,
        array $merchant_prices,
        ?Carbon $merchant_prices_drop_at,
        int $skill_reset_cost,
        bool $river_is_dry,
        array $player_actions,
        ?Carbon $next_action_at,
        ?Carbon $field_ripens_at,
        ?Carbon $field_rots_at,
        ?float $seconds_per_action,
        array $xp,
        array $player_space,
        array $player_skills,
        array $farm_map,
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
        $form->addElement([
            'type' => 'farm_actions',
            'property_name' => 'farm_actions',
            'actions' => $player_actions,
            'limit' => $player_actions['action_limit'],
            'next_action_at' => $next_action_at?->getTimestampMs(),
            'seconds_per_action' => $seconds_per_action,
            'xp' => $xp,
            'player_space' => $player_space,
            'player_skills' => $player_skills,
            'farm_map' => $farm_map,
            'can_plant_field' => $can_plant_field,
            'can_harvest_field' => $can_harvest_field,
            'can_burn_field' => $can_burn_field,
            'can_build_silo' => $can_build_silo,
            'can_build_road' => $can_build_road,
            'can_build_wall' => $can_build_wall,
            'can_build_trap' => $can_build_trap,
            'can_build_watchtower' => $can_build_watchtower,
            'space_players' => $this->playersOnSpace($player_space, $player, $all_leader_ids),
            'leader_ids' => $all_leader_ids,
            'silo_seize_data' => $silo_seize_data,
            'can_see_history' => $can_see_history,
            'pickpocketable_opponents' => $pickpocketable_opponents,
            'can_create_stash' => $can_create_stash,
            'can_see_stash' => $can_see_stash,
            'can_deposit_stash' => $can_deposit_stash,
        ]);

        if ($player_space['field_status']['level'] > 0) {
            $stage = $player_space['field_status']['stage'];
            $is_mature = $stage === 'mature';

            $form->divider();
            $form->title('Field')
                ->subtitle('📈 Level: '.$player_space['field_status']['level'])
                ->subtitle('📜 Owner: '.Team::find($player_space['field_status']['owner_team_id'])->name)
                ->subtitle('🌱 Stage: '.$stage)
                ->when(in_array($stage, ['seedlings', 'sprouts']), fn ($builder) => $builder->farmCountdown('⏳ Ripe in', $field_ripens_at, 'Won\'t ripen before the game ends'))
                ->when($is_mature, fn ($builder) => $builder->farmCountdown('⏳ Rots in', $field_rots_at, 'Won\'t rot before the game ends'))
                ->when($is_mature, function ($builder) use ($player_space, $can_harvest_field, $player_skills) {
                    $harvest_cost = match ($player_skills['Farmer']) {
                        0 => '💪💪💪',
                        1 => '💪💪',
                        2 => '💪',
                        3 => '',
                        default => '',
                    };
                    $builder->subtitle('🌾 Grain: '.$player_space['field_status']['quantity'])
                        ->when($can_harvest_field, function ($builder) use ($harvest_cost) {
                            $builder->buttonGroup()
                                ->button('Harvest '.$harvest_cost, 'harvestField')
                                ->endGroup();
                        });
                })
                ->when($can_burn_field, function ($builder) use ($player_skills) {
                    $burn_cost = 4 - max($player_skills['Thief'], $player_skills['Brute']);

                    $burn_cost = match ($burn_cost) {
                        1 => '💪',
                        2 => '💪💪',
                        3 => '💪💪💪',
                        default => '',
                    };

                    $builder->buttonGroup()
                        ->button('Burn '.$burn_cost, 'burnField')
                        ->endGroup();
                });
        }

        if ($player_space['npc'] === 'professor') {
            $form->divider()
                ->title('Welcome to the academy')
                ->subtitle(($skill_reset_cost > 0 ? 'In exchange for '.$skill_reset_cost.' grain' : 'For free, this round only').', you can reset your skills, and reallocate your XP to other skills.')
                ->when($can_reset_skills, function ($builder) {
                    $builder->buttonGroup()
                        ->button('Reset skills', 'resetSkills')
                        ->endGroup();
                });
        }

        if ($player_space['npc'] === 'broker') {
            $teams = $player->game->teams()->with('players')->get();

            $form->divider()
                ->title('Welcome to the grain exchange')
                ->subtitle($this->merchantDescription($merchant_prices))
                ->when($merchant_prices_drop_at !== null, fn ($builder) => $builder->farmCountdown('📉 Prices drop in', $merchant_prices_drop_at, ''))
                ->when($can_bank_grain, function ($builder) use ($player_actions, $merchant_prices) {
                    $options = $this->goodsOptions(
                        isset($merchant_prices['grain']) ? $player_actions['grain'] : 0,
                        isset($merchant_prices['flour']) ? $player_actions['flour'] : 0,
                    );

                    $builder
                        ->select(
                            label: 'Bank amount',
                            property_name: 'bank_amount',
                            validation_rules: 'required|in:'.implode(',', array_keys($options)),
                            validation_messages: ['required' => 'Amount is required', 'numeric' => 'Amount must be a number', 'min' => 'Amount must be greater than 0'],
                            options: $options,
                        )->buttonGroup()
                        ->button('Bank', 'bankGrain', ['bank_amount'])
                        ->endGroup();
                })
                ->divider()
                ->title('Victory points')
                ->subtitle('Below is a list of teams and their victory points. You can only see this when you are on this space.')
                ->table(
                    headers: ['Team', 'Members', 'Points'],
                    rows: $teams->sortByDesc(fn ($t) => $t->score)->map(function ($team) use ($teams_modifier_data) {
                        return [
                            $team->name,
                            $team->players
                                ->sortByDesc(fn ($p) => in_array($p->id, $teams_modifier_data['leaders']))
                                ->map(function ($p) use ($teams_modifier_data) {
                                    $leader_prefix = in_array($p->id, $teams_modifier_data['leaders'])
                                        ? '👑 '
                                        : '';

                                    return $leader_prefix.$p->name;
                                })->implode(', '),
                            $team->score,
                        ];
                    })->toArray()
                );
        }

        if ($silo_exists) {
            $amount_in_silo = $player_space['silo_status']['amount'];
            $silo_capacity = $player_space['silo_status']['capacity'];
            $amount_of_flour = $player_space['silo_status']['flour'];
            $room_in_sack = $player_actions['grain_capacity'] - FarmActions::carried($player_actions);
            $room_in_silo = $silo_capacity - FarmActions::stored($player_space['silo_status']);
            $silo_owner_team_id = $player_space['silo_status']['owner_team_id'];

            $withdrawable_grain = min($amount_in_silo, $room_in_sack);
            $withdrawable_flour = min($amount_of_flour, $room_in_sack);
            $depositable_grain = min($player_actions['grain'], $room_in_silo);
            $depositable_flour = min($player_actions['flour'], $room_in_silo);

            $form->divider()
                ->title('Silo')
                ->subtitle('📈 Level: '.$player_space['silo_status']['level'])
                ->subtitle('📜 Owner: '.Team::find($player_space['silo_status']['owner_team_id'])->name)
                ->subtitle('🌾 Stored: '.$amount_in_silo.' grain and '.$amount_of_flour.' flour / '.$silo_capacity)
                ->subtitle($silo_seize_data['defense_description'])
                ->when($player_space['silo_status']['owner_team_id'] !== $player->team_id, function ($builder) use ($silo_seize_data) {
                    $builder->subtitle($silo_seize_data['attack_description']);
                })
                ->when($can_withdraw_silo, function ($builder) use ($withdrawable_grain, $withdrawable_flour, $silo_owner_team_id, $player, $player_skills) {
                    $silo_belongs_to_player = $silo_owner_team_id === $player->team_id;

                    $thief_cost = 4 - $player_skills['Thief'];

                    $action_cost = $silo_belongs_to_player ? 0 : $thief_cost;

                    $cost_suffix = match ($action_cost) {
                        0 => '',
                        1 => '💪',
                        2 => '💪💪',
                        3 => '💪💪💪',
                        default => '',
                    };

                    $builder->select(
                        label: 'Withdraw amount',
                        property_name: 'withdraw_amount',
                        validation_rules: 'required|in:'.implode(',', array_keys($this->goodsOptions($withdrawable_grain, $withdrawable_flour))),
                        validation_messages: ['required' => 'Amount is required', 'numeric' => 'Amount must be a number', 'min' => 'Amount must be greater than 0'],
                        options: $this->goodsOptions($withdrawable_grain, $withdrawable_flour),
                        placeholder: 'Select an amount...',
                    )
                        ->buttonGroup()
                        ->button('Withdraw '.$cost_suffix, 'withdrawSilo', ['withdraw_amount'])
                        ->endGroup();
                })
                ->when($can_deposit_silo, function ($builder) use ($depositable_grain, $depositable_flour) {
                    $builder->select(
                        label: 'Deposit amount',
                        property_name: 'deposit_amount',
                        validation_rules: 'required|in:'.implode(',', array_keys($this->goodsOptions($depositable_grain, $depositable_flour))),
                        validation_messages: ['required' => 'Amount is required', 'numeric' => 'Amount must be a number', 'min' => 'Amount must be greater than 0'],
                        options: $this->goodsOptions($depositable_grain, $depositable_flour),
                        placeholder: 'Select an amount...',
                    )
                        ->buttonGroup()
                        ->button('Deposit', 'depositSilo', ['deposit_amount'])
                        ->endGroup();
                })
                ->when($can_upgrade_silo, function ($builder) {
                    $builder->buttonGroup()
                        ->button('Upgrade 💪', 'upgradeSilo')
                        ->endGroup();
                })
                ->when($silo_seize_data['can_seize'], function ($builder) use ($player_skills) {
                    $cost_prefix = match ($player_skills['Brute']) {
                        1 => '💪💪💪',
                        2 => '💪💪',
                        3 => '💪',
                        default => '',
                    };

                    $builder->buttonGroup()
                        ->button($cost_prefix.' Seize', 'seizeSilo')
                        ->endGroup();
                });
        }

        if ($player_space['mill_exists']) {
            $max_flour = intdiv($player_actions['grain'], FarmActions::GRAIN_PER_FLOUR);

            $form->divider()
                ->title('Mill')
                ->subtitle('Anyone can grind '.FarmActions::GRAIN_PER_FLOUR.' grain into 1 flour here. It takes up less room in sacks and silos, and is worth just as much in town.')
                ->when($river_is_dry, fn ($builder) => $builder->subtitle('The river is dry, so the mill is not working.'))
                ->when($can_grind_grain, function ($builder) use ($max_flour) {
                    $builder->select(
                        label: 'Flour to make',
                        property_name: 'grind_amount',
                        validation_rules: 'required|in:'.implode(',', range(1, $max_flour)),
                        validation_messages: ['required' => 'Amount is required', 'in' => 'Amount is invalid'],
                        options: collect(range(1, $max_flour))->mapWithKeys(fn ($flour) => [
                            $flour => $flour.' flour (uses '.$flour * FarmActions::GRAIN_PER_FLOUR.' grain)',
                        ])->toArray(),
                        placeholder: 'Select an amount...',
                    )
                        ->buttonGroup()
                        ->button('Grind grain', 'grindGrain', ['grind_amount'])
                        ->endGroup();
                });
        }

        if ($player_space['trap_status']['level'] > 0) {
            $form->divider()
                ->title('Trap')
                ->when($player_space['trap_status']['status'] === 'set', function ($builder) use ($player_space) {
                    $builder
                        ->subtitle('📈 Level: '.$player_space['trap_status']['level'].' (removes '.$player_space['trap_status']['level'].' actions from opponent when triggered)')
                        ->subtitle('📜 Owner: '.Team::find($player_space['trap_status']['owner_team_id'])->name)
                        ->subtitle('🪤 Status: '.$player_space['trap_status']['status']);
                })
                ->when($player_space['trap_status']['status'] === 'sprung', function ($builder) {
                    $builder
                        ->subtitle('Trap sprung, and will disappear soon.');
                });
        }

        if ($can_see_stash) {
            $amount_in_stash = $player_space['stash_status']['amount'];
            $stash_owner_player = Player::find($player_space['stash_status']['player_owner_id']);

            $form->divider()
                ->title('Hidden stash')
                ->subtitle('📜 Created by: '.($stash_owner_player?->name ?: 'A brave wanderer'))
                ->subtitle('🌾 Stored: '.$amount_in_stash.' grain and '.$player_space['stash_status']['flour'].' flour')
                ->when(FarmActions::stored($player_space['stash_status']) > 0, function ($builder) {
                    $builder->buttonGroup()
                        ->button('Take stash', 'stealStash')
                        ->endGroup();
                })
                ->when($can_deposit_stash, function ($builder) use ($player_actions) {
                    $builder->select(
                        label: 'Deposit amount',
                        property_name: 'deposit_stash_amount',
                        validation_rules: 'required|in:'.implode(',', array_keys($this->goodsOptions($player_actions['grain'], $player_actions['flour']))),
                        validation_messages: ['required' => 'Amount is required', 'numeric' => 'Amount must be a number', 'min' => 'Amount must be greater than 0'],
                        options: $this->goodsOptions($player_actions['grain'], $player_actions['flour']),
                        placeholder: 'Select an amount...',
                    )
                        ->buttonGroup()
                        ->button('Stash goods', 'depositStash', ['deposit_stash_amount'])
                        ->endGroup();
                });
        }

        if (count($bridgeable_sides) > 0) {
            $bridge_cost = str_repeat('💪', 4 - $player_skills['Builder']);

            $form->divider()
                ->title('River')
                ->subtitle('Build a bridge so that anyone can cross one side of this space.')
                ->select(
                    label: 'Side to bridge',
                    property_name: 'bridge_side',
                    options: collect($bridgeable_sides)->mapWithKeys(fn ($side) => [$side => ucfirst($side)])->toArray(),
                    validation_rules: 'required|in:'.implode(',', $bridgeable_sides),
                    validation_messages: ['required' => 'Side is required', 'in' => 'Side is invalid'],
                    placeholder: 'Select a side...',
                )
                ->buttonGroup()
                ->button('Build bridge '.$bridge_cost, 'buildBridge', ['bridge_side'])
                ->endGroup();
        }

        if (count($smashable_sides) > 0) {
            $smash_cost = str_repeat('💪', 4 - $player_skills['Brute']);

            $form->divider()
                ->title('Bridge')
                ->subtitle('Destroy a bridge so that nobody can cross that side of this space.')
                ->select(
                    label: 'Bridge to destroy',
                    property_name: 'smash_side',
                    options: collect($smashable_sides)->mapWithKeys(fn ($side) => [$side => ucfirst($side)])->toArray(),
                    validation_rules: 'required|in:'.implode(',', $smashable_sides),
                    validation_messages: ['required' => 'Side is required', 'in' => 'Side is invalid'],
                    placeholder: 'Select a side...',
                )
                ->buttonGroup()
                ->button('Destroy bridge '.$smash_cost, 'destroyBridge', ['smash_side'])
                ->endGroup();
        }

        if ($can_plant_field || $can_build_silo || $can_build_mill || $can_build_road || $can_build_wall || $can_build_trap || $can_build_watchtower || $can_create_stash) {
            $plant_cost = match ($player_skills['Farmer']) {
                1 => '💪💪💪',
                2 => '💪💪',
                3 => '💪',
                default => '',
            };

            $build_cost = match ($player_skills['Builder']) {
                1 => '💪💪💪',
                2 => '💪💪',
                3 => '💪',
                default => '',
            };

            $create_stash_cost = match (max($player_skills['Thief'], $player_skills['Scout'])) {
                1 => '💪💪💪',
                2 => '💪💪',
                3 => '💪',
                default => '',
            };

            $form->buttonGroup()
                ->when($can_plant_field, function ($builder) use ($plant_cost) {
                    $builder->button('Plant field '.$plant_cost, 'plantField');
                })
                ->when($can_build_silo, function ($builder) use ($build_cost) {
                    $builder->button('Build silo '.$build_cost, 'buildSilo');
                })
                ->when($can_build_mill, function ($builder) use ($build_cost) {
                    $builder->button('Build mill '.$build_cost, 'buildMill');
                })
                ->when($can_build_road, function ($builder) use ($build_cost) {
                    $builder->button('Build road '.$build_cost, 'buildRoad');
                })
                ->when($can_build_wall, function ($builder) use ($build_cost) {
                    $builder->button('Build wall '.$build_cost, 'buildWall');
                })
                ->when($can_build_trap, function ($builder) use ($build_cost) {
                    $builder->button('Build trap '.$build_cost, 'buildTrap');
                })
                ->when($can_build_watchtower, function ($builder) use ($build_cost) {
                    $builder->button('Build watchtower '.$build_cost, 'buildWatchtower');
                })
                ->when($can_create_stash, function ($builder) use ($create_stash_cost) {
                    $builder->button('Create hidden stash '.$create_stash_cost, 'createStash');
                })
                ->endGroup();
        }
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
    protected function playersOnSpace(array $player_space, Player $player, array $leader_ids): array
    {
        $players = Player::findMany($player_space['player_ids']);

        $rival_colors = $players->pluck('team_id')
            ->reject(fn ($team_id) => $team_id === $player->team_id)
            ->unique()
            ->values()
            ->mapWithKeys(fn ($team_id, $index) => [$team_id => ['red', 'green', 'gray'][$index % 3]]);

        return $players
            ->sortByDesc(fn ($p) => $p->id === $player->id)
            ->map(fn ($p) => [
                'name' => $p->name,
                'is_viewer' => $p->id === $player->id,
                'image' => (in_array($p->id, $leader_ids) ? 'leader-' : 'player-').($rival_colors[$p->team_id] ?? 'blue'),
            ])
            ->values()
            ->toArray();
    }
}
