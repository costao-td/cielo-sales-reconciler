<?php

namespace App\Enums;

/**
 * Perfil de acesso. Virá do grupo do AD (R-61); até lá fica gravado no usuário.
 */
enum Role: string
{
    case Faturamento = 'faturamento';
    case Recepcao = 'recepcao';
    case Admin = 'admin';
    case User = 'user'; // somente leitura (R-33)

    /** Turno gravado quando a pessoa marca uma venda. User não marca: null. */
    public function shift(): ?Shift
    {
        return match ($this) {
            self::Faturamento => Shift::Faturamento,
            self::Recepcao => Shift::Recepcao,
            self::Admin => Shift::Admin,
            self::User => null,
        };
    }

    public function canWrite(): bool
    {
        return $this->shift() !== null;
    }
}
