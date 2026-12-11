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
    case CLIMATIZACAO = 'climatizacao';
    case ELETRICA_HIDRAULICA = 'eletrica_hidraulica';
    case MANUTENCAO_CIVIL_MOBILIARIO = 'manutencao_civil_mobiliario';
    case LIMPEZA_COPA = 'limpeza_copa';
    case SEGURANCA_ACESSO = 'seguranca_acesso';
    case ESTACIONAMENTO_ESPACOS = 'estacionamento_espacos';
}
