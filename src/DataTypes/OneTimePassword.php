<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use InvalidArgumentException;

/**
 * QrCode::otp([...]): an otpauth:// link, which authenticator apps scan to
 * add an account for two-factor codes.
 *
 * Options: secret (base32, required), issuer, account, and, if you need
 * them, type (totp, the default, or hotp with a counter), algorithm (SHA1,
 * SHA256 or SHA512), digits and period.
 */
class OneTimePassword implements DataTypeInterface, PrefersSettings
{
    use TakesOptions;

    protected string $uri = '';

    public function create(array $arguments): void
    {
        $options = self::options($arguments);
        $secret = strtoupper(str_replace(' ', '', self::text($options, 'secret') ?? ''));
        $issuer = self::text($options, 'issuer');
        $account = self::text($options, 'account', 'label', 'email');
        $type = strtolower(self::text($options, 'type') ?? 'totp');

        if (! preg_match('/^[A-Z2-7]+=*$/', $secret)) {
            throw new InvalidArgumentException('The secret has to be base32: letters A to Z and digits 2 to 7.');
        }

        if (! in_array($type, ['totp', 'hotp'], true)) {
            throw new InvalidArgumentException('The type is totp or hotp.');
        }

        if ($type === 'hotp' && ! isset($options['counter'])) {
            throw new InvalidArgumentException('An hotp account needs a counter.');
        }

        // Issuer:account, each part encoded, the colon and an email's @ left as they are, as Google's key URI format writes them.
        $label = implode(':', array_map(
            fn (string $part): string => str_replace('%40', '@', rawurlencode($part)),
            array_filter([$issuer, $account], fn (?string $part): bool => $part !== null),
        ));

        $parameters = array_filter([
            'secret' => rtrim($secret, '='),
            'issuer' => $issuer,
            'algorithm' => isset($options['algorithm']) ? strtoupper((string) self::text($options, 'algorithm')) : null,
            'digits' => self::text($options, 'digits'),
            'period' => $type === 'totp' ? self::text($options, 'period') : null,
            'counter' => $type === 'hotp' ? self::text($options, 'counter') : null,
        ], fn (?string $value): bool => $value !== null);

        if (isset($parameters['algorithm']) && ! in_array($parameters['algorithm'], ['SHA1', 'SHA256', 'SHA512'], true)) {
            throw new InvalidArgumentException('The algorithm is SHA1, SHA256 or SHA512.');
        }

        $this->uri = 'otpauth://'.$type.'/'.$label.'?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public function __toString(): string
    {
        return $this->uri;
    }

    public function preferredEncoding(): ?string
    {
        return null;
    }

    public function preferredErrorCorrection(): ?string
    {
        return null;
    }
}
