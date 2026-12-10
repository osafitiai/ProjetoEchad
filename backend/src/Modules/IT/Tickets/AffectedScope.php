<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum AffectedScope: string
{
    case INDIVIDUAL = 'individual';
    case SETOR = 'setor';
    case TODA_EMPRESA = 'toda_empresa';
    case MULTIPLAS_EMPRESAS = 'multiplas_empresas';
}
