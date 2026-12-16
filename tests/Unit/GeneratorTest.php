<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Unit;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Exception\WriterException;
use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Eye\CompositeEye;
use BaconQrCode\Renderer\Eye\ModuleEye;
use BaconQrCode\Renderer\Eye\PointyEye;
use BaconQrCode\Renderer\Eye\SimpleCircleEye;
use BaconQrCode\Renderer\Eye\SquareEye;
use BaconQrCode\Renderer\Image\EpsImageBackEnd;
use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\Module\DotsModule;
use BaconQrCode\Renderer\Module\RoundnessModule;
use BaconQrCode\Renderer\Module\SquareModule;
use BaconQrCode\Renderer\RendererStyle\GradientType;
use BadMethodCallException;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Ruvelo\QrCode\DataTypes\DataTypeInterface;
use Ruvelo\QrCode\Eye\RoundedEye;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\Renderer\GdImageBackEnd;
use Ruvelo\QrCode\Tests\TestCase;

/**
 * simple-qrcode's methods, defaults and answers, and what this package adds.
 */
final class GeneratorTest extends TestCase
{
    protected function tearDown(): void
    {
        Generator::flushMacros();

        parent::tearDown();
    }

    public function test_the_chainable_methods_return_the_generator(): void
    {
        $generator = new Generator;

        $this->assertSame($generator, $generator->size(100));
        $this->assertSame($generator, $generator->format('png'));
        $this->assertSame($generator, $generator->color(255, 255, 255));
        $this->assertSame($generator, $generator->backgroundColor(255, 255, 255));
        $this->assertSame($generator, $generator->eyeColor(0, 255, 255, 255, 0, 0, 0));
        $this->assertSame($generator, $generator->gradient(255, 255, 255, 0, 0, 0, 'vertical'));
        $this->assertSame($generator, $generator->eye('circle'));
        $this->assertSame($generator, $generator->style('round'));
        $this->assertSame($generator, $generator->encoding('UTF-8'));
        $this->assertSame($generator, $generator->errorCorrection('H'));
        $this->assertSame($generator, $generator->margin(2));
        $this->assertSame($generator, $generator->mergeString(self::fixture('logo.png')));
    }

    public function test_the_defaults_are_simple_qrcodes(): void
    {
        $generator = new Generator;
        $style = $generator->getRendererStyle();

        $this->assertSame(100, $style->getSize());
        $this->assertSame(0, $style->getMargin());
        $this->assertInstanceOf(SquareModule::class, $style->getModule());
        $this->assertInstanceOf(ModuleEye::class, $style->getEye());
        $this->assertInstanceOf(SvgImageBackEnd::class, $generator->getFormatter());
        $this->assertSame('image/svg+xml', $generator->mimeType());
        $this->assertEquals(new Rgb(0, 0, 0), $generator->getFill()->getForegroundColor());
        $this->assertEquals(new Rgb(255, 255, 255), $generator->getFill()->getBackgroundColor());
    }

    public function test_generate_returns_html_for_blade(): void
    {
        $svg = (new Generator)->generate('https://example.com');

        $this->assertInstanceOf(HtmlString::class, $svg);
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', (string) $svg);
        $this->assertStringContainsString('width="100" height="100"', (string) $svg);
    }

