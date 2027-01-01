<?php

namespace App\Modifiers\Farm;

use App\Events\Farm\PlayerAbandonedFarmTeam;
use App\Events\Farm\PlayerBootedFromFarmTeam;
use App\Events\Farm\PlayerCanceledRequestToJoinFarmTeam;
use App\Events\Farm\PlayerJoinedFarmTeam;
use App\Events\Farm\PlayerMovedInFarm;
use App\Events\Farm\PlayerPromotedToTeamLeaderInFarm;
use App\Events\Farm\PlayerRequestedToJoinFarmTeam;
use App\Events\Farm\TeamLeaderAcceptedRequestToJoinFarmTeam;
use App\Events\Farm\TeamLeaderDeclinedRequestToJoinFarmTeam;
use App\Events\TeamCreated;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Modifiers\BaseModifierClass;
use Illuminate\Support\Collection;
use Thunk\Verbs\Facades\Verbs;

class FarmTeams extends BaseModifierClass
{
    const NAME = 'Farm Teams';

    const DESCRIPTION = 'The teams for the farm game.';

    const TYPE = 'team';

    const ADJECTIVES = [
        'Adamant', 'Adroit', 'Amatory', 'Animistic', 'Antic', 'Arcadian', 'Baleful', 'Bellicose', 'Bilious', 'Boorish', 'Calamitous', 'Caustic', 'Cerulean', 'Comely', 'Concomitant', 'Contumacious', 'Corpulent', 'Crapulous', 'Defamatory', 'Didactic', 'Dilatory', 'Dowdy', 'Efficacious', 'Effulgent', 'Egregious', 'Endemic', 'Equanimous', 'Execrable', 'Fastidious', 'Feckless', 'Fecund', 'Friable', 'Fulsome', 'Garrulous', 'Guileless', 'Gustatory', 'Heuristic', 'Histrionic', 'Hubristic', 'Incendiary', 'Insidious', 'Insolent', 'Intransigent', 'Inveterate', 'Invidious', 'Irksome', 'Jejune', 'Jocular', 'Judicious', 'Lachrymose', 'Limpid', 'Loquacious', 'Luminous', 'Mannered', 'Mendacious', 'Meretricious', 'Minatory', 'Mordant', 'Munificent', 'Nefarious', 'Noxious', 'Obtuse', 'Parsimonious', 'Pendulous', 'Pernicious', 'Pervasive', 'Petulant', 'Platitudinous', 'Precipitate', 'Propitious', 'Puckish', 'Querulous', 'Quiescent', 'Rebarbative', 'Recalcitrant', 'Redolent', 'Rhadamanthine', 'Risible', 'Ruminative', 'Sagacious', 'Salubrious', 'Sartorial', 'Sclerotic', 'Serpentine', 'Spasmodic', 'Strident', 'Taciturn', 'Tenacious', 'Tremulous', 'Trenchant', 'Turbulent', 'Turgid', 'Ubiquitous', 'Uxorious', 'Verdant', 'Voluble', 'Voracious', 'Wheedling', 'Withering', 'Zealous',
    ];

    const NOUNS = [
        'Bagpipes', 'Baboons', 'Bananapeels', 'Beanbags', 'Bellybuttons', 'Boomerangs', 'Burritos', 'Cabbagepatches', 'Cantalords', 'Cantaloupes', 'Cantankerbots', 'Cheeseboards', 'Clamdiggers', 'Cobwebs', 'Corkscrews', 'Crumpets', 'Cucumbers', 'Cummerbunds', 'Cupholders', 'Dingbats', 'Dinguses', 'Doilies', 'Doorknobs', 'Dustbunnies', 'Eggplants', 'Ferrets', 'Flipflops', 'Gazebos', 'Gargoyles', 'Goblets', 'Gobstoppers', 'Goobers', 'Grackles', 'Grapefruits', 'Gumballs', 'Gumdrops', 'Haversacks', 'Hedgehogs', 'Hooligans', 'Jackalopes', 'Jellybeans', 'Koozies', 'Kumquats', 'Marionettes', 'Marmosets', 'Meatballs', 'Meatloaves', 'Monocles', 'Mopeds', 'Mousetraps', 'Muffintops', 'Mudpies', 'Nachos', 'Napkinrings', 'Pajamas', 'Pancakelords', 'Pincushions', 'Plums', 'Platypuses', 'Plungers', 'Pogoers', 'Poptarts', 'Poodles', 'Porcupines', 'Poundcakes', 'Puddleducks', 'Puffballs', 'Pumperdoodles', 'Pumpernickels', 'Pretzels', 'Shenanigans', 'Shoeboxes', 'Shoelaces', 'Slinkies', 'Skedaddlers', 'Skunks', 'Snickerdoodles', 'Snorkels', 'Spatulas', 'Sporks', 'Sprinklers', 'Suitcases', 'Taterlings', 'Thumbtacks', 'Toadstools', 'Toasters', 'Toothbrushes', 'Toothpicks', 'Trampolines', 'Turnips', 'Turntables', 'Turtlenecks', 'Typewriters', 'Wafflebirds', 'Wafflecones', 'Wafflesticks', 'Weaselsnouts', 'Weenies', 'Whirligigs', 'Wombats', 'Yoyos', 'Zucchinis',
    ];

