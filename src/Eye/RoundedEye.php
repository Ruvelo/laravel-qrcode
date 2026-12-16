<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Eye;

use BaconQrCode\Renderer\Eye\EyeInterface;
use BaconQrCode\Renderer\Path\Path;

/**
 * Eyes as squares with rounded corners: the ring and the square in its
 * middle. Drawn in the eye's 7×7 modules, centered on the origin.
 */
final class RoundedEye implements EyeInterface
{
    /** How far a cubic Bézier's handles reach to draw a quarter circle. */
    private const KAPPA = 0.5522847498;

    private static ?self $instance = null;

    private function __construct() {}

    public static function instance(): self
    {
        return self::$instance ??= new self;
    }

    public function getExternalPath(): Path
    {
        return self::roundedSquare(3.5, 2.0, self::roundedSquare(2.5, 1.0));
    }

    public function getInternalPath(): Path
    {
        return self::roundedSquare(1.5, 0.75);
    }

    private static function roundedSquare(float $half, float $radius, ?Path $path = null): Path
    {
        $k = $radius * self::KAPPA;
        [$a, $b] = [-$half, $half];

        return ($path ?? new Path)
            ->move($a + $radius, $a)
            ->line($b - $radius, $a)
            ->curve($b - $radius + $k, $a, $b, $a + $radius - $k, $b, $a + $radius)
            ->line($b, $b - $radius)
            ->curve($b, $b - $radius + $k, $b - $radius + $k, $b, $b - $radius, $b)
            ->line($a + $radius, $b)
            ->curve($a + $radius - $k, $b, $a, $b - $radius + $k, $a, $b - $radius)
            ->line($a, $a + $radius)
            ->curve($a, $a + $radius - $k, $a + $radius - $k, $a, $a + $radius, $a)
            ->close();
    }
}
