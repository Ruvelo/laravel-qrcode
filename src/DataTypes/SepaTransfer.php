<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use InvalidArgumentException;

/**
 * QrCode::sepa([...]): a SEPA credit transfer (the European Payments
 * Council's EPC QR code, also called GiroCode), which banking apps fill a
 * transfer from.
 *
 * Options: name and iban (required), bic, amount in euros, purpose (a
 * four-letter code), and either reference (a structured creditor
 * reference, such as RF18539007547034) or text (a free-form message), and
 * information (a note for the payer).
 */
class SepaTransfer implements DataTypeInterface, PrefersSettings
{
    use TakesOptions;

    /** @var list<string> */
    protected array $lines = [];

    public function create(array $arguments): void
    {
        $options = self::options($arguments);
        $name = self::text($options, 'name', 'beneficiary');
        $iban = strtoupper(str_replace(' ', '', self::text($options, 'iban') ?? ''));
        $bic = strtoupper(str_replace(' ', '', self::text($options, 'bic') ?? ''));
        $reference = self::text($options, 'reference');
        $text = self::text($options, 'text', 'remittance');

        if ($name === null) {
            throw new InvalidArgumentException('A SEPA transfer needs the name of who is paid.');
        }

        if (! self::validIban($iban)) {
            throw new InvalidArgumentException("{$iban} isn't a valid IBAN.");
        }

        if ($bic !== '' && ! preg_match('/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/', $bic)) {
            throw new InvalidArgumentException("{$bic} isn't a valid BIC.");
        }

        if ($reference !== null && $text !== null) {
            throw new InvalidArgumentException('A SEPA transfer takes a structured reference or a text, not both.');
        }

        $this->lines = [
            'BCD',
            '002',
            '1', // UTF-8
            'SCT',
            $bic,
            self::limit($name, 70, 'name'),
            $iban,
            self::amount($options['amount'] ?? null),
            strtoupper(self::limit(self::text($options, 'purpose') ?? '', 4, 'purpose')),
            self::limit($reference ?? '', 35, 'reference'),
            self::limit($text ?? '', 140, 'text'),
            self::limit(self::text($options, 'information') ?? '', 70, 'information'),
        ];

        // Empty fields at the end can be left out.
        while (end($this->lines) === '') {
            array_pop($this->lines);
        }
    }

    public function __toString(): string
    {
        return implode("\n", $this->lines);
    }

    public function preferredEncoding(): ?string
    {
        return self::utf8When((string) $this);
    }

    /** The EPC's guidelines ask for M. */
    public function preferredErrorCorrection(): ?string
    {
        return 'M';
    }

    protected static function amount(mixed $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        if (! is_numeric($amount)) {
            throw new InvalidArgumentException('The amount has to be a number of euros.');
        }

        $amount = round((float) $amount, 2);

        if ($amount < 0.01 || $amount > 999999999.99) {
            throw new InvalidArgumentException('The amount has to be from 0.01 to 999999999.99 euros.');
        }

        return 'EUR'.number_format($amount, 2, '.', '');
    }

    protected static function limit(string $value, int $length, string $key): string
    {
        if (mb_strlen($value) > $length) {
            throw new InvalidArgumentException("The {$key} can hold {$length} characters at most.");
        }

        return $value;
    }

    protected static function validIban(string $iban): bool
    {
        if (! preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }

        // ISO 13616: the country and check digits moved to the end, letters as 10-35, mod 97 is 1.
        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $character) {
            $digits .= ctype_alpha($character) ? (string) (ord($character) - 55) : $character;
        }

        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }
}
