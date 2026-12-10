<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum WorkImpact: string
{
    case PARADO_TOTAL = 'parado_total';
    case PARCIAL_COM_CONTORNO = 'parcial_com_contorno';
    case DUVIDA_SOLICITACAO = 'duvida_solicitacao';
}
