<?php

declare(strict_types=1);

namespace Echad\Modules\Planning;

enum TaskStatus: string
{
    case PENDENTE = 'pendente';
    case EM_ANDAMENTO = 'em_andamento';
    case REVISAO = 'revisao';
    case CONCLUIDO = 'concluido';
}
