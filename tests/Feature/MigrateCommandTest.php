<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Ruvelo\QrCode\Tests\TestCase;
use Symfony\Component\Process\Process;

final class MigrateCommandTest extends TestCase
{
    private string $project;

    private string $originalBasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->project = sys_get_temp_dir().'/qrcode-migrate-'.bin2hex(random_bytes(6));
        $this->originalBasePath = $this->app->basePath();

        $this->write('composer.json', '{"require": {"laravel/framework": "^12.0"}}');

        $this->write('app/Http/Controllers/TicketController.php', <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use SimpleSoftwareIO\QrCode\Facades\QrCode;
            use SimpleSoftwareIO\QrCode\Generator;

            class TicketController
            {
                public function show(Generator $generator): string
                {
                    $wifi = QrCode::wiFi(['ssid' => 'Office', 'password' => 'secret']);

                    return (string) QrCode::format('png')->merge('/public/logo.png')->generate('ticket');
                }

                public function mail(\Illuminate\Mail\Mailable $mail): void
                {
                    $mail->email('not a qr code');
                }
            }

            PHP);

        $this->write('bootstrap/providers.php', <<<'PHP'
            <?php

            return [
                App\Providers\AppServiceProvider::class,
                SimpleSoftwareIO\QrCode\QrCodeServiceProvider::class,
            ];

            PHP);

        $this->write('config/app.php', <<<'PHP'
            <?php

            return [
                'aliases' => [
                    'QrCode' => SimpleSoftwareIO\QrCode\Facades\QrCode::class,
                ],
            ];

            PHP);

        $this->write('resources/views/ticket.blade.php', <<<'BLADE'
            <div>{!! \SimpleSoftwareIO\QrCode\Facades\QrCode::size(200)->generate($url) !!}</div>
            @inject('qr', 'SimpleSoftwareIO\\QrCode\\Generator')

            BLADE);

        $this->write('app/Support/Logos.php', <<<'PHP'
            <?php

            namespace App\Support;

            use SimpleSoftwareIO\QrCode\ImageMerge;
            use SimpleSoftwareIO\QrCode\{Generator as G};

            class Logos {}

            PHP);

        $this->write('app/Untouched.php', "<?php\n\nnamespace App;\n\nclass Untouched {}\n");

        $this->app->setBasePath($this->project);
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBasePath);
        (new Filesystem)->deleteDirectory($this->project);

        parent::tearDown();
    }

    public function test_it_rewrites_the_app_and_points_out_what_to_check(): void
    {
        $this->assertSame(0, Artisan::call('qrcode:migrate', ['--force' => true]));
        $output = Artisan::output();

        foreach ([
            'app/Http/Controllers/TicketController.php',
            '2 references',
            'old service provider removed',
            'Change by hand',
            'app/Support/Logos.php:5',
            'Image and ImageMerge classes aren\'t here',
            'app/Support/Logos.php:6',
            'Output that changed on purpose',
            'app/Http/Controllers/TicketController.php:12',
            'app/Http/Controllers/TicketController.php:14',
            'Rewrote 4 files.',
        ] as $expected) {
            $this->assertStringContainsString($expected, $output);
        }

        // $mail->email() isn't a QR code.
        $this->assertStringNotContainsString('TicketController.php:19', $output);

        $controller = $this->read('app/Http/Controllers/TicketController.php');
        $this->assertStringContainsString("use Ruvelo\\QrCode\\Facades\\QrCode;\nuse Ruvelo\\QrCode\\Generator;", $controller);
        $this->assertStringNotContainsString('SimpleSoftwareIO', $controller);

        $this->assertStringNotContainsString('QrCodeServiceProvider', $this->read('bootstrap/providers.php'));
        $this->assertStringContainsString('App\Providers\AppServiceProvider::class,', $this->read('bootstrap/providers.php'));
        $this->assertStringContainsString("'QrCode' => Ruvelo\\QrCode\\Facades\\QrCode::class,", $this->read('config/app.php'));
        $this->assertStringContainsString('{!! \Ruvelo\QrCode\Facades\QrCode::size(200)', $this->read('resources/views/ticket.blade.php'));
        $this->assertStringContainsString("@inject('qr', 'Ruvelo\\\\QrCode\\\\Generator')", $this->read('resources/views/ticket.blade.php'));

        foreach (['app/Http/Controllers/TicketController.php', 'bootstrap/providers.php', 'config/app.php'] as $file) {
            $lint = new Process([PHP_BINARY, '-l', $this->project.'/'.$file]);
            $lint->run();
            $this->assertTrue($lint->isSuccessful(), $file.': '.$lint->getOutput());
        }
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $before = $this->read('app/Http/Controllers/TicketController.php');

        $this->artisan('qrcode:migrate --dry-run')
            ->expectsOutputToContain('Would rewrite')
            ->expectsOutputToContain('Dry run: nothing written. Run it again without --dry-run to rewrite 4 files.')
            ->assertSuccessful();

        $this->assertSame($before, $this->read('app/Http/Controllers/TicketController.php'));
    }

    public function test_it_asks_first(): void
    {
        $before = $this->read('config/app.php');

        $this->artisan('qrcode:migrate')
            ->expectsConfirmation('Rewrite 4 files?', 'no')
            ->expectsOutputToContain('Nothing written.')
            ->assertSuccessful();

        $this->assertSame($before, $this->read('config/app.php'));
    }

    public function test_without_an_answer_it_writes_nothing(): void
    {
        $before = $this->read('config/app.php');

        $this->artisan('qrcode:migrate --no-interaction')
            ->expectsOutputToContain('Nothing written: no one answered')
            ->assertFailed();

        $this->assertSame($before, $this->read('config/app.php'));
    }

    public function test_it_can_be_limited_to_some_paths(): void
    {
        $this->artisan('qrcode:migrate --force --path=config')
            ->expectsOutputToContain('Rewrote 1 file.')
            ->assertSuccessful();

        $this->assertStringContainsString('Ruvelo\QrCode', $this->read('config/app.php'));
        $this->assertStringContainsString('SimpleSoftwareIO', $this->read('bootstrap/providers.php'));
    }

    public function test_nothing_to_do(): void
    {
        $this->artisan('qrcode:migrate --force --path=app/Untouched.php')
            ->expectsOutputToContain('nothing to do')
            ->assertSuccessful();
    }

    private function write(string $path, string $contents): void
    {
        $file = $this->project.'/'.$path;

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }

        file_put_contents($file, $contents);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($this->project.'/'.$path);
    }
}
