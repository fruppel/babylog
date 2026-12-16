<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reads a JSON body field by field, refusing with a German message the frontend can show as it is.
 *
 * Absent and null are different on PATCH: `has()` says whether a field was sent at all, so leaving
 * one out keeps it and sending null clears it.
 */
final class Input
{
    /** @param array<string, mixed> $data */
    private function __construct(private readonly array $data)
    {
    }

    public static function of(Request $request): self
    {
        if ($request->getContent() === '') {
            return new self([]);
        }

        try {
            return new self($request->toArray());
        } catch (\Throwable) {
            throw new InvalidInput('Die Anfrage ist kein gültiges JSON.');
        }
    }

    /** @param array<string, mixed> $data */
    public static function ofArray(array $data): self
    {
        return new self($data);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    /** Absent, null or an emptied field: what an optional setting sends to mean "none". */
    public function isEmpty(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        return $value === null || (is_string($value) && trim($value) === '');
    }

    public function string(string $key, string $label, int $maxLength = 255): string
    {
        $value = $this->data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidInput(sprintf('%s fehlt.', $label));
        }
        $value = trim($value);
        if (mb_strlen($value) > $maxLength) {
            throw new InvalidInput(sprintf('%s ist zu lang (höchstens %d Zeichen).', $label, $maxLength));
        }

        return $value;
    }

    /** Empty strings count as null, which is what an emptied text field sends. */
    public function optionalString(string $key, string $label, int $maxLength = 255): ?string
    {
        $value = $this->data[$key] ?? null;
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return $this->string($key, $label, $maxLength);
    }

    public function int(string $key, string $label, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): int
    {
        $value = $this->data[$key] ?? null;
        if (!is_int($value)) {
            throw new InvalidInput(sprintf('%s muss eine ganze Zahl sein.', $label));
        }
        if ($value < $min || $value > $max) {
            throw new InvalidInput(sprintf('%s muss zwischen %d und %d liegen.', $label, $min, $max));
        }

        return $value;
    }

    public function bool(string $key, string $label): bool
    {
        $value = $this->data[$key] ?? null;
        if (!is_bool($value)) {
            throw new InvalidInput(sprintf('%s muss ja oder nein sein.', $label));
        }

        return $value;
    }

    /**
     * An instant with its offset (ISO 8601, as the browser's toISOString() writes it), converted to
     * UTC. Not in the future: nothing here is logged ahead of time, and a wrong date on a phone is
     * the likelier explanation.
     */
    public function dateTime(string $key, string $label, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $dateTime = $this->instant($key, $label);
        if ($dateTime > $now->modify('+1 minute')) {
            throw new InvalidInput(sprintf('%s liegt in der Zukunft.', $label));
        }

        return $dateTime;
    }

    /**
     * Like dateTime(), but any instant: for the bounds of a range to read, which may well end ahead
     * of now.
     */
    public function instant(string $key, string $label): \DateTimeImmutable
    {
        $value = $this->data[$key] ?? null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            throw new InvalidInput(sprintf('%s ist kein gültiger Zeitpunkt.', $label));
        }
        try {
            $dateTime = (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            throw new InvalidInput(sprintf('%s ist kein gültiger Zeitpunkt.', $label));
        }

        // Whole seconds: that is what the column stores, and a fraction would make "not in the
        // future" depend on milliseconds.
        return $dateTime->setTime((int) $dateTime->format('H'), (int) $dateTime->format('i'), (int) $dateTime->format('s'));
    }

    /** A calendar date, YYYY-MM-DD, with no time and no zone. */
    public function date(string $key, string $label): \DateTimeImmutable
    {
        $value = $this->data[$key] ?? null;
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidInput(sprintf('%s ist kein gültiges Datum.', $label));
        }

        return $date;
    }

    /**
     * @template T of string
     *
     * @param list<T> $allowed
     *
     * @return T
     */
    public function oneOf(string $key, string $label, array $allowed): string
    {
        $value = $this->data[$key] ?? null;
        if (!in_array($value, $allowed, true)) {
            throw new InvalidInput(sprintf('%s muss einer von %s sein.', $label, implode(', ', $allowed)));
        }

        return $value;
    }
}
