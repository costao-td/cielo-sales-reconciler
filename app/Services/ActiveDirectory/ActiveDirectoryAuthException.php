<?php

namespace App\Services\ActiveDirectory;

use RuntimeException;

/**
 * Login recusado ou impossível. A mensagem técnica vai para o log; a tela recebe só
 * publicMessage(), sem detalhes do servidor.
 */
final class ActiveDirectoryAuthException extends RuntimeException
{
    public const REASON_MISCONFIGURED = 'misconfigured';

    public const REASON_EXTENSION_MISSING = 'extension_missing';

    public const REASON_CONNECTION_FAILED = 'connection_failed';

    public const REASON_INVALID_CREDENTIALS = 'invalid_credentials';

    public const REASON_USER_NOT_FOUND = 'user_not_found';

    public const REASON_NO_GROUP = 'no_group';

    public const REASON_BOTH_SHIFTS = 'both_shifts';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function misconfigured(): self
    {
        return new self('Configuração do AD incompleta (LDAP_URL, LDAP_BASE_DN, LDAP_DOMAIN ou grupos).', self::REASON_MISCONFIGURED);
    }

    public static function extensionMissing(): self
    {
        return new self('A extensão ldap do PHP não está carregada.', self::REASON_EXTENSION_MISSING);
    }

    public static function connectionFailed(string $detail): self
    {
        return new self('Falha ao conectar no AD: '.$detail, self::REASON_CONNECTION_FAILED);
    }

    public static function invalidCredentials(): self
    {
        return new self('Usuário ou senha do AD inválidos.', self::REASON_INVALID_CREDENTIALS);
    }

    public static function userNotFound(): self
    {
        return new self('Usuário não encontrado no AD.', self::REASON_USER_NOT_FOUND);
    }

    /** R-61 */
    public static function noGroup(): self
    {
        return new self('Usuário do AD sem nenhum grupo da Conferência Cielo.', self::REASON_NO_GROUP);
    }

    /** R-61a */
    public static function bothShifts(): self
    {
        return new self('Usuário do AD nos grupos de Faturamento e Recepção ao mesmo tempo.', self::REASON_BOTH_SHIFTS);
    }

    public function publicMessage(): string
    {
        return match ($this->reason) {
            self::REASON_NO_GROUP => 'Seu usuário do AD não tem acesso à Conferência Cielo. Peça à TI para incluir você no grupo do seu setor.',
            self::REASON_BOTH_SHIFTS => 'Seu usuário está nos grupos de Faturamento e de Recepção ao mesmo tempo. Procure a TI para corrigir o cadastro no AD.',
            self::REASON_MISCONFIGURED, self::REASON_EXTENSION_MISSING => 'Login corporativo indisponível. Contate a TI.',
            self::REASON_CONNECTION_FAILED => 'Não foi possível alcançar o Active Directory. Verifique a VPN/rede.',
            default => 'Usuário ou senha do AD inválidos.',
        };
    }
}
