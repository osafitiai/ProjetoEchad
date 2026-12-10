<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Contracts;

enum ContractStatus: string
{
    case ATIVO = 'ativo';
    case EM_RENOVACAO = 'em_renovacao';
    case SUSPENSO = 'suspenso';
    case CANCELADO = 'cancelado';
}