    public static function key(): string
    {
        return 'farm_teams';
    }

    public function isInvalidForTemplate(
        array $challenges,
        array $modifiers,
        string $type,
        array $team_names
    ) {
        if (! in_array(FarmMap::key(), $modifiers)) {
            return 'Farm map modifier is required to run this modifier';
        }

        return false;
    }

    public function dataArrayForState(?Game $game = null): array
    {
        return [
            'leaders' => [
                //     'team_id' => 'player_id',
            ],
            'requests' => [
                // 'player_id' => 'team_id',
            ],
        ];
    }

    public function frontendComponent(Player $player): array
    {
        if ($player->team_id === null) {
            return $this->form()
                ->title('Create team')
                ->subtitle('You are a lone wolf. Create a team to continue.')
                ->farmTeamName(self::ADJECTIVES, self::NOUNS)
                ->build();
        }

        return $this->form()
            ->farmTeamBanner(
                name: $player->team->name,
                notices: array_values(array_filter([
                    $this->outstandingRequesters($player)->isNotEmpty() ? '✋ Players are requesting to join your team.' : null,
                    $this->rivalLeadersOnSpace($player)->isNotEmpty() ? '👑 A rival leader is on your space. You may request to join their team.' : null,
                    $this->subjectsOnSpace($player)->isNotEmpty() ? '🥾 Teammates are on your space. You may boot them from your team.' : null,
                ])),
                class_key: self::key(),
            )
            ->build();
    }

