<?php

declare(strict_types=1);

namespace Ruvelo\QrCode\DataTypes;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * QrCode::event([...]): a calendar event (iCalendar VEVENT), which phones
 * offer to add to the calendar.
 *
 * Options: summary (or title), start, end, location, description and
 * allDay. start and end take dates or date strings; times are written in
 * UTC. An event without an end lasts an hour, or a day when allDay.
 */
class CalendarEvent implements DataTypeInterface, PrefersSettings
{
    use TakesOptions;

    /** @var list<string> */
    protected array $lines = [];

    public function create(array $arguments): void
    {
        $options = self::options($arguments);
        $summary = self::text($options, 'summary', 'title');

        if ($summary === null || ! isset($options['start'])) {
            throw new InvalidArgumentException('An event needs a summary (or title) and a start.');
        }

        $allDay = filter_var($options['allDay'] ?? $options['all_day'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $start = self::date($options['start'], 'start');
        $end = isset($options['end']) ? self::date($options['end'], 'end') : ($allDay ? $start->copy()->addDay() : $start->copy()->addHour());

        if ($end->lessThan($start)) {
            throw new InvalidArgumentException('An event can\'t end before it starts.');
        }

        $this->lines = ['BEGIN:VEVENT', 'SUMMARY:'.self::escape($summary)];

        if ($allDay) {
            $this->lines[] = 'DTSTART;VALUE=DATE:'.$start->format('Ymd');
            // The end of an all-day event is the day after its last.
            $this->lines[] = 'DTEND;VALUE=DATE:'.($end->isSameDay($start) ? $end->copy()->addDay() : $end)->format('Ymd');
        } else {
            $this->lines[] = 'DTSTART:'.$start->copy()->utc()->format('Ymd\THis\Z');
            $this->lines[] = 'DTEND:'.$end->copy()->utc()->format('Ymd\THis\Z');
        }

        foreach (['LOCATION' => 'location', 'DESCRIPTION' => 'description'] as $property => $key) {
            $value = self::text($options, $key);

            if ($value !== null) {
                $this->lines[] = $property.':'.self::escape($value);
            }
        }

        $this->lines[] = 'END:VEVENT';
    }

    public function __toString(): string
    {
        return implode("\r\n", $this->lines);
    }

    public function preferredEncoding(): ?string
    {
        return self::utf8When((string) $this);
    }

    public function preferredErrorCorrection(): ?string
    {
        return null;
    }

    protected static function date(mixed $value, string $key): Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("The {$key} option takes a date, or a date string.");
        }

        return Carbon::parse($value);
    }

    protected static function escape(string $value): string
    {
        return str_replace(['\\', "\r\n", "\n", ',', ';'], ['\\\\', '\\n', '\\n', '\\,', '\;'], $value);
    }
}
