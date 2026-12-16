<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * QrCode::phoneNumber('+1-555-555-5555'): a tel: link.
 */
class PhoneNumber implements DataTypeInterface
{
    protected string $prefix = 'tel:';

    protected string $phoneNumber = '';

    public function create(array $arguments): void
    {
        $this->phoneNumber = (string) ($arguments[0] ?? '');
    }

    public function __toString(): string
    {
        return $this->prefix.$this->phoneNumber;
    }
}
