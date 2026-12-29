<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\ActiveDirectory\ActiveDirectoryAuthenticator;
use App\Services\ActiveDirectory\ActiveDirectoryAuthException;
use App\Services\ActiveDirectory\ActiveDirectoryUser;
use Illuminate\Support\Facades\Auth;
use Mockery\MockInterface;

/** Troca o AD por um falso: authenticate() devolve a pessoa ou lança a recusa, $times vezes. */
function fakeActiveDirectory(ActiveDirectoryUser|ActiveDirectoryAuthException $result, int $times = 1): void
{
    test()->mock(ActiveDirectoryAuthenticator::class, function (MockInterface $mock) use ($result, $times) {
        $expectation = $mock->shouldReceive('authenticate')->times($times);

        $result instanceof ActiveDirectoryAuthException
            ? $expectation->andThrow($result)
            : $expectation->andReturn($result);
    });
}

function anaFromAd(Role $role = Role::Faturamento): ActiveDirectoryUser
{
    return new ActiveDirectoryUser('ana.souza', 'Ana Souza', 'ana.souza@costao.com.br', $role);
}

it('a tela de login abre', function () {
    $this->get(route('login'))->assertOk();
});

it('R-60 entra com o usuário do AD e grava nome, e-mail e perfil', function () {
    $this->mock(ActiveDirectoryAuthenticator::class, function (MockInterface $mock) {
        // O Fortify passa o login em minúsculas.
        $mock->shouldReceive('authenticate')->once()->with('ana.souza', 'senha-do-ad')->andReturn(anaFromAd());
    });

    $this->post(route('login.store'), ['username' => 'Ana.Souza', 'password' => 'senha-do-ad'])
        ->assertRedirect(route('today', absolute: false));

    $this->assertAuthenticated();
    $user = User::query()->sole();
    expect($user->username)->toBe('ana.souza')
        ->and($user->name)->toBe('Ana Souza')
        ->and($user->email)->toBe('ana.souza@costao.com.br')
        ->and($user->role)->toBe(Role::Faturamento);
});

it('R-62a a cada login, nome, e-mail e perfil voltam a vir do AD', function () {
    $ana = User::factory()->role(Role::User)->create([
        'username' => 'ana.souza', 'name' => 'Nome antigo', 'email' => 'antigo@costao.com.br',
    ]);
    fakeActiveDirectory(anaFromAd(Role::Recepcao));

    $this->post(route('login.store'), ['username' => 'ana.souza', 'password' => 'senha-do-ad']);

    $ana->refresh();
    expect($ana->name)->toBe('Ana Souza')
        ->and($ana->email)->toBe('ana.souza@costao.com.br')
        ->and($ana->role)->toBe(Role::Recepcao)
        ->and(User::query()->count())->toBe(1);
});

it('R-60 a senha local não serve para entrar: quem decide é o AD', function () {
    User::factory()->create(['username' => 'ana.souza']);
    fakeActiveDirectory(ActiveDirectoryAuthException::invalidCredentials());

    $this->post(route('login.store'), ['username' => 'ana.souza', 'password' => 'password'])
        ->assertSessionHasErrors(['username' => 'Usuário ou senha do AD inválidos.']);

    $this->assertGuest();
});

it('cada recusa do AD mostra uma mensagem sem detalhes do servidor', function (ActiveDirectoryAuthException $refusal, string $message) {
    fakeActiveDirectory($refusal);

    $this->post(route('login.store'), ['username' => 'ana.souza', 'password' => 'senha'])
        ->assertSessionHasErrors(['username' => $message]);

    $this->assertGuest();
})->with([
    'R-61 sem grupo' => [
        ActiveDirectoryAuthException::noGroup(),
        'Seu usuário do AD não tem acesso à Conferência Cielo. Peça à TI para incluir você no grupo do seu setor.',
    ],
    'R-61a nos dois turnos' => [
        ActiveDirectoryAuthException::bothShifts(),
        'Seu usuário está nos grupos de Faturamento e de Recepção ao mesmo tempo. Procure a TI para corrigir o cadastro no AD.',
    ],
    'AD fora do ar' => [
        ActiveDirectoryAuthException::connectionFailed('timeout'),
        'Não foi possível alcançar o Active Directory. Verifique a VPN/rede.',
    ],
    'R-64 sem configuração' => [
        ActiveDirectoryAuthException::misconfigured(),
        'Login corporativo indisponível. Contate a TI.',
    ],
]);

it('estação compartilhada: o login não cria o cookie de "lembrar de mim"', function () {
    fakeActiveDirectory(anaFromAd());

    $this->post(route('login.store'), ['username' => 'ana.souza', 'password' => 'senha-do-ad', 'remember' => 'on'])
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());

    $this->assertAuthenticated();
    expect(User::query()->sole()->remember_token)->toBeNull();
});

it('R-63 as variações do mesmo login contam juntas no limite de tentativas', function () {
    fakeActiveDirectory(ActiveDirectoryAuthException::invalidCredentials(), times: 5);

    foreach (['ana.souza', 'ANA.SOUZA', 'ana.souza@costao.com.br', 'COSTAO\\ana.souza', '  ana.souza  '] as $variant) {
        $this->post(route('login.store'), ['username' => $variant, 'password' => 'errada'])
            ->assertSessionHasErrors('username');
    }

    // A sexta tentativa é barrada antes de chegar ao AD.
    $this->post(route('login.store'), ['username' => 'ana.souza', 'password' => 'errada'])
        ->assertTooManyRequests();
});

it('R-63 limita as tentativas do mesmo IP, mesmo com usuários diferentes', function () {
    fakeActiveDirectory(ActiveDirectoryAuthException::invalidCredentials(), times: 20);

    for ($i = 1; $i <= 20; $i++) {
        $this->post(route('login.store'), ['username' => "usuario{$i}", 'password' => 'errada'])
            ->assertSessionHasErrors('username');
    }

    $this->post(route('login.store'), ['username' => 'usuario21', 'password' => 'errada'])
        ->assertTooManyRequests();
});

it('sair encerra a sessão', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});

it('R-60 não existem cadastro, senha local, verificação de e-mail, dois fatores nem passkeys', function (string $method, string $uri) {
    $this->actingAs(User::factory()->create())
        ->call($method, $uri)
        ->assertNotFound();
})->with([
    ['GET', '/register'],
    ['POST', '/register'],
    ['GET', '/forgot-password'],
    ['POST', '/forgot-password'],
    ['POST', '/reset-password'],
    ['GET', '/email/verify'],
    ['GET', '/two-factor-challenge'],
    ['POST', '/user/two-factor-authentication'],
    ['GET', '/passkeys/login/options'],
    ['GET', '/settings/security'],
    ['PUT', '/settings/password'],
    ['GET', '/.well-known/passkey-endpoints'],
]);
