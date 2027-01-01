<?php

use App\Challenges\IndividualFiller;
use App\Events\GameModeArchived;
use App\Livewire\GameComponentListPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Thunk\Verbs\Facades\Verbs;

uses(RefreshDatabase::class);

beforeEach(function () {
    Verbs::commitImmediately();

    $this->mockGameTemplate(
        challenges: [['challenge_keys' => [IndividualFiller::key()], 'duration' => 10]],
        type: 'individual',
        name: 'Potato Night',
    );

    $this->actingAs(User::factory()->create());

    // Templates stay in the database when their challenges are deleted from the code
    $this->deleteChallengeFromCode = fn () => $this->game_template->update([
        'challenges' => [['challenge_keys' => ['morning_routine_round'], 'duration' => 10]],
    ]);
});

it('lists templates with their challenges', function () {
    Livewire::test(GameComponentListPage::class)
        ->assertOk()
        ->assertSee('Potato Night')
        ->assertDontSee('(deleted)');
});

it('hides templates of archived game modes, whose challenges may be deleted', function () {
    ($this->deleteChallengeFromCode)();
    GameModeArchived::fire(game_mode_id: $this->game_mode->id);

    $this->get(route('game-components.index'))
        ->assertOk()
        ->assertDontSee('Potato Night');
});

it('still loads when a live template uses a deleted challenge', function () {
    ($this->deleteChallengeFromCode)();

    Livewire::test(GameComponentListPage::class)
        ->assertOk()
        ->assertSee('Potato Night')
        ->assertSee('morning_routine_round (deleted)');
});
