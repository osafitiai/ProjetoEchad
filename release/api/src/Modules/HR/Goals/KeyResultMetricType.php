<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Goals;

enum KeyResultMetricType: string
{
    case PERCENTUAL = 'percentual';
    case NUMERICO = 'numerico';
    case FINANCEIRO = 'financeiro';
    case BINARIO = 'binario';
    case TAREFAS_PLANEJAMENTO = 'tarefas_planejamento';
}
