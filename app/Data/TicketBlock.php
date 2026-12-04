<?php

namespace App\Data;

/**
 * One block of a TicketDocument, neutral to the output format (TIC-06):
 * logo, text (left or centered, bold), row (label left, value right) or a
 * separator line ("-" or "=").
 */
final readonly class TicketBlock
{
    public const LOGO = 'logo';

    public const TEXT = 'text';

    public const ROW = 'row';

    public const SEPARATOR = 'separator';

    private function __construct(
        public string $type,
        public string $text = '',
        public string $right = '',
        public bool $center = false,
        public bool $bold = false,
    ) {}

    public static function logo(): self
    {
        return new self(self::LOGO);
    }

    public static function text(string $text, bool $bold = false): self
    {
        return new self(self::TEXT, self::printable($text), bold: $bold);
    }

    public static function center(string $text, bool $bold = false): self
    {
        return new self(self::TEXT, self::printable($text), center: true, bold: $bold);
    }

    public static function row(string $left, string $right, bool $bold = false): self
    {
        return new self(self::ROW, self::printable($left), self::printable($right), bold: $bold);
    }

    public static function separator(string $char = '-'): self
    {
        return new self(self::SEPARATOR, $char);
    }

    /**
     * Single-line text the thermal printer can encode (CP850): no control
     * characters nor typographic signs outside the code page.
     */
    private static function printable(string $text): string
    {
        $text = strtr($text, ['−' => '-', '–' => '-', '—' => '-', '·' => '-', '…' => '...', '“' => '"', '”' => '"', '‘' => "'", '’' => "'"]);

        // One line: line breaks, tabs and control characters become one space.
        // Spaces are kept (indentation of sub-lines, columns of the copia de caja).
        return rtrim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text));
    }
}
