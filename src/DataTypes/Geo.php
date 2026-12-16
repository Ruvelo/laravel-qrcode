<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use InvalidArgumentException;

/**
 * QrCode::geo(37.822214, -122.481769): a geo: location.
 */
class Geo implements DataTypeInterface
{
    protected string $prefix = 'geo:';

    protected string $separator = ',';

    protected string $latitude = '';

    protected string $longitude = '';

    public function create(array $arguments): void
    {
        if (! isset($arguments[0], $arguments[1])) {
            throw new InvalidArgumentException('geo() takes a latitude and a longitude.');
        }

        $this->latitude = (string) $arguments[0];
        $this->longitude = (string) $arguments[1];
    }

    public function __toString(): string
    {
        return $this->prefix.$this->latitude.$this->separator.$this->longitude;
    }
}
