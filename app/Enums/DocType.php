<?php

declare(strict_types=1);

namespace App\Enums;

enum DocType: string
{
    case ResumeMedis = 'resume_medis';
    case HasilPenunjang = 'hasil_penunjang';
    case SuratRujukan = 'surat_rujukan';
    case Lainnya = 'lainnya';
}