    public function test_generate_writes_a_file_when_given_a_filename(): void
    {
        $path = sys_get_temp_dir().'/ruvelo-qrcode-'.uniqid().'.svg';

        try {
            $this->assertNull((new Generator)->generate('https://example.com', $path));
            $this->assertStringContainsString('<svg', (string) file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_size_and_margin_reach_the_renderer(): void
    {
        $style = (new Generator)->size(250)->margin(4)->getRendererStyle();

        $this->assertSame(250, $style->getSize());
        $this->assertSame(4, $style->getMargin());
    }

    public function test_formats_pick_their_back_end(): void
    {
        $this->assertInstanceOf(SvgImageBackEnd::class, (new Generator)->format('svg')->getFormatter());
        $this->assertInstanceOf(EpsImageBackEnd::class, (new Generator)->format('eps')->getFormatter());
        $this->assertInstanceOf(GdImageBackEnd::class, (new Generator)->format('png')->imageBackend('gd')->getFormatter());
        $this->assertInstanceOf(GdImageBackEnd::class, (new Generator)->format('WEBP')->imageBackend('gd')->getFormatter());
        $this->assertSame('image/webp', (new Generator)->format('webp')->mimeType());
        $this->assertSame('application/postscript', (new Generator)->format('eps')->mimeType());
    }

    public function test_png_uses_imagick_when_it_is_loaded_and_gd_otherwise(): void
    {
        $expected = extension_loaded('imagick') ? ImagickImageBackEnd::class : GdImageBackEnd::class;

        $this->assertInstanceOf($expected, (new Generator)->format('png')->getFormatter());
    }

    public function test_unknown_formats_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->format('gif');
    }

    public function test_colors_take_rgb_and_alpha_as_before(): void
    {
        $generator = (new Generator)->color(255, 0, 0, 25)->backgroundColor(0, 0, 255);
        $foreground = $generator->getFill()->getForegroundColor();

        $this->assertInstanceOf(Alpha::class, $foreground);
        $this->assertSame(25, $foreground->getAlpha());
        $this->assertSame(255, $foreground->toRgb()->getRed());
        $this->assertEquals(new Rgb(0, 0, 255), $generator->getFill()->getBackgroundColor());
    }

    public function test_colors_take_hex_too(): void
    {
        $this->assertEquals(new Rgb(29, 78, 216), (new Generator)->color('#1d4ed8')->getFill()->getForegroundColor());
        $this->assertEquals(new Rgb(255, 0, 0), (new Generator)->color('f00')->getFill()->getForegroundColor());
        $this->assertEquals(new Alpha(50, new Rgb(29, 78, 216)), (new Generator)->color('#1d4ed880')->getFill()->getForegroundColor());
        $this->assertEquals(new Alpha(0, new Rgb(255, 255, 255)), (new Generator)->backgroundColor('#fff', alpha: 0)->getFill()->getBackgroundColor());
    }

    public function test_bad_hex_colors_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->color('#12345');
    }

    public function test_eye_color_colors_the_eyes_as_simple_qrcode_did(): void
    {
        // simple-qrcode's "inner" color lands on the ring: kept, so codes look as they did.
        $generator = (new Generator)->eyeColor(0, 0, 0, 0, 255, 255, 255)->eyeColor(2, 10, 20, 30, 40, 50, 60);
        $topLeft = $generator->getFill()->getTopLeftEyeFill();
        $bottomLeft = $generator->getFill()->getBottomLeftEyeFill();

        $this->assertEquals(new Rgb(0, 0, 0), $topLeft->getExternalColor());
        $this->assertEquals(new Rgb(255, 255, 255), $topLeft->getInternalColor());
        $this->assertEquals(new Rgb(10, 20, 30), $bottomLeft->getExternalColor());
        $this->assertEquals(new Rgb(40, 50, 60), $bottomLeft->getInternalColor());
        $this->assertTrue($generator->getFill()->getTopRightEyeFill()->inheritsBothColors());
    }

    public function test_eye_color_refuses_a_fourth_eye(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->eyeColor(3, 0, 0, 0);
    }

    public function test_eye_fill_colors_rings_and_centers_by_name(): void
    {
        $fill = (new Generator)->eyeFill('#dc2626', '#111827')->getFill();

        foreach ([$fill->getTopLeftEyeFill(), $fill->getTopRightEyeFill(), $fill->getBottomLeftEyeFill()] as $eye) {
            $this->assertEquals(new Rgb(220, 38, 38), $eye->getExternalColor());
            $this->assertEquals(new Rgb(17, 24, 39), $eye->getInternalColor());
        }

        $fill = (new Generator)->eyeFill('#16a34a', eye: 1)->getFill();

        $this->assertTrue($fill->getTopLeftEyeFill()->inheritsBothColors());
        $this->assertEquals(new Rgb(22, 163, 74), $fill->getTopRightEyeFill()->getInternalColor());
    }

    /**
     * @return array<string, array{string, GradientType}>
     */
    public static function gradients(): array
    {
        return [
            'vertical' => ['vertical', GradientType::VERTICAL()],
            'horizontal' => ['horizontal', GradientType::HORIZONTAL()],
            'diagonal' => ['diagonal', GradientType::DIAGONAL()],
            'inverse diagonal' => ['inverse_diagonal', GradientType::INVERSE_DIAGONAL()],
            'radial, upper case' => ['RADIAL', GradientType::RADIAL()],
        ];
    }

    #[DataProvider('gradients')]
    public function test_gradients_take_rgb_as_before(string $type, GradientType $expected): void
    {
        $fill = (new Generator)->gradient(0, 0, 0, 255, 255, 255, $type)->getFill();

        $this->assertTrue($fill->hasGradientFill());
        $this->assertSame($expected, $fill->getForegroundGradient()->getType());
        $this->assertEquals(new Rgb(255, 255, 255), $fill->getForegroundGradient()->getEndColor());
    }

    public function test_gradients_take_hex_too(): void
    {
        $gradient = (new Generator)->gradient('#7c3aed', '#0ea5e9', 'inverse-diagonal')->getFill()->getForegroundGradient();

        $this->assertEquals(new Rgb(124, 58, 237), $gradient->getStartColor());
        $this->assertEquals(new Rgb(14, 165, 233), $gradient->getEndColor());
        $this->assertSame(GradientType::INVERSE_DIAGONAL(), $gradient->getType());
    }

    public function test_unknown_gradients_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->gradient(0, 0, 0, 255, 255, 255, 'spiral');
    }

