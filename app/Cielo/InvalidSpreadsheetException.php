<?php

namespace App\Cielo;

use RuntimeException;

/**
 * A planilha não tem o formato esperado da Cielo. A mensagem é mostrada ao usuário.
 */
final class InvalidSpreadsheetException extends RuntimeException {}
