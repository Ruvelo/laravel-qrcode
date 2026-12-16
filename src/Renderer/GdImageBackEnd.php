<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Renderer;

use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\ColorInterface;
use BaconQrCode\Renderer\Image\ImageBackEndInterface;
use BaconQrCode\Renderer\Image\TransformationMatrix;
use BaconQrCode\Renderer\Path\Close;
use BaconQrCode\Renderer\Path\Curve;
use BaconQrCode\Renderer\Path\EllipticArc;
use BaconQrCode\Renderer\Path\Line;
use BaconQrCode\Renderer\Path\Move;
use BaconQrCode\Renderer\Path\Path;
use BaconQrCode\Renderer\RendererStyle\Gradient;
use BaconQrCode\Renderer\RendererStyle\GradientType;
use GdImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Draws QR codes as PNG or WebP with GD alone: every module style, eye
 * style and gradient that the SVG and Imagick back ends draw, anti-aliased,
 * for servers without the imagick extension.
 *
 * Paths are filled with the even-odd rule, as the SVG back end fills them.
 * Coverage is exact across each pixel and sampled at several heights down
 * it, which keeps the edges smooth without drawing the code several times
 * larger first.
 */
final class GdImageBackEnd implements ImageBackEndInterface
{
    /** Samples down each pixel row. */
    private const SUBSAMPLES = 5;

    /** Largest gap, in pixels, between a curve and the lines drawn for it. */
    private const FLATNESS = 0.2;

    private ?GdImage $image = null;

    private int $size = 0;

    /** @var list<TransformationMatrix> */
    private array $matrices = [];

    /**
     * @param  'png'|'webp'  $format
     * @param  int  $quality  PNG: zlib level 0-9, -1 for the default. WebP: 0-100, 101 for lossless.
     */
    public function __construct(
        private readonly string $format = 'png',
        private readonly int $quality = -1,
    ) {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('The gd extension is needed to draw PNG and WebP QR codes without imagick.');
        }

        if (! in_array($format, ['png', 'webp'], true)) {
            throw new InvalidArgumentException("GD draws png or webp, not {$format}.");
        }

