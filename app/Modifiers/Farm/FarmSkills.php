<?php

namespace App\Modifiers\Farm;

use App\Events\Farm\PlayerUpgradedSkillInFarm;
use App\Models\Player;
use App\Modifiers\BaseModifierClass;
use App\States\GameState;
use App\States\ModifierState;
use App\States\PlayerState;
use Illuminate\Support\Str;
use Thunk\Verbs\Facades\Verbs;

class FarmSkills extends BaseModifierClass
{
    const NAME = 'Farm Skills';

    const DESCRIPTION = 'The skills for the farm game.';

    const STARTING_XP = 2;

    const ACTIONS_PER_XP = 10;

    const TOTAL_XP_FOR_LEVEL = [0 => 0, 1 => 1, 2 => 4, 3 => 9];

    const MAX_SKILLS = 2;

    const TYPE = 'team';

    const SKILLS = [
        'brute' => [
            'name' => 'Brute',
            'image' => 'rocks',
            'level_1' => 'Seize and defend Silos and Fields, and destroy Bridges',
            'level_2' => '+2 Seize and defense of structures, and spend fewer actions to seize',
            'level_3' => '+3 Seize and defense of structures, and spend fewer actions to seize',
            'long_description' => "You are strong, and make all of your teammates more powerful. 
                Each of them gains special actions when on a space with you. You can seize and defend 
                Silos and Fields. Currently you have +1 Attack and Defense. By standing on a space with 
                one of your team's structures, you passively add to its defense. In order to seize an 
                opponent's structure, you must have more Attack than it has defense. You can destroy any bridge 
                next to your space, except in town. You also have some 
                special collaborative abilities. If you and an ally Thief are on a space with an oppoenent's 
                field, you may burn it.",
        ],
        'builder' => [
            'name' => 'Builder',
            'image' => 'house',
            'level_1' => 'Build Bridges, Mills, Roads, Silos, Watchtowers, and Traps',
            'level_2' => 'Build larger Silos, and spend fewer actions to build',
            'level_3' => 'Build larger Silos, and spend fewer actions to build',
            'long_description' => "You build the infrastructure your team will use to thrive. You can build Silos 
                on your own, which your team can use to stockpile grain. You can also bridge the river on your own, one side
                of a space at a time, but any team can cross your bridges. Your mills
                must be beside the river, and let anyone grind grain into flour, which takes up half the room. When on a space with an ally Farmer, you 
                can build roads on grass and desert, to move longer distances. When on a space with an ally Brute 
                (strong as an ox), you can build walls that add defense to your team's structures. When on a space
                with an ally Thief, you can build traps that rob opponents of 3 actions. When on a space with an 
                ally Scout, you can build watchtowers that allow teammates to see long distances.",
        ],
        'farmer' => [
            'name' => 'Farmer',
            'image' => 'field-ripe',
            'level_1' => 'Plant Fields, and spend fewer actions to harvest',
            'level_2' => 'Plant more bountiful Fields, and spend fewer actions to plant and harvest',
            'level_3' => 'Plant more bountiful Fields, and spend fewer actions to plant and harvest',
            'long_description' => "You plant the fields that give your team grain. When on a space with an ally Brute 
                (strong as an ox), you can plant fields in the mountains. When on a space with an ally Builder 
                (experts in irrigation), you can plant fields in the desert. When on a space with an ally Thief and 
                an opponent's field, you may harvest it.",
        ],
        'scout' => [
            'name' => 'Scout',
            'image' => 'watchtower',
            'level_1' => 'Inspect up to 2 spaces away, and see recent history of your space.',
            'level_2' => 'Inspect up to 3 spaces away, and see more history of your space.',
            'level_3' => 'Spot hidden caches of grain. Inspect up to 4 spaces away, and see all history of your space.',
            'long_description' => 'You are the keeper of hidden information. When on a space with an ally Thief, 
                you can hide away secret caches of grain invisible to other players. And when you are high enough 
                level, you can spot caches hidden by opponents.',
        ],
        'thief' => [
            'name' => 'Thief',
            'image' => 'player-gray',
            'level_1' => 'Pickpocket opponents, and withdraw from unattended opposing silos.',
            'level_2' => 'Spend fewer actions to withdraw from unattended opposing silos.',
            'level_3' => 'Spend fewer actions to withdraw from unattended opposing silos.',
            'long_description' => "You are a dirty rotten scoundrel. You can pickpocket opponents, and withdraw from
                opponents' silos (unless there is too much defense). When on a space with an ally Scout, you can 
                hide away secret caches of grain invisible to other players. When on a space with an ally Farmer,
                you can harvest opponents' fields. When on a space with an ally Brute, you can burn opponents' 
                fields",
        ],
    ];

