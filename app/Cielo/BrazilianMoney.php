<?php

namespace App\Cielo;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Converte valores da planilha Cielo em decimal com 2 casas, como string ("1234.56").
 *
 * Usamos string em vez de float porque float não representa centavos com exatidão
 * (0.1 + 0.2 = 0.30000000000000004). A coluna no banco é numeric(12,2).
 *
 * Regras portadas de parse_valor_br (5588ba1:backend/storage.py#L36), R-08.
 */
final class BrazilianMoney
{
    public static function parse(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return self::toScale((string) $value);
        }

        if (! is_string($value)) {
            return '0.00';
        }

        $s = preg_replace('/\s+/u', '', str_ireplace('R$', '', $value)) ?? '';
        if ($s === '') {
            return '0.00';
        }

        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');

        if ($lastComma !== false && $lastDot !== false) {
            // O separador que aparece por último é o decimal.
            $s = $lastComma > $lastDot
                ? str_replace(',', '.', str_replace('.', '', $s))   // BR: 1.234,56
                : str_replace(',', '', $s);                         // US: 1,234.56
        } elseif ($lastComma !== false) {
            $parts = explode(',', $s);
            if (count($parts) > 2) {
                $decimals = end($parts);
                $s = strlen($decimals) === 2
                    ? implode('', array_slice($parts, 0, -1)).'.'.$decimals
                    : implode('', $parts);
            } else {
                $s = str_replace(',', '.', $s);
            }
        } elseif ($lastDot !== false && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) {
            // "1.234" ou "1.234.567": ponto é separador de milhar.
            $s = str_replace('.', '', $s);
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? self::toScale($s) : '0.00';
    }

    private static function toScale(string $number): string
    {
        return (string) BigDecimal::of($number)->toScale(2, RoundingMode::HalfUp);
    }
}
