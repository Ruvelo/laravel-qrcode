<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * What the generator's magic methods make codes from: QrCode::wiFi([...])
 * creates a WiFi with the call's arguments, then encodes it as a string.
 * simple-qrcode's interface, unchanged, so its data types still fit.
 */
interface DataTypeInterface
{
    /**
     * @param  array<int|string, mixed>  $arguments  The magic method's arguments; named ones keyed by name
     * @return void
     */
    public function create(array $arguments);

    /**
     * What the code holds.
     */
    public function __toString(): string;
}
