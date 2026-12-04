<?php

namespace App\Services\Printing;

/**
 * The logo prepared for a thermal printer (docs/arquitectura.md §8.1): the
 * white lines of public/images/logo.jpg become black dots on white paper,
 * scaled to WIDTH dots. Cached as PNG; null when GD or the file is missing.
 */
class TicketLogo
{
    public const WIDTH = 224;

    public function __construct(
        private readonly ?string $source = null,
        private readonly ?string $cache = null,
    ) {}

    public function path(): ?string
    {
        $source = $this->source ?? public_path('images/logo.jpg');
        $cache = $this->cache ?? storage_path('framework/cache/ticket-logo-'.self::WIDTH.'.png');

        if (! is_file($source) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        if (is_file($cache) && filemtime($cache) >= filemtime($source)) {
            return $cache;
        }

        return $this->rasterize($source, $cache) ? $cache : null;
    }

    private function rasterize(string $source, string $cache): bool
    {
        $original = @imagecreatefromstring((string) file_get_contents($source));
        if ($original === false) {
            return false;
        }

        $height = (int) round(imagesy($original) * self::WIDTH / imagesx($original));
        $scaled = imagescale($original, self::WIDTH, $height, IMG_BICUBIC);
        $mono = imagecreatetruecolor(self::WIDTH, $height);
        $white = imagecolorallocate($mono, 255, 255, 255);
        $black = imagecolorallocate($mono, 0, 0, 0);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < self::WIDTH; $x++) {
                $rgb = imagecolorat($scaled, $x, $y);
                $luminance = 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
                imagesetpixel($mono, $x, $y, $luminance > 160 ? $black : $white);
            }
        }

        @mkdir(dirname($cache), 0755, true);

        return imagepng($mono, $cache);
    }
}
