<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use InvalidArgumentException;

/**
 * For the data types that take options: as an array, vCard(['name' =>
 * '...']), or as named arguments, vCard(name: '...').
 *
 * @internal
 */
trait TakesOptions
{
    /**
     * @param  array<int|string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected static function options(array $arguments): array
    {
        $options = isset($arguments[0]) && is_array($arguments[0]) ? $arguments[0] : $arguments;

        return array_filter($options, fn (mixed $value, int|string $key): bool => is_string($key) && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected static function text(array $options, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $options)) {
                continue;
            }

            if (! is_scalar($options[$key]) && ! $options[$key] instanceof \Stringable) {
                throw new InvalidArgumentException("The {$key} option has to be text.");
            }

            $value = trim((string) $options[$key]);

            return $value === '' ? null : $value;
        }

        return null;
    }

    /**
     * UTF-8 for text beyond ASCII: these formats are UTF-8, and
     * ISO-8859-1, the generator's default, would garble it.
     */
    protected static function utf8When(string $text): ?string
    {
        return preg_match('/[^\x00-\x7F]/', $text) === 1 ? 'UTF-8' : null;
    }
}
