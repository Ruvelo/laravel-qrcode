<p align="center">
  <img src="art/examples.png" alt="Five QR codes made by this package: plain black; blue with rounded modules and eyes; black dots with red-ringed eyes; a purple-to-navy radial gradient of dots around a logo; a teal-to-navy diagonal gradient with pointy eyes" width="100%">
</p>

<p align="center">
  <a href="#moving-from-simple-qrcode"><strong>Moving from simple-qrcode</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#usage"><strong>Usage</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#data-types"><strong>Data types</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="#blade-component"><strong>Blade</strong></a> &nbsp;&nbsp;&nbsp;
  <a href="CHANGELOG.md"><strong>Changelog</strong></a>
</p>

<p align="center">
  <a href="https://github.com/Ruvelo/laravel-qrcode/actions/workflows/tests.yml"><img src="https://github.com/Ruvelo/laravel-qrcode/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/Laravel-12%20%7C%2013-3d4eff" alt="Laravel 12 | 13">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-3d4eff" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/PHPStan-level%208-3d4eff" alt="PHPStan level 8">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-3d4eff" alt="MIT license"></a>
</p>

# Laravel QR Code

QR codes for Laravel, with the API of `simplesoftwareio/simple-qrcode`. That package hasn't had a release since 2021: it's stuck on bacon-qr-code 2, so it can't be installed next to Laravel Fortify, Jetstream or anything else that needs bacon-qr-code 3, and it raises deprecation notices on PHP 8.4. This one is built on bacon-qr-code 3, for Laravel 12 and 13.