        if ($format === 'webp' && ! function_exists('imagewebp')) {
            throw new RuntimeException('This build of GD has no WebP support.');
        }
    }

    public function new(int $size, ColorInterface $backgroundColor): void
    {
        if ($size < 1) {
            throw new InvalidArgumentException("A code can't be {$size} pixels wide.");
        }

        $image = imagecreatetruecolor($size, $size);

        if ($image === false) {
            throw new RuntimeException("GD couldn't create a {$size}×{$size} image.");
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        $colors = [];
        imagefilledrectangle($image, 0, 0, $size - 1, $size - 1, self::cached($image, self::rgba($backgroundColor), $colors));
        imagealphablending($image, true);

        $this->image = $image;
        $this->size = $size;
        $this->matrices = [new TransformationMatrix];
    }

    public function scale(float $size): void
    {
        $this->transform(TransformationMatrix::scale($size));
    }

    public function translate(float $x, float $y): void
    {
        $this->transform(TransformationMatrix::translate($x, $y));
    }

    public function rotate(int $degrees): void
    {
        $this->transform(TransformationMatrix::rotate($degrees));
    }

    public function push(): void
    {
        $this->matrices[] = $this->matrix();
    }

    public function pop(): void
    {
        if (count($this->matrices) < 2) {
            throw new RuntimeException('pop() without a matching push().');
        }

        array_pop($this->matrices);
    }

    public function drawPathWithColor(Path $path, ColorInterface $color): void
    {
        $rgba = self::rgba($color);

        $this->fill($path, static fn (): array => $rgba, true);
    }

    public function drawPathWithGradient(Path $path, Gradient $gradient, float $x, float $y, float $width, float $height): void
    {
        $start = self::rgba($gradient->getStartColor());
        $end = self::rgba($gradient->getEndColor());
        $matrix = $this->matrix();
        $type = $gradient->getType();

        if ($type === GradientType::RADIAL()) {
            // Where the SVG back end puts it.
            [$cx, $cy] = $matrix->apply(($x + $width) / 2, ($y + $height) / 2);
            [$ex, $ey] = $matrix->apply(($x + $width) / 2 + max($width, $height) / 2, ($y + $height) / 2);
            $radius = max(hypot($ex - $cx, $ey - $cy), 1e-9);

            $position = static fn (float $px, float $py): float => hypot($px - $cx, $py - $cy) / $radius;
        } else {
            [$fromX, $fromY, $toX, $toY] = match (true) {
                $type === GradientType::HORIZONTAL() => [$x, $y, $x + $width, $y],
                $type === GradientType::VERTICAL() => [$x, $y, $x, $y + $height],
                $type === GradientType::DIAGONAL() => [$x, $y, $x + $width, $y + $height],
                default => [$x, $y + $height, $x + $width, $y],
            };

            [$x1, $y1] = $matrix->apply($fromX, $fromY);
            [$x2, $y2] = $matrix->apply($toX, $toY);
            $dx = $x2 - $x1;
            $dy = $y2 - $y1;
            $length = max($dx * $dx + $dy * $dy, 1e-9);

            $position = static fn (float $px, float $py): float => (($px - $x1) * $dx + ($py - $y1) * $dy) / $length;
        }

        $this->fill($path, static function (float $px, float $py) use ($position, $start, $end): array {
            $t = max(0.0, min(1.0, $position($px, $py)));

            return [
                $start[0] + ($end[0] - $start[0]) * $t,
                $start[1] + ($end[1] - $start[1]) * $t,
                $start[2] + ($end[2] - $start[2]) * $t,
                $start[3] + ($end[3] - $start[3]) * $t,
            ];
        }, false);
    }

    public function done(): string
    {
        $image = $this->image();

        ob_start();

        $written = $this->format === 'webp'
            ? imagewebp($image, null, $this->quality < 0 ? 101 : $this->quality)
            : imagepng($image, null, $this->quality);

        $blob = (string) ob_get_clean();

        $this->image = null;
        $this->matrices = [];

        if (! $written) {
            throw new RuntimeException("GD couldn't encode the {$this->format}.");
        }

        return $blob;
    }

    private function transform(TransformationMatrix $operation): void
    {
        $this->image();
        $matrix = $this->matrix()->multiply($operation);
        array_pop($this->matrices);
        $this->matrices[] = $matrix;
    }

    private function matrix(): TransformationMatrix
    {
        return $this->matrices[count($this->matrices) - 1] ?? throw new RuntimeException('No image has been started.');
    }

    private function image(): GdImage
    {
        return $this->image ?? throw new RuntimeException('No image has been started.');
    }

    /**
     * Fills the path, pixel by pixel, in the color the callback gives for
     * each pixel's center: red, green, blue 0-255 and opacity 0-1.
     *
     * @param  callable(float, float): array{float, float, float, float}  $colorAt
     * @param  bool  $uniform  Whether every pixel gets the same color, which lets whole runs be drawn at once
     */
    private function fill(Path $path, callable $colorAt, bool $uniform): void
    {
        $image = $this->image();
        $edges = $this->edges($path);

        if ($edges === []) {
            return;
        }

        usort($edges, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $size = $this->size;
        $weight = 1 / self::SUBSAMPLES;
        $firstRow = max(0, (int) floor($edges[0][0]));
        $lastRow = min($size - 1, (int) ceil(max(array_column($edges, 1))));
        $next = 0;
        $total = count($edges);
        $active = [];
        $colors = [];

        for ($row = $firstRow; $row <= $lastRow; $row++) {
            /** @var array<int, float> $coverage */
            $coverage = [];
            /** @var array<int, float> $runs Full-pixel coverage, as a running sum: added where a span starts, taken off past its end. */
            $runs = [];
            $from = PHP_INT_MAX;
            $to = -1;

            for ($sample = 0; $sample < self::SUBSAMPLES; $sample++) {
                $y = $row + ($sample + 0.5) * $weight;

                while ($next < $total && $edges[$next][0] <= $y) {
                    $active[] = $edges[$next++];
                }

                $crossings = [];
                foreach ($active as $index => $edge) {
                    if ($edge[1] <= $y) {
                        unset($active[$index]);

                        continue;
                    }

                    if ($edge[0] <= $y) {
                        $crossings[] = $edge[2] + ($y - $edge[0]) * $edge[3];
                    }
                }

                sort($crossings);

                for ($i = 0, $count = count($crossings) - 1; $i < $count; $i += 2) {
                    $left = max(0.0, $crossings[$i]);
                    $right = min((float) $size, $crossings[$i + 1]);

                    if ($right <= $left) {
                        continue;
                    }

                    $first = (int) floor($left);
                    $last = min($size - 1, (int) floor($right));
                    $from = min($from, $first);
                    $to = max($to, $last);

                    if ($first === $last) {
                        $coverage[$first] = ($coverage[$first] ?? 0.0) + ($right - $left) * $weight;

                        continue;
                    }

                    $coverage[$first] = ($coverage[$first] ?? 0.0) + ($first + 1 - $left) * $weight;
                    $coverage[$last] = ($coverage[$last] ?? 0.0) + ($right - $last) * $weight;

                    if ($last > $first + 1) {
                        $runs[$first + 1] = ($runs[$first + 1] ?? 0.0) + $weight;
                        $runs[$last] = ($runs[$last] ?? 0.0) - $weight;
                    }
                }
            }

            if ($to < 0) {
                continue;
            }

            $full = 0.0;
            $runStart = null;

            for ($column = $from; $column <= $to + 1; $column++) {
                $full += $runs[$column] ?? 0.0;
                $amount = $column > $to ? 0.0 : min(1.0, $full + ($coverage[$column] ?? 0.0));

                // Whole pixels in one opaque color are drawn as a line.
                if ($uniform && $amount > 0.999) {
                    $runStart ??= $column;

                    continue;
                }

                if ($runStart !== null) {
                    $this->drawRun($image, $runStart, $column - 1, $row, $colorAt, $colors);
                    $runStart = null;
                }

                if ($amount > 0.002) {
                    $color = $colorAt($column + 0.5, $row + 0.5);
                    $color[3] *= $amount;
                    imagesetpixel($image, $column, $row, self::cached($image, $color, $colors));
                }
            }
        }
    }

    /**
     * @param  callable(float, float): array{float, float, float, float}  $colorAt
     * @param  array<int, int>  $colors
     */
    private function drawRun(GdImage $image, int $from, int $to, int $row, callable $colorAt, array &$colors): void
    {
        imageline($image, $from, $row, $to, $row, self::cached($image, $colorAt($from + 0.5, $row + 0.5), $colors));
    }

    /**
     * The path's straight edges, in pixels: [top y, bottom y, x at the top, x per y].
     *
     * @return list<array{float, float, float, float}>
     */
    private function edges(Path $path): array
    {
        $matrix = $this->matrix();
        $edges = [];
        $start = $current = null;
        $polygon = [];

        $close = static function () use (&$polygon, &$edges): void {
            $count = count($polygon);

            for ($i = 0; $i < $count; $i++) {
                [$x1, $y1] = $polygon[$i];
                [$x2, $y2] = $polygon[($i + 1) % $count];

                if ($y1 === $y2) {
                    continue;
                }

                $edges[] = $y1 < $y2
                    ? [$y1, $y2, $x1, ($x2 - $x1) / ($y2 - $y1)]
                    : [$y2, $y1, $x2, ($x1 - $x2) / ($y1 - $y2)];
            }

            $polygon = [];
        };

        foreach ($path as $operation) {
            if ($operation instanceof Move) {
                $close();
                $start = $current = [$operation->getX(), $operation->getY()];
                $polygon[] = $matrix->apply(...$current);

                continue;
            }

            if ($current === null) {
                throw new RuntimeException('A path has to start with a move.');
            }

            if ($operation instanceof Close) {
                $close();
                $current = $start;

                if ($current !== null) {
                    $polygon[] = $matrix->apply(...$current);
                }

                continue;
            }

            $segments = $operation instanceof EllipticArc ? $operation->toCurves(...$current) : [$operation];

            foreach ($segments as $segment) {
                if ($segment instanceof Line) {
                    $current = [$segment->getX(), $segment->getY()];
                    $polygon[] = $matrix->apply(...$current);
                } elseif ($segment instanceof Curve) {
                    array_push($polygon, ...self::flatten(
                        $matrix->apply(...$current),
                        $matrix->apply($segment->getX1(), $segment->getY1()),
                        $matrix->apply($segment->getX2(), $segment->getY2()),
                        $matrix->apply($segment->getX3(), $segment->getY3()),
                    ));
                    $current = [$segment->getX3(), $segment->getY3()];
                } else {
                    throw new RuntimeException('Unexpected draw operation: '.$segment::class);
                }
            }
        }

        $close();

        return $edges;
    }

    /**
     * A cubic Bézier as straight lines, from just after its start to its end.
     *
     * @param  array<int, float>  $p0
     * @param  array<int, float>  $p1
     * @param  array<int, float>  $p2
     * @param  array<int, float>  $p3
     * @return list<array{float, float}>
     */
    private static function flatten(array $p0, array $p1, array $p2, array $p3): array
    {
        // How far the control points stray from the chord bounds the error.
        $deviation = max(
            hypot($p0[0] - 2 * $p1[0] + $p2[0], $p0[1] - 2 * $p1[1] + $p2[1]),
            hypot($p1[0] - 2 * $p2[0] + $p3[0], $p1[1] - 2 * $p2[1] + $p3[1]),
        );
        $steps = max(1, min(64, (int) ceil(sqrt(0.75 * $deviation / self::FLATNESS))));
        $points = [];

        for ($i = 1; $i <= $steps; $i++) {
            $t = $i / $steps;
            $u = 1 - $t;
            $a = $u * $u * $u;
            $b = 3 * $u * $u * $t;
            $c = 3 * $u * $t * $t;
            $d = $t * $t * $t;

            $points[] = [
                $a * $p0[0] + $b * $p1[0] + $c * $p2[0] + $d * $p3[0],
                $a * $p0[1] + $b * $p1[1] + $c * $p2[1] + $d * $p3[1],
            ];
        }

        return $points;
    }

    /**
     * @return array{float, float, float, float} Red, green, blue 0-255, opacity 0-1
     */
    private static function rgba(ColorInterface $color): array
    {
        $rgb = $color->toRgb();
        $opacity = $color instanceof Alpha ? $color->getAlpha() / 100 : 1.0;

        return [(float) $rgb->getRed(), (float) $rgb->getGreen(), (float) $rgb->getBlue(), $opacity];
    }

    /**
     * @param  array{float, float, float, float}  $color
     * @param  array<int, int>  $colors
     */
    private static function cached(GdImage $image, array $color, array &$colors): int
    {
        $red = max(0, min(255, (int) round($color[0])));
        $green = max(0, min(255, (int) round($color[1])));
        $blue = max(0, min(255, (int) round($color[2])));
        $alpha = max(0, min(127, 127 - (int) round($color[3] * 127)));
        $key = ($red << 24) | ($green << 16) | ($blue << 8) | $alpha;

        return $colors[$key] ??= (int) imagecolorallocatealpha($image, $red, $green, $blue, $alpha);
    }
}
