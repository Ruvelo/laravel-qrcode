<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Migration;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Moves an app's code from simplesoftwareio/simple-qrcode's class names to
 * this package's: rewrites them in PHP and Blade files, drops the old
 * service provider from provider lists (this one is discovered), and points
 * out the calls whose output changed on purpose.
 *
 * The old names keep working without it (see LegacyAliases): this is
 * tidying, for code that reads as what it runs.
 *
 * @internal
 */
final class SimpleQrCodeMigrator
{
    /** Directory names skipped wherever they are. */
    private const SKIP_NAMES = ['.git', 'vendor', 'node_modules', '.idea', '.vscode', '.phpunit.cache'];

    /** Paths, from the project root, skipped too. */
    private const SKIP_PATHS = ['storage', 'bootstrap/cache', 'public/build', 'public/vendor'];

    private const MAX_FILE_SIZE = 2_000_000;

    /** A class under SimpleSoftwareIO\QrCode, with one or two backslashes (in strings). */
    private const CLASS_NAME = '#SimpleSoftwareIO(\\\\{1,2})QrCode\1((?:\w+\1)?\w+)\b#i';

    /** Lower-case name after SimpleSoftwareIO\QrCode\, with / for backslashes => this package's. */
    private const CLASSES = [
        'generator' => ['Generator'],
        'facades/qrcode' => ['Facades', 'QrCode'],
        'qrcodeserviceprovider' => ['QrCodeServiceProvider'],
        'datatypes/datatypeinterface' => ['DataTypes', 'DataTypeInterface'],
        'datatypes/btc' => ['DataTypes', 'BTC'],
        'datatypes/email' => ['DataTypes', 'Email'],
        'datatypes/geo' => ['DataTypes', 'Geo'],
        'datatypes/phonenumber' => ['DataTypes', 'PhoneNumber'],
        'datatypes/sms' => ['DataTypes', 'SMS'],
        'datatypes/wifi' => ['DataTypes', 'WiFi'],
    ];

    /** A provider list entry on a line of its own, in config/app.php or bootstrap/providers.php. */
    private const PROVIDER_LINE = '#^[ \t]*[\'"]?\\\\?SimpleSoftwareIO(\\\\{1,2})QrCode\1QrCodeServiceProvider(?:::class|[\'"])[ \t]*,?[ \t]*(?://[^\r\n]*)?\R#mi';

    /** What's left once the known names are rewritten, such as grouped imports or ImageMerge. */
    private const LEFTOVER = '#SimpleSoftwareIO\\\\{1,2}QrCode\b#i';

    /** Files worth checking for the calls whose output changed. */
    private const USES_QRCODE = '#Ruvelo\\\\{1,2}QrCode\b|(?<![\w\\\\$])QrCode::|app\(\s*[\'"]qrcode[\'"]\s*\)#';

    /** @var array<string, string> A call's pattern => what changed */
    private const CHANGED_OUTPUT = [
        '#(?:->|::)\s*merge(?:String)?\s*\(#' => 'Codes with a merged image use error correction H now, unless errorCorrection() sets a level, so they still scan once the image covers part of them: they\'re denser. SVG codes get the image too now; simple-qrcode left them without.',
        '#(?:->|::)\s*wifi\s*\(#i' => 'wiFi() codes end with ;; now, escape ; , : \\ and " in names and passwords, and say H:true for hidden networks: scanners read them as before, but a test comparing the text will see the change.',
        '#(?:->|::)\s*email\s*\(#' => 'email() codes write spaces as %20 now, not +, which mail apps showed as plus signs: a test comparing the text will see the change.',
        '#(?:->|::)\s*BTC\s*\(#i' => 'BTC() codes write spaces as %20 now, not +, and have no trailing ? when nothing follows the address: a test comparing the text will see the change.',
    ];

    /**
     * @param  string  $basePath  The project's root: where composer.json is
     * @param  list<string>  $paths  Files or directories to scan, from the root or absolute; empty for the whole project
     */
    public function __construct(
        private readonly string $basePath,
        private readonly array $paths = [],
    ) {}

    public function plan(): Plan
    {
        $changes = [];
        $findings = [];

        foreach ($this->files() as $path) {
            $original = @file_get_contents($path);

            if (! is_string($original)) {
                continue;
            }

            $relative = $this->relative($path);
            [$updated, $references, $providers] = self::rewrite($original);

            if ($updated !== $original) {
                $changes[] = new FileChange($relative, $path, $original, $updated, $references, $providers);
            }

            array_push($findings, ...self::inspect($relative, $updated, $references > 0 || $providers > 0));
        }

        return new Plan($changes, $findings);
    }

    public function apply(Plan $plan): void
    {
        foreach ($plan->changes as $change) {
            if (file_put_contents($change->absolutePath, $change->updated, LOCK_EX) === false) {
                throw new RuntimeException("Couldn't write {$change->path}.");
            }
        }
    }

