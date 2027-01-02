<?php

namespace App\Modifiers\Farm;

use App\Challenges\Farm\FarmRound;
use App\Challenges\Support\Farm\FarmClock;
use App\Challenges\Support\Farm\SwampPeople;
use App\Events\Farm\PlayerBankedGrainInFarm;
use App\Events\Farm\PlayerBuiltBridge;
use App\Events\Farm\PlayerBuiltMill;
use App\Events\Farm\PlayerBuiltRoad;
use App\Events\Farm\PlayerBuiltSilo;
use App\Events\Farm\PlayerBuiltTrapInFarm;
use App\Events\Farm\PlayerBuiltWalls;
use App\Events\Farm\PlayerBuiltWatchtower;
use App\Events\Farm\PlayerBurnedField;
use App\Events\Farm\PlayerCreatedStash;
use App\Events\Farm\PlayerDepositedToSilo;
use App\Events\Farm\PlayerDepositedToStash;
use App\Events\Farm\PlayerDestroyedBridge;
use App\Events\Farm\PlayerGroundGrainInFarm;
use App\Events\Farm\PlayerHarvestedField;
use App\Events\Farm\PlayerHelpedSwampPerson;
use App\Events\Farm\PlayerPickpocketedOpponent;
use App\Events\Farm\PlayerPickpocketedTaxCollector;
use App\Events\Farm\PlayerPlantedField;
use App\Events\Farm\PlayerResetSkillsInFarm;
use App\Events\Farm\PlayerSeizedFarmProperty;
use App\Events\Farm\PlayerTookFromStash;
use App\Events\Farm\PlayerUpgradedSilo;
use App\Events\Farm\PlayerWithdrewFromSilo;
use App\Models\Player;
use App\Models\Team;
use App\Modifiers\BaseModifierClass;
use App\States\GameState;
use App\States\ModifierState;
use App\States\PlayerState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FarmActions extends BaseModifierClass
{
    const NAME = 'Farm Actions';

    const DESCRIPTION = 'The actions for the farm game.';

    const TYPE = 'team';

    const GOODS = ['grain', 'flour'];

    const GRAIN_PER_FLOUR = 2;

    const POINTS = ['grain' => 1, 'flour' => 2];

    public static function key(): string
    {
        return 'farm_actions';
    }

    public function isInvalidForTemplate(
        array $challenges,
        array $modifiers,
        string $type,
        array $team_names
    ) {
        if (! in_array(FarmMap::key(), $modifiers)) {
            return 'Farm teams modifier is required to run this modifier';
        }

        return false;
    }

    public function frontendComponent(Player $player): array
    {
        if ($player->team_id === null) {
            return [];
        }

        $player_actions = $this->playerActions($player);

        $player_space = $this->playerSpace($player);

        if ($player_space === null) {
            return [];
        }

        $all_players_on_space = $this->allPlayersOnSpace($player);
        $allies_on_space = $all_players_on_space->filter(fn ($p) => $p->team_id === $player->team_id);

        $all_skills = $this->allSkills();
        $player_skills = $all_skills[$player->id]['skills'];
        $ally_skills = collect($all_skills)
            ->filter(fn ($skill_set, $player_id) => $allies_on_space->pluck('id')->contains($player_id))
            ->toArray();

        $seize_data = $this->seizePropertyData(
            $player,
            $all_players_on_space,
            $all_skills,
            $player_space,
            $player_space['silo_status']['level'],
            $player_space['silo_status']['owner_team_id']
        );

        $stash_owner_player = Player::find($player_space['stash_status']['player_owner_id']);
        $stash_owner_team = $stash_owner_player?->team ?? null;

        return $this->form()
            ->farmActions(
                map: $this->farmMap()->handler()->mapFor($player, $player_space),
                player_actions: $player_actions,
                field_ripens_at: $this->momentOf($player_space['field_status']['ripens_at'] ?? null),
                field_rots_at: $this->momentOf($player_space['field_status']['rots_at'] ?? null),
                player_space: $player_space,
                player_skills: $player_skills,
                teams_modifier_data: $this->farmTeams()->modifier_data,
                can_plant_field: $this->canPlantField($player, $player_skills, $player_space, $ally_skills),
                can_harvest_field: $this->canHarvestField($player, $player_space, $player_actions, $player_skills, $ally_skills),
                can_burn_field: $this->canBurnField($player, $player_space, $player_actions, $player_skills, $ally_skills, $all_players_on_space),
                can_build_silo: $this->canBuildSilo($player, $player_skills, $player_space),
                can_build_mill: $this->canBuildMill($player, $player_skills, $player_space),
                can_grind_grain: $this->canGrindGrain($player_space, $player_actions),
                silo_exists: $this->siloExists($player, $player_space),
                can_upgrade_silo: $this->canUpgradeSilo($player, $player_skills, $player_space),
                can_withdraw_silo: $this->canWithdrawSilo($player, $player_space, $player_actions, $player_skills, $seize_data, $all_players_on_space),
                can_deposit_silo: $this->canDepositSilo($player, $player_space, $player_actions),
                can_build_road: $this->canBuildRoad($player_skills, $player_space, $player_actions['actions'] ?? 0, $ally_skills),
                bridgeable_sides: $this->bridgeableSides($player_skills, $player_space, $player_actions['actions'] ?? 0),
                smashable_sides: $this->smashableSides($player_skills, $player_space, $player_actions['actions'] ?? 0),
                can_build_wall: $this->canBuildWall($player_skills, $player_space, $player_actions['actions'] ?? 0, $ally_skills),
                can_build_trap: $this->canBuildTrap($player_skills, $player_space, $player_actions['actions'] ?? 0, $ally_skills),
                can_build_watchtower: $this->canBuildWatchtower($player_skills, $player_space, $player_actions['actions'] ?? 0, $ally_skills),
                builds_missing_an_ally: $this->buildsMissingAnAlly($player_skills, $player_space, $player_actions['actions'] ?? 0, $ally_skills),
                can_create_stash: $this->canCreateStash($player, $player_space, $player_actions['actions'] ?? 0, $player_skills, $ally_skills, $stash_owner_player, $stash_owner_team),
                can_see_stash: $this->canSeeStash($player, $player_space, $player_actions['actions'] ?? 0, $player_skills, $ally_skills, $stash_owner_player, $stash_owner_team),
                can_deposit_stash: $this->canDepositStash($player, $player_space, $player_actions, $stash_owner_player, $stash_owner_team),
                pickpocketable_opponents: $this->pickpocketableOpponents($player, $player_skills, $player_space, $player_actions['actions'] ?? 0),
                can_reset_skills: $this->canResetSkills($player_space, $player_actions),
                can_bank_grain: $this->canBankGrain($player_space, $player_actions),
                merchant_prices: $this->merchantPrices(),
                merchant_prices_drop_at: $this->momentOf($this->round()->merchantPricesDropAt()),
                skill_reset_cost: $this->round()->skillResetCost(),
                news: $this->round()->newsFor($player),
                townsperson: $this->townsperson($player, $player_space, $player_skills, $player_actions),
                river_is_dry: $this->round()->riverIsDry(),
                player: $player,
                all_leader_ids: $this->allLeaderIds()->toArray(),
                silo_seize_data: $seize_data,
                can_see_history: $this->canSeeHistory($player, $player_skills),
            )
            ->build();
    }

    // data helpers

    // grain and flour share the same sack, one slot each
    public static function carried(array $player_actions): int
    {
        return ($player_actions['grain'] ?? 0) + ($player_actions['flour'] ?? 0);
    }

    // silos and stashes keep their grain under 'amount'
    public static function storageKey(string $good): string
    {
        return $good === 'grain' ? 'amount' : 'flour';
    }

    public static function stored(array $storage): int
    {
        return $storage['amount'] + $storage['flour'];
    }

    // selects offer goods as '5-grain' or '3-flour'
    protected static function parseGoods(string $choice): array
    {
        [$amount, $good] = explode('-', $choice);

        return ['amount' => (int) $amount, 'good' => $good];
    }

    public function allSkills()
    {
        if ($this->modifier) {
            return $this->modifier->game->modifiers->firstWhere('class_key', FarmSkills::key())
                ->modifier_data;
        }

        if ($this->modifier_state) {
            return $this->modifier_state->game()->modifiers()->filter(fn ($modifier) => $modifier->class_key === FarmSkills::key())->first()
                ->modifier_data;
        }

        return [];
    }

    public function farmMap()
    {
        if ($this->modifier) {
            return $this->modifier->game->modifiers->firstWhere('class_key', FarmMap::key());
        }

        if ($this->modifier_state) {
            return $this->modifier_state->game()->modifiers()->filter(fn ($modifier) => $modifier->class_key === FarmMap::key())->first();
        }

        return [];
    }

    /**
     * The player's data, with every action they've gained up to now.
     */
    public function playerActions(Player $player): array
    {
        return self::settle(
            $this->modifier->modifier_data[$player->id],
            FarmClock::now($this->modifier->game->state()),
        );
    }

    /**
     * Actions refill continuously, so we only store how many a player had at a given farm time.
     * This adds the whole actions they've gained since then, and keeps any progress to the next one.
     */
    public static function settle(array $player_data, float $farm_time): array
    {
        $limit = $player_data['action_limit'];
        $per_round = $player_data['actions_gained_per_round'];

        // a full player isn't on their way to another action
        if ($player_data['actions'] >= $limit) {
            return [...$player_data, 'actions_settled_at' => $farm_time];
        }

        // the small nudge stops float rounding from holding back an action that's due exactly now
        $gained = max(0, (int) floor(($farm_time - $player_data['actions_settled_at']) * $per_round + 0.000001));

        if ($limit <= $player_data['actions'] + $gained) {
            return [...$player_data, 'actions' => $limit, 'actions_settled_at' => $farm_time];
        }

        return [
            ...$player_data,
            'actions' => $player_data['actions'] + $gained,
            'actions_settled_at' => $player_data['actions_settled_at'] + $gained / $per_round,
        ];
    }

    public static function spend(array $player_data, int $cost, int $lost, float $farm_time): array
    {
        $player_data = self::settle($player_data, $farm_time);

        return [
            ...$player_data,
            'actions' => $player_data['actions'] - $cost - $lost,
            'actions_spent' => $player_data['actions_spent'] + $cost,
        ];
    }

    public function nextActionAt(array $player_actions): ?Carbon
    {
        if ($player_actions['actions'] >= $player_actions['action_limit']) {
            return null;
        }

        return FarmClock::momentOf(
            $this->modifier->game->state(),
            $player_actions['actions_settled_at'] + 1 / $player_actions['actions_gained_per_round'],
        );
    }

    public function momentOf(?float $farm_time): ?Carbon
    {
        return $farm_time === null ? null : FarmClock::momentOf($this->modifier->game->state(), $farm_time);
    }

    public function secondsPerAction(array $player_actions): ?float
    {
        $round_length = FarmClock::roundLengthInSeconds($this->modifier->game->state()->currentChallenge());

        return $round_length === null ? null : $round_length / $player_actions['actions_gained_per_round'];
    }

    public function playerSpace(Player $player)
    {
        return $this->farmMap()->handler()->playerSpace($player);
    }

    public function siloExists(Player $player, array $player_space)
    {
        return $player_space['silo_status']['level'] > 0;
    }

    public function farmTeams()
    {
        if ($this->modifier) {
            return $this->modifier->game->modifiers->firstWhere('class_key', FarmTeams::key());
        }

        if ($this->modifier_state) {
            return $this->modifier_state->game()->modifiers()->filter(fn ($modifier) => $modifier->class_key === FarmTeams::key())->first();
        }

        return [];
    }

    public function allLeaderIds()
    {
        return collect($this->farmTeams()->modifier_data['leaders'])->values();
    }

    public function allPlayersOnSpace(Player $player)
    {
        return collect($this->playerSpace($player)['player_ids'])
            ->map(fn ($player_id) => Player::find($player_id));
    }

    public function allySkillLevelOnSpace(string $skill, array $player_space, array $ally_skills)
    {
        return collect($ally_skills)->max(fn ($s) => $s['skills'][$skill]);
    }

    // actions

    public function canPlantField(Player $player, array $player_skills, array $player_space, array $ally_skills)
    {
        $cost = 4 - $player_skills['Farmer'];
        $actions = $this->playerActions($player)['actions'];
        $type = $player_space['type'];
        $ally_brute_level = $this->allySkillLevelOnSpace('Brute', $player_space, $ally_skills);
        $ally_builder_level = $this->allySkillLevelOnSpace('Builder', $player_space, $ally_skills);

        $type_is_valid = match ($type) {
            'grass' => true,
            'fertile_ashland' => true,
            'mountain' => $ally_brute_level && $ally_brute_level > 0,
            'desert' => $ally_builder_level && $ally_builder_level > 0,
            default => false,
        };

        return $actions >= $cost
            && $player_skills['Farmer'] > 0
            && ($player_space['field_status']['level'] ?? null) === null
            && $type_is_valid;
    }

    public function plantField(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);
        $player_skills = $this->allSkills()[$player->id]['skills'];

        PlayerPlantedField::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            level: $player_skills['Farmer'],
        );
    }

    public function canBuildSilo(Player $player, array $player_skills, array $player_space)
    {
        return $player_skills['Builder'] > 0
            && $this->playerActions($player)['actions'] >= 4 - $player_skills['Builder']
            && ($player_space['silo_status']['level'] ?? null) === null
            && FarmMap::allowsSilos($player_space);
    }

    public function buildSilo(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);
        $player_skills = $this->allSkills()[$player->id]['skills'];

        PlayerBuiltSilo::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            level: $player_skills['Builder'],
        );
    }

    public function canBuildMill(Player $player, array $player_skills, array $player_space)
    {
        return $player_skills['Builder'] > 0
            && $this->playerActions($player)['actions'] >= 4 - $player_skills['Builder']
            && ! $player_space['mill_exists']
            && FarmMap::allowsMills($player_space);
    }

    public function buildMill(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBuiltMill::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canGrindGrain(array $player_space, array $player_actions)
    {
        return $player_space['mill_exists']
            && ! $this->round()->riverIsDry()
            && $player_actions['grain'] >= self::GRAIN_PER_FLOUR;
    }

    public function grindGrain(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerGroundGrainInFarm::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            flour_amount: (int) $params['grind_amount'],
        );
    }

    public function canUpgradeSilo(Player $player, array $player_skills, array $player_space)
    {
        return $this->playerActions($player)['actions'] > 0
            && $player_skills['Builder'] > $player_space['silo_status']['level']
            && $player_space['silo_status']['owner_team_id'] === $player->team_id;
    }

    public function upgradeSilo(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);
        $player_skills = $this->allSkills()[$player->id]['skills'];

        PlayerUpgradedSilo::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            level: $player_skills['Builder'],
        );
    }

    public function canWithdrawSilo(Player $player, array $player_space, array $player_actions, array $player_skills, array $seize_data, Collection $all_players_on_space)
    {
        $player_thief_level = $player_skills['Thief'];
        $owner_team_id = $player_space['silo_status']['owner_team_id'];
        $silo_belongs_to_player = $owner_team_id === $player->team_id;
        $silo_has_goods = self::stored($player_space['silo_status']) > 0;
        $player_is_at_capacity = ($player_actions['grain_capacity'] ?? 0) === self::carried($player_actions);
        $silo_exists = $player_space['silo_status']['level'] > 0;

        if (! $silo_exists) {
            return false;
        }

        if ($player_is_at_capacity) {
            return false;
        }

        if (! $silo_has_goods) {
            return false;
        }

        if ($silo_belongs_to_player) {
            return true;
        }

        if ($player_thief_level < 1) {
            return false;
        }

        $actions_cost = 4 - $player_thief_level;

        if ($this->playerActions($player)['actions'] < $actions_cost) {
            return false;
        }

        $rival_owners_are_on_space = $all_players_on_space->filter(fn ($p) => $p->team_id === $owner_team_id)
            ->count() > 0;

        if ($rival_owners_are_on_space) {
            return false;
        }

        return true;
    }

    public function withdrawSilo(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerWithdrewFromSilo::fire(
            ...self::parseGoods($params['withdraw_amount']),
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canDepositSilo(Player $player, array $player_space, array $player_actions)
    {
        return self::carried($player_actions) > 0
            && $player_space['silo_status']['capacity'] > self::stored($player_space['silo_status'])
            && $player_space['silo_status']['owner_team_id'] === $player->team_id;
    }

    public function depositSilo(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerDepositedToSilo::fire(
            ...self::parseGoods($params['deposit_amount']),
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canHarvestField(Player $player, array $player_space, array $player_actions, array $player_skills, array $ally_skills)
    {
        $stage = $player_space['field_status']['stage'] ?? null;

        if ($stage !== 'mature') {
            return false;
        }

        $farmer_level = $player_skills['Farmer'];
        $action_cost = 3 - $farmer_level;

        if ($this->playerActions($player)['actions'] < $action_cost) {
            return false;
        }

        if (($player_actions['grain_capacity'] ?? 0) === self::carried($player_actions)) {
            return false;
        }

        $player_is_thief = $player_skills['Thief'] > 0;
        $player_is_farmer = $farmer_level > 0;
        $ally_farmer_level = $this->allySkillLevelOnSpace('Farmer', $player_space, $ally_skills);
        $ally_thief_level = $this->allySkillLevelOnSpace('Thief', $player_space, $ally_skills);

        $can_harvest_own_field = $player_space['field_status']['owner_team_id'] === $player->team_id;

        $can_harvest_opponent_field = ($player_is_thief && $ally_farmer_level && $ally_farmer_level > 0)
            || ($player_is_farmer && $ally_thief_level && $ally_thief_level > 0);

        return $can_harvest_own_field || $this->round()->anyoneCanHarvest() || $can_harvest_opponent_field;
    }

    public function harvestField(Player $player, array $params)
    {
        $mod_data = $this->modifier->modifier_data[$player->id];
        $player_space = $this->playerSpace($player);

        PlayerHarvestedField::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            field_quantity: $player_space['field_status']['quantity'],
            player_capacity: $mod_data['grain_capacity'],
            player_grain: self::carried($mod_data),
        );
    }

    public function canCreateStash(Player $player, array $player_space, int $player_actions, array $player_skills, array $ally_skills, ?Player $stash_owner_player, ?Team $stash_owner_team)
    {
        $stash_exists = $player_space['stash_status']['amount'] > 0 || $player_space['stash_status']['player_owner_id'] !== null;

        if ($stash_exists) {
            return false;
        }

        $player_is_thief = $player_skills['Thief'] > 0;
        $player_is_scout = $player_skills['Scout'] > 0;

        $action_cost = 4 - max($player_skills['Thief'], $player_skills['Scout']);

        if ($this->playerActions($player)['actions'] < $action_cost) {
            return false;
        }

        $ally_thief_level = $this->allySkillLevelOnSpace('Thief', $player_space, $ally_skills);
        $ally_scout_level = $this->allySkillLevelOnSpace('Scout', $player_space, $ally_skills);

        $can_create_stash = ($player_is_thief && $ally_scout_level && $ally_scout_level > 0)
            || ($player_is_scout && $ally_thief_level && $ally_thief_level > 0);

        return $can_create_stash;
    }

    public function createStash(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerCreatedStash::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canSeeStash(Player $player, array $player_space, int $actions, array $player_skills, array $ally_skills, ?Player $stash_owner_player, ?Team $stash_owner_team)
    {
        $stash_exists = $player_space['stash_status']['amount'] > 0 || $player_space['stash_status']['player_owner_id'] !== null;

        if (! $stash_exists) {
            return false;
        }

        $stash_belongs_to_ally = $stash_owner_player?->team_id === $player->team_id;

        if ($stash_belongs_to_ally) {
            return true;
        }

        $player_is_worthy_scout = $player_skills['Scout'] === 3;
        $ally_is_worthy_scout = $this->allySkillLevelOnSpace('Scout', $player_space, $ally_skills) === 3;

        return $player_is_worthy_scout || $ally_is_worthy_scout;
    }

    public function stealStash(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerTookFromStash::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canDepositStash(Player $player, array $player_space, array $player_actions, ?Player $stash_owner_player, ?Team $stash_owner_team)
    {
        if ($stash_owner_player?->team_id !== $player->team_id) {
            return false;
        }

        return self::carried($player_actions) > 0;
    }

    public function depositStash(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerDepositedToStash::fire(
            ...self::parseGoods($params['deposit_stash_amount']),
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canBurnField(Player $player, array $player_space, array $player_actions, array $player_skills, array $ally_skills, Collection $all_players_on_space)
    {
        $owner_team_id = $player_space['field_status']['owner_team_id'];

        if (! $owner_team_id || $owner_team_id === $player->team_id) {
            return false;
        }

        $player_is_thief = $player_skills['Thief'] > 0;
        $player_is_brute = $player_skills['Brute'] > 0;

        $action_cost = 4 - max($player_skills['Thief'], $player_skills['Brute']);

        if ($this->playerActions($player)['actions'] < $action_cost) {
            return false;
        }

        $rival_owners_are_on_space = $all_players_on_space->filter(fn ($p) => $p->team_id === $owner_team_id)
            ->count() > 0;

        if ($rival_owners_are_on_space) {
            return false;
        }

        $ally_thief_level = $this->allySkillLevelOnSpace('Thief', $player_space, $ally_skills);
        $ally_brute_level = $this->allySkillLevelOnSpace('Brute', $player_space, $ally_skills);

        $can_burn_field = ($player_is_thief && $ally_brute_level && $ally_brute_level > 0)
            || ($player_is_brute && $ally_thief_level && $ally_thief_level > 0);

        return $can_burn_field;
    }

    public function burnField(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBurnedField::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public static function seizePropertyData(
        Player $player,
        Collection $players_on_space,
        array $all_skills,
        array $player_space,
        ?int $property_level = null,
        ?int $property_owner_team_id = null
    ) {
        if ($property_level === null || $property_owner_team_id === null) {
            return [
                'attack_description' => null,
                'defense_description' => null,
                'can_seize' => false,
            ];
        }

        $defenders = $players_on_space->filter(fn ($p) => $p->team_id === $property_owner_team_id);
        $defense_from_defenders = $defenders->sum(fn ($p) => $all_skills[$p->id]['skills']['Brute']);
        $defense_from_level = $property_level - 1;
        $defense_from_walls = $player_space['walls_exist'] ? 2 : 0;
        $defense_power = $defense_from_level + $defense_from_walls + $defense_from_defenders;

        $attackers = $players_on_space->filter(fn ($p) => $p->team_id === $player->team_id);
        $attack_power = $attackers->sum(fn ($p) => $all_skills[$p->id]['skills']['Brute']);

        $defense_description = '🛡️ '.$defense_power.' defense: '.$defense_from_level.' from level + '.$defense_from_walls.' from walls + '.$defense_from_defenders.' from defenders';

        return [
            'attack_description' => 'Attack: '.$attack_power.' from '.$attackers->map(fn ($p) => $p->name)->implode(', '),
            'defense_description' => $defense_description,
            'can_seize' => $attack_power > $defense_power,
            'attack_power' => $attack_power,
            'defense_power' => $defense_power,
        ];
    }

    public function seizeSilo(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerSeizedFarmProperty::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            property_type: 'silo',
            grain_transferred: $player_space['silo_status']['amount'],
            previous_owner_team_id: $player_space['silo_status']['owner_team_id'],
        );
    }

    /**
     * What a Builder could build here if only a teammate with the right skill were with them, and which skill that is.
     */
    public function buildsMissingAnAlly(array $player_skills, array $player_space, int $actions, array $ally_skills): array
    {
        $with_every_ally = [...$ally_skills, ['skills' => array_fill_keys(array_keys($player_skills), 1)]];

        return collect(['Road' => 'Farmer', 'Wall' => 'Brute', 'Trap' => 'Thief', 'Watchtower' => 'Scout'])
            ->filter(fn ($skill, $build) => ! $this->{'canBuild'.$build}($player_skills, $player_space, $actions, $ally_skills)
                && $this->{'canBuild'.$build}($player_skills, $player_space, $actions, $with_every_ally))
            ->all();
    }

    public function canBuildRoad(array $player_skills, array $player_space, int $actions, array $ally_skills)
    {
        if ($player_skills['Builder'] < 1) {
            return false;
        }

        if (($player_space['road_exists'] ?? false) === true) {
            return false;
        }

        $acceptable_types = ['grass', 'fertile_ashland', 'mountain', 'desert', 'tunnel'];

        if (! in_array($player_space['type'], $acceptable_types)) {
            return false;
        }

        $action_cost = 4 - $player_skills['Builder'];

        if ($actions < $action_cost) {
            return false;
        }

        $ally_farmer_level = $this->allySkillLevelOnSpace('Farmer', $player_space, $ally_skills);

        if (! $ally_farmer_level || $ally_farmer_level < 1) {
            return false;
        }

        return true;
    }

    public function buildRoad(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBuiltRoad::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            level: 1,
        );
    }

    public function bridgeableSides(array $player_skills, array $player_space, int $actions): array
    {
        $action_cost = 4 - $player_skills['Builder'];

        if ($player_skills['Builder'] < 1 || $actions < $action_cost) {
            return [];
        }

        return FarmMap::blockedSides($player_space);
    }

    public function buildBridge(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBuiltBridge::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            side: $params['bridge_side'],
        );
    }

    public function smashableSides(array $player_skills, array $player_space, int $actions): array
    {
        $action_cost = 4 - $player_skills['Brute'];

        if ($player_skills['Brute'] < 1 || $actions < $action_cost) {
            return [];
        }

        return FarmMap::smashableSides($player_space, $this->farmMap()->modifier_data);
    }

    public function destroyBridge(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerDestroyedBridge::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            side: $params['smash_side'],
        );
    }

    public function canBuildWall(array $player_skills, array $player_space, int $actions, array $ally_skills)
    {
        if ($player_skills['Builder'] < 1) {
            return false;
        }

        if (($player_space['walls_exist'] ?? false) === true) {
            return false;
        }

        $acceptable_types = ['grass', 'fertile_ashland', 'mountain', 'desert'];

        if (! in_array($player_space['type'], $acceptable_types)) {
            return false;
        }

        $action_cost = 4 - $player_skills['Builder'];

        if ($actions < $action_cost) {
            return false;
        }

        $ally_brute_level = $this->allySkillLevelOnSpace('Brute', $player_space, $ally_skills);

        if (! $ally_brute_level || $ally_brute_level < 1) {
            return false;
        }

        return true;
    }

    public function buildWall(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBuiltWalls::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canBuildTrap(array $player_skills, array $player_space, int $actions, array $ally_skills)
    {
        if ($player_skills['Builder'] < 1) {
            return false;
        }

        if ($player_space['trap_status']['level'] !== null) {
            return false;
        }

        if ($player_space['type'] === 'town') {
            return false;
        }

        $action_cost = 4 - $player_skills['Builder'];

        if ($actions < $action_cost) {
            return false;
        }

        $ally_thief_level = $this->allySkillLevelOnSpace('Thief', $player_space, $ally_skills);

        if (! $ally_thief_level || $ally_thief_level < 1) {
            return false;
        }

        return true;
    }

    public function buildTrap(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        $builder_level = $this->allSkills()[$player->id]['skills']['Builder'];

        PlayerBuiltTrapInFarm::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
            level: $builder_level,
        );
    }

    public function canBuildWatchtower(array $player_skills, array $player_space, int $actions, array $ally_skills)
    {
        if ($player_skills['Builder'] < 1) {
            return false;
        }

        if (($player_space['watchtower_exists'] ?? false) === true) {
            return false;
        }

        $acceptable_types = ['grass', 'fertile_ashland', 'mountain', 'desert'];

        if (! in_array($player_space['type'], $acceptable_types)) {
            return false;
        }

        $action_cost = 4 - $player_skills['Builder'];

        if ($actions < $action_cost) {
            return false;
        }

        $ally_scout_level = $this->allySkillLevelOnSpace('Scout', $player_space, $ally_skills);

        if (! $ally_scout_level || $ally_scout_level < 1) {
            return false;
        }

        return true;
    }

    public function buildWatchtower(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerBuiltWatchtower::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function pickpocketableOpponents(Player $player, array $player_skills, array $player_space, int $actions)
    {
        $thief_level = $player_skills['Thief'];

        if ($thief_level < 1) {
            return collect([]);
        }

        // $action_cost = 4 - $thief_level;

        // if ($actions < $action_cost) {
        //     return collect([]);
        // }

        return collect($player_space['player_ids'])
            ->filter(fn ($player_id) => $player_id !== $player->id)
            ->map(fn ($player_id) => Player::find($player_id))
            ->filter(fn ($p) => $p->team_id !== $player->team_id);
    }

    public function pickpocketOpponent(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);
        $opponent_id = (int) $params['pickpocket_target_id'];

        $player_actions = $this->modifier->modifier_data[$player->id];
        $opponent_actions = $this->modifier->modifier_data[$opponent_id];
        $room_in_sack = $player_actions['grain_capacity'] - self::carried($player_actions);

        // flour is worth more, so it goes first
        $flour_amount = min($room_in_sack, $opponent_actions['flour']);
        $amount = min($room_in_sack - $flour_amount, $opponent_actions['grain']);

        PlayerPickpocketedOpponent::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            target_player_id: $opponent_id,
            amount: $amount,
            flour_amount: $flour_amount,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    /**
     * What the priest, a swamp person or a tax collector on the player's space says, and how the player can help.
     */
    public function townsperson(Player $player, array $player_space, array $player_skills, array $player_actions): array
    {
        $spaces = $this->farmMap()->handler()->currentSpaces();
        $person = $player_space['swamp_person'] ?? null;
        $victim_space = SwampPeople::victimSpace($spaces, $player_space);
        $purse_owner_space = SwampPeople::purseOwnerSpace($spaces, $player->id);
        $has_purse_from_here = $victim_space !== null && in_array($player->id, $victim_space['swamp_person']['purse_player_ids']);

        $says = match ($player_space['npc']) {
            'priest' => SwampPeople::priestSays($spaces, $this->modifier->game->currentChallenge->round_number),
            'swamp_person' => SwampPeople::swampPersonSays($person, $player->team_id, Team::find($person['helped_by_team_id'])?->name),
            'tax_collector' => $has_purse_from_here
                ? 'Now where did I put that purse?'
                : 'Everybody pays their taxes, even the swamp people. Look at this fine purse I got from one of them!',
            default => null,
        };

        return [
            'npc' => $player_space['npc'],
            'says' => $says,
            'actions' => $player_actions['actions'],
            'need' => $person !== null && $person['helped_by_team_id'] === null ? $person['need'] : null,
            'goods' => ['grain' => $player_actions['grain'], 'flour' => $player_actions['flour']],
            'skills' => $player_skills,
            'can_rob' => $victim_space !== null && ! $has_purse_from_here && $player_skills['Thief'] > 0,
            'has_purse' => $person !== null && in_array($player->id, $person['purse_player_ids']),
            'purse_owner_space' => $purse_owner_space === null ? null : FarmMap::label($purse_owner_space),
        ];
    }

    public function helpSwampPerson(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerHelpedSwampPerson::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            team_id: $player->team_id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function pickpocketTaxCollector(Player $player, array $params)
    {
        $player_space = $this->playerSpace($player);

        PlayerPickpocketedTaxCollector::fire(
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_id: $player->id,
            x_index: $player_space['x-index'],
            y_index: $player_space['y-index'],
        );
    }

    public function canResetSkills(array $player_space, array $player_actions)
    {
        return $player_space['npc'] === 'professor'
            && $player_actions['grain'] >= $this->round()->skillResetCost();
    }

    public function resetSkills(Player $player, array $params)
    {
        PlayerResetSkillsInFarm::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
        );
    }

    public function canBankGrain(array $player_space, array $player_actions)
    {
        return $player_space['npc'] === 'broker'
            && collect($this->merchantPrices())->keys()->contains(fn ($good) => $player_actions[$good] > 0);
    }

    public function merchantPrices(): array
    {
        return $this->round()->merchantPrices();
    }

    public function round(): FarmRound
    {
        return $this->modifier->game->currentChallenge->handler();
    }

    public function bankGrain(Player $player, array $params)
    {
        PlayerBankedGrainInFarm::fire(
            ...self::parseGoods($params['bank_amount']),
            player_id: $player->id,
            team_id: $player->team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            challenge_id: $player->game->currentChallenge->id,
        );
    }

    public function initializePlayerActions(ModifierState $modifier_state, int $player_id, float $farm_time)
    {
        $modifier_state->modifier_data[$player_id] = [
            'actions' => 10,
            'actions_settled_at' => $farm_time,
            'actions_spent' => 0,
            'action_limit' => 20,
            'actions_gained_per_round' => 25,
            'grain' => 0,
            'flour' => 0,
            'grain_capacity' => 20,
        ];
    }

    public function onGameStarted(
        GameState $game_state,
        ModifierState $modifier_state,
    ) {
        $game_state->player_ids->each(function ($player_id) use ($modifier_state) {
            $this->initializePlayerActions($modifier_state, $player_id, farm_time: 1);
        });
    }

    public function onUserAdmittedToGame(
        PlayerState $player_state,
        GameState $game_state,
        ModifierState $modifier_state,
    ) {
        $round_number = $game_state->challenges()->firstWhere('status', 'active')?->round_number ?? 1;

        $this->initializePlayerActions($modifier_state, $player_state->id, farm_time: $round_number);
    }

    public function canSeeHistory(Player $player, array $player_skills)
    {
        return $player_skills['Scout'] > 0;
    }
}
