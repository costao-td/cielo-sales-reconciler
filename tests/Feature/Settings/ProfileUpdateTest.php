<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('profile page is displayed', function () {
    $user = User::factory()->role(Role::Recepcao)->create(['username' => 'bruno.lima']);

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/profile')
            ->where('auth.user.username', 'bruno.lima')
            ->where('auth.user.role', 'recepcao'));
});

test('R-62a name and email come from the AD and cannot be changed here', function () {
    $user = User::factory()->create(['name' => 'Ana Souza']);

    $this->actingAs($user)
        ->patch('/settings/profile', [
            'name' => 'Outra Pessoa',
            'email' => 'outra@example.com',
        ])
        ->assertStatus(405);

    expect($user->refresh()->name)->toBe('Ana Souza');
});

test('users cannot delete their own account', function () {
    $user = User::factory()->create();

    $this
        ->actingAs($user)
        ->delete('/settings/profile', [
            'password' => 'password',
        ])
        ->assertStatus(405);

    expect($user->fresh())->not->toBeNull();
});
