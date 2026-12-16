<?php

declare(strict_types=1);

namespace Ruvelo\QrCode;

/**
 * Answers for simplesoftwareio/simple-qrcode's class names, so code written
 * for it runs unchanged: SimpleSoftwareIO\QrCode\Facades\QrCode is this
 * package's facade, its Generator this Generator, and so on.
 *
 * Registered by Composer's autoloader, before Laravel boots, for apps that
 * still list the old service provider. Lazy: nothing loads until an old name
 * is used. The two packages can't be installed together (they need
 * different majors of bacon/bacon-qr-code), so the names are free.
 *
 * @internal
 */
final class LegacyAliases
{
    private const NAMESPACE = 'simplesoftwareio\\qrcode\\';

    /** @var array<string, class-string> Lower-case name, after the namespace => class */
    private const CLASSES = [
        'generator' => Generator::class,
        'facades\\qrcode' => Facades\QrCode::class,
        'qrcodeserviceprovider' => QrCodeServiceProvider::class,
        'datatypes\\datatypeinterface' => DataTypes\DataTypeInterface::class,
        'datatypes\\btc' => DataTypes\BTC::class,
        'datatypes\\email' => DataTypes\Email::class,
        'datatypes\\geo' => DataTypes\Geo::class,
        'datatypes\\phonenumber' => DataTypes\PhoneNumber::class,
        'datatypes\\sms' => DataTypes\SMS::class,
        'datatypes\\wifi' => DataTypes\WiFi::class,
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        spl_autoload_register(static function (string $class): void {
            $name = strtolower(ltrim($class, '\\'));

            if (str_starts_with($name, self::NAMESPACE) && isset(self::CLASSES[$name = substr($name, strlen(self::NAMESPACE))])) {
                class_alias(self::CLASSES[$name], $class);
            }
        });
    }

    /**
     * The old names this package answers for.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return array_map(
            fn (string $class): string => 'SimpleSoftwareIO\\QrCode\\'.substr($class, strlen('Ruvelo\\QrCode\\')),
            array_values(self::CLASSES),
        );
    }
}