Built to [the Ruvelo Five](https://ruvelo.github.io/#five): compact, correct, clear, complete, customisable.

## Quick start

```
composer require ruvelo/laravel-qrcode
```

```blade
{{ QrCode::size(200)->generate('https://example.com') }}
```

That's an inline SVG. There's nothing to publish or configure.

Coming from simple-qrcode? Swap the package; your code runs as it is. See [Moving from simple-qrcode](#moving-from-simple-qrcode).

## What you get

- **simple-qrcode's methods**, with the same names, arguments and defaults. Its class names keep working too.
- **PNG and WebP without Imagick.** GD draws every style: gradients, dots, rounded modules, every eye shape.
- **Logos that still scan.** Codes with a logo switch to the highest error correction, and SVG codes take logos (and SVG logos).
- **Text in any language.** Non-ASCII text is encoded as UTF-8, so ü stays ü and 東京 works.
- **More data types:** contact cards, calendar events, SEPA payments and two-factor (OTP) setup, next to email, phone, SMS, location, WiFi and Bitcoin.
- **Laravel helpers:** `dataUri()`, `response()`, `download()`, `store()` on any disk, and a `<x-qrcode::code>` Blade component.
- **Hex colors** anywhere RGB went: `color('#1d4ed8')`.
- Rounded and pointy eyes, `eyeFill()` for eye colors, app-wide defaults in a config file, your own data types and macros.

## Moving from simple-qrcode

```
composer remove simplesoftwareio/simple-qrcode
composer require ruvelo/laravel-qrcode
```

The two can't be installed together, because they need different majors of bacon-qr-code, so remove the old one first.

That's all. `QrCode::` calls, the `QrCode` alias, `SimpleSoftwareIO\QrCode\Facades\QrCode`, `SimpleSoftwareIO\QrCode\Generator`, the data types and the old service provider (if `config/app.php` still lists it) all answer as this package's classes. Nothing loads until an old name is used.

To have the code say what it runs, rewrite the class names:

```
php artisan qrcode:migrate --dry-run   # see what would change
php artisan qrcode:migrate
```

It rewrites `SimpleSoftwareIO\QrCode\…` in PHP and Blade files, drops the old service provider from provider lists, and points out the calls below whose output changed. `--path=app/Http` limits it, and `--force` skips the question.

### What changed, on purpose

Every method takes what it took and draws what it drew, apart from these fixes:

| | simple-qrcode | Now |
|---|---|---|
| Text beyond ASCII | ISO-8859-1: ü read as `?` on many scanners, and € or 日本 threw an exception | UTF-8. ASCII text is encoded exactly as before |
| `format('png')` | Needed the imagick extension | Uses imagick when it's there, and GD otherwise |
| `merge()` | Error correction stayed at L, so a logo often made the code unreadable; SVG codes ignored the logo | Error correction H unless you set one; SVG codes embed the logo |
| `merge()` on a transparent background | The background turned black | Stays transparent |
| `merge('public/logo.png')` | Needed a leading slash (`base_path()` was glued to the path) | Works with or without it |
| `wiFi()` | `;` `,` `:` `\` `"` in names and passwords broke the code; hidden networks said `H:1` | Escaped as the format says; `H:true`; ends with `;;` |
| `email()`, `BTC()` | Spaces became `+`, which mail apps showed as plus signs | `%20` |
| `BTC('address')` | Ended with a stray `?` | No `?` when nothing follows |
| `wifi()`, `btc()`, `sms()` | Failed on Linux unless written `wiFi()`, `BTC()`, `SMS()` | Any case |
| `format('PNG')` | Threw | Any case |

`eyeColor()` is unchanged, quirk included: its first color paints the eye's ring, and its second the center, whatever the parameter names say. [`eyeFill()`](#eyes) takes them by what they color.

simple-qrcode's `Image` and `ImageMerge` classes are gone; `merge()` and `mergeString()` do what they did.

## Usage

`QrCode::` starts from a fresh generator on every call, with the [config's](#configuration) defaults. Chain what you need, then `generate()`:

```php
use Ruvelo\QrCode\Facades\QrCode;

QrCode::generate('Make me into a QR code!');                         // HtmlString: an SVG
QrCode::format('png')->size(300)->generate('Hi', storage_path('app/hi.png')); // written to a file
```

`generate()` returns an `HtmlString`, so `{{ }}` in Blade prints it as markup. `{!! !!}` works too, as it always did.

### Format, size and margin

```php
QrCode::format('svg');   // the default; also png, webp and eps
QrCode::size(250);       // pixels; 100 by default
QrCode::margin(4);       // the quiet zone, in modules; 0 by default, scanners like 4
```

### Colors

```php
QrCode::color(255, 0, 0);                    // red, green, blue
QrCode::color(255, 0, 0, 25);                // and alpha, 0 (transparent) to 100 (opaque)
QrCode::color('#1d4ed8');                    // or hex: #rgb, #rrggbb, #rrggbbaa
QrCode::backgroundColor('#fff', alpha: 0);   // a transparent background

QrCode::gradient(0, 0, 0, 29, 78, 216, 'vertical');
QrCode::gradient('#7c3aed', '#1e3a8a', 'radial');  // vertical, horizontal, diagonal, inverse_diagonal, radial
```

Keep the modules darker than the background, with plenty of contrast: scanners look for dark on light.

### Style

```php
QrCode::style('square');      // the default
QrCode::style('dot', 0.9);    // dots, 0 to 1 wide
QrCode::style('round', 0.7);  // rounded corners, 0 to 1 round
```

### Eyes

The eyes are the three big squares in the corners.

```php
QrCode::eye('square');            // also circle, rounded and pointy
QrCode::eye('rounded', 'circle'); // a rounded ring around a round center

QrCode::eyeFill('#dc2626', '#111827');    // every eye: ring, then center
QrCode::eyeFill('#16a34a', eye: 2);       // one eye: 0 top left, 1 top right, 2 bottom left

QrCode::eyeColor(0, 220, 38, 38, 0, 0, 0); // simple-qrcode's: ring, then center
```

Without an eye style, eyes are drawn in the modules' style. With `style('dot')`, that means eyes made of dots, which some scanners can't find: give dotted codes an `eye()`.

### Error correction

```php
QrCode::errorCorrection('H');
```

| Level | Recovers |
|---|---|
| L | 7% of the code (the default) |
| M | 15% |
| Q | 25% |
| H | 30% (the default with a logo) |

Higher levels make denser codes that tolerate more damage, smudges, or a logo.

### Encoding

ASCII text is encoded as ISO-8859-1, which reads the same as UTF-8 and is what simple-qrcode made. Anything else is encoded as UTF-8. To choose:

```php
QrCode::encoding('UTF-8');
```

### Logos

```php
QrCode::format('png')->merge('/public/logo.png')->generate('https://example.com');    // from the project root
QrCode::format('png')->merge(public_path('logo.png'), .3, true)->generate('...');     // an absolute path or URL
QrCode::mergeString(Storage::get('logo.png'), .25)->generate('...');                  // the image itself
```

The image goes in the middle, as wide as the given share of the code (20% by default; keep it under 30%). PNG and WebP codes take PNG, JPEG, GIF or WebP logos, through GD. SVG codes take those and SVG logos, embedded. EPS codes are left without, as before.

### Getting the code out

```php
QrCode::generate($text);                          // HtmlString, for Blade
QrCode::generate($text, '/path/to/code.svg');     // a file
QrCode::dataUri($text);                           // "data:image/svg+xml;base64,…", for <img>, mail and PDFs
QrCode::response($text);                          // an HTTP response with the right Content-Type
QrCode::download($text, 'ticket.svg');            // the same, as a download
QrCode::store($text, 'codes/ticket.png', 'public'); // to a filesystem disk; the path, or false
```

In a route:

```php
Route::get('/tickets/{ticket}/qr', fn (Ticket $ticket) => QrCode::format('png')->size(400)->margin(4)->response($ticket->url));
```

### PNG: GD or Imagick

PNG and WebP are drawn by imagick when it's loaded, as simple-qrcode drew them, and by GD otherwise. Both draw every style. GD is about three times faster, and its edges match a browser's rendering of the same SVG. To pick one:

```php
QrCode::imageBackend('gd');  // or imagick, or auto
```

or set `QRCODE_IMAGE_BACKEND` for the whole app.

## Data types

These encode text that phones turn into an action: join a network, add a contact, pay. Each returns what `generate()` does.

```php
QrCode::email('hello@example.com', 'Subject', 'Body');
QrCode::phoneNumber('+1-555-555-5555');
QrCode::SMS('555-555-5555', 'Text message');
QrCode::geo(37.822214, -122.481769);
QrCode::wiFi(['ssid' => 'Office', 'encryption' => 'WPA', 'password' => 'secret', 'hidden' => false]);
QrCode::BTC('bitcoin address', 0.0034, ['label' => 'Coffee', 'message' => 'Thanks', 'returnAddress' => 'https://example.com/callback']);
```

### Contact card (vCard)

```php
QrCode::vCard([
    'name' => 'Jane Doe',                   // or firstName and lastName
    'organization' => 'Acme',
    'title' => 'CTO',
    'phone' => ['work' => '+1 555 0100', 'cell' => '+1 555 0199'],
    'email' => 'jane@example.com',
    'url' => 'https://example.com',
    'address' => ['street' => '1 Main St', 'city' => 'Springfield', 'postcode' => '62701', 'country' => 'USA'],
    'birthday' => '1990-01-31',
    'note' => 'Met at Laracon',
]);
```

### Calendar event

```php
QrCode::event([
    'summary' => 'Launch party',
    'start' => $event->starts_at,           // a date, or a date string
    'end' => $event->ends_at,               // an hour after the start if left out
    'location' => 'Paris',
    'description' => 'Bring a friend',
    'allDay' => false,
]);
```

### SEPA payment (EPC QR code)

Banking apps across the euro area fill in a transfer from it.

```php
QrCode::sepa([
    'name' => 'Red Cross of Belgium',
    'iban' => 'BE72 0000 0000 1616',        // checked, so a typo throws
    'bic' => 'BPOTBEB1',                    // optional
    'amount' => 25.00,                      // euros, optional
    'text' => 'Donation',                   // or a structured 'reference'
]);
```

### Two-factor setup (OTP)

```php
QrCode::otp([
    'secret' => $user->two_factor_secret,   // base32
    'issuer' => config('app.name'),
    'account' => $user->email,
]);
```

Every data type takes named arguments too: `QrCode::vCard(name: 'Jane Doe', email: 'jane@example.com')`. Method names are matched whatever their case.

### Your own

Implement `Ruvelo\QrCode\DataTypes\DataTypeInterface`, then name it:

```php
QrCode::dataType('pix', App\QrCodes\PixPayment::class);

QrCode::pix(key: 'abc-123', amount: 10);
```

`create()` gets the call's arguments, and `__toString()` returns the text to encode. Implement `PrefersSettings` too to pick an encoding or error correction level.

### Macros

For a house style:

```php
use Ruvelo\QrCode\Generator;

Generator::macro('branded', fn () => $this->color('#1d4ed8')->eye('rounded')->margin(2));

QrCode::branded()->generate('https://example.com');
```

## Blade component

```blade
<x-qrcode::code value="https://example.com" />

<x-qrcode::code :value="$ticket->url" size="240" color="#1d4ed8" eye="rounded" alt="Your ticket" class="mx-auto" />

<x-qrcode::code :value="$url" format="png" :logo="public_path('logo.png')" logo-size="0.25" />
```

SVG (the default) is inlined; `png` and `webp` become an `<img>` with a data URI. Other attributes, such as `class`, land on the `<svg>` or `<img>`. With `alt`, the code is named for screen readers; without, it's hidden from them.

It takes `value`, `format`, `size`, `margin`, `color`, `background`, `style`, `style-size`, `eye`, `eye-color`, `error-correction`, `logo`, `logo-size` and `alt`.

`logo` takes a full path to a file (`/var/www/…`, `C:\…` or `\\server\…`), a URL, or a path from the project's root.

## Configuration

Defaults for codes made through the facade, the container and the Blade component. To change them:

```
php artisan vendor:publish --tag=qrcode-config
```

| Key | Default | |
|---|---|---|
| `format` | `svg` | `QRCODE_FORMAT` |
| `size` | `100` | Pixels |
| `margin` | `0` | Modules |
| `error_correction` | `null` | L, M, Q, H; null for L, or H with a logo |
| `image_backend` | `auto` | `QRCODE_IMAGE_BACKEND`: auto, imagick or gd |

`new Generator` ignores the config and starts from simple-qrcode's defaults.

## Codes that scan

- Give codes a margin: `margin(4)` is what the standard asks for, and phones find codes faster with it.
- Dark on light, with contrast. Light-on-dark codes don't scan everywhere.
- With dots, set an `eye()` style.
- Keep logos under 30% of the width; error correction H covers them.
- Test on a real phone, not just one app.

## Laravel Boost

The package ships guidelines for [Laravel Boost](https://github.com/laravel/boost), so AI coding assistants in your project write code against this API rather than simple-qrcode's docs. Run `php artisan boost:install` after installing.

## Requirements

- PHP 8.3+
- Laravel 12 or 13 (the `illuminate/*` components it uses: console, container, contracts, filesystem, http, support and view)
- The `gd` extension for PNG and WebP (or `imagick`)

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Run `composer check` before sending a pull request.

## Credits

- [François Bultez](https://github.com/francoisbultez)
- The API is [simplesoftwareio/simple-qrcode](https://github.com/SimpleSoftwareIO/simple-qrcode)'s, by Simple Software LLC, MIT licensed.
- The codes are drawn by [bacon/bacon-qr-code](https://github.com/Bacon/BaconQrCode), by Ben Scholzen.

## License

MIT. See [LICENSE](LICENSE).
