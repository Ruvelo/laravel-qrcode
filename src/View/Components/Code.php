<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;
use Ruvelo\QrCode\Generator;

/**
 * <x-qrcode::code value="https://example.com" />: an inline SVG, or with
 * format="png" or "webp", an <img> with the code as a data: URI. Other
 * attributes, such as class, land on the <svg> or <img>.
 */
class Code extends Component
{
    public function __construct(
        public string $value,
        public ?string $format = null,
        public ?int $size = null,
        public ?int $margin = null,
        public ?string $color = null,
        public ?string $background = null,
        public ?string $style = null,
        public ?float $styleSize = null,
        public ?string $eye = null,
        public ?string $eyeColor = null,
        public ?string $errorCorrection = null,
        public ?string $logo = null,
        public ?float $logoSize = null,
        public ?string $alt = null,
    ) {}

    public function render(): View
    {
        return view('qrcode::code');
    }

    public function html(): string
    {
        $generator = $this->generator();

        if ($generator->getFormat() === 'svg') {
            return $this->svg((string) $generator->generate($this->value));
        }

        if (! in_array($generator->getFormat(), ['png', 'webp'], true)) {
            throw new InvalidArgumentException('<x-qrcode::code> draws svg, png or webp.');
        }

        $attributes = $this->attributes->merge([
            'src' => $generator->dataUri($this->value),
            'width' => $generator->getSize(),
            'height' => $generator->getSize(),
            'alt' => $this->alt ?? '',
        ]);

        return '<img '.$attributes->toHtml().'>';
    }

    protected function generator(): Generator
    {
        $generator = app(Generator::class);

        if ($this->format !== null) {
            $generator->format($this->format);
        }

        if ($this->size !== null) {
            $generator->size($this->size);
        }

        if ($this->margin !== null) {
            $generator->margin($this->margin);
        }

        if ($this->color !== null) {
            $generator->color($this->color);
        }

        if ($this->background !== null) {
            $generator->backgroundColor($this->background);
        }

        if ($this->style !== null) {
            $generator->style($this->style, $this->styleSize ?? 0.5);
        }

        if ($this->eye !== null) {
            $generator->eye($this->eye);
        }

        if ($this->eyeColor !== null) {
            $generator->eyeFill($this->eyeColor);
        }

        if ($this->errorCorrection !== null) {
            $generator->errorCorrection($this->errorCorrection);
        }

        if ($this->logo !== null) {
            $absolute = self::isAbsolutePath($this->logo) && is_file($this->logo) || str_contains($this->logo, '://');
            $generator->merge($this->logo, $this->logoSize ?? .2, $absolute);
        }

        return $generator;
    }

    /**
     * /var/www/logo.png, C:\www\logo.png, C:/www/logo.png and
     * \\server\share\logo.png are absolute. A path that looks absolute
     * but isn't a file, like simple-qrcode's /public/logo.png, is read from
     * the project's root.
     */
    protected static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    /**
     * The SVG for HTML: no XML declaration, the attributes on its root, and
     * a name for screen readers when there's alt text.
     */
    protected function svg(string $svg): string
    {
        $svg = (string) preg_replace('/^\s*<\?xml[^>]*\?>\s*/', '', $svg);

        $extra = $this->alt !== null && $this->alt !== ''
            ? ['role' => 'img', 'aria-label' => $this->alt]
            : ['aria-hidden' => 'true'];

        $attributes = $this->attributes->merge($extra)->toHtml();

        return $attributes === '' ? $svg : (string) preg_replace('/^<svg\b/', '<svg '.$attributes, $svg, 1);
    }
}
