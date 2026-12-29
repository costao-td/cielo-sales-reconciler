<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\ActiveDirectory\ActiveDirectoryUser;
use App\Services\ActiveDirectory\ActiveDirectoryUserProvisioner;
use Illuminate\Support\Facades\Hash;

it('R-62a no primeiro login cria a pessoa com uma senha local aleatória, que não serve para entrar', function () {
    $user = app(ActiveDirectoryUserProvisioner::class)->sync(
        new ActiveDirectoryUser('ana.souza', 'Ana Souza', 'ana.souza@costao.com.br', Role::Faturamento),
    );

    expect($user->username)->toBe('ana.souza')
        ->and($user->role)->toBe(Role::Faturamento)
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and(Hash::check('', $user->password))->toBeFalse();
});

it('acha a pessoa pelo login sem diferenciar maiúsculas, e pelo e-mail quando ainda não tinha login', function () {
    $porLogin = User::factory()->create(['username' => 'Ana.Souza']);
    $porEmail = User::factory()->create(['username' => null, 'email' => 'bruno.lima@costao.com.br']);
    $provisioner = app(ActiveDirectoryUserProvisioner::class);

    $ana = $provisioner->sync(new ActiveDirectoryUser('ana.souza', 'Ana Souza', 'ana.souza@costao.com.br', Role::Admin));
    $bruno = $provisioner->sync(new ActiveDirectoryUser('bruno.lima', 'Bruno Lima', 'bruno.lima@costao.com.br', Role::User));

    expect($ana->id)->toBe($porLogin->id)
        ->and($bruno->id)->toBe($porEmail->id)
        ->and($bruno->username)->toBe('bruno.lima')
        ->and(User::query()->count())->toBe(2);
});
