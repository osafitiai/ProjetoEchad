<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Feedback;

enum FeedbackRequestStatus: string
{
    case PENDENTE = 'pendente';
    case RESPONDIDO = 'respondido';
    case CANCELADO = 'cancelado';
}
