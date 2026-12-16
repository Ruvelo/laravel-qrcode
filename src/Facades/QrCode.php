<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Facades;

use Illuminate\Support\Facades\Facade;
use Ruvelo\QrCode\Generator;

/**
 * Each call starts from a fresh generator, with the config's defaults:
 * QrCode::size(200)->generate(...) leaves the next QrCode:: call at the
 * default size.
 *
 * @method static \Illuminate\Support\HtmlString|null generate(string $text, ?string $filename = null)
 * @method static string dataUri(string $text)
 * @method static \Illuminate\Http\Response response(string $text, int $status = 200, array<string, string> $headers = [])
 * @method static \Illuminate\Http\Response download(string $text, ?string $filename = null, array<string, string> $headers = [])
 * @method static string|false store(string $text, string $path, ?string $disk = null, array<string, mixed>|string $options = [])
 * @method static Generator merge(string $filepath, float $percentage = .2, bool $absolute = false)
 * @method static Generator mergeString(string $content, float $percentage = .2)
 * @method static Generator size(int $pixels)
 * @method static Generator format(string $format)
 * @method static Generator color(int|string $red, ?int $green = null, ?int $blue = null, ?int $alpha = null)
 * @method static Generator backgroundColor(int|string $red, ?int $green = null, ?int $blue = null, ?int $alpha = null)
 * @method static Generator eyeColor(int $eyeNumber, int $innerRed, int $innerGreen, int $innerBlue, int $outterRed = 0, int $outterGreen = 0, int $outterBlue = 0)
 * @method static Generator eyeFill(string $outer, ?string $inner = null, ?int $eye = null)
 * @method static Generator gradient(int|string $startRed, int|string $startGreen, int|string $startBlue, int|string|null $endRed = null, ?int $endGreen = null, ?int $endBlue = null, ?string $type = null)
 * @method static Generator eye(string $style, ?string $inner = null)
 * @method static Generator style(string $style, float $size = 0.5)
 * @method static Generator encoding(string $encoding)
 * @method static Generator errorCorrection(string $errorCorrection)
 * @method static Generator margin(int $margin)
 * @method static Generator imageBackend(string $backend)
 * @method static string mimeType()
 * @method static void dataType(string $name, class-string<\Ruvelo\QrCode\DataTypes\DataTypeInterface> $class)
 * @method static void macro(string $name, object|callable $macro)
 * @method static \Illuminate\Support\HtmlString|null email(string $email, ?string $subject = null, ?string $body = null)
 * @method static \Illuminate\Support\HtmlString|null phoneNumber(string $phoneNumber)
 * @method static \Illuminate\Support\HtmlString|null SMS(string $phoneNumber, ?string $message = null)
 * @method static \Illuminate\Support\HtmlString|null geo(float|string $latitude, float|string $longitude)
 * @method static \Illuminate\Support\HtmlString|null wiFi(array{encryption?: string, ssid?: string, password?: string, hidden?: bool|string} $network)
 * @method static \Illuminate\Support\HtmlString|null BTC(string $address, float|string|null $amount = null, array{label?: string, message?: string, returnAddress?: string} $options = [])
 * @method static \Illuminate\Support\HtmlString|null vCard(array<string, mixed> $contact)
 * @method static \Illuminate\Support\HtmlString|null event(array<string, mixed> $event)
 * @method static \Illuminate\Support\HtmlString|null sepa(array<string, mixed> $transfer)
 * @method static \Illuminate\Support\HtmlString|null otp(array<string, mixed> $account)
 *
 * @see Generator
 */
class QrCode extends Facade
{
    /** A fresh generator for every call, rather than one kept between calls. */
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        self::clearResolvedInstance(Generator::class);

        return Generator::class;
    }
}
