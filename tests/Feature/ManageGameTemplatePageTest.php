<?php

use App\Challenges\IndividualFiller;
use App\Livewire\ManageGameTemplatePage;
use App\Models\GameTemplate;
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
    );

    $this->actingAs(User::factory()->create());

    $this->templatePage = fn () => Livewire::test(ManageGameTemplatePage::class, [
        'game_mode' => $this->game_mode,
        'game_template' => $this->game_template->fresh(),
    ]);
});

it('opens a template whose challenge was deleted from the code, so it can be archived', function () {
    $this->game_template->update([
        'challenges' => [['challenge_keys' => ['morning_routine_round'], 'duration' => 10]],
    ]);

    ($this->templatePage)()
        ->assertOk()
        ->assertSee('morning_routine_round (deleted)')
        ->call('archiveTemplate')
        ->assertRedirect(route('game-modes.index'));

    expect(GameTemplate::find($this->game_template->id))->toBeNull();
});

it('opens a template whose modifier was deleted from the code', function () {
    $this->game_template->update(['modifiers' => ['deleted_modifier']]);

    ($this->templatePage)()
        ->assertOk()
        ->assertSee('deleted_modifier (deleted)');
});
