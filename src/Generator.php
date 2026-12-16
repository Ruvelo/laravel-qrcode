<?php

declare(strict_types=1);

namespace Ruvelo\QrCode;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\ColorInterface;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Eye\CompositeEye;
use BaconQrCode\Renderer\Eye\EyeInterface;
use BaconQrCode\Renderer\Eye\ModuleEye;
use BaconQrCode\Renderer\Eye\PointyEye;
use BaconQrCode\Renderer\Eye\SimpleCircleEye;
use BaconQrCode\Renderer\Eye\SquareEye;
use BaconQrCode\Renderer\Image\EpsImageBackEnd;
use BaconQrCode\Renderer\Image\ImageBackEndInterface;
use BaconQrCode\Renderer\Image\ImagickImageBackEnd;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Module\DotsModule;
use BaconQrCode\Renderer\Module\ModuleInterface;
use BaconQrCode\Renderer\Module\RoundnessModule;
use BaconQrCode\Renderer\Module\SquareModule;
use BaconQrCode\Renderer\RendererStyle\EyeFill;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\Gradient;
use BaconQrCode\Renderer\RendererStyle\GradientType;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use BadMethodCallException;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use RuntimeException;
use Ruvelo\QrCode\DataTypes\BTC;
use Ruvelo\QrCode\DataTypes\CalendarEvent;
use Ruvelo\QrCode\DataTypes\DataTypeInterface;
use Ruvelo\QrCode\DataTypes\Email;
use Ruvelo\QrCode\DataTypes\Geo;
use Ruvelo\QrCode\DataTypes\OneTimePassword;
use Ruvelo\QrCode\DataTypes\PhoneNumber;
use Ruvelo\QrCode\DataTypes\PrefersSettings;
use Ruvelo\QrCode\DataTypes\SepaTransfer;
use Ruvelo\QrCode\DataTypes\SMS;
use Ruvelo\QrCode\DataTypes\VCard;
use Ruvelo\QrCode\DataTypes\WiFi;
use Ruvelo\QrCode\Eye\RoundedEye;
use Ruvelo\QrCode\Merge\LogoMerger;
use Ruvelo\QrCode\Renderer\GdImageBackEnd;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Makes QR codes. Its methods are simplesoftwareio/simple-qrcode's, with the
 * same names, arguments and defaults, so code written for it runs as is.
 *
 * @method HtmlString|null email(string $email, ?string $subject = null, ?string $body = null)
 * @method HtmlString|null phoneNumber(string $phoneNumber)
 * @method HtmlString|null SMS(string $phoneNumber, ?string $message = null)
 * @method HtmlString|null geo(float|string $latitude, float|string $longitude)
 * @method HtmlString|null wiFi(array{encryption?: string, ssid?: string, password?: string, hidden?: bool|string} $network)
 * @method HtmlString|null BTC(string $address, float|string|null $amount = null, array{label?: string, message?: string, returnAddress?: string} $options = [])
 * @method HtmlString|null vCard(array<string, mixed> $contact)
 * @method HtmlString|null event(array<string, mixed> $event)
 * @method HtmlString|null sepa(array<string, mixed> $transfer)
 * @method HtmlString|null otp(array<string, mixed> $account)
 */
class Generator
{
    use Macroable {
        __call as macroCall;
    }

    /** The formats simple-qrcode drew, and WebP. */
    public const FORMATS = ['svg', 'eps', 'png', 'webp'];

