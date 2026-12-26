<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Unit;

use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\Renderer\GdImageBackEnd;
use Ruvelo\QrCode\Tests\TestCase;

/**
 * PNG and WebP, from GD and from imagick: every style scans, and GD draws
 * what imagick draws.
 */
final class RenderingTest extends TestCase
{
    private const TEXT = 'https://ruvelo.dev/laravel-qrcode?scan=1';

    /**
     * @return array<string, array{callable(Generator): Generator}>
     */
    public static function styles(): array
    {
        return [
            'plain' => [fn (Generator $g): Generator => $g],
            'colors' => [fn (Generator $g): Generator => $g->color(29, 78, 216)->backgroundColor(255, 251, 235)],
            // Dark enough for the PHP decoder, used when zbar isn't installed.
            'eye colors' => [fn (Generator $g): Generator => $g->eyeColor(0, 127, 29, 29, 0, 0, 0)->eyeFill('#166534', '#14532d', 2)],
            'dots and circle eyes' => [fn (Generator $g): Generator => $g->style('dot', .9)->eye('circle')],
            'round and rounded eyes' => [fn (Generator $g): Generator => $g->style('round', .7)->eye('rounded', 'circle')],
            'pointy eyes' => [fn (Generator $g): Generator => $g->eye('pointy')],
            'vertical gradient' => [fn (Generator $g): Generator => $g->gradient(0, 0, 0, 29, 78, 216, 'vertical')],
            'horizontal gradient' => [fn (Generator $g): Generator => $g->gradient('#000', '#1d4ed8', 'horizontal')],
            'diagonal gradient' => [fn (Generator $g): Generator => $g->gradient('#000', '#7c3aed', 'diagonal')],
            'inverse diagonal gradient' => [fn (Generator $g): Generator => $g->gradient('#000', '#7c3aed', 'inverse_diagonal')],
            'radial gradient' => [fn (Generator $g): Generator => $g->style('dot', .85)->eye('rounded')->gradient('#7c3aed', '#1e3a8a', 'radial')],
            'translucent' => [fn (Generator $g): Generator => $g->color(0, 0, 0, 80)->backgroundColor(255, 255, 255, 0)],
            'logo' => [fn (Generator $g): Generator => $g->mergeString(self::fixture('logo.png'), .25)],
        ];
    }

    /**
     * @param  callable(Generator): Generator  $style
     */
    #[DataProvider('styles')]
    public function test_gd_draws_codes_that_scan(callable $style): void
    {
        $png = (string) $style((new Generator)->format('png')->imageBackend('gd')->size(300)->margin(4))->generate(self::TEXT);

        $this->assertSame("\x89PNG", substr($png, 0, 4));
        $this->assertSame(self::TEXT, self::decode($this->onWhite($png)));
    }

    /**
     * @param  callable(Generator): Generator  $style
     */
    #[DataProvider('styles')]
    public function test_imagick_draws_codes_that_scan(callable $style): void
    {
        self::requireImagick();

        $png = (string) $style((new Generator)->format('png')->imageBackend('imagick')->size(300)->margin(4))->generate(self::TEXT);

        $this->assertSame(self::TEXT, self::decode($this->onWhite($png)));
    }

    /**
     * @param  callable(Generator): Generator  $style
     */
    #[DataProvider('styles')]
    public function test_gd_draws_what_imagick_draws(callable $style): void
    {
        self::requireImagick();

        $gd = imagecreatefromstring((string) $style((new Generator)->format('png')->imageBackend('gd')->size(400)->margin(4))->generate(self::TEXT));
        $imagick = imagecreatefromstring((string) $style((new Generator)->format('png')->imageBackend('imagick')->size(400)->margin(4))->generate(self::TEXT));
        $this->assertNotFalse($gd);
        $this->assertNotFalse($imagick);
        imagepalettetotruecolor($imagick);

        // ImageMagick's anti-aliasing is rougher than GD's (which matches a
        // browser's): a pixel counts as the same
        // when imagick has a close color within a pixel of it.
        $far = 0;
        for ($y = 1; $y < 399; $y += 2) {
            for ($x = 1; $x < 399; $x += 2) {
                $a = imagecolorsforindex($gd, imagecolorat($gd, $x, $y));
                $close = false;

                for ($dy = -1; $dy <= 1 && ! $close; $dy++) {
                    for ($dx = -1; $dx <= 1 && ! $close; $dx++) {
                        $b = imagecolorsforindex($imagick, imagecolorat($imagick, $x + $dx, $y + $dy));
                        $close = ($a['alpha'] === 127 && $b['alpha'] === 127)
                            || max(abs($a['red'] - $b['red']), abs($a['green'] - $b['green']), abs($a['blue'] - $b['blue']), 2 * abs($a['alpha'] - $b['alpha'])) <= 96;
                    }
                }

                $far += $close ? 0 : 1;
            }
        }

        $this->assertLessThan(0.002, $far / 39601, "GD and imagick differ: {$far} pixels.");
    }

    public function test_gd_keeps_a_transparent_background(): void
    {
        $image = imagecreatefromstring((string) (new Generator)->format('png')->imageBackend('gd')->backgroundColor(255, 255, 255, 0)->size(200)->margin(4)->generate('x'));
        $this->assertNotFalse($image);

        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 2, 2))['alpha']);
    }

    public function test_webp_scans_from_either_back_end(): void
    {
        foreach (extension_loaded('imagick') ? ['gd', 'imagick'] : ['gd'] as $backend) {
            $webp = (string) (new Generator)->format('webp')->imageBackend($backend)->size(300)->margin(4)->generate(self::TEXT);

            $this->assertSame('RIFF', substr($webp, 0, 4), $backend);
            $this->assertSame(self::TEXT, self::decode($this->onWhite($webp)), $backend);
        }
    }

    public function test_eps_is_postscript(): void
    {
        $this->assertStringStartsWith('%!PS-Adobe-3.0 EPSF-3.0', (string) (new Generator)->format('eps')->generate(self::TEXT));
    }

    public function test_the_gd_back_end_works_with_bacon_directly(): void
    {
        $generator = (new Generator)->size(250)->margin(4);
        $png = (new Writer(new ImageRenderer($generator->getRendererStyle(), new GdImageBackEnd)))->writeString(self::TEXT);

        $this->assertSame(self::TEXT, self::decode($png));
        $this->assertTrue(class_exists(ImagickImageBackEnd::class));
    }

    /**
     * Flattens a code onto white, as a phone sees a transparent code on a page.
     */
    private function onWhite(string $image): string
    {
        $source = imagecreatefromstring($image);
        $this->assertNotFalse($source);
        $canvas = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
