<?php

namespace App\Services\Printing;

use App\Data\TicketBlock;
use App\Data\TicketDocument;

/**
 * Lays a TicketDocument out in fixed columns (32 or 48) for the ESC/POS
 * renderer: wraps text, right-aligns row values and draws separators.
 * Lengths count characters, not bytes (accents take one column).
 */
class TicketLayout
{
    /**
     * @return list<array{text: string, center: bool, bold: bool, logo: bool}>
     */
    public function lines(TicketDocument $document): array
    {
        $columns = $document->columns();
        $lines = [];

        foreach ($document->blocks as $block) {
            $line = fn (string $text) => ['text' => $text, 'center' => $block->center, 'bold' => $block->bold, 'logo' => false];

            match ($block->type) {
                TicketBlock::LOGO => $lines[] = ['text' => '', 'center' => true, 'bold' => false, 'logo' => true],
                TicketBlock::SEPARATOR => $lines[] = $line(str_repeat($block->text, $columns)),
                TicketBlock::ROW => array_push($lines, ...array_map($line, $this->row($block->text, $block->right, $columns))),
                default => array_push($lines, ...array_map($line, $this->wrap($block->text, $columns))),
            };
        }

        return $lines;
    }

    /**
     * Label left and value right in exactly $columns characters; a label that
     * does not fit wraps and the value goes on its last line (or below).
     *
     * @return list<string>
     */
    public function row(string $left, string $right, int $columns): array
    {
        $rightLength = mb_strlen($right);
        $lines = $this->wrap($left, $columns);
        $last = array_pop($lines);

        if (mb_strlen($last) + 1 + $rightLength <= $columns || $right === '') {
            $lines[] = $this->pad($last, $right, $columns);
        } else {
            $lines[] = $last;
            $lines[] = $this->pad('', $right, $columns);
        }

        return $lines;
    }

    /**
     * Word wrap to $columns (a line that fits is kept as is); continuation
     * lines keep the indentation; longer words are cut.
     *
     * @return list<string>
     */
    public function wrap(string $text, int $columns): array
    {
        if (mb_strlen($text) <= $columns) {
            return [$text];
        }

        $indent = str_repeat(' ', min(strspn($text, ' '), intdiv($columns, 2)));
        $words = preg_split('/ +/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [''];
        $lines = [];
        $current = $indent;

        foreach ($words as $word) {
            while (mb_strlen($indent.$word) > $columns) {
                if (trim($current) !== '') {
                    $lines[] = $current;
                }
                $room = $columns - mb_strlen($indent);
                $lines[] = $indent.mb_substr($word, 0, $room);
                $word = mb_substr($word, $room);
                $current = $indent;
            }

            $candidate = trim($current) === '' ? $indent.$word : "{$current} {$word}";
            if (mb_strlen($candidate) <= $columns) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $indent.$word;
            }
        }
        $lines[] = $current;

        return $lines;
    }

    private function pad(string $left, string $right, int $columns): string
    {
        return $left.str_repeat(' ', max($columns - mb_strlen($left) - mb_strlen($right), 0)).$right;
    }
}