    private const MIME_TYPES = [
        'svg' => 'image/svg+xml',
        'eps' => 'application/postscript',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    private const GRADIENTS = ['vertical', 'horizontal', 'diagonal', 'inverse_diagonal', 'radial'];

    private const EYES = ['square', 'circle', 'rounded', 'pointy'];

    /** @var array<string, class-string<DataTypeInterface>> Lower-case method name => class */
    private const DATA_TYPES = [
        'btc' => BTC::class,
        'email' => Email::class,
        'geo' => Geo::class,
        'phonenumber' => PhoneNumber::class,
        'sms' => SMS::class,
        'wifi' => WiFi::class,
        'vcard' => VCard::class,
        'event' => CalendarEvent::class,
        'calendarevent' => CalendarEvent::class,
        'sepa' => SepaTransfer::class,
        'epc' => SepaTransfer::class,
        'otp' => OneTimePassword::class,
    ];

    /** @var array<string, class-string<DataTypeInterface>> Data types added with dataType() */
    protected static array $dataTypes = [];

    protected string $format = 'svg';

    protected int $pixels = 100;

    protected int $margin = 0;

    /** Null until set: bacon-qr-code then uses L, and this package H when a logo is merged. */
    protected ?ErrorCorrectionLevel $errorCorrection = null;

    protected string $encoding = Encoder::DEFAULT_BYTE_MODE_ENCODING;

    /** Whether encoding() was called: until it is, text beyond ASCII is written as UTF-8. */
    protected bool $encodingChosen = false;

    protected string $style = 'square';

    protected ?float $styleSize = null;

    protected ?string $eyeStyle = null;

    protected ?string $innerEyeStyle = null;

    protected ?ColorInterface $color = null;

    protected ?ColorInterface $backgroundColor = null;

    /** @var array<int, EyeFill> */
    protected array $eyeColors = [];

    protected ?Gradient $gradient = null;

    protected ?string $imageMerge = null;

    protected float $imagePercentage = .2;

    /** 'auto' (imagick when it's loaded, GD otherwise), 'imagick' or 'gd'. */
    protected string $imageBackend = 'auto';

    /** @var array{encoding: ?string, errorCorrection: ?string} From the data type being generated */
    private array $preferred = ['encoding' => null, 'errorCorrection' => null];

    /**
     * Generates a code from a data type, such as QrCode::wiFi([...]) or
     * QrCode::vCard([...]), or calls a macro. The names are matched whatever
     * their case: wifi(), WiFi() and wiFi() are the same.
     *
     * @param  array<int|string, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $arguments);
        }

        $dataType = $this->createClass($method);
        $dataType->create($arguments);

        if ($dataType instanceof PrefersSettings) {
            $this->preferred = [
                'encoding' => $dataType->preferredEncoding(),
                'errorCorrection' => $dataType->preferredErrorCorrection(),
            ];
        }

        try {
            return $this->generate((string) $dataType);
        } finally {
            $this->preferred = ['encoding' => null, 'errorCorrection' => null];
        }
    }

    /**
     * Teaches the generator a data type of your own: QrCode::dataType('pix',
     * PixPayment::class), then QrCode::pix(...).
     *
     * @param  class-string<DataTypeInterface>  $class
     */
    public static function dataType(string $name, string $class): void
    {
        if (! is_a($class, DataTypeInterface::class, true)) {
            throw new InvalidArgumentException("{$class} has to implement ".DataTypeInterface::class.'.');
        }

        static::$dataTypes[strtolower($name)] = $class;
    }

    /**
     * The code, as HTML-safe markup for {{ }} in Blade (an SVG, or the bytes
     * of a PNG, WebP or EPS); or, given a filename, written to that file.
     */
    public function generate(string $text, ?string $filename = null): ?HtmlString
    {
        $qrCode = $this->render($text);

        if ($filename !== null && $filename !== '') {
            if (file_put_contents($filename, $qrCode) === false) {
                throw new RuntimeException("Couldn't write the QR code to {$filename}.");
            }

            return null;
        }

        return new HtmlString($qrCode);
    }

    /**
     * The code as a data: URI, for an <img> src, an email or a PDF.
     */
    public function dataUri(string $text): string
    {
        return 'data:'.$this->mimeType().';base64,'.base64_encode($this->render($text));
    }

    /**
     * The code as an HTTP response, with its content type.
     *
     * @param  array<string, string>  $headers
     */
    public function response(string $text, int $status = 200, array $headers = []): Response
    {
        return new Response($this->render($text), $status, $headers + [
            'Content-Type' => $this->mimeType(),
        ]);
    }

    /**
     * The code as a download, named qrcode.svg (or .png...) unless named.
     *
     * @param  array<string, string>  $headers
     */
    public function download(string $text, ?string $filename = null, array $headers = []): Response
    {
        $filename ??= 'qrcode.'.$this->format;
        $fallback = str_replace(['/', '\\', '%'], '-', Str::ascii($filename));

        return $this->response($text, 200, $headers + [
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename, $fallback),
        ]);
    }

