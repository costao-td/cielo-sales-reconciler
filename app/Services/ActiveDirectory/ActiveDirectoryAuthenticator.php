<?php

namespace App\Services\ActiveDirectory;

use App\Enums\Role;
use LDAP\Connection;
use LDAP\Result;
use SensitiveParameter;

/**
 * Login no Active Directory (R-60), no mesmo fluxo do TD Academy: conecta → StartTLS →
 * bind com o UPN (usuario@dominio) e a senha da própria pessoa → busca pelo sAMAccountName
 * → perfil pelos grupos (R-61, R-61a). Sem conta de serviço.
 */
class ActiveDirectoryAuthenticator
{
    public function authenticate(string $username, #[SensitiveParameter] string $password): ActiveDirectoryUser
    {
        $username = self::normalizeUsername($username);

        // Senha vazia nunca chega ao AD: um bind sem senha é anônimo e "passaria".
        if ($username === '' || $password === '') {
            throw ActiveDirectoryAuthException::invalidCredentials();
        }

        if (! extension_loaded('ldap')) {
            throw ActiveDirectoryAuthException::extensionMissing();
        }

        $url = (string) config('ldap.url');
        $baseDn = (string) config('ldap.base_dn');
        $domain = (string) config('ldap.domain');
        $timeout = max(1, (int) config('ldap.timeout', 5));
        /** @var array<string, list<string>> $groups */
        $groups = config('ldap.groups', []);

        // Sem configuração, ninguém entra (R-64).
        if ($url === '' || $baseDn === '' || $domain === '' || array_merge(...array_values($groups)) === []) {
            throw ActiveDirectoryAuthException::misconfigured();
        }

        $connection = @ldap_connect($url);

        if ($connection === false) {
            throw ActiveDirectoryAuthException::connectionFailed('ldap_connect retornou false.');
        }

        try {
            ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
            ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $timeout);
            ldap_set_option($connection, LDAP_OPT_TIMELIMIT, $timeout);

            // Criptografa a conexão antes de mandar a senha (ver config/ldap.php).
            if (config('ldap.start_tls') && ! @ldap_start_tls($connection)) {
                throw ActiveDirectoryAuthException::connectionFailed('StartTLS falhou: '.ldap_error($connection));
            }

            if (! $this->bind($connection, $username.'@'.$domain, $password)) {
                throw ActiveDirectoryAuthException::invalidCredentials();
            }

            $entry = $this->searchUserEntry($connection, $baseDn, $username, $timeout);

            return new ActiveDirectoryUser(
                username: $username,
                name: $this->firstAttribute($entry, 'cn') ?? $username,
                email: $this->firstAttribute($entry, 'mail') ?? $username.'@'.$domain,
                role: self::roleFor($this->extractGroups($entry), $groups),
            );
        } finally {
            @ldap_unbind($connection);
        }
    }

    /**
     * Perfil pelo grupo do AD (R-61). Admin vale mais que os turnos, e os turnos valem mais
     * que o somente leitura. Quem está em Faturamento e Recepção ao mesmo tempo é barrado,
     * mesmo sendo Admin, porque é erro de cadastro no AD (R-61a).
     *
     * @param  list<string>  $memberOf  DNs do atributo memberOf (só grupos diretos)
     * @param  array<string, list<string>>  $groups  CN dos grupos por perfil (config/ldap.php)
     */
    public static function roleFor(array $memberOf, array $groups): Role
    {
        $in = fn (string $role): bool => self::belongsToAnyGroup($memberOf, $groups[$role] ?? []);

        if ($in('faturamento') && $in('recepcao')) {
            throw ActiveDirectoryAuthException::bothShifts();
        }

        return match (true) {
            $in('admin') => Role::Admin,
            $in('faturamento') => Role::Faturamento,
            $in('recepcao') => Role::Recepcao,
            $in('user') => Role::User,
            default => throw ActiveDirectoryAuthException::noGroup(),
        };
    }

    /** "joao@costao.com.br" e "COSTAO\joao" viram "joao". */
    public static function normalizeUsername(string $username): string
    {
        $username = trim($username);

        if (str_contains($username, '@')) {
            $username = explode('@', $username, 2)[0];
        }

        if (str_contains($username, '\\')) {
            $parts = explode('\\', $username);
            $username = end($parts);
        }

        return trim($username);
    }

    /** O login é escapado: "*", "(" e ")" digitados não mudam a busca (injeção LDAP). */
    public static function buildUserFilter(string $username): string
    {
        return sprintf(
            '(&(objectCategory=person)(objectClass=user)(sAMAccountName=%s))',
            ldap_escape($username, '', LDAP_ESCAPE_FILTER),
        );
    }

    protected function bind(Connection $connection, string $upn, #[SensitiveParameter] string $password): bool
    {
        return @ldap_bind($connection, $upn, $password);
    }

    /** @return array<string, mixed> entrada no formato de ldap_get_entries() */
    protected function searchUserEntry(Connection $connection, string $baseDn, string $username, int $timeout): array
    {
        $search = @ldap_search(
            $connection,
            $baseDn,
            self::buildUserFilter($username),
            ['cn', 'mail', 'memberOf'],
            timelimit: $timeout,
        );

        if (! $search instanceof Result) {
            throw ActiveDirectoryAuthException::connectionFailed(ldap_error($connection));
        }

        $entries = ldap_get_entries($connection, $search);
        $entry = is_array($entries) && ($entries['count'] ?? 0) === 1 ? $entries[0] : null;

        if (! is_array($entry)) {
            throw ActiveDirectoryAuthException::userNotFound();
        }

        /** @var array<string, mixed> $entry */
        return $entry;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<string>
     */
    private function extractGroups(array $entry): array
    {
        $memberOf = $entry['memberof'] ?? [];

        if (! is_array($memberOf)) {
            return [];
        }

        $groups = [];
        for ($i = 0; $i < (int) ($memberOf['count'] ?? 0); $i++) {
            if (isset($memberOf[$i]) && is_string($memberOf[$i])) {
                $groups[] = $memberOf[$i];
            }
        }

        return $groups;
    }

    /**
     * @param  list<string>  $memberOf
     * @param  list<string>  $groupCns
     */
    private static function belongsToAnyGroup(array $memberOf, array $groupCns): bool
    {
        foreach ($groupCns as $cn) {
            // Compara o começo do DN ("CN=SCC_ADMIN,..."): outro grupo com o nome no meio não conta.
            $needle = strtolower('CN='.trim($cn).',');

            foreach ($memberOf as $dn) {
                if (str_starts_with(strtolower(ltrim($dn).','), $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $entry */
    private function firstAttribute(array $entry, string $attribute): ?string
    {
        $value = $entry[strtolower($attribute)][0] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
