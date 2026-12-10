<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Assets;

enum AssetStatus: string
{
    case DISPONIVEL = 'disponivel';
    case EM_USO = 'em_uso';
    case MANUTENCAO = 'manutencao';
    case BAIXADO = 'baixado';
    case EXTRAVIADO = 'extraviado';
}