    /**
     * Writes the code to a filesystem disk (the default disk unless named),
     * and answers its path, or false when the disk refused it.
     *
     * @param  array<string, mixed>|string  $options  Passed on to the disk, such as 'public' visibility
     */
    public function store(string $text, string $path, ?string $disk = null, array|string $options = []): string|false
    {
        return Storage::disk($disk)->put($path, $this->render($text), $options) ? $path : false;
    }

    /**
     * Puts an image in the middle of the code: a path from the project's root
     * (simple-qrcode's /public/logo.png works as it did), or, with $absolute,
     * a full path or URL. Codes with a logo use error correction H, unless
     * another level is chosen, so they still scan.
     */
    public function merge(string $filepath, float $percentage = .2, bool $absolute = false): self
    {
        if (! $absolute) {
            $app = Container::getInstance();

            if ($app instanceof Application) {
                $filepath = $app->basePath($filepath);
            }
        }

        $content = @file_get_contents($filepath);

        if ($content === false) {
            throw new InvalidArgumentException("Couldn't read the image to merge: {$filepath}.");
        }

        return $this->mergeString($content, $percentage);
    }

    /**
     * Puts an image, from its contents, in the middle of the code.
     */
    public function mergeString(string $content, float $percentage = .2): self
    {
        if ($percentage > 1) {
            throw new InvalidArgumentException('$percentage must be less than 1');
        }

        $this->imageMerge = $content;
        $this->imagePercentage = $percentage;

        return $this;
    }

    public function size(int $pixels): self
    {
        $this->pixels = $pixels;

        return $this;
    }

    /**
     * svg (the default), eps, png or webp.
     */
    public function format(string $format): self
    {
        $format = strtolower($format);

        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("\$format must be svg, eps, png or webp. {$format} is not valid.");
        }

        $this->format = $format;

