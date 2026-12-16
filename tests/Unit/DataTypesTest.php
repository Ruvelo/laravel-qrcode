<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Ruvelo\QrCode\DataTypes\BTC;
use Ruvelo\QrCode\DataTypes\CalendarEvent;
use Ruvelo\QrCode\DataTypes\DataTypeInterface;
use Ruvelo\QrCode\DataTypes\Email;
use Ruvelo\QrCode\DataTypes\Geo;
use Ruvelo\QrCode\DataTypes\OneTimePassword;
use Ruvelo\QrCode\DataTypes\PhoneNumber;
use Ruvelo\QrCode\DataTypes\SepaTransfer;
use Ruvelo\QrCode\DataTypes\SMS;
use Ruvelo\QrCode\DataTypes\VCard;
use Ruvelo\QrCode\DataTypes\WiFi;
use Ruvelo\QrCode\Generator;
use Ruvelo\QrCode\Tests\TestCase;

final class DataTypesTest extends TestCase
{
    /**
     * @param  class-string<DataTypeInterface>  $class
     * @param  array<int|string, mixed>  $arguments
     */
    private static function make(string $class, array $arguments): string
    {
        $dataType = new $class;
        $dataType->create($arguments);

        return (string) $dataType;
    }

    /**
     * What simple-qrcode wrote, where it got it right: unchanged.
     *
     * @return array<string, array{class-string<DataTypeInterface>, array<int|string, mixed>, string}>
     */
    public static function unchanged(): array
    {
        return [
            'phone' => [PhoneNumber::class, ['555-555-5555'], 'tel:555-555-5555'],
            'sms' => [SMS::class, ['555-555-5555'], 'sms:555-555-5555'],
            'sms with a message' => [SMS::class, ['555-555-5555', 'foo'], 'sms:555-555-5555&body=foo'],
            'geo' => [Geo::class, [10.254, -30.254], 'geo:10.254,-30.254'],
            'email' => [Email::class, ['foo@bar.com'], 'mailto:foo@bar.com'],
            'email with a subject and body' => [Email::class, ['foo@bar.com', 'foo', 'bar'], 'mailto:foo@bar.com?subject=foo&body=bar'],
            'email with a body only' => [Email::class, ['foo@bar.com', null, 'bar'], 'mailto:foo@bar.com?body=bar'],
            'btc' => [BTC::class, ['btcaddress', 0.0034], 'bitcoin:btcaddress?amount=0.0034'],
            'btc with options' => [BTC::class, ['btcaddress', 0.0034, ['label' => 'label', 'message' => 'message', 'returnAddress' => 'https://www.returnaddress.com']], 'bitcoin:btcaddress?amount=0.0034&label=label&message=message&r=https%3A%2F%2Fwww.returnaddress.com'],
        ];
    }

    /**
     * @param  class-string<DataTypeInterface>  $class
     * @param  array<int|string, mixed>  $arguments
     */
    #[DataProvider('unchanged')]
    public function test_what_simple_qrcode_got_right_is_unchanged(string $class, array $arguments, string $expected): void
    {
        $this->assertSame($expected, self::make($class, $arguments));
    }

    public function test_email_writes_spaces_as_mail_apps_read_them(): void
    {
        $this->assertSame('mailto:foo@bar.com?subject=Hello%20there&body=See%20you%20at%205%20%26%20bring%20cake', self::make(Email::class, ['foo@bar.com', 'Hello there', 'See you at 5 & bring cake']));
    }

    public function test_email_refuses_an_invalid_address(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid email provided');

        self::make(Email::class, ['not-an-email']);
    }

    public function test_btc_leaves_out_the_question_mark_when_nothing_follows(): void
    {
        $this->assertSame('bitcoin:btcaddress', self::make(BTC::class, ['btcaddress']));
        $this->assertSame('bitcoin:btcaddress?label=Coffee%20shop', self::make(BTC::class, ['btcaddress', null, ['label' => 'Coffee shop']]));
    }

    public function test_wifi(): void
    {
        $this->assertSame('WIFI:T:WPA;S:foo;P:bar;;', self::make(WiFi::class, [['encryption' => 'WPA', 'ssid' => 'foo', 'password' => 'bar']]));
        $this->assertSame('WIFI:S:foo;H:true;;', self::make(WiFi::class, [['ssid' => 'foo', 'hidden' => 'true']]));
        $this->assertSame('WIFI:S:foo;;', self::make(WiFi::class, [['ssid' => 'foo', 'hidden' => false]]));
        $this->assertSame('WIFI:T:nopass;S:Café;;', self::make(WiFi::class, ['encryption' => 'nopass', 'ssid' => 'Café']));
    }

