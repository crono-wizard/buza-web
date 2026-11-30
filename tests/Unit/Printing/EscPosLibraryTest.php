<?php

use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\MemoryPrintConnector;
use Mike42\Escpos\Printer;

/*
 * Compatibility check of mike42/escpos-php with PHP 8.3 (docs/arquitectura.md §8.1).
 * Generates a 58 mm test ticket in memory, without a physical printer.
 */

function buildTestTicket(): string
{
    $logoPath = tempnam(sys_get_temp_dir(), 'buza-logo').'.png';
    $image = imagecreatetruecolor(120, 60);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imagefilledrectangle($image, 10, 10, 110, 50, imagecolorallocate($image, 0, 0, 0));
    imagepng($image, $logoPath);

    $connector = new MemoryPrintConnector;
    $printer = new Printer($connector, CapabilityProfile::load('default'));

    try {
        $printer->initialize();
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->bitImage(EscposImage::load($logoPath, false, ['gd']));
        $printer->setEmphasis(true);
        $printer->text("BUZA Pádel\n");
        $printer->setEmphasis(false);
        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text(str_repeat('-', 32)."\n");
        $printer->text("Folio: PAD-000123\n");
        $printer->text("1. Grande Natural - Sanísimos\n");
        $printer->text("TOTAL: \$115.00\n");
        $printer->feed(2);
        $printer->cut();

        return $connector->getData();
    } finally {
        $printer->close();
        @unlink($logoPath);
    }
}

it('generates ESC/POS bytes in memory', function () {
    $bytes = buildTestTicket();

    expect($bytes)
        ->toStartWith("\x1b@")                 // ESC @  initialize
        ->toContain("\x1ba\x01")               // ESC a 1  center
        ->toContain("\x1bE\x01")               // ESC E 1  bold on
        ->toContain("\x1dv0")                  // GS v 0  raster image
        ->toContain('Folio: PAD-000123')
        ->toContain(str_repeat('-', 32))
        ->toContain("\x1dV");                  // GS V  cut
});

it('encodes accented characters with a printer code page instead of raw UTF-8', function () {
    $bytes = buildTestTicket();

    expect($bytes)
        ->not->toContain('á')
        ->not->toContain('í')
        ->toContain('BUZA P')
        ->toContain('Grande Natural - San');
});

it('produces a payload that survives base64 for RawBT', function () {
    $bytes = buildTestTicket();

    expect(base64_decode(base64_encode($bytes), true))->toBe($bytes);
});
