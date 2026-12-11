<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum TicketQueue: string
{
    case TI_INTERNO = 'ti_interno';
    case RESOLVE = 'resolve';
    case FACILITIES = 'facilities';
}
