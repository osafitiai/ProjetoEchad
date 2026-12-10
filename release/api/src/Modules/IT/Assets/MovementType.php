<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Assets;

enum MovementType: string
{
    case ENTREGA = 'entrega';
    case DEVOLUCAO = 'devolucao';
    case TRANSFERENCIA = 'transferencia';
    case MANUTENCAO = 'manutencao';
    case BAIXA = 'baixa';
}
