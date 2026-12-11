<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

use DateTimeImmutable;

final class TicketRoutingAndSlaService
{
    public function resolveQueue(TicketCategory $category): TicketQueue
    {
        return match ($category) {
            TicketCategory::HARDWARE_POSTO,
            TicketCategory::REDE_INTERNET,
            TicketCategory::TELEFONIA_IMPRESSAO => TicketQueue::RESOLVE,
            TicketCategory::CLIMATIZACAO,
            TicketCategory::ELETRICA_HIDRAULICA,
            TicketCategory::MANUTENCAO_CIVIL_MOBILIARIO,
            TicketCategory::LIMPEZA_COPA,
            TicketCategory::SEGURANCA_ACESSO,
            TicketCategory::ESTACIONAMENTO_ESPACOS => TicketQueue::FACILITIES,
            default => TicketQueue::TI_INTERNO,
        };
    }

    public function calculatePriority(
        TicketCategory $category,
        string $systemScope,
        AffectedScope $affectedScope,
        WorkImpact $workImpact
    ): TicketPriority {
        if ($category === TicketCategory::SEGURANCA) {
            return TicketPriority::P1;
        }

        if (
            $workImpact === WorkImpact::PARADO_TOTAL &&
            (in_array($affectedScope, [AffectedScope::TODA_EMPRESA, AffectedScope::MULTIPLAS_EMPRESAS], true) ||
                $systemScope === 'compartilhado_holding')
        ) {
            return TicketPriority::P1;
        }

        if ($workImpact === WorkImpact::PARADO_TOTAL) {
            return TicketPriority::P2;
        }

        if ($workImpact === WorkImpact::PARCIAL_COM_CONTORNO) {
            return TicketPriority::P3;
        }

        return TicketPriority::P4;
    }

    /**
     * @return array{first_response_minutes: int, resolution_minutes: int}
     */
    public function getSlaMinutes(TicketPriority $priority): array
    {
        return match ($priority) {
            TicketPriority::P1 => ['first_response_minutes' => 15, 'resolution_minutes' => 120],
            TicketPriority::P2 => ['first_response_minutes' => 30, 'resolution_minutes' => 240],
            TicketPriority::P3 => ['first_response_minutes' => 60, 'resolution_minutes' => 480],
            TicketPriority::P4 => ['first_response_minutes' => 120, 'resolution_minutes' => 720],
        };
    }

    /**
     * Avança minutos úteis dentro da janela Seg-Sáb 08:00-18:00, pulando domingos e feriados.
     *
     * @param string[] $holidays Lista de datas 'Y-m-d'
     */
    public function addBusinessMinutes(DateTimeImmutable $start, int $minutesToAdd, array $holidays = []): DateTimeImmutable
    {
        $holidaySet = array_flip($holidays);
        $current = $this->moveToNextBusinessMoment($start, $holidaySet);
        $remaining = max(0, $minutesToAdd);

        while ($remaining > 0) {
            $dayEnd = $current->setTime(18, 0, 0);
            $availableToday = (int) (($dayEnd->getTimestamp() - $current->getTimestamp()) / 60);

            if ($availableToday >= $remaining) {
                return $current->modify("+{$remaining} minutes");
            }

            $remaining -= max(0, $availableToday);
            $nextDay = $current->modify('+1 day')->setTime(8, 0, 0);
            $current = $this->moveToNextBusinessMoment($nextDay, $holidaySet);
        }

        return $current;
    }

    /**
     * Calcula minutos úteis decorridos entre duas datas (Seg-Sáb 08:00-18:00).
     *
     * @param string[] $holidays
     */
    public function diffBusinessMinutes(DateTimeImmutable $from, DateTimeImmutable $to, array $holidays = []): int
    {
        if ($to <= $from) {
            return 0;
        }

        $holidaySet = array_flip($holidays);
        $cursor = $this->moveToNextBusinessMoment($from, $holidaySet);
        $total = 0;

        while ($cursor < $to) {
            $dayEnd = $cursor->setTime(18, 0, 0);
            $segmentEnd = $to < $dayEnd ? $to : $dayEnd;
            if ($segmentEnd > $cursor) {
                $total += (int) (($segmentEnd->getTimestamp() - $cursor->getTimestamp()) / 60);
            }
            if ($to <= $dayEnd) {
                break;
            }
            $cursor = $this->moveToNextBusinessMoment($cursor->modify('+1 day')->setTime(8, 0, 0), $holidaySet);
        }

        return $total;
    }

    /**
     * @param array<string, int> $holidaySet
     */
    private function moveToNextBusinessMoment(DateTimeImmutable $dt, array $holidaySet): DateTimeImmutable
    {
        $cursor = $dt;
        for ($i = 0; $i < 366; $i++) {
            $dow = (int) $cursor->format('N'); // 1=Seg .. 7=Dom
            $dateStr = $cursor->format('Y-m-d');

            if ($dow === 7 || isset($holidaySet[$dateStr])) {
                $cursor = $cursor->modify('+1 day')->setTime(8, 0, 0);
                continue;
            }

            $hour = (int) $cursor->format('H');
            $min = (int) $cursor->format('i');

            if ($hour < 8) {
                return $cursor->setTime(8, 0, 0);
            }
            if ($hour >= 18 || ($hour === 18 && $min > 0)) {
                $cursor = $cursor->modify('+1 day')->setTime(8, 0, 0);
                continue;
            }

            return $cursor;
        }

        return $cursor;
    }
}
