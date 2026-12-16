<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * A data type whose format asks for an encoding or an error correction
 * level, used unless encoding() or errorCorrection() chose another.
 */
interface PrefersSettings
{
    /** Such as 'UTF-8', or null for the generator's choice. */
    public function preferredEncoding(): ?string;

    /** L, M, Q or H, or null for the generator's choice. */
    public function preferredErrorCorrection(): ?string;
}
