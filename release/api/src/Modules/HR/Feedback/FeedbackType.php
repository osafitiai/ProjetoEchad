<?php

declare(strict_types=1);

namespace Echad\Modules\HR\Feedback;

enum FeedbackType: string
{
    case ELOGIO = 'elogio';
    case PONTO_MELHORIA = 'ponto_melhoria';
    case ALINHAMENTO_1ON1 = 'alinhamento_1on1';
}
