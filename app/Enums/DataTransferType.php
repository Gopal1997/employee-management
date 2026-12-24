<?php

namespace App\Enums;

enum DataTransferType: string
{
    case Import = 'import';
    case Export = 'export';
}
