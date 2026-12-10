<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Contracts;

enum PaymentMethod: string
{
    case BOLETO = 'boleto';
    case CARTAO_CORPORATIVO = 'cartao_corporativo';
    case PIX = 'pix';
    case TRANSFERENCIA = 'transferencia';
    case DEBITO_AUTOMATICO = 'debito_automatico';
}
