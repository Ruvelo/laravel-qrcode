<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Console;

use Illuminate\Console\Command;
use Ruvelo\QrCode\Migration\Runner;
use Ruvelo\QrCode\Migration\SimpleQrCodeMigrator;

/**
 * Rewrites simplesoftwareio/simple-qrcode's class names to this package's.
 * Optional: the old names keep working.
 */
final class MigrateCommand extends Command
{
    protected $signature = 'qrcode:migrate
        {--path=* : Only these files or directories, from the project root (default: everything but vendor, node_modules and storage)}
        {--dry-run : Show what would change, and write nothing}
        {--force : Rewrite without asking}';

    protected $description = 'Move this app\'s code from simplesoftwareio/simple-qrcode\'s class names to ruvelo/laravel-qrcode\'s, and point out the output that changed';

    public function handle(): int
    {
        $paths = array_values(array_filter((array) $this->option('path'), fn (mixed $path): bool => is_string($path) && $path !== ''));

        return (new Runner(new SimpleQrCodeMigrator($this->laravel->basePath(), $paths)))
            ->run($this->input, $this->output, (bool) $this->option('dry-run'), (bool) $this->option('force'));
    }
}
