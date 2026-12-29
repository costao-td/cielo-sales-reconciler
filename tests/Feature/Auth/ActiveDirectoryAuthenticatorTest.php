<?php

use App\Enums\Role;
use App\Services\ActiveDirectory\ActiveDirectoryAuthenticator;
use App\Services\ActiveDirectory\ActiveDirectoryAuthException;
use LDAP\Connection;

/**
 * AD de mentira: o bind e a busca são trocados, então nada sai pela rede. $entry segue o
 * formato do ldap_get_entries().
 *
 * @param  array<string, mixed>  $entry
 */
function fakeAdServer(array $entry = [], bool $passwordOk = true): ActiveDirectoryAuthenticator
{
    return new class($entry, $passwordOk) extends ActiveDirectoryAuthenticator
    {
        public ?string $boundAs = null;

        /** @param  array<string, mixed>  $entry */
        public function __construct(private readonly array $entry, private readonly bool $passwordOk) {}

        protected function bind(Connection $connection, string $upn, #[SensitiveParameter] string $password): bool
        {
            $this->boundAs = $upn;

            return $this->passwordOk;
        }

        protected function searchUserEntry(Connection $connection, string $baseDn, string $username, int $timeout): array
        {
            return $this->entry;
        }
    };
}

beforeEach(function () {
    if (! extension_loaded('ldap')) {
        $this->markTestSkipped('A extensão ldap do PHP não está carregada.');
    }

    config([
        'ldap.url' => 'ldap://127.0.0.1:1', // nunca é contatado
        'ldap.base_dn' => 'DC=costao,DC=com,DC=br',
        'ldap.domain' => 'costao.com.br',
        'ldap.start_tls' => false,
        'ldap.timeout' => 1,
        'ldap.groups' => [
            'admin' => ['SCC_ADMIN'],
            'faturamento' => ['SCC_FATURAMENTO'],
            'recepcao' => ['SCC_RECEPCAO'],
            'user' => ['SCC_USERS'],
        ],
    ]);
});

it('R-60 faz o bind com usuario@dominio e lê nome, e-mail e perfil do AD', function () {
    $ad = fakeAdServer([
        'cn' => ['count' => 1, 'Ana Souza'],
        'mail' => ['count' => 1, 'ana.souza@costao.com.br'],
        'memberof' => ['count' => 1, 'CN=SCC_RECEPCAO,OU=Grupos,DC=costao,DC=com,DC=br'],
    ]);

    $user = $ad->authenticate('COSTAO\\ana.souza', 'senha');

    expect($ad->boundAs)->toBe('ana.souza@costao.com.br')
        ->and($user->username)->toBe('ana.souza')
        ->and($user->name)->toBe('Ana Souza')
        ->and($user->email)->toBe('ana.souza@costao.com.br')
        ->and($user->role)->toBe(Role::Recepcao);
});

it('sem e-mail no AD, usa usuario@dominio', function () {
    $user = fakeAdServer([
        'cn' => ['count' => 1, 'Bruno Lima'],
        'memberof' => ['count' => 1, 'CN=SCC_USERS,OU=Grupos,DC=costao,DC=com,DC=br'],
    ])->authenticate('bruno.lima', 'senha');

    expect($user->email)->toBe('bruno.lima@costao.com.br')
        ->and($user->role)->toBe(Role::User);
});

it('R-60 senha vazia nem chega ao AD: um bind sem senha seria anônimo', function () {
    $ad = fakeAdServer();

    expect(fn () => $ad->authenticate('ana.souza', ''))
        ->toThrow(ActiveDirectoryAuthException::class, 'Usuário ou senha do AD inválidos.')
        ->and($ad->boundAs)->toBeNull();
});

it('R-60 senha recusada pelo AD não entra', function () {
    expect(fn () => fakeAdServer(passwordOk: false)->authenticate('ana.souza', 'errada'))
        ->toThrow(ActiveDirectoryAuthException::class, 'Usuário ou senha do AD inválidos.');
});

it('R-61 conta do AD fora dos grupos do Cielo não entra', function () {
    expect(fn () => fakeAdServer([
        'memberof' => ['count' => 1, 'CN=Comercial,OU=Grupos,DC=costao,DC=com,DC=br'],
    ])->authenticate('visitante', 'senha'))
        ->toThrow(ActiveDirectoryAuthException::class, 'sem nenhum grupo');
});

it('R-64 sem a configuração do AD, ninguém entra', function () {
    config(['ldap.url' => null]);

    expect(fn () => fakeAdServer()->authenticate('ana.souza', 'senha'))
        ->toThrow(ActiveDirectoryAuthException::class, 'Configuração do AD incompleta');
});
