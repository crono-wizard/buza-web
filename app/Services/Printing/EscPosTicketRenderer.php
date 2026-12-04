<?php

namespace App\Services\Printing;

use App\Data\TicketDocument;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\MemoryPrintConnector;
use Mike42\Escpos\Printer;

/**
 * TicketDocument → ESC/POS bytes (TIC-06, docs/arquitectura.md §8.1): font A
 * in 32/48 columns, accents in code page CP850, logo as a raster image and a
 * paper cut. Several documents go one after the other (cliente, corte, caja).
 */
class EscPosTicketRenderer
{
    /** CP850 in the "default" capability profile (ESC t 2). */
    public const CODE_PAGE = 2;

    public function __construct(
        private readonly TicketLayout $layout,
        private readonly TicketLogo $logo,
    ) {}

    public function render(TicketDocument $document): string
    {
        $connector = new MemoryPrintConnector;
        $printer = new Printer($connector, CapabilityProfile::load('default'));

        try {
            $printer->initialize();
            $printer->selectCharacterTable(self::CODE_PAGE);

            foreach ($this->layout->lines($document) as $line) {
                $printer->setJustification($line['center'] ? Printer::JUSTIFY_CENTER : Printer::JUSTIFY_LEFT);

                if ($line['logo']) {
                    $this->printLogo($printer);

                    continue;
                }

                $printer->setEmphasis($line['bold']);
                $printer->text($line['text']."\n");
                $printer->setEmphasis(false);
            }

            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->feed(3);
            $printer->cut();

            return $connector->getData();
        } finally {
            $printer->close();
        }
    }

    /**
     * @param  list<TicketDocument>  $documents
     */
    public function renderMany(array $documents): string
    {
        return implode('', array_map(fn (TicketDocument $document) => $this->render($document), $documents));
    }

    /**
     * @param  list<TicketDocument>  $documents
     */
    public function base64(array $documents): string
    {
        return base64_encode($this->renderMany($documents));
    }

    private function printLogo(Printer $printer): void
    {
        $path = $this->logo->path();

        if ($path !== null) {
            $printer->bitImage(EscposImage::load($path, false, ['gd']));
        }
    }
}
