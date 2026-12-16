<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Ruvelo\QrCode\Facades\QrCode;
use Ruvelo\QrCode\QrCodeServiceProvider;
use Zxing\QrReader;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [QrCodeServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['QrCode' => QrCode::class];
    }

    /**
     * What a scanner reads from a PNG or WebP code: false when nothing.
     * zbar when it's installed (CI installs it), and a PHP decoder, less
     * forgiving, when it isn't.
     */
    protected static function decode(string $image): string|false
    {
        if (self::hasZbar()) {
            $path = tempnam(sys_get_temp_dir(), 'qrcode-');
            file_put_contents((string) $path, $image);
            // zbar ends each code it reads with a newline; the text's own line endings are kept.
            $output = (string) shell_exec('zbarimg --quiet --raw '.escapeshellarg((string) $path).' 2>/dev/null');
            @unlink((string) $path);

            return $output === '' ? false : substr($output, 0, -1);
        }

        $text = (new QrReader($image, QrReader::SOURCE_TYPE_BLOB))->text();

        return is_string($text) ? $text : false;
    }

    protected static function hasZbar(): bool
    {
        static $zbar = null;

        return $zbar ??= trim((string) shell_exec('command -v zbarimg 2>/dev/null')) !== '';
    }

    protected static function requireZbar(): void
    {
        if (! self::hasZbar()) {
            self::markTestSkipped('Needs zbar (zbarimg), which reads codes as forgivingly as a phone.');
        }
    }

    protected static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/Fixtures/'.$name);
    }

    protected static function requireImagick(): void
    {
        if (! extension_loaded('imagick')) {
            self::markTestSkipped('The imagick extension is not loaded.');
        }
    }
}
