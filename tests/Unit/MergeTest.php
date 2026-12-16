<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Unit;

use BaconQrCode\Common\ErrorCorrectionLevel;
use InvalidArgumentException;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\Tests\TestCase;

final class MergeTest extends TestCase
{
    private const TEXT = 'https://ruvelo.dev/laravel-qrcode?logo=1';

    public function test_a_logo_lands_in_the_middle_at_the_given_width(): void
    {
        $png = (string) (new Generator)->format('png')->imageBackend('gd')->size(400)->margin(4)
            ->mergeString(self::fixture('wide-logo.jpg'), .3)
            ->generate(self::TEXT);

        $image = imagecreatefromstring($png);
        $this->assertNotFalse($image);

        // 300×200 at 30% of 400: 120×80, from (140, 160). Its red border, and its white middle (a JPEG: give or take).
        $this->assertColor([220, 38, 38], $this->rgb($image, 143, 163));
        $this->assertColor([220, 38, 38], $this->rgb($image, 256, 236));
        $this->assertColor([255, 255, 255], $this->rgb($image, 200, 200));
    }

    public function test_a_code_still_scans_under_a_logo_covering_30_percent_of_its_width(): void
    {
        self::requireZbar();

        foreach (extension_loaded('imagick') ? ['gd', 'imagick'] : ['gd'] as $backend) {
            $png = (string) (new Generator)->format('png')->imageBackend($backend)->size(400)->margin(4)
                ->mergeString(self::fixture('wide-logo.jpg'), .3)
                ->generate(self::TEXT);

            $this->assertSame(self::TEXT, self::decode($png), $backend);
        }
    }

    public function test_codes_with_a_logo_use_error_correction_h_unless_told_otherwise(): void
    {
        $plain = (new Generator)->size(300);
        $logo = (new Generator)->size(300)->mergeString(self::fixture('logo.png'));
        $chosen = (new Generator)->size(300)->mergeString(self::fixture('logo.png'))->errorCorrection('M');

        $this->assertNull($this->level($plain));
        $this->assertSame(ErrorCorrectionLevel::H(), $this->level($logo));
        $this->assertSame(ErrorCorrectionLevel::M(), $this->level($chosen));
    }

    public function test_a_transparent_background_stays_transparent(): void
    {
        $png = (string) (new Generator)->format('png')->imageBackend('gd')->backgroundColor(255, 255, 255, 0)->size(300)->margin(4)
            ->mergeString(self::fixture('logo.png'))
            ->generate(self::TEXT);

        $image = imagecreatefromstring($png);
        $this->assertNotFalse($image);

        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 2, 2))['alpha']);
        // The logo, 60×60 in the middle: its blue ring, and its white middle.
        $this->assertSame([29, 78, 216], $this->rgb($image, 150, 130));
        $this->assertSame([255, 255, 255], $this->rgb($image, 150, 150));
    }

    public function test_imagick_codes_take_logos_too(): void
    {
        self::requireImagick();

        $png = (string) (new Generator)->format('png')->imageBackend('imagick')->size(300)->margin(4)
            ->mergeString(self::fixture('logo.png'), .25)
            ->generate(self::TEXT);

        $image = imagecreatefromstring($png);
        $this->assertNotFalse($image);
        $this->assertSame([29, 78, 216], $this->rgb($image, 150, 128));
        $this->assertSame(self::TEXT, self::decode($png));
    }

    public function test_svg_codes_embed_the_logo(): void
    {
        $svg = (string) (new Generator)->size(300)->mergeString(self::fixture('wide-logo.jpg'), .3)->generate(self::TEXT);

        $this->assertStringContainsString('xmlns:xlink="http://www.w3.org/1999/xlink"', $svg);
        $this->assertStringContainsString('<image x="105" y="120" width="90" height="60" preserveAspectRatio="xMidYMid meet" xlink:href="data:image/jpeg;base64,', $svg);
        $this->assertStringEndsWith("</svg>\n", $svg);
        $this->assertNotFalse(simplexml_load_string($svg));
    }

    public function test_svg_codes_take_svg_logos(): void
    {
        $svg = (string) (new Generator)->size(400)->mergeString(self::fixture('logo.svg'), .25)->generate(self::TEXT);

        // A 40×20 view box: 100×50 at 25% of 400.
        $this->assertStringContainsString('<image x="150" y="175" width="100" height="50" preserveAspectRatio="xMidYMid meet" xlink:href="data:image/svg+xml;base64,'.base64_encode(self::fixture('logo.svg')).'"/>', $svg);
    }

    public function test_png_codes_refuse_svg_logos_with_a_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SVG logo needs an SVG code');

        (new Generator)->format('png')->imageBackend('gd')->mergeString(self::fixture('logo.svg'))->generate(self::TEXT);
    }

    public function test_eps_codes_are_left_without_the_logo_as_before(): void
    {
        $eps = (string) (new Generator)->format('eps')->mergeString(self::fixture('logo.png'))->generate(self::TEXT);

        $this->assertStringStartsWith('%!PS-Adobe-3.0 EPSF-3.0', $eps);
    }

    /**
     * @param  array{int, int, int}  $expected
     * @param  array{int, int, int}  $actual
     */
    private function assertColor(array $expected, array $actual): void
    {
        foreach ($expected as $channel => $value) {
            $this->assertEqualsWithDelta($value, $actual[$channel], 3);
        }
    }

    /**
     * @return array{int, int, int}
     */
    private function rgb(\GdImage $image, int $x, int $y): array
    {
        $color = imagecolorsforindex($image, imagecolorat($image, $x, $y));

        return [$color['red'], $color['green'], $color['blue']];
    }

    private function level(Generator $generator): ?ErrorCorrectionLevel
    {
        return (new \ReflectionMethod($generator, 'errorCorrectionFor'))->invoke($generator);
    }
}
