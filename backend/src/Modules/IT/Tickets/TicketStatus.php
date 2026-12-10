<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum TicketStatus: string
{
    case ABERTO = 'aberto';
    case EM_ANDAMENTO = 'em_andamento';
    case AGUARDANDO_SOLICITANTE = 'aguardando_solicitante';
    case AGUARDANDO_TERCEIRO = 'aguardando_terceiro';
    case RESOLVIDO = 'resolvido';
    case CONCLUIDO = 'concluido';
}
