<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Merge;

use GdImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Puts an image in the middle of a code, as wide as the given share of the
 * code, keeping its proportions: the sizes simple-qrcode used.
 *
 * PNG and WebP codes take PNG, JPEG, GIF or WebP images, through GD. SVG
 * codes embed the image as it is, SVG logos too. EPS codes are left as they
 * are, as simple-qrcode left them.
 *
 * @internal
 */
final class LogoMerger
{
    public function merge(string $qrCode, string $format, string $logo, float $percentage): string
    {
        return match ($format) {
            'png', 'webp' => $this->mergeRaster($qrCode, $format, $logo, $percentage),
            'svg' => $this->mergeSvg($qrCode, $logo, $percentage),
            default => $qrCode,
        };
    }

    private function mergeRaster(string $qrCode, string $format, string $logo, float $percentage): string
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Merging an image into a PNG or WebP code needs the gd extension.');
        }

        $code = self::gd($qrCode, 'the QR code');
        $image = self::gd($logo, 'the image to merge (PNG, JPEG, GIF or WebP; an SVG logo needs an SVG code)');

        // Imagick writes few-color codes as palettes, which would turn the logo's colors to mush.
        imagepalettetotruecolor($code);
        imagealphablending($code, true);
        imagesavealpha($code, true);

        [$x, $y, $width, $height] = self::box(imagesx($code), imagesy($code), imagesx($image), imagesy($image), $percentage);

        imagecopyresampled($code, $image, (int) $x, (int) $y, 0, 0, (int) $width, (int) $height, imagesx($image), imagesy($image));

        ob_start();
        $written = $format === 'webp' ? imagewebp($code, null, 101) : imagepng($code);
        $blob = (string) ob_get_clean();

        if (! $written) {
            throw new RuntimeException("GD couldn't encode the {$format}.");
        }

        return $blob;
    }

    private function mergeSvg(string $qrCode, string $logo, float $percentage): string
    {
        if (! preg_match('/<svg\b[^>]*>/i', $qrCode, $root) || ! preg_match('/\bwidth="([\d.]+)"/', $root[0], $width) || ! preg_match('/\bheight="([\d.]+)"/', $root[0], $height)) {
            throw new RuntimeException('The SVG code has no size to center the image in.');
        }

        [$mimeType, $logoWidth, $logoHeight] = self::describe($logo);
        [$x, $y, $boxWidth, $boxHeight] = self::box((int) $width[1], (int) $height[1], $logoWidth, $logoHeight, $percentage);

        $image = sprintf(
            '<image x="%d" y="%d" width="%d" height="%d" preserveAspectRatio="xMidYMid meet" xlink:href="data:%s;base64,%s"/>',
            $x, $y, $boxWidth, $boxHeight, $mimeType, base64_encode($logo),
        );

        // xlink:href rather than href, for renderers such as Dompdf.
        if (! str_contains($root[0], 'xmlns:xlink')) {
            $qrCode = str_replace($root[0], substr($root[0], 0, -1).' xmlns:xlink="http://www.w3.org/1999/xlink">', $qrCode);
        }

        $end = strripos($qrCode, '</svg>');

        if ($end === false) {
            throw new RuntimeException('The SVG code has no closing tag.');
        }

        return substr($qrCode, 0, $end).$image.substr($qrCode, $end);
    }

    /**
     * Where the image goes: centered, its width the share of the code's, its
     * height from its proportions, in whole pixels.
     *
     * @return array{int, int, int, int} x, y, width, height
     */
    private static function box(int $codeWidth, int $codeHeight, int $imageWidth, int $imageHeight, float $percentage): array
    {
        $ratio = round($imageWidth / max(1, $imageHeight), 2);
        $width = (int) ($codeWidth * $percentage);
        $height = (int) ($width / max(0.01, $ratio));

        return [(int) ($codeWidth / 2 - $width / 2), (int) ($codeHeight / 2 - $height / 2), $width, $height];
    }

    /**
     * @return array{string, int, int} The image's MIME type, width and height
     */
    private static function describe(string $image): array
    {
        $size = @getimagesizefromstring($image);

        if ($size !== false && $size[0] > 0 && $size[1] > 0) {
            return [$size['mime'], $size[0], $size[1]];
        }

        if (preg_match('/<svg\b[^>]*>/i', $image, $root)) {
            if (preg_match('/\bviewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $root[0], $viewBox)) {
                return ['image/svg+xml', (int) round((float) $viewBox[1] * 100), (int) round((float) $viewBox[2] * 100)];
            }

            if (preg_match('/\bwidth="([\d.]+)(?:px)?"/', $root[0], $width) && preg_match('/\bheight="([\d.]+)(?:px)?"/', $root[0], $height)) {
                return ['image/svg+xml', (int) round((float) $width[1] * 100), (int) round((float) $height[1] * 100)];
            }

            return ['image/svg+xml', 1, 1];
        }

        throw new InvalidArgumentException('The image to merge isn\'t a PNG, JPEG, GIF, WebP or SVG.');
    }

    private static function gd(string $contents, string $what): GdImage
    {
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new InvalidArgumentException("GD couldn't read {$what}.");
        }

        return $image;
    }
}
