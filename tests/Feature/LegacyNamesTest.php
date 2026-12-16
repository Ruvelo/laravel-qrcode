<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Feature;

use Illuminate\Support\HtmlString;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\LegacyAliases;
use Ruvelo\QrCode\QrCodeServiceProvider;
use Ruvelo\QrCode\Tests\TestCase;
use SimpleSoftwareIO\QrCode\DataTypes\WiFi;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Code written for simplesoftwareio/simple-qrcode runs unchanged.
 */
final class LegacyNamesTest extends TestCase
{
    public function test_the_old_facade_works(): void
    {
        $svg = QrCode::size(200)->color(255, 0, 0)->generate('old facade');

        $this->assertInstanceOf(HtmlString::class, $svg);
        $this->assertStringContainsString('width="200"', (string) $svg);
    }

    public function test_the_old_generator_is_this_generator(): void
    {
        $generator = new \SimpleSoftwareIO\QrCode\Generator;

        $this->assertInstanceOf(Generator::class, $generator);
        $this->assertInstanceOf(Generator::class, app(\SimpleSoftwareIO\QrCode\Generator::class));
    }

    public function test_every_old_name_resolves(): void
    {
        foreach (LegacyAliases::names() as $name) {
            $this->assertTrue(class_exists($name) || interface_exists($name), $name);
        }

        // Whatever the case it's written in.
        $this->assertTrue(class_exists('simplesoftwareio\qrcode\datatypes\wifi'));
    }

    public function test_old_data_types_can_still_be_extended(): void
    {
        $wifi = new class extends WiFi
        {
            protected string $prefix = 'wifi:';
        };

        $wifi->create([['ssid' => 'Office']]);

        $this->assertSame('wifi:S:Office;;', (string) $wifi);
    }

    public function test_an_app_still_listing_the_old_provider_boots(): void
    {
        $provider = $this->app->register('SimpleSoftwareIO\QrCode\QrCodeServiceProvider');

        $this->assertInstanceOf(QrCodeServiceProvider::class, $provider);
        $this->assertCount(1, $this->app->getProviders(QrCodeServiceProvider::class));
    }

    public function test_other_names_in_the_old_namespace_stay_unknown(): void
    {
        $this->assertFalse(class_exists('SimpleSoftwareIO\QrCode\ImageMerge'));
        $this->assertFalse(class_exists('SimpleSoftwareIO\QrCode\Facades\Nope'));
    }
}
