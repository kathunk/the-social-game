<?php

use App\Livewire\Home;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('redirects logged in users from the old marketing page to the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->get('/marketing-page')
        ->assertOk()
        ->assertSeeLivewire(Home::class);
});

it('redirects guests from the old marketing page to the dashboard', function () {
    $this->get('/marketing-page')
        ->assertRedirect('/dashboard');
});
