<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

/**
 * QrCode::wiFi(['ssid' => 'Network', 'encryption' => 'WPA', 'password' =>
 * 'secret', 'hidden' => false]): joins a WiFi network.
 *
 * Written as the WIFI: format asks, which simple-qrcode didn't quite: names
 * and passwords with ; , : \ or " are escaped, a hidden network says
 * H:true, and the code ends with ;;.
 */
class WiFi implements DataTypeInterface
{
    protected string $prefix = 'WIFI:';

    protected string $separator = ';';

    protected ?string $encryption = null;

    protected ?string $ssid = null;

    protected ?string $password = null;

    protected bool $hidden = false;

    public function create(array $arguments): void
    {
        $network = isset($arguments[0]) && is_array($arguments[0]) ? $arguments[0] : $arguments;

        if (isset($network['encryption'])) {
            $this->encryption = (string) $network['encryption'];
        }

        if (isset($network['ssid'])) {
            $this->ssid = (string) $network['ssid'];
        }

        if (isset($network['password'])) {
            $this->password = (string) $network['password'];
        }

        if (isset($network['hidden'])) {
            $this->hidden = filter_var($network['hidden'], FILTER_VALIDATE_BOOLEAN);
        }
    }

    public function __toString(): string
    {
        $wifi = $this->prefix;

        foreach (['T' => $this->encryption, 'S' => $this->ssid, 'P' => $this->password] as $field => $value) {
            if ($value !== null) {
                $wifi .= $field.':'.self::escape($value).$this->separator;
            }
        }

        if ($this->hidden) {
            $wifi .= 'H:true'.$this->separator;
        }

        return $wifi.$this->separator;
    }

    protected static function escape(string $value): string
    {
        return addcslashes($value, '\;,:"');
    }
}
