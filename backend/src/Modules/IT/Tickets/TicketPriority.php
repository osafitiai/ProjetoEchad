<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum TicketPriority: string
{
    case P1 = 'P1';
    case P2 = 'P2';
    case P3 = 'P3';
    case P4 = 'P4';
}
