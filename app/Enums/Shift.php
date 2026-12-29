<?php

namespace App\Enums;

/**
 * Turno gravado quando alguém marca uma venda como lançada (R-31, R-34, R-35).
 */
enum Shift: string
{
    case Faturamento = 'Faturamento';
    case Recepcao = 'Recepção';
    case Admin = 'Admin';
}