    public function test_wifi_escapes_what_would_end_a_field(): void
    {
        $this->assertSame(
            'WIFI:T:WPA;S:My\;Net\,work;P:p\:a\"s\\\\s;;',
            self::make(WiFi::class, [['encryption' => 'WPA', 'ssid' => 'My;Net,work', 'password' => 'p:a"s\\s']]),
        );
    }

    public function test_vcard(): void
    {
        $card = self::make(VCard::class, [[
            'name' => 'Jane Q. Doe',
            'organization' => 'Acme, Inc.',
            'title' => 'CTO',
            'phone' => ['work' => '+1 555 0100', 'cell' => '+1 555 0199'],
            'email' => 'jane@example.com',
            'url' => 'https://example.com',
            'address' => ['street' => '1 Main St', 'city' => 'Springfield', 'region' => 'IL', 'postcode' => '62701', 'country' => 'USA', 'type' => 'work'],
            'birthday' => new DateTimeImmutable('1990-01-31'),
            'note' => "Met at Laracon;\nsays hi",
        ]]);

        $this->assertSame(implode("\r\n", [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'N:Doe;Jane Q.;;;',
            'FN:Jane Q. Doe',
            'ORG:Acme\, Inc.',
            'TITLE:CTO',
            'TEL;TYPE=WORK:+1 555 0100',
            'TEL;TYPE=CELL:+1 555 0199',
            'EMAIL:jane@example.com',
            'URL:https://example.com',
            'ADR;TYPE=WORK:;;1 Main St;Springfield;IL;62701;USA',
            'BDAY:1990-01-31',
            'NOTE:Met at Laracon\;\nsays hi',
            'END:VCARD',
        ]), $card);
    }

    public function test_vcard_takes_named_arguments_and_split_names(): void
    {
        $this->assertStringContainsString("N:Bultez;François;;;\r\nFN:François Bultez", self::make(VCard::class, ['firstName' => 'François', 'lastName' => 'Bultez']));
        $this->assertStringContainsString("N:;;;;\r\nFN:Ruvelo", self::make(VCard::class, ['organization' => 'Ruvelo']));
    }

    public function test_vcard_needs_a_name(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::make(VCard::class, [['phone' => '555']]);
    }

    public function test_calendar_event(): void
    {
        $event = self::make(CalendarEvent::class, [[
            'title' => 'Launch party',
            'start' => new DateTimeImmutable('2026-12-18 18:00', new DateTimeZone('Europe/Paris')),
            'end' => '2026-12-18 23:30 Europe/Paris',
            'location' => 'Paris, France',
            'description' => 'Bring a friend',
        ]]);

        $this->assertSame(implode("\r\n", [
            'BEGIN:VEVENT',
            'SUMMARY:Launch party',
            'DTSTART:20261218T170000Z',
            'DTEND:20261218T223000Z',
            'LOCATION:Paris\, France',
            'DESCRIPTION:Bring a friend',
            'END:VEVENT',
        ]), $event);
    }

    public function test_calendar_events_last_an_hour_or_a_day_by_default(): void
    {
        $this->assertStringContainsString("DTSTART:20261218T090000Z\r\nDTEND:20261218T100000Z", self::make(CalendarEvent::class, ['summary' => 'Standup', 'start' => '2026-12-18 09:00 UTC']));
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261224\r\nDTEND;VALUE=DATE:20261225", self::make(CalendarEvent::class, ['summary' => 'Holiday', 'start' => '2026-12-24', 'allDay' => true]));
    }

    public function test_calendar_events_check_their_dates(): void
    {
        $this->assertThrows(fn () => self::make(CalendarEvent::class, ['summary' => 'No start']), InvalidArgumentException::class);
        $this->assertThrows(fn () => self::make(CalendarEvent::class, ['summary' => 'Backwards', 'start' => '2026-12-18 10:00', 'end' => '2026-12-18 09:00']), InvalidArgumentException::class);
    }

    public function test_sepa_transfer_follows_the_epc_example(): void
    {
        // The European Payments Council's own example (EPC069-12).
        $this->assertSame(
            "BCD\n002\n1\nSCT\nBPOTBEB1\nRed Cross of Belgium\nBE72000000001616\nEUR1.00\n\n\nUrgency fund",
            self::make(SepaTransfer::class, [['name' => 'Red Cross of Belgium', 'iban' => 'BE72 0000 0000 1616', 'bic' => 'BPOTBEB1', 'amount' => 1, 'text' => 'Urgency fund']]),
        );

        $this->assertSame(
            "BCD\n002\n1\nSCT\n\nAcme GmbH\nDE89370400440532013000\nEUR12.50\nGDDS\nRF18539007547034",
            self::make(SepaTransfer::class, ['name' => 'Acme GmbH', 'iban' => 'de89370400440532013000', 'amount' => '12.5', 'purpose' => 'gdds', 'reference' => 'RF18539007547034']),
        );
    }

