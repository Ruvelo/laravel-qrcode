<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use InvalidArgumentException;

/**
 * QrCode::email('to@example.com', 'Subject', 'Body'): a mailto: link.
 *
 * Spaces are written %20, as RFC 6068 asks: simple-qrcode wrote "+", which
 * mail apps show as a plus.
 */
class Email implements DataTypeInterface
{
    protected string $prefix = 'mailto:';

    protected ?string $email = null;

    protected ?string $subject = null;

    protected ?string $body = null;

    public function create(array $arguments): void
    {
        if (isset($arguments[0])) {
            $this->setEmail((string) $arguments[0]);
        }

        if (isset($arguments[1])) {
            $this->subject = (string) $arguments[1];
        }

        if (isset($arguments[2])) {
            $this->body = (string) $arguments[2];
        }
    }

    public function __toString(): string
    {
        $email = $this->prefix.$this->email;
        $query = http_build_query(['subject' => $this->subject, 'body' => $this->body], '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? $email : $email.'?'.$query;
    }

    protected function setEmail(string $email): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Invalid email provided');
        }

        $this->email = $email;
    }
}