    public static function key(): string
    {
        return 'farm_skills';
    }

    public function isInvalidForTemplate(
        array $challenges,
        array $modifiers,
        string $type,
        array $team_names,
    ) {
        if (! in_array(FarmMap::key(), $modifiers)) {
            return 'Farm teams modifier is required to run this modifier';
        }

        return false;
    }

    public function frontendComponentForDedicatedPage(Player $player): array
    {
        return $this->form()
            ->title('Current XP: '.$this->xp($player)['available'])
            ->farmSkills($this->skillTrees($player), $this->xp($player))
            ->build();
    }

    public function seeUpgrades(Player $player, array $params)
    {
        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function upgradeSkill(Player $player, array $params)
    {
        $selected_skill = $params['selected_skill_to_upgrade'];

        if ($selected_skill === null) {
            throw new \Exception('Selected skill is required');
        }

        $current_level =
            $this->modifier->modifier_data[$player->id]['skills'][
                $selected_skill
            ];
        $xp_cost = match ($current_level) {
            0 => 1,
            1 => 3,
            2 => 5,
        };

        PlayerUpgradedSkillInFarm::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            skill_name: $selected_skill,
            xp_cost: $xp_cost,
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    /**
     * XP isn't stored. It comes from the actions a player has spent, minus what their skills cost.
     */
    public static function xpAvailable(array $skills, int $actions_spent): int
    {
        $earned = self::STARTING_XP + intdiv($actions_spent, self::ACTIONS_PER_XP);

        return $earned - collect($skills)->sum(fn ($level) => self::TOTAL_XP_FOR_LEVEL[$level]);
    }

    public function xp(Player $player): array
    {
        $actions_spent = $this->modifier->game->modifiers->firstWhere('class_key', FarmActions::key())
            ->modifier_data[$player->id]['actions_spent'];

        return [
            'available' => self::xpAvailable($this->skillLevels($player), $actions_spent),
            'progress' => $actions_spent % self::ACTIONS_PER_XP,
        ];
    }

    public function skillLevels(Player $player)
    {
        return $this->modifier->modifier_data[$player->id]['skills'];
    }

    /**
     * Every skill, with how far the player has come and what they could do next.
     */
    public function skillTrees(Player $player): array
    {
        $xp = $this->xp($player)['available'];
        $levels = $this->skillLevels($player);
        $has_chosen_both = collect($levels)->filter()->count() === self::MAX_SKILLS;

        return collect(self::SKILLS)
            ->map(function ($skill) use ($xp, $levels, $has_chosen_both) {
                $level = $levels[$skill['name']];
                $is_locked = $level === 0 && $has_chosen_both;
                $cost = $level === 3 || $is_locked ? null : self::TOTAL_XP_FOR_LEVEL[$level + 1] - self::TOTAL_XP_FOR_LEVEL[$level];

                return [
                    'name' => $skill['name'],
                    'image' => $skill['image'],
                    'level' => $level,
                    'is_locked' => $is_locked,
                    'cost' => $cost,
                    'can_upgrade' => $cost !== null && $xp >= $cost,
                    'levels' => [1 => $skill['level_1'], 2 => $skill['level_2'], 3 => $skill['level_3']],
                    'description' => Str::squish($skill['long_description']),
                ];
            })
            // the player's own skills come first, and the ones they can't learn come last
            ->sortBy(fn ($skill) => $skill['is_locked'] ? 2 : ($skill['level'] > 0 ? 0 : 1))
            ->values()
            ->toArray();
    }

    public function onGameStarted(
        GameState $game_state,
        ModifierState $modifier_state,
    ) {
        $game_state->player_ids->each(function ($player_id) use (
            $modifier_state,
        ) {
            $this->initializePlayerSkills($modifier_state, $player_id);
        });
    }

    public function onUserAdmittedToGame(
        PlayerState $player_state,
        GameState $game_state,
        ModifierState $modifier_state,
    ) {
        $this->initializePlayerSkills($modifier_state, $player_state->id);
    }

    public function initializePlayerSkills(
        ModifierState $modifier_state,
        int $player_id,
    ) {
        $modifier_state->modifier_data[$player_id] = [
            'skills' => collect(self::SKILLS)
                ->mapWithKeys(fn ($skill) => [$skill['name'] => 0])
                ->toArray(),
        ];
    }
}
