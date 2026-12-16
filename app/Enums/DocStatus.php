<?php

declare(strict_types=1);

namespace App\Enums;

enum DocStatus: string
{
    case Required = 'required';
    case Requested = 'requested';
    case Received = 'received';
}
