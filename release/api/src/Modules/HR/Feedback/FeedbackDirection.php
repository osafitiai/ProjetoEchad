<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Feedback;

enum FeedbackDirection: string
{
    case GESTOR_PARA_SUBORDINADO = 'gestor_para_subordinado';
    case SUBORDINADO_PARA_GESTOR = 'subordinado_para_gestor';
}
