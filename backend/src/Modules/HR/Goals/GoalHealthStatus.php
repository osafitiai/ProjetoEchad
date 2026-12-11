<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Goals;

enum GoalHealthStatus: string
{
    case NO_PRAZO = 'no_prazo';
    case EM_ATENCAO = 'em_atencao';
    case CRITICO = 'critico';
    case CONCLUIDO = 'concluido';
}
