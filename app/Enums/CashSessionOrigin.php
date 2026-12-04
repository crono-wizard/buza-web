<?php

namespace App\Enums;

enum CashSessionOrigin: string
{
    case Pos = 'pos';
    case ManualCapture = 'manual_capture';
    case Legacy = 'legacy';
}
