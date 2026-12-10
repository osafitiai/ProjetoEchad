<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Contracts;

enum BillingCycle: string
{
    case MENSAL = 'mensal';
    case TRIMESTRAL = 'trimestral';
    case SEMESTRAL = 'semestral';
    case ANUAL = 'anual';
    case SOB_DEMANDA = 'sob_demanda';

    public function toMonthly(float $contractValue): float
    {
        return match ($this) {
            self::MENSAL, self::SOB_DEMANDA => $contractValue,
            self::TRIMESTRAL => round($contractValue / 3, 2),
            self::SEMESTRAL => round($contractValue / 6, 2),
            self::ANUAL => round($contractValue / 12, 2),
        };
    }
}
