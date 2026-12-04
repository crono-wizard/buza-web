<?php

namespace App\Enums;

/**
 * TIC-07: how a device prints. QZ Tray is a future driver.
 */
enum PrintDriver: string
{
    case Browser = 'browser';
    case RawBt = 'rawbt';

    public function label(): string
    {
        return match ($this) {
            self::Browser => 'Navegador',
            self::RawBt => 'RawBT',
        };
    }
}
