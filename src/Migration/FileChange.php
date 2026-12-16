<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Migration;

/**
 * One file the migration rewrites.
 *
 * @internal
 */
final readonly class FileChange
{
    public function __construct(
        /** From the project's root, for display. */
        public string $path,
        public string $absolutePath,
        public string $original,
        public string $updated,
        /** Class names rewritten. */
        public int $references,
        /** SimpleSoftwareIO\QrCode\QrCodeServiceProvider entries removed from a provider list. */
        public int $providersRemoved,
    ) {}

    public function summary(): string
    {
        $parts = [];

        if ($this->references > 0) {
            $parts[] = $this->references.' '.($this->references === 1 ? 'reference' : 'references');
        }

        if ($this->providersRemoved > 0) {
            $parts[] = 'old service provider removed';
        }

        return implode(', ', $parts);
    }
}