    public function frontendComponentForDedicatedPage(Player $player): array
    {
        if ($player->team_id === null) {
            return $this->form()->subtitle('You are a lone wolf. Return to the game dashboard to create a new team.')->build();
        }

        $rival_leaders = $this->rivalLeadersOnSpace($player);
        $can_be_booted = $this->subjectsOnSpace($player)->pluck('id');
        $requesters = $this->outstandingRequesters($player);
        $existing_request = $this->existingRequest($player);
        $teammates = $player->team->players->reject(fn ($p) => $p->id === $player->id);
        $leaders = collect($this->modifier->modifier_data['leaders']);
        $grain_in_possession = $this->actionsModifier()[$player->id]['grain'];

        return $this->form()
            ->title($player->team->name)
            ->when($requesters->isNotEmpty(), fn ($form) => $form->farmPeople(
                title: 'At the gate',
                property_name: 'player_id',
                notes: ['They want to join your team.'],
                people: $requesters->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'note' => 'From '.$p->team->name,
                    'image' => 'player-red',
                    'buttons' => [
                        ['action' => 'acceptRequestToJoin', 'label' => 'Accept'],
                        ['action' => 'declineRequestToJoin', 'label' => 'Decline', 'style' => 'is-plain'],
                    ],
                ]),
            ))
            ->when($existing_request !== null, fn ($form) => $form->farmPeople(
                title: 'Waiting for an answer',
                notes: ['You have requested to join '.Team::find($existing_request)->name.'.'],
                buttons: [['action' => 'cancelRequestToJoin', 'label' => 'Cancel request', 'style' => 'is-plain']],
            ))
            ->when($rival_leaders->isNotEmpty() && $existing_request === null, fn ($form) => $form->farmPeople(
                title: 'Leaders on your space',
                property_name: 'team_id',
                notes: [
                    'If a leader lets you join, you will switch teams and take the '.$grain_in_possession.' grain in your grain sack with you.',
                    $teammates->isNotEmpty()
                        ? "Grain in your current team's silos will remain with them."
                        : 'Since you are the last member of your current team, ownership of your Silos, Fields, and Roads will transfer to the new team as well.',
                ],
                people: $rival_leaders->map(fn ($p) => [
                    'id' => $p->team_id,
                    'name' => $p->team->name,
                    'note' => '👑 '.$p->name.', '.$p->team->score.' '.str('point')->plural($p->team->score),
                    'image' => 'leader-red',
                    'buttons' => [['action' => 'requestToJoin', 'label' => 'Request to join']],
                ]),
            ))
            ->farmPeople(
                title: 'Your team',
                property_name: 'teammate_id',
                notes: [$this->playerIsLeader($player) && $teammates->isNotEmpty() ? 'You can boot a teammate while they are on your space.' : null],
                people: $teammates->prepend($player)->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name.($p->id === $player->id ? ' (you)' : ''),
                    'note' => $leaders->contains($p->id) ? '👑 Leader' : null,
                    'image' => $leaders->contains($p->id) ? 'leader-blue' : 'player-blue',
                    'buttons' => $can_be_booted->contains($p->id)
                        ? [['action' => 'bootTeammate', 'label' => 'Boot', 'style' => 'is-danger', 'needs_confirmation' => true]]
                        : [],
                ]),
            )
            ->when($this->canAbandonTeam($player), fn ($form) => $form->farmPeople(
                title: 'Strike out on your own',
                notes: ['You can abandon your team and start a new one. If you do, you will take the '.$grain_in_possession.' grain in your grain sack with you.'],
                buttons: [['action' => 'abandonTeam', 'label' => 'Abandon team', 'style' => 'is-danger', 'needs_confirmation' => true]],
            ))
            ->build();
    }

    // data helpers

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

    public function playerSpace(Player $player): ?array
    {
        return collect($this->farmMap()->modifier_data)
            ->filter(fn ($data) => in_array($player->id, $data['player_ids']))->first();
    }

    public function playersOnSpace(Player $player): Collection
    {
        $player_space = $this->playerSpace($player);

        if ($player_space === null) {
            return collect();
        }

        return collect($player_space['player_ids'])
            ->map(fn ($player_id) => Player::find($player_id));
    }

    public function rivalLeadersOnSpace(Player $player): Collection
    {
        return $this->playersOnSpace($player)
            ->filter(fn ($p) => collect($this->modifier->modifier_data['leaders'])->contains($p->id)
                && $p->team_id !== $player->team_id
                && $this->modifier->game->currentChallenge->handler()->canJoinTeam($player->id, $p->team_id)
            );
    }

    public function playerIsLeader(Player $player): bool
    {
        return collect($this->modifier->modifier_data['leaders'])->contains($player->id);
    }

    public function subjectsOnSpace(Player $player): Collection
    {
        if (! $this->playerIsLeader($player)) {
            return collect();
        }

        return $this->playersOnSpace($player)
            ->filter(fn ($p) => $p->team_id === $player->team_id
                && $p->id !== $player->id
            );
    }

    public function outstandingRequesters(Player $player): Collection
    {
        if (! $this->playerIsLeader($player)) {
            return collect();
        }

        return collect($this->modifier->modifier_data['requests'])
            ->filter(fn ($team_id, $player_id) => $team_id === $player->team_id)
            ->map(fn ($team_id, $player_id) => Player::find($player_id));
    }

    public function existingRequest(Player $player)
    {
        return collect($this->modifier->modifier_data['requests'])
            ->filter(fn ($team_id, $player_id) => $player_id === $player->id)
            ->first();
    }

    public function actionsModifier()
    {
        if ($this->modifier) {
            return $this->modifier->game->modifiers->firstWhere('class_key', FarmActions::key())->modifier_data;
        }

        if ($this->modifier_state) {
            return $this->modifier_state->game()->modifiers()->filter(fn ($modifier) => $modifier->class_key === FarmActions::key())->first()->modifier_data;
        }

        return [];
    }

    public function canAbandonTeam(Player $player): bool
    {
        $leaders = collect($this->modifier->modifier_data['leaders'])->values();

        return ! $leaders->contains($player->id) && $player->team->players->count() > 1;
    }

    public function abandonTeam(Player $player, array $params)
    {
        PlayerAbandonedFarmTeam::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            team_id: $player->team_id,
            grain_in_possession: $this->actionsModifier()[$player->id]['grain'],
        );

        Verbs::commit();

        return redirect()->route('game-dashboard', ['game' => $player->game]);
    }

    // actions

    public function createTeam(Player $player, array $params)
    {
        // if it is not a two word phrase, throw an exception
        if (str_word_count($params['adjective'].' '.$params['noun']) !== 2) {
            throw new \Exception('Team name must be a two word phrase.');
        }

        $existing_team_names = $player->game->teams->pluck('name');

        if ($existing_team_names->contains($params['adjective'].' '.$params['noun'])) {
            throw new \Exception('A team already exists with that name. Try a different combination.');
        }

        $team_id = TeamCreated::fire(
            game_id: $player->game_id,
            name: $params['adjective'].' '.$params['noun'],
        )->team_id;

        PlayerPromotedToTeamLeaderInFarm::fire(
            player_id: $player->id,
            team_id: $team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
        );

        $grain = isset($this->actionsModifier()[$player->id]['grain'])
            ? $this->actionsModifier()[$player->id]['grain']
            : 0;

        PlayerJoinedFarmTeam::fire(
            player_id: $player->id,
            team_id: $team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            player_grain: $grain,
        );

        if (! $this->playerSpace($player)) {
            $map_modifier = $this->farmMap();

            $town_space = collect($map_modifier->modifier_data)
                ->filter(fn ($space) => $space['type'] === 'town')
                ->random();

            PlayerMovedInFarm::fire(
                game_id: $player->game_id,
                modifier_id: $map_modifier->id,
                player_id: $player->id,
                origin_space: null,
                destination_space: $town_space,
            );
        }

        Verbs::commit();

        return redirect()->route('game-dashboard', ['game' => $player->game]);
    }

    public function seeTeams(Player $player, array $params)
    {
        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function requestToJoin(Player $player, array $params)
    {
        PlayerRequestedToJoinFarmTeam::fire(
            player_id: $player->id,
            team_id: (int) $params['team_id'],
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function cancelRequestToJoin(Player $player, array $params)
    {
        PlayerCanceledRequestToJoinFarmTeam::fire(
            player_id: $player->id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function declineRequestToJoin(Player $player, array $params)
    {
        TeamLeaderDeclinedRequestToJoinFarmTeam::fire(
            player_id: $player->id,
            team_id: $player->team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            requester_id: (int) $params['player_id'],
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function acceptRequestToJoin(Player $player, array $params)
    {
        $requester = Player::find((int) $params['player_id']);
        $previous_team_id = $requester->team_id;
        $requester_grain = $this->actionsModifier()[$requester->id]['grain'];
        $requester_team = $requester->team;
        $player_is_last_on_team = $requester_team->players->count() === 1;

        TeamLeaderAcceptedRequestToJoinFarmTeam::fire(
            player_id: $player->id,
            team_id: $player->team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            requester_id: (int) $params['player_id'],
        );

        PlayerJoinedFarmTeam::fire(
            player_id: $requester->id,
            previous_team_id: $previous_team_id,
            team_id: $player->team_id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            requester_previous_team_id: $requester_team->id,
            player_is_last_on_team: $player_is_last_on_team,
            player_grain: $requester_grain,
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }

    public function bootTeammate(Player $player, array $params)
    {
        $teammate = Player::find((int) $params['teammate_id']);

        PlayerBootedFromFarmTeam::fire(
            player_id: $teammate->id,
            game_id: $player->game_id,
            modifier_id: $this->modifier->id,
            team_id: $player->team_id,
            grain_in_possession: $this->actionsModifier()[$teammate->id]['grain'],
            booter_player_id: $player->id,
        );

        Verbs::commit();

        return redirect()->route('games.mods', [
            'game' => $player->game,
            'modifier' => $this->modifier,
        ]);
    }
}