        return $this;
    }

    /**
     * The modules' color: red, green, blue 0-255 and alpha 0-100 (100 is
     * opaque), or a hex color such as '#1d4ed8' or '#1d4ed880'.
     */
    public function color(int|string $red, ?int $green = null, ?int $blue = null, ?int $alpha = null): self
    {
        $this->color = $this->colorFrom($red, $green, $blue, $alpha);

        return $this;
    }

    /**
     * The background's color, as color() takes it. Alpha 0 is transparent.
     */
    public function backgroundColor(int|string $red, ?int $green = null, ?int $blue = null, ?int $alpha = null): self
    {
        $this->backgroundColor = $this->colorFrom($red, $green, $blue, $alpha);

        return $this;
    }

    /**
     * One eye's colors, exactly as simple-qrcode drew them: despite the
     * names, the first color is the eye's ring and the second its center.
     * eyeFill() takes them by what they color, and hex colors.
     *
     * @param  int  $eyeNumber  0 top left, 1 top right, 2 bottom left
     */
    public function eyeColor(int $eyeNumber, int $innerRed, int $innerGreen, int $innerBlue, int $outterRed = 0, int $outterGreen = 0, int $outterBlue = 0): self
    {
        if ($eyeNumber < 0 || $eyeNumber > 2) {
            throw new InvalidArgumentException("\$eyeNumber must be 0, 1, or 2.  {$eyeNumber} is not valid.");
        }

        $this->eyeColors[$eyeNumber] = new EyeFill(
            $this->createColor($innerRed, $innerGreen, $innerBlue),
            $this->createColor($outterRed, $outterGreen, $outterBlue),
        );

        return $this;
    }

    /**
     * The eyes' colors: their ring, and the square or dot in their middle
     * (the ring's color when left out). Every eye, or only the one numbered:
     * 0 top left, 1 top right, 2 bottom left.
     */
    public function eyeFill(string $outer, ?string $inner = null, ?int $eye = null): self
    {
        if ($eye !== null && ($eye < 0 || $eye > 2)) {
            throw new InvalidArgumentException("\$eye must be 0, 1 or 2. {$eye} is not valid.");
        }

        $fill = new EyeFill($this->colorFrom($outer), $this->colorFrom($inner ?? $outer));

        foreach ($eye === null ? [0, 1, 2] : [$eye] as $number) {
            $this->eyeColors[$number] = $fill;
        }

        return $this;
    }

    /**
     * A gradient across the modules: gradient(r, g, b, r, g, b, 'vertical')
     * as simple-qrcode took it, or gradient('#7c3aed', '#0ea5e9', 'radial').
     * Types: vertical, horizontal, diagonal, inverse_diagonal, radial.
     */
    public function gradient(int|string $startRed, int|string $startGreen, int|string $startBlue, int|string|null $endRed = null, ?int $endGreen = null, ?int $endBlue = null, ?string $type = null): self
    {
        if (is_string($startRed)) {
            if (! is_string($startGreen) || ! is_string($startBlue) || $endRed !== null) {
                throw new InvalidArgumentException('Give gradient() two colors and a type: gradient(\'#7c3aed\', \'#0ea5e9\', \'radial\').');
            }

            [$start, $end, $type] = [$this->colorFrom($startRed), $this->colorFrom($startGreen), $startBlue];
        } else {
            if (! is_int($startGreen) || ! is_int($startBlue) || ! is_int($endRed) || $endGreen === null || $endBlue === null || $type === null) {
                throw new InvalidArgumentException('Give gradient() two colors and a type: gradient(r, g, b, r, g, b, \'vertical\').');
            }

            [$start, $end] = [$this->createColor($startRed, $startGreen, $startBlue), $this->createColor($endRed, $endGreen, $endBlue)];
        }

        $key = str_replace('-', '_', strtolower($type));

        if (! in_array($key, self::GRADIENTS, true)) {
            throw new InvalidArgumentException("\$type must be vertical, horizontal, diagonal, inverse_diagonal or radial. {$type} is not valid.");
        }

        $this->gradient = new Gradient($start, $end, GradientType::{strtoupper($key)}());

        return $this;
    }

    /**
     * The eyes' shape: square, circle, rounded or pointy. A second style
     * shapes their middle on its own: eye('rounded', 'circle').
     */
    public function eye(string $style, ?string $inner = null): self
    {
        foreach (array_filter([$style, $inner], is_string(...)) as $value) {
            if (! in_array($value, self::EYES, true)) {
                throw new InvalidArgumentException("\$style must be square, circle, rounded or pointy. {$value} is not a valid eye style.");
            }
        }

        $this->eyeStyle = $style;
        $this->innerEyeStyle = $inner;

        return $this;
    }

    /**
     * The modules' shape: square, dot or round, with the dots' size or the
     * corners' roundness, from 0 to 1 (exclusive).
     */
    public function style(string $style, float $size = 0.5): self
    {
        if (! in_array($style, ['square', 'dot', 'round'], true)) {
            throw new InvalidArgumentException("\$style must be square, dot, or round. {$style} is not a valid.");
        }

        if ($size < 0 || $size >= 1) {
            throw new InvalidArgumentException("\$size must be between 0 and 1.  {$size} is not valid.");
        }

        $this->style = $style;
        $this->styleSize = $size;

        return $this;
    }

    /**
     * The character encoding, such as UTF-8 or ISO-8859-1. Until it's set,
     * ASCII text is encoded as simple-qrcode encoded it (ISO-8859-1), and
     * anything else as UTF-8.
     */
    public function encoding(string $encoding): self
    {
        $this->encoding = strtoupper($encoding);
        $this->encodingChosen = true;

        return $this;
    }

    /**
     * L (7% of the code can be lost and it still scans), M (15%), Q (25%) or H (30%).
     */
    public function errorCorrection(string $errorCorrection): self
    {
        $this->errorCorrection = $this->errorCorrectionLevel($errorCorrection);

        return $this;
    }

    /**
     * The quiet zone around the code, in modules. Scanners want 4; the default, 0, is simple-qrcode's.
     */
    public function margin(int $margin): self
    {
        $this->margin = $margin;

        return $this;
    }

    /**
     * What draws PNG and WebP: 'imagick', 'gd', or 'auto' for imagick when
     * it's loaded and GD otherwise. GD draws every style imagick does.
     */
    public function imageBackend(string $backend): self
    {
        $backend = strtolower($backend);

        if (! in_array($backend, ['auto', 'imagick', 'gd'], true)) {
            throw new InvalidArgumentException("The image backend must be auto, imagick or gd. {$backend} is not valid.");
        }

        $this->imageBackend = $backend;

        return $this;
    }

    /**
     * image/svg+xml, image/png, image/webp or application/postscript.
     */
    public function mimeType(): string
    {
        return self::MIME_TYPES[$this->format];
    }

    public function getFormat(): string
    {
        return $this->format;
    }

    public function getSize(): int
    {
        return $this->pixels;
    }

    public function getWriter(ImageRenderer $renderer): Writer
    {
        return new Writer($renderer);
    }

    public function getRenderer(): ImageRenderer
    {
        return new ImageRenderer($this->getRendererStyle(), $this->getFormatter());
    }

    public function getRendererStyle(): RendererStyle
    {
        return new RendererStyle($this->pixels, $this->margin, $this->getModule(), $this->getEye(), $this->getFill());
    }

    public function getFormatter(): ImageBackEndInterface
    {
        return match ($this->format) {
            'png', 'webp' => $this->rasterBackEnd($this->format),
            'eps' => new EpsImageBackEnd,
            default => new SvgImageBackEnd,
        };
    }

    public function getModule(): ModuleInterface
    {
        return match ($this->style) {
            'dot' => new DotsModule((float) $this->styleSize),
            'round' => new RoundnessModule((float) $this->styleSize),
            default => SquareModule::instance(),
        };
    }

    public function getEye(): EyeInterface
    {
        if ($this->eyeStyle === null) {
            return new ModuleEye($this->getModule());
        }

        $outer = self::eyeShape($this->eyeStyle);

        return $this->innerEyeStyle === null ? $outer : new CompositeEye($outer, self::eyeShape($this->innerEyeStyle));
    }

    public function getFill(): Fill
    {
        $foregroundColor = $this->color ?? new Rgb(0, 0, 0);
        $backgroundColor = $this->backgroundColor ?? new Rgb(255, 255, 255);
        $eye0 = $this->eyeColors[0] ?? EyeFill::inherit();
        $eye1 = $this->eyeColors[1] ?? EyeFill::inherit();
        $eye2 = $this->eyeColors[2] ?? EyeFill::inherit();

        if ($this->gradient !== null) {
            return Fill::withForegroundGradient($backgroundColor, $this->gradient, $eye0, $eye1, $eye2);
        }

        return Fill::withForegroundColor($backgroundColor, $foregroundColor, $eye0, $eye1, $eye2);
    }

    public function createColor(int $red, int $green, int $blue, ?int $alpha = null): ColorInterface
    {
        if ($alpha === null) {
            return new Rgb($red, $green, $blue);
        }

        return new Alpha($alpha, new Rgb($red, $green, $blue));
    }

    /**
     * The code's bytes: an SVG document, a PNG, a WebP or an EPS.
     */
    protected function render(string $text): string
    {
        $qrCode = $this->getWriter($this->getRenderer())->writeString($text, $this->encodingFor($text), $this->errorCorrectionFor());

        if ($this->imageMerge !== null) {
            $qrCode = (new LogoMerger)->merge($qrCode, $this->format, $this->imageMerge, $this->imagePercentage);
        }

        return $qrCode;
    }

    protected function createClass(string $method): DataTypeInterface
    {
        $class = $this->formatClass($method);

        if ($class === null || ! class_exists($class)) {
            throw new BadMethodCallException(sprintf('Call to undefined method %s::%s()', static::class, $method));
        }

        $dataType = new $class;

        if (! $dataType instanceof DataTypeInterface) {
            throw new BadMethodCallException("{$class} isn't a data type.");
        }

        return $dataType;
    }

    /** @return class-string|null */
    protected function formatClass(string $method): ?string
    {
        $name = strtolower($method);

        return static::$dataTypes[$name] ?? self::DATA_TYPES[$name] ?? null;
    }

    private function encodingFor(string $text): string
    {
        if ($this->encodingChosen) {
            return $this->encoding;
        }

        if ($this->preferred['encoding'] !== null) {
            return $this->preferred['encoding'];
        }

        // ASCII reads the same either way, and stays byte for byte what
        // simple-qrcode made. Beyond it, UTF-8, which scanners read right,
        // where ISO-8859-1 turned ü into ? and couldn't hold € at all.
        return preg_match('/[^\x00-\x7F]/', $text) === 1 ? 'UTF-8' : $this->encoding;
    }

    private function errorCorrectionFor(): ?ErrorCorrectionLevel
    {
        if ($this->errorCorrection !== null) {
            return $this->errorCorrection;
        }

        // A logo hides modules: H recovers up to 30% of them.
        if ($this->imageMerge !== null && $this->format !== 'eps') {
            return ErrorCorrectionLevel::H();
        }

        return $this->preferred['errorCorrection'] !== null ? $this->errorCorrectionLevel($this->preferred['errorCorrection']) : null;
    }

    private function errorCorrectionLevel(string $level): ErrorCorrectionLevel
    {
        $level = strtoupper($level);

        if (! in_array($level, ['L', 'M', 'Q', 'H'], true)) {
            throw new InvalidArgumentException("\$errorCorrection must be L, M, Q or H. {$level} is not valid.");
        }

        return ErrorCorrectionLevel::{$level}();
    }

    private function rasterBackEnd(string $format): ImageBackEndInterface
    {
        $imagick = $this->imageBackend === 'imagick'
            || ($this->imageBackend === 'auto' && extension_loaded('imagick'));

        if ($imagick) {
            return new ImagickImageBackEnd($format);
        }

        /** @var 'png'|'webp' $format */
        return new GdImageBackEnd($format);
    }

    private function colorFrom(int|string $red, ?int $green = null, ?int $blue = null, ?int $alpha = null): ColorInterface
    {
        if (is_int($red)) {
            if ($green === null || $blue === null) {
                throw new InvalidArgumentException('Give a color as red, green and blue, or as a hex string such as \'#1d4ed8\'.');
            }

            return $this->createColor($red, $green, $blue, $alpha);
        }

        if ($green !== null || $blue !== null) {
            throw new InvalidArgumentException('A hex color comes alone: color(\'#1d4ed8\'), or color(\'#1d4ed8\', alpha: 50).');
        }

        $hex = ltrim(trim($red), '#');

        if (strlen($hex) === 3 || strlen($hex) === 4) {
            $hex = implode('', array_map(fn (string $digit): string => $digit.$digit, str_split($hex)));
        }

        if (! preg_match('/^[0-9a-f]{6}([0-9a-f]{2})?$/i', $hex)) {
            throw new InvalidArgumentException("{$red} isn't a hex color: use #rgb, #rrggbb or #rrggbbaa.");
        }

        $rgb = array_map(hexdec(...), str_split(substr($hex, 0, 6), 2));

        if (strlen($hex) === 8) {
            $alpha ??= (int) round(hexdec(substr($hex, 6)) / 255 * 100);
        }

        return $this->createColor((int) $rgb[0], (int) $rgb[1], (int) $rgb[2], $alpha);
    }

    private static function eyeShape(string $style): EyeInterface
    {
        return match ($style) {
            'circle' => SimpleCircleEye::instance(),
            'rounded' => RoundedEye::instance(),
            'pointy' => PointyEye::instance(),
            default => SquareEye::instance(),
        };
    }
}
