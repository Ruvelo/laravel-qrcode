<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * QrCode::BTC('address', 0.0034, ['label' => '...', 'message' => '...',
 * 'returnAddress' => '...']): a BIP 21 bitcoin: payment request.
 *
 * Spaces are written %20 and a request without amount or options has no
 * trailing "?", where simple-qrcode wrote "+" and "?".
 */
class BTC implements DataTypeInterface
{
    protected string $prefix = 'bitcoin:';

    protected ?string $address = null;

    protected ?string $amount = null;

    protected ?string $label = null;

    protected ?string $message = null;

    protected ?string $returnAddress = null;

    public function create(array $arguments): void
    {
        if (isset($arguments[0])) {
            $this->address = (string) $arguments[0];
        }

        if (isset($arguments[1])) {
            $this->amount = (string) $arguments[1];
        }

        if (isset($arguments[2]) && is_array($arguments[2])) {
            $this->label = isset($arguments[2]['label']) ? (string) $arguments[2]['label'] : null;
            $this->message = isset($arguments[2]['message']) ? (string) $arguments[2]['message'] : null;
            $this->returnAddress = isset($arguments[2]['returnAddress']) ? (string) $arguments[2]['returnAddress'] : null;
        }
    }

    public function __toString(): string
    {
        $query = http_build_query([
            'amount' => $this->amount,
            'label' => $this->label,
            'message' => $this->message,
            'r' => $this->returnAddress,
        ], '', '&', PHP_QUERY_RFC3986);

        $btc = $this->prefix.$this->address;

        return $query === '' ? $btc : $btc.'?'.$query;
    }
}
