<?php

namespace App\Modifiers\Farm;

use App\Events\Farm\PlayerUpgradedSkillInFarm;
use App\Models\Player;
use App\Modifiers\BaseModifierClass;
use App\States\GameState;
use App\States\ModifierState;
use App\States\PlayerState;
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

    /**
     * 'together' is what becomes possible on a space with each other skill. That skill can be a teammate's or the player's own.
     */
    const SKILLS = [
        'brute' => [
            'name' => 'Brute',
            'image' => 'rocks',
            'level_1' => 'Seize and defend Silos and Fields, and destroy Bridges',
            'level_2' => '+2 Seize and defense of structures, and spend fewer actions to seize',
            'level_3' => '+3 Seize and defense of structures, and spend fewer actions to seize',
            'about' => 'You can only seize a structure if you have more attack than it has defense. Standing on a space adds to the defense of your team\'s structures there.',
            'together' => [
                'Farmer' => 'they can plant fields in the mountains',
                'Builder' => 'they can build walls, which add 2 defense to the space',
                'Thief' => 'you can burn an opponent\'s field',
            ],
        ],
        'builder' => [
            'name' => 'Builder',
            'image' => 'house',
            'level_1' => 'Build Bridges, Mills, Roads, Silos, Watchtowers, and Traps',
            'level_2' => 'Build larger Silos, and spend fewer actions to build',
            'level_3' => 'Build larger Silos, and spend fewer actions to build',
            'about' => 'Your silos hold grain for your team. Anyone can cross your bridges, and use your mills to grind grain into flour, which takes up half the room. Mills must be beside the river.',
            'together' => [
                'Farmer' => 'you can build roads, which make it 1 action cheaper to leave the space',
                'Brute' => 'you can build walls, which add 2 defense to the space',
                'Thief' => 'you can build traps, which cost the next opponent to step there some actions',
                'Scout' => 'you can build watchtowers, which let players on the space see much farther',
            ],
        ],
        'farmer' => [
            'name' => 'Farmer',
            'image' => 'field-ripe',
            'level_1' => 'Plant Fields, and spend fewer actions to harvest',
            'level_2' => 'Plant more bountiful Fields, and spend fewer actions to plant and harvest',
            'level_3' => 'Plant more bountiful Fields, and spend fewer actions to plant and harvest',
            'about' => 'Your fields grow on grass and fertile ashland, and give your team grain once they ripen.',
            'together' => [
                'Brute' => 'you can plant fields in the mountains',
                'Builder' => 'you can plant fields in the desert, and they can build roads, which make it 1 action cheaper to leave the space',
                'Thief' => 'you can harvest an opponent\'s field',
            ],
        ],
        'scout' => [
            'name' => 'Scout',
            'image' => 'watchtower',
            'level_1' => 'Inspect up to 2 spaces away, and see recent history of your space.',
            'level_2' => 'Inspect up to 3 spaces away, and see more history of your space.',
            'level_3' => 'Spot hidden caches of grain. Inspect up to 4 spaces away, and see all history of your space.',
            'about' => 'You find out what is on the spaces around you, and what has happened on your own.',
            'together' => [
                'Thief' => 'you can hide stashes of grain that other players can\'t see',
                'Builder' => 'they can build watchtowers, which let players on the space see much farther',
            ],
        ],
        'thief' => [
            'name' => 'Thief',
            'image' => 'player-gray',
            'level_1' => 'Pickpocket opponents, and withdraw from unattended opposing silos.',
            'level_2' => 'Spend fewer actions to withdraw from unattended opposing silos.',
            'level_3' => 'Spend fewer actions to withdraw from unattended opposing silos.',
            'about' => 'You can\'t withdraw from an opponent\'s silo that is too well defended.',
            'together' => [
                'Scout' => 'you can hide stashes of grain that other players can\'t see',
                'Farmer' => 'you can harvest an opponent\'s field',
                'Brute' => 'you can burn an opponent\'s field',
                'Builder' => 'they can build traps, which cost the next opponent to step there some actions',
            ],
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
                    'about' => $skill['about'],
                    'together' => collect($skill['together'])->map(fn ($perk, $other) => [
                        'skill' => $other,
                        'perk' => $levels[$other] > 0 ? str_replace('they can', 'you can', $perk) : $perk,
                        'is_yours' => $levels[$other] > 0,
                    ])->values()->all(),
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
