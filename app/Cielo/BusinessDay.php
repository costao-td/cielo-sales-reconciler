<?php

namespace App\Cielo;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Dia operacional: vai das 06:00 às 05:59 do dia seguinte, para o fechamento da
 * Recepção depois da meia-noite contar no mesmo dia (R-10).
 *
 * Portado de business_day_for (5588ba1:backend/storage.py#L117).
 */
final class BusinessDay
{
    public const START_HOUR = 6;

    /** Data do dia operacional em "AAAA-MM-DD". */
    public static function for(DateTimeInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->subHours(self::START_HOUR)->format('Y-m-d');
    }

    /** Momento em que o dia operacional atual começou (hoje ou ontem às 06:00). */
    public static function startOf(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::parse(self::for($moment), $moment->getTimezone())->setTime(self::START_HOUR, 0);
    }
}
