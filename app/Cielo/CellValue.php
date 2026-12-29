<?php

namespace App\Cielo;

use DateTimeImmutable;

/**
 * Converte células cruas da planilha (string, número ou vazio) em valores tipados.
 *
 * O Excel guarda datas como "número serial" (dias desde 30/12/1899) e horas como
 * fração do dia (0,5 = 12:00). Planilhas exportadas pela Cielo podem vir assim
 * ou como texto "15/12/2026" e "09:10". R-07.
 */
final class CellValue
{
    private const EXCEL_EPOCH = '1899-12-30';

    /** Retorna a data em "AAAA-MM-DD" ou null se não for uma data válida. */
    public static function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            if ($value <= 25000 || $value >= 90000) {
                return null;
            }

            return (new DateTimeImmutable(self::EXCEL_EPOCH))
                ->modify('+'.(int) floor($value).' days')
                ->format('Y-m-d');
        }

        $s = trim((string) $value);

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $s, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }

    /** Retorna a hora em "HH:MM" ou null. */
    public static function time(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            if ($value < 0) {
                return null;
            }
            // Usa só a parte fracionária: funciona para hora pura (0,38) e data+hora (46371,38).
            $minutes = (int) round(($value - floor($value)) * 24 * 60);

            return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
        }

        if (preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $value), $m)
            && (int) $m[1] < 24 && (int) $m[2] < 60) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    /** Quantidade de parcelas; vazio ou texto sem número vira null (venda à vista). */
    public static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return (int) round($value);
        }

        $s = trim((string) $value);

        return preg_match('/^\d+$/', $s) ? (int) $s : null;
    }

    /** Texto sem espaços nas pontas; vazio vira null. */
    public static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $s === '' ? null : $s;
    }
}