    public function test_eye_styles(): void
    {
        $this->assertSame(SquareEye::instance(), (new Generator)->eye('square')->getEye());
        $this->assertSame(SimpleCircleEye::instance(), (new Generator)->eye('circle')->getEye());
        $this->assertSame(RoundedEye::instance(), (new Generator)->eye('rounded')->getEye());
        $this->assertSame(PointyEye::instance(), (new Generator)->eye('pointy')->getEye());
        $this->assertInstanceOf(CompositeEye::class, (new Generator)->eye('rounded', 'circle')->getEye());
    }

    public function test_unknown_eye_styles_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->eye('triangle');
    }

    public function test_module_styles(): void
    {
        $this->assertInstanceOf(SquareModule::class, (new Generator)->style('square')->getModule());
        $this->assertInstanceOf(DotsModule::class, (new Generator)->style('dot', .8)->getModule());
        $this->assertInstanceOf(RoundnessModule::class, (new Generator)->style('round', .3)->getModule());
        // With no eye style, the eyes are drawn with the modules' style.
        $this->assertInstanceOf(ModuleEye::class, (new Generator)->style('dot')->getEye());
    }

    public function test_module_styles_are_checked_as_before(): void
    {
        $this->assertThrows(fn () => (new Generator)->style('star'), InvalidArgumentException::class);
        $this->assertThrows(fn () => (new Generator)->style('dot', 1), InvalidArgumentException::class);
        $this->assertThrows(fn () => (new Generator)->style('dot', -.1), InvalidArgumentException::class);
    }

    public function test_error_correction_levels(): void
    {
        foreach (['L', 'm', 'Q', 'H'] as $level) {
            $generator = (new Generator)->errorCorrection($level);
            $property = (new \ReflectionProperty($generator, 'errorCorrection'))->getValue($generator);

            $this->assertSame(ErrorCorrectionLevel::{strtoupper($level)}(), $property);
        }

        $this->expectException(InvalidArgumentException::class);
        (new Generator)->errorCorrection('X');
    }

    public function test_text_beyond_ascii_is_encoded_as_utf_8(): void
    {
        foreach (['Grüße aus Köln', 'Prix : 12 €', '東京タワー', 'Привет', '👋'] as $text) {
            $png = (string) (new Generator)->format('png')->imageBackend('gd')->size(300)->margin(4)->generate($text);

            $this->assertSame($text, self::decode($png), $text);
        }
    }

    public function test_ascii_is_encoded_as_simple_qrcode_encoded_it(): void
    {
        $this->assertSame(
            (string) (new Generator)->encoding('ISO-8859-1')->generate('https://example.com/?a=1'),
            (string) (new Generator)->generate('https://example.com/?a=1'),
        );
    }

    public function test_an_encoding_set_by_hand_is_kept(): void
    {
        $this->expectException(WriterException::class);

        (new Generator)->encoding('ISO-8859-1')->generate('東京');
    }

    public function test_data_types_are_found_whatever_their_case(): void
    {
        foreach (['wiFi', 'wifi', 'WIFI', 'WiFi'] as $method) {
            $svg = (new Generator)->{$method}(['ssid' => 'Office']);

            $this->assertInstanceOf(HtmlString::class, $svg, $method);
        }

        $this->assertInstanceOf(HtmlString::class, (new Generator)->btc('1BoatSLRHtKNngkdXEeobR76b53LETtpyT'));
        $this->assertInstanceOf(HtmlString::class, (new Generator)->sms('555-555-5555'));
    }

    public function test_unknown_methods_throw_bad_method_call(): void
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('notADataType');

        (new Generator)->notADataType('x');
    }

    public function test_data_types_of_your_own(): void
    {
        $class = new class implements DataTypeInterface
        {
            private string $key = '';

            public function create(array $arguments): void
            {
                $this->key = (string) ($arguments['key'] ?? $arguments[0]);
            }

            public function __toString(): string
            {
                return 'pix:'.$this->key;
            }
        };

        Generator::dataType('pix', $class::class);

        $png = (string) (new Generator)->format('png')->imageBackend('gd')->size(250)->margin(4)->pix(key: 'abc-123');

        $this->assertSame('pix:abc-123', self::decode($png));
        $this->expectException(InvalidArgumentException::class);
        Generator::dataType('nope', \stdClass::class);
    }

    public function test_macros(): void
    {
        Generator::macro('brand', fn (): Generator => $this->color('#1d4ed8')->eye('rounded')->margin(1));

        $generator = (new Generator)->brand();

        $this->assertInstanceOf(Generator::class, $generator);
        $this->assertEquals(new Rgb(29, 78, 216), $generator->getFill()->getForegroundColor());
        $this->assertSame(RoundedEye::instance(), $generator->getEye());
    }

    public function test_merge_reads_from_the_project_root_as_before(): void
    {
        $directory = $this->app->basePath('qrcode-test-'.uniqid());
        mkdir($directory);
        copy(__DIR__.'/../Fixtures/logo.png', $directory.'/logo.png');

        try {
            // simple-qrcode prepended base_path(): a leading slash was needed, and still works.
            $withSlash = (new Generator)->merge('/'.basename($directory).'/logo.png');
            $withoutSlash = (new Generator)->merge(basename($directory).'/logo.png');
            $absolute = (new Generator)->merge($directory.'/logo.png', .3, true);

            foreach ([$withSlash, $withoutSlash, $absolute] as $generator) {
                $this->assertSame(self::fixture('logo.png'), (new \ReflectionProperty($generator, 'imageMerge'))->getValue($generator));
            }
        } finally {
            @unlink($directory.'/logo.png');
            @rmdir($directory);
        }
    }

    public function test_merge_refuses_what_it_cannot_read(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->merge('/no/such/logo.png');
    }

    public function test_merge_refuses_a_percentage_over_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Generator)->mergeString(self::fixture('logo.png'), 1.5);
    }
}
