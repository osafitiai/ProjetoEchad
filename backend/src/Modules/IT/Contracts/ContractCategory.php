<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Contracts;

enum ContractCategory: string
{
    case ERP = 'erp';
    case SAAS = 'saas';
    case CLOUD_INFRA = 'cloud_infra';
    case SEGURANCA = 'seguranca';
    case TELECOM = 'telecom';
    case LICENCIAMENTO = 'licenciamento';
    case OUTROS = 'outros';
}
