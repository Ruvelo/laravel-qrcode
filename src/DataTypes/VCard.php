<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * QrCode::vCard([...]): a contact card (vCard 3.0), which phones offer to
 * add to the contacts.
 *
 * Options: name, or firstName and lastName; organization, title, phone,
 * email, url, address, birthday and note. phone, email and url take one
 * value or several, keyed by type if you like: ['work' => '...', 'cell' =>
 * '...']. address takes a line, or street, city, region, postcode and
 * country.
 */
class VCard implements DataTypeInterface, PrefersSettings
{
    use TakesOptions;

    /** @var list<string> */
    protected array $lines = [];

    public function create(array $arguments): void
    {
        $options = self::options($arguments);

        $first = self::text($options, 'firstName', 'first_name');
        $last = self::text($options, 'lastName', 'last_name');
        $organization = self::text($options, 'organization', 'company');
        $name = self::text($options, 'name') ?? trim(($first ?? '').' '.($last ?? ''));

        if ($name === '' && $organization === null) {
            throw new InvalidArgumentException('A vCard needs a name, firstName and lastName, or an organization.');
        }

        if ($first === null && $last === null && $name !== '') {
            // "Jane Doe": the last word as the family name.
            $parts = preg_split('/\s+/', $name) ?: [$name];
            $last = count($parts) > 1 ? array_pop($parts) : null;
            $first = implode(' ', $parts);
        }

        $this->lines = ['BEGIN:VCARD', 'VERSION:3.0'];
        $this->lines[] = 'N:'.self::escape($last ?? '').';'.self::escape($first ?? '').';;;';
        $this->lines[] = 'FN:'.self::escape($name !== '' ? $name : (string) $organization);

        $this->add('ORG', $organization);
        $this->add('TITLE', self::text($options, 'title', 'jobTitle'));

        foreach (['TEL' => 'phone', 'EMAIL' => 'email', 'URL' => 'url'] as $property => $key) {
            foreach (self::values($options[$key] ?? null, $key) as $type => $value) {
                $parameters = is_string($type) ? ';TYPE='.strtoupper($type) : '';
                $this->lines[] = $property.$parameters.':'.self::escape($value);
            }
        }

        $this->addAddress($options['address'] ?? null);

        $birthday = $options['birthday'] ?? null;
        if ($birthday instanceof DateTimeInterface) {
            $this->lines[] = 'BDAY:'.$birthday->format('Y-m-d');
        } else {
            $this->add('BDAY', self::text($options, 'birthday'));
        }

        $this->add('NOTE', self::text($options, 'note'));
        $this->lines[] = 'END:VCARD';
    }

    public function __toString(): string
    {
        return implode("\r\n", $this->lines);
    }

    public function preferredEncoding(): ?string
    {
        return self::utf8When((string) $this);
    }

    public function preferredErrorCorrection(): ?string
    {
        return null;
    }

    protected function add(string $property, ?string $value): void
    {
        if ($value !== null) {
            $this->lines[] = $property.':'.self::escape($value);
        }
    }

    protected function addAddress(mixed $address): void
    {
        if ($address === null || $address === '' || $address === []) {
            return;
        }

        if (is_string($address)) {
            $this->lines[] = 'ADR:;;'.self::escape($address).';;;;';

            return;
        }

        if (! is_array($address)) {
            throw new InvalidArgumentException('The address option takes a line, or an array of street, city, region, postcode and country.');
        }

        $type = isset($address['type']) && is_string($address['type']) ? ';TYPE='.strtoupper($address['type']) : '';
        $parts = array_map(
            fn (string $key): string => self::escape(self::text($address, $key) ?? ''),
            ['street', 'city', 'region', 'postcode', 'country'],
        );

        $this->lines[] = 'ADR'.$type.':;;'.implode(';', $parts);
    }

    /**
     * @return array<int|string, string>
     */
    protected static function values(mixed $values, string $key): array
    {
        if ($values === null || $values === '') {
            return [];
        }

        if (! is_array($values)) {
            $values = [$values];
        }

        $clean = [];
        foreach ($values as $type => $value) {
            if (! is_scalar($value)) {
                throw new InvalidArgumentException("The {$key} option takes text, or a list of it.");
            }

            if (trim((string) $value) !== '') {
                $clean[$type] = trim((string) $value);
            }
        }

        return $clean;
    }

    protected static function escape(string $value): string
    {
        return str_replace(['\\', "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\;'], $value);
    }
}
