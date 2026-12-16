## ruvelo/laravel-qrcode

Makes QR codes (SVG, PNG, WebP, EPS) on bacon-qr-code 3. It replaces `simplesoftwareio/simple-qrcode`: the `QrCode` facade keeps that package's methods, arguments and defaults, and its `SimpleSoftwareIO\QrCode\…` class names still resolve. Write new code against `Ruvelo\QrCode\Facades\QrCode`.

### Making a code

Each `QrCode::` call starts from a fresh generator with the config's defaults (`config/qrcode.php`). Chain, then end with `generate()` or one of the output methods.

@verbatim
<code-snippet name="Codes" lang="php">
use Ruvelo\QrCode\Facades\QrCode;

QrCode::generate('https://example.com');                 // HtmlString (SVG): print with {{ }} in Blade
QrCode::format('png')->size(300)->margin(4)->generate($text, storage_path('app/code.png')); // to a file

QrCode::color('#1d4ed8')->backgroundColor('#ffffff')     // hex, or (r, g, b, alpha 0-100)
    ->style('round', 0.7)                                // square | dot | round, size 0 to <1
    ->eye('rounded', 'circle')                           // square | circle | rounded | pointy; optional center shape
    ->eyeFill('#dc2626', '#111827')                      // ring, then center; eye: 0|1|2 for one eye
    ->gradient('#7c3aed', '#1e3a8a', 'radial')           // vertical | horizontal | diagonal | inverse_diagonal | radial
    ->errorCorrection('H')                               // L | M | Q | H
    ->merge('/public/logo.png', .25)                     // path from the project root; merge($path, .25, true) for absolute; mergeString($bytes)
    ->generate($text);

QrCode::dataUri($text);                                  // data: URI for <img>, mail, PDFs
QrCode::format('png')->response($text);                  // HTTP response with Content-Type
QrCode::download($text, 'ticket.svg');
QrCode::store($text, 'codes/ticket.png', 'public');      // returns the path, or false
</code-snippet>
@endverbatim

- Use `margin(4)` for codes people will scan; the default is 0, as in simple-qrcode.
- With `style('dot')`, set an `eye()` style: dotted eyes scan poorly.
- Logos switch error correction to H automatically; keep them under 30% of the width.
- PNG and WebP use imagick when loaded, GD otherwise (`imageBackend('gd')`). Don't require imagick for PNG.
- Non-ASCII text is encoded as UTF-8 automatically. Don't add `encoding('UTF-8')` to fix accents.
- `eyeColor(int $eye, r, g, b, r, g, b)` is simple-qrcode's: the first color paints the ring. Prefer `eyeFill()`.

### Data types

@verbatim
<code-snippet name="Data types" lang="php">
QrCode::wiFi(['ssid' => 'Office', 'encryption' => 'WPA', 'password' => 'secret']);
QrCode::email('to@example.com', 'Subject', 'Body');
QrCode::phoneNumber('+15555555555');
QrCode::SMS('+15555555555', 'Message');
QrCode::geo(37.8222, -122.4818);
QrCode::BTC('address', 0.0034, ['label' => 'Coffee']);
QrCode::vCard(name: 'Jane Doe', email: 'jane@example.com', phone: ['cell' => '+1 555 0199']);
QrCode::event(summary: 'Launch', start: $startsAt, end: $endsAt, location: 'Paris');
QrCode::sepa(name: 'Acme GmbH', iban: 'DE89370400440532013000', amount: 12.5, text: 'Invoice 42');
QrCode::otp(secret: $base32Secret, issuer: config('app.name'), account: $user->email);
</code-snippet>
@endverbatim

Data types return what `generate()` returns, and take the chain before them: `QrCode::format('png')->size(300)->wiFi([...])`. Add your own with `Generator::dataType('name', Class::class)` (implements `Ruvelo\QrCode\DataTypes\DataTypeInterface`), or a house style with `Generator::macro()`.

### Blade

@verbatim
<code-snippet name="Blade component" lang="blade">
<x-qrcode::code :value="$url" size="200" margin="4" color="#1d4ed8" eye="rounded" alt="Scan to open" class="mx-auto" />
<x-qrcode::code :value="$url" format="png" :logo="public_path('logo.png')" />
</code-snippet>
@endverbatim

SVG is inlined; `png` and `webp` render an `<img>` with a data URI.

### Moving from simple-qrcode

`composer remove simplesoftwareio/simple-qrcode && composer require ruvelo/laravel-qrcode`; existing code keeps working. `php artisan qrcode:migrate` rewrites the old class names (`--dry-run` first).
