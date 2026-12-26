<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Ruvelo\QrCode\Facades\QrCode;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\Tests\TestCase;
use Ruvelo\QrCode\View\Components\Code;

final class LaravelTest extends TestCase
{
    public function test_the_facade_starts_fresh_each_call(): void
    {
        $big = (string) QrCode::size(250)->generate('first');
        $default = (string) QrCode::generate('second');

        $this->assertStringContainsString('width="250"', $big);
        $this->assertStringContainsString('width="100"', $default);
        $this->assertNotSame(app(Generator::class), app(Generator::class));
        $this->assertInstanceOf(Generator::class, app('qrcode'));
    }

    public function test_data_types_take_named_arguments_through_the_facade(): void
    {
        $png = (string) QrCode::format('png')->imageBackend('gd')->size(300)->margin(4)->wiFi(ssid: 'Office', encryption: 'WPA', password: 'secret');
        $vcard = (string) QrCode::vCard(name: 'Jane Doe', email: 'jane@example.com');

        $this->assertSame('WIFI:T:WPA;S:Office;P:secret;;', self::decode($png));
        $this->assertStringContainsString('<svg', $vcard);
    }

    public function test_the_global_alias_works(): void
    {
        $this->assertInstanceOf(HtmlString::class, \QrCode::generate('alias'));
    }

    public function test_the_config_sets_the_defaults(): void
    {
        config(['qrcode.format' => 'png', 'qrcode.size' => 240, 'qrcode.margin' => 4, 'qrcode.image_backend' => 'gd']);

        $png = (string) QrCode::generate('configured');
        $image = imagecreatefromstring($png);

        $this->assertNotFalse($image);
        $this->assertSame(240, imagesx($image));
        $this->assertSame('configured', self::decode($png));
        // Per code, the config still gives way.
        $this->assertStringStartsWith('<?xml', (string) QrCode::format('svg')->generate('svg after all'));
    }

    public function test_data_uri(): void
    {
        $uri = QrCode::format('png')->imageBackend('gd')->size(200)->margin(4)->dataUri('data uri');

        $this->assertStringStartsWith('data:image/png;base64,', $uri);
        $this->assertSame('data uri', self::decode((string) base64_decode(substr($uri, strlen('data:image/png;base64,')))));
        $this->assertStringStartsWith('data:image/svg+xml;base64,', QrCode::dataUri('svg'));
    }

    public function test_response_and_download(): void
    {
        $response = QrCode::format('png')->imageBackend('gd')->size(200)->margin(4)->response('to the browser');

        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('to the browser', self::decode((string) $response->getContent()));

        $download = QrCode::download('ticket', 'Billet n°42.svg', ['Cache-Control' => 'no-store']);

        $this->assertSame('image/svg+xml', $download->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="Billet n42.svg"; filename*=utf-8\'\'Billet%20n%C2%B042.svg', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $this->assertSame('attachment; filename=qrcode.webp', QrCode::format('webp')->imageBackend('gd')->download('x')->headers->get('Content-Disposition'));
    }

    public function test_routes_can_return_codes(): void
    {
        $this->app['router']->get('/qr', fn () => QrCode::size(150)->response('route'));
        $this->app['router']->get('/qr/inline', fn () => QrCode::generate('inline'));

        $this->get('/qr')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', (string) $this->get('/qr/inline')->getContent());
    }

    public function test_store(): void
    {
        Storage::fake('public');

        $path = QrCode::format('png')->imageBackend('gd')->size(200)->margin(4)->store('stored', 'codes/ticket.png', 'public');

        $this->assertSame('codes/ticket.png', $path);
        Storage::disk('public')->assertExists('codes/ticket.png');
        $this->assertSame('stored', self::decode((string) Storage::disk('public')->get('codes/ticket.png')));
    }

    public function test_the_blade_component_draws_an_inline_svg(): void
    {
        $html = Blade::render('<x-qrcode::code value="https://example.com" size="160" class="w-40" color="#1d4ed8" alt="Our site" />');

        $this->assertStringStartsWith('<svg role="img" aria-label="Our site" class="w-40" xmlns="http://www.w3.org/2000/svg"', trim($html));
        $this->assertStringNotContainsString('<?xml', $html);
        $this->assertStringContainsString('width="160"', $html);
        $this->assertStringContainsString('#1d4ed8', $html);
    }

    public function test_the_blade_component_hides_a_code_without_alt_text_from_screen_readers(): void
    {
        $this->assertStringStartsWith('<svg aria-hidden="true"', trim(Blade::render('<x-qrcode::code value="x" />')));
    }

    public function test_the_blade_component_draws_an_img_for_png(): void
    {
        $html = trim(Blade::render('<x-qrcode::code :value="$url" format="png" :size="200" :margin="4" eye="rounded" alt="Scan me" class="mx-auto" />', ['url' => 'https://example.com/png']));

        $this->assertMatchesRegularExpression('#^<img src="data:image/png;base64,[A-Za-z0-9+/=]+" width="200" height="200" alt="Scan me" class="mx-auto">$#', $html);

        preg_match('#base64,([^"]+)#', $html, $match);
        $this->assertSame('https://example.com/png', self::decode((string) base64_decode($match[1])));
    }

    public function test_the_blade_component_takes_a_logo(): void
    {
        $html = Blade::render('<x-qrcode::code value="logo" :logo="$logo" />', ['logo' => __DIR__.'/../Fixtures/logo.png']);

        $this->assertStringContainsString('xlink:href="data:image/png;base64,', $html);
    }

    public function test_the_blade_component_knows_absolute_paths_on_every_system(): void
    {
        $isAbsolute = new \ReflectionMethod(Code::class, 'isAbsolutePath');

        foreach (['/var/www/logo.png', 'C:\\www\\logo.png', 'c:/www/logo.png', '\\\\server\\share\\logo.png'] as $path) {
            $this->assertTrue($isAbsolute->invoke(null, $path), $path);
        }

        foreach (['public/logo.png', 'logo.png', 'C:logo.png', 'https://example.com/logo.png'] as $path) {
            $this->assertFalse($isAbsolute->invoke(null, $path), $path);
        }
    }

    public function test_the_config_can_be_published(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'qrcode-config', '--force' => true])->assertSuccessful();

        try {
            $this->assertFileExists($this->app->configPath('qrcode.php'));
        } finally {
            @unlink($this->app->configPath('qrcode.php'));
        }
    }
}
