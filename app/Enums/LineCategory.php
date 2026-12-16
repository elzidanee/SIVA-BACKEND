<?php

declare(strict_types=1);

namespace App\Enums;

enum LineCategory: string
{
    case Kamar = 'kamar';
    case Tindakan = 'tindakan';
    case Obat = 'obat';
    case Penunjang = 'penunjang';
    case Lain = 'lain';
}
