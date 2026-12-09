<?php

declare(strict_types=1);

namespace Echad\Modules\IT\Assets;

enum AssetCategory: string
{
    case NOTEBOOK = 'notebook';
    case DESKTOP = 'desktop';
    case MONITOR = 'monitor';
    case PERIFERICO = 'periferico';
    case MOBILE = 'mobile';
    case REDE = 'rede';
    case SERVIDOR = 'servidor';
}
