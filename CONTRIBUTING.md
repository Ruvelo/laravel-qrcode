# Contributing to Laravel QR Code

Thanks for helping! Codes that don't scan, docs fixes and features are all welcome.

## Before you start

- **A code that doesn't scan:** [open an issue](https://github.com/Ruvelo/laravel-qrcode/issues/new) with the code that made it, the text, and the scanner you tried. Attach the image if you can.
- **Features:** open an issue first if it's more than a small change, so we can agree on the shape before you spend time on it.
- **Security issues:** don't open an issue. See [SECURITY.md](https://github.com/Ruvelo/.github/blob/main/SECURITY.md).

## Setup

You need PHP 8.3+ with the gd extension, and Composer. imagick and zbar (`apt install zbar-tools`, `brew install zbar`) are optional: without imagick, its tests are skipped; without zbar, codes are read by a PHP decoder, which is less forgiving (the test colours are dark enough for it), and the one test that needs zbar is skipped. CI installs zbar.

```bash
git clone https://github.com/<you>/laravel-qrcode && cd laravel-qrcode
composer install
composer check
```

`composer check` runs exactly what CI runs:

| Command | What it does |
|---|---|
| `composer test` | PHPUnit, through Orchestra Testbench |
| `composer lint` | Code style check (Laravel Pint) |
| `composer format` | Fix code style |
| `composer analyse` | Static analysis (PHPStan level 8 with Larastan) |

## Making a change

1. Branch from `main`.
2. Write a test that fails without your change. A change to drawing needs a test that scans the code back (`self::decode()`).
3. Keep simple-qrcode's API working: its methods, arguments, defaults and class names are what apps moving over rely on. If a change alters what a code holds or looks like, add it to the table in the README and to the migration's notes.
4. Run `composer format` and `composer check`.
5. Add a line under **Unreleased** in [CHANGELOG.md](CHANGELOG.md).
6. Open the pull request.

## Where things live

| Path | What |
|---|---|
| `src/Generator.php` | The API: every chainable method |
| `src/DataTypes/` | What `QrCode::wiFi()`, `vCard()` and the rest encode |
| `src/Renderer/GdImageBackEnd.php` | PNG and WebP without imagick |
| `src/Merge/LogoMerger.php` | Logos |
| `src/LegacyAliases.php` | simple-qrcode's class names |
| `src/Migration/` | `php artisan qrcode:migrate` |
| `src/View/Components/Code.php` | `<x-qrcode::code>` |
