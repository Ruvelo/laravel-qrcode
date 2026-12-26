# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.1] - 2026-12-26

### Fixed

- `<x-qrcode::code logo="…">` reads Windows full paths (`C:\…`, `C:/…`, `\\server\…`) as full paths, not as paths from the project's root.
- The test suite passes without zbar: the "eye colors" test uses colours dark enough for the PHP decoder.

### Changed

- Requires the `illuminate/*` components it uses (console, container, contracts, filesystem, http, support, view) instead of all of `laravel/framework`. Nothing changes in a Laravel app.

## [1.0.0] - 2026-12-16

First release: simplesoftwareio/simple-qrcode's API on bacon-qr-code 3, for Laravel 12 and 13 on PHP 8.3+.

### Added

- simple-qrcode's `Generator` methods, with the same names, arguments and defaults: `generate()`, `format()`, `size()`, `color()`, `backgroundColor()`, `eyeColor()`, `gradient()`, `eye()`, `style()`, `encoding()`, `errorCorrection()`, `margin()`, `merge()`, `mergeString()`, the `get*()` accessors and `createColor()`, and the `QrCode` facade and alias.
- Its class names keep working: `SimpleSoftwareIO\QrCode\Facades\QrCode`, `Generator`, the data types and the service provider answer as this package's classes. `php artisan qrcode:migrate` rewrites them, and points out the calls whose output changed.
- PNG and WebP drawn by GD when imagick isn't loaded, with every style: gradients, dot and round modules, every eye shape. `imageBackend()` or `QRCODE_IMAGE_BACKEND` picks one.
- WebP output.
- Logos in SVG codes, SVG logos included.
- Data types: `vCard()`, `event()`, `sepa()` (EPC QR code) and `otp()`, taking arrays or named arguments. `Generator::dataType()` adds your own, and `Generator::macro()` house styles.
- `dataUri()`, `response()`, `download()` and `store()`.
- `<x-qrcode::code>`, a Blade component: an inline SVG, or an `<img>` for PNG and WebP.
- Hex colors in `color()`, `backgroundColor()` and `gradient()`; `eyeFill()` for eye colors by what they color; `rounded` and `pointy` eyes, and a separate shape for the eyes' centers.
- A config file for app-wide defaults: format, size, margin, error correction and image backend.
- Guidelines for Laravel Boost.

### Changed, from simple-qrcode

- Text beyond ASCII is encoded as UTF-8, not ISO-8859-1, which many scanners misread and which couldn't hold €, CJK or emoji at all. ASCII text is encoded as before.
- Codes with a merged image use error correction H unless a level is set, so they scan.
- Merging an image keeps a transparent background transparent, and `merge()` paths work without a leading slash.
- `wiFi()` escapes `;` `,` `:` `\` `"`, writes `H:true` for hidden networks and ends with `;;`. `email()` and `BTC()` write spaces as `%20`, and `BTC()` leaves out a trailing `?`.
- Data type and format names are matched whatever their case.
- `Image` and `ImageMerge` are gone; `merge()` and `mergeString()` do what they did.

[Unreleased]: https://github.com/Ruvelo/laravel-qrcode/compare/v1.0.1...HEAD
[1.0.1]: https://github.com/Ruvelo/laravel-qrcode/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Ruvelo/laravel-qrcode/releases/tag/v1.0.0
