<?php

declare(strict_types=1);

namespace Ruvelo\QrCode;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Ruvelo\QrCode\Console\MigrateCommand;

class QrCodeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/qrcode.php', 'qrcode');

        // A fresh generator each time, as simple-qrcode's facade gave.
        $this->app->bind(Generator::class, fn (Application $app): Generator => self::configured(new Generator, (array) $app->make(Repository::class)->get('qrcode', [])));
        $this->app->alias(Generator::class, 'qrcode');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'qrcode');
        Blade::componentNamespace('Ruvelo\\QrCode\\View\\Components', 'qrcode');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/qrcode.php' => $this->app->configPath('qrcode.php')], 'qrcode-config');
            $this->commands([MigrateCommand::class]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function configured(Generator $generator, array $config): Generator
    {
        if (is_string($config['format'] ?? null) && $config['format'] !== '') {
            $generator->format($config['format']);
        }

        if (is_numeric($config['size'] ?? null)) {
            $generator->size((int) $config['size']);
        }

        if (is_numeric($config['margin'] ?? null)) {
            $generator->margin((int) $config['margin']);
        }

        if (is_string($config['error_correction'] ?? null) && $config['error_correction'] !== '') {
            $generator->errorCorrection($config['error_correction']);
        }

        if (is_string($config['image_backend'] ?? null) && $config['image_backend'] !== '') {
            $generator->imageBackend($config['image_backend']);
        }

        return $generator;
    }
}