    /**
     * @return array{string, int, int} The new contents, class names rewritten, provider entries removed
     */
    public static function rewrite(string $contents): array
    {
        $providers = 0;
        $contents = (string) preg_replace(self::PROVIDER_LINE, '', $contents, -1, $providers);

        $references = 0;
        $contents = (string) preg_replace_callback(self::CLASS_NAME, function (array $match) use (&$references): string {
            $separator = $match[1];
            $name = self::CLASSES[strtolower(str_replace($separator, '/', $match[2]))] ?? null;

            if ($name === null) {
                return $match[0];
            }

            $references++;

            return implode($separator, ['Ruvelo', 'QrCode', ...$name]);
        }, $contents);

        if ($references > 0) {
            $contents = self::removeDuplicateImports($contents);
        }

        return [$contents, $references, $providers];
    }

    /**
     * A file importing both the old and the new class would now import the
     * same one twice, which PHP refuses.
     */
    private static function removeDuplicateImports(string $contents): string
    {
        $seen = [];

        return (string) preg_replace_callback(
            '#^[ \t]*use[ \t]+\\\\?(Ruvelo\\\\QrCode\\\\[\w\\\\]+)(?:[ \t]+as[ \t]+(\w+))?[ \t]*;[ \t]*(\R|$)#mi',
            function (array $match) use (&$seen): string {
                $alias = $match[2] !== '' ? $match[2] : substr((string) strrchr('\\'.$match[1], '\\'), 1);
                $key = strtolower($match[1].' as '.$alias);

                if (isset($seen[$key])) {
                    return '';
                }

                $seen[$key] = true;

                return $match[0];
            },
            $contents,
        );
    }

    /**
     * @return list<Finding>
     */
    private static function inspect(string $path, string $contents, bool $mentionedSimpleQrCode): array
    {
        $findings = [];
        $lines = preg_split('/\R/', $contents) ?: [];

        foreach ($lines as $index => $line) {
            if (preg_match(self::LEFTOVER, $line)) {
                $message = preg_match('#QrCode\\\\{1,2}(?:ImageMerge|Image)\b#i', $line)
                    ? 'simple-qrcode\'s Image and ImageMerge classes aren\'t here: merge() and mergeString() do what they did.'
                    : 'Still mentions SimpleSoftwareIO\QrCode: change this one by hand (the old name works, but reads as the old package).';

                $findings[] = new Finding($path, $index + 1, $message, Finding::MANUAL);
            }
        }

        if (! $mentionedSimpleQrCode && ! preg_match(self::USES_QRCODE, $contents)) {
            return $findings;
        }

        foreach ($lines as $index => $line) {
            // Other classes have email() and merge() methods: only lines about QR codes.
            if (stripos($line, 'qrcode') === false && stripos($line, 'qr_code') === false && stripos($line, '$qr') === false) {
                continue;
            }

            foreach (self::CHANGED_OUTPUT as $pattern => $message) {
                if (preg_match($pattern, $line)) {
                    $findings[] = new Finding($path, $index + 1, $message, Finding::BEHAVIOUR);
                }
            }
        }

        return $findings;
    }

    /** @return iterable<string> */
    private function files(): iterable
    {
        $roots = $this->paths === [] ? [$this->basePath] : array_map($this->absolute(...), $this->paths);

        foreach (array_unique($roots) as $root) {
            if (is_file($root)) {
                yield $root;

                continue;
            }

            if (! is_dir($root)) {
                continue;
            }

            $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO);
            $filter = new RecursiveCallbackFilterIterator(
                $directory,
                fn (SplFileInfo $file, string $key, RecursiveIterator $iterator): bool => $iterator->hasChildren()
                    ? ! $this->skipped($file)
                    : str_ends_with($file->getFilename(), '.php') && $file->getSize() <= self::MAX_FILE_SIZE,
            );

            $found = [];
            foreach (new RecursiveIteratorIterator($filter) as $file) {
                if ($file instanceof SplFileInfo && ! $file->isLink()) {
                    $found[] = $file->getPathname();
                }
            }

            sort($found);

            yield from $found;
        }
    }

    private function skipped(SplFileInfo $directory): bool
    {
        if (in_array($directory->getFilename(), self::SKIP_NAMES, true) || $directory->isLink()) {
            return true;
        }

        return in_array($this->relative($directory->getPathname()), self::SKIP_PATHS, true);
    }

    private function absolute(string $path): string
    {
        $path = rtrim($path, '/\\');

        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) ? $path : $this->basePath.'/'.$path;
    }

    private function relative(string $path): string
    {
        $base = str_replace('\\', '/', rtrim($this->basePath, '/\\').'/');
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }
}
