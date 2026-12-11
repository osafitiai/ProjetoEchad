<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Goals;

enum GoalScopeLevel: string
{
    case HOLDING = 'holding';
    case EMPRESA = 'empresa';
    case SETOR = 'setor';
    case INDIVIDUAL = 'individual';
}
