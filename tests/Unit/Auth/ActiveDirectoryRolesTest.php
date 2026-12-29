<?php

use App\Enums\Role;
use App\Services\ActiveDirectory\ActiveDirectoryAuthenticator;
use App\Services\ActiveDirectory\ActiveDirectoryAuthException;

/** @return array<string, list<string>> grupos com os nomes padrão de config/ldap.php */
function cieloGroups(): array
{
    return [
        'admin' => ['SCC_ADMIN'],
        'faturamento' => ['SCC_FATURAMENTO'],
        'recepcao' => ['SCC_RECEPCAO'],
        'user' => ['SCC_USERS'],
    ];
}

/** @return list<string> DNs como vêm no atributo memberOf */
function memberOf(string ...$cns): array
{
    return array_map(fn (string $cn) => "CN={$cn},OU=Grupos,DC=costao,DC=com,DC=br", array_values($cns));
}

it('R-61 o perfil vem do grupo do AD', function (array $groups, Role $role) {
    expect(ActiveDirectoryAuthenticator::roleFor($groups, cieloGroups()))->toBe($role);
})->with([
    'Faturamento' => [memberOf('SCC_FATURAMENTO'), Role::Faturamento],
    'Recepção' => [memberOf('SCC_RECEPCAO'), Role::Recepcao],
    'Admin' => [memberOf('SCC_ADMIN'), Role::Admin],
    'somente leitura' => [memberOf('SCC_USERS'), Role::User],
    'Admin vale mais que o turno' => [memberOf('SCC_RECEPCAO', 'SCC_ADMIN'), Role::Admin],
    'turno vale mais que somente leitura' => [memberOf('SCC_USERS', 'SCC_FATURAMENTO'), Role::Faturamento],
    'maiúsculas não importam' => [['cn=scc_recepcao,OU=Grupos,DC=costao,DC=com,DC=br'], Role::Recepcao],
]);

it('R-61 quem não está em nenhum grupo do Cielo não entra', function (array $groups) {
    expect(fn () => ActiveDirectoryAuthenticator::roleFor($groups, cieloGroups()))
        ->toThrow(ActiveDirectoryAuthException::class, 'sem nenhum grupo');
})->with([
    'sem grupos' => [[]],
    'outro grupo' => [memberOf('Comercial')],
    'nome parecido não conta' => [memberOf('SCC_ADMIN_ANTIGO')],
    'nome só num nível acima do grupo' => [['CN=Fulano,CN=SCC_ADMIN,DC=costao,DC=com,DC=br']],
]);

it('R-61a quem está em Faturamento e Recepção ao mesmo tempo é barrado, mesmo sendo Admin', function () {
    expect(fn () => ActiveDirectoryAuthenticator::roleFor(memberOf('SCC_FATURAMENTO', 'SCC_RECEPCAO', 'SCC_ADMIN'), cieloGroups()))
        ->toThrow(ActiveDirectoryAuthException::class, 'Faturamento e Recepção ao mesmo tempo');
});

it('aceita o login como usuario, usuario@dominio ou DOMINIO\usuario', function (string $typed) {
    expect(ActiveDirectoryAuthenticator::normalizeUsername($typed))->toBe('ana.souza');
})->with(['ana.souza', 'ana.souza@costao.com.br', 'COSTAO\\ana.souza', '  ana.souza  ']);

it('escapa o login na busca do AD, sem injeção LDAP', function () {
    expect(ActiveDirectoryAuthenticator::buildUserFilter('ana*)(cn=*'))
        ->toBe('(&(objectCategory=person)(objectClass=user)(sAMAccountName=ana\2a\29\28cn=\2a))');
})->skip(! extension_loaded('ldap'), 'A extensão ldap do PHP não está carregada.');
