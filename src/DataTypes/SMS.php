<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * QrCode::SMS('555-555-5555', 'Message'): a text message, written as
 * simple-qrcode wrote it (sms:number&body=message).
 */
class SMS implements DataTypeInterface
{
    protected string $prefix = 'sms:';

    protected string $separator = '&body=';

    protected ?string $phoneNumber = null;

    protected ?string $message = null;

    public function create(array $arguments): void
    {
        if (isset($arguments[0])) {
            $this->phoneNumber = (string) $arguments[0];
        }

        if (isset($arguments[1])) {
            $this->message = (string) $arguments[1];
        }
    }

    public function __toString(): string
    {
        $sms = $this->prefix.$this->phoneNumber;

        return $this->message === null ? $sms : $sms.$this->separator.$this->message;
    }
}
