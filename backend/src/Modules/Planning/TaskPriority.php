<?php

declare(strict_types=1);

namespace Echad\Modules\Planning;

enum TaskPriority: string
{
    case BAIXA = 'baixa';
    case MEDIA = 'media';
    case ALTA = 'alta';
    case URGENTE = 'urgente';
}
