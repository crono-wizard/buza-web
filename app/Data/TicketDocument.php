<?php

namespace App\Data;

/**
 * A ticket, copia de caja, reimpresión or corte as a list of blocks (TIC-06).
 * Both renderers (HTML and ESC/POS) consume it, so the content is the same.
 */
final readonly class TicketDocument
{
    /**
     * @param  list<TicketBlock>  $blocks
     */
    public function __construct(
        public string $title,
        public int $paperWidth,
        public array $blocks,
    ) {}

    /** Characters per line in font A (TIC-06): 32 on 58 mm, 48 on 80 mm. */
    public function columns(): int
    {
        return $this->paperWidth === 80 ? 48 : 32;
    }
}
