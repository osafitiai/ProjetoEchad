<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Tickets;

enum TicketCategory: string
{
    case ERP_SISTEMAS = 'erp_sistemas';
    case EMAIL_WORKSPACE = 'email_workspace';
    case ACESSOS_PERMISSOES = 'acessos_permissoes';
    case HARDWARE_POSTO = 'hardware_posto';
    case REDE_INTERNET = 'rede_internet';
    case TELEFONIA_IMPRESSAO = 'telefonia_impressao';
    case SEGURANCA = 'seguranca';
    case OUTROS = 'outros';
}