    public function test_sepa_transfer_checks_what_a_bank_would_refuse(): void
    {
        $this->assertThrows(fn () => self::make(SepaTransfer::class, ['name' => 'Acme', 'iban' => 'DE89370400440532013001']), InvalidArgumentException::class, 'IBAN');
        $this->assertThrows(fn () => self::make(SepaTransfer::class, ['iban' => 'DE89370400440532013000']), InvalidArgumentException::class);
        $this->assertThrows(fn () => self::make(SepaTransfer::class, ['name' => 'Acme', 'iban' => 'DE89370400440532013000', 'amount' => 0]), InvalidArgumentException::class);
        $this->assertThrows(fn () => self::make(SepaTransfer::class, ['name' => 'Acme', 'iban' => 'DE89370400440532013000', 'reference' => 'RF18', 'text' => 'Both']), InvalidArgumentException::class);
        $this->assertThrows(fn () => self::make(SepaTransfer::class, ['name' => 'Acme', 'iban' => 'DE89370400440532013000', 'bic' => 'NOPE']), InvalidArgumentException::class, 'BIC');
    }

    public function test_sepa_transfers_use_error_correction_m(): void
    {
        $transfer = new SepaTransfer;

        $this->assertSame('M', $transfer->preferredErrorCorrection());
    }

    public function test_one_time_password(): void
    {
        $this->assertSame(
            'otpauth://totp/ACME%20Co:john.doe@email.com?secret=HXDMVJECJJWSRB3HWIZR4IFUGFTMXBOZ&issuer=ACME%20Co&algorithm=SHA1&digits=6&period=30',
            self::make(OneTimePassword::class, [['secret' => 'HXDMVJECJJWSRB3HWIZR4IFUGFTMXBOZ', 'issuer' => 'ACME Co', 'account' => 'john.doe@email.com', 'algorithm' => 'sha1', 'digits' => 6, 'period' => 30]]),
        );

        $this->assertSame(
            'otpauth://hotp/jane?secret=JBSWY3DPEHPK3PXP&counter=0',
            self::make(OneTimePassword::class, ['secret' => 'jbsw y3dp ehpk 3pxp', 'account' => 'jane', 'type' => 'hotp', 'counter' => 0]),
        );
    }

    public function test_one_time_password_checks_its_secret(): void
    {
        $this->assertThrows(fn () => self::make(OneTimePassword::class, ['secret' => 'not base32!']), InvalidArgumentException::class);
        $this->assertThrows(fn () => self::make(OneTimePassword::class, ['secret' => 'JBSWY3DP', 'type' => 'hotp']), InvalidArgumentException::class);
    }

    /**
     * @return array<string, array{string, list<mixed>, string}>
     */
    public static function scans(): array
    {
        return [
            'wifi' => ['wiFi', [['ssid' => 'Café; Guest', 'encryption' => 'WPA', 'password' => 'secret']], 'WIFI:T:WPA;S:Café\; Guest;P:secret;;'],
            'vcard' => ['vCard', [['name' => 'Zoë Ångström', 'email' => 'zoe@example.com']], "BEGIN:VCARD\r\nVERSION:3.0\r\nN:Ångström;Zoë;;;\r\nFN:Zoë Ångström\r\nEMAIL:zoe@example.com\r\nEND:VCARD"],
            'sepa' => ['sepa', [['name' => 'Bäckerei Müller', 'iban' => 'DE89370400440532013000', 'amount' => 4.2]], "BCD\n002\n1\nSCT\n\nBäckerei Müller\nDE89370400440532013000\nEUR4.20"],
            'otp' => ['otp', [['secret' => 'JBSWY3DPEHPK3PXP', 'issuer' => 'Ruvelo', 'account' => 'jane@example.com']], 'otpauth://totp/Ruvelo:jane@example.com?secret=JBSWY3DPEHPK3PXP&issuer=Ruvelo'],
        ];
    }

    /**
     * @param  list<mixed>  $arguments
     */
    #[DataProvider('scans')]
    public function test_data_type_codes_scan_back_to_their_text(string $method, array $arguments, string $expected): void
    {
        $png = (string) (new Generator)->format('png')->imageBackend('gd')->size(400)->margin(4)->{$method}(...$arguments);

        $this->assertSame($expected, self::decode($png));
    }
}
