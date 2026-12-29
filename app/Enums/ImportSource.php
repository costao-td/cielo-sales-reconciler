<?php

namespace App\Enums;

/**
 * De onde veio um lote de vendas.
 */
enum ImportSource: string
{
    /** Planilha enviada por uma pessoa na tela. */
    case Planilha = 'planilha';

    /** Busca automática numa integração (ex.: API da Cielo), sem pessoa logada. */
    case Api = 'api';
}
