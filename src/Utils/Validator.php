<?php

declare(strict_types=1);

namespace App\Utils;

use InvalidArgumentException;

final class Validator
{
    public static function timestamp(string $value, string $field = 'timestamp'): string
    {
        $value = trim($value);
        $pattern = '/^(?:\d{1,2}:)?[0-5]?\d:[0-5]\d(?:\.\d{1,3})?$|^\d+(?:\.\d{1,3})?$/';
        if ($value === '' || !preg_match($pattern, $value)) {
            throw new InvalidArgumentException("Enter a valid {$field}, such as 00:01:12.500 or 72.5.");
        }

        return $value;
    }

    public static function seconds(string|float|int $value, string $field): float
    {
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($number === false || $number <= 0) {
            throw new InvalidArgumentException("{$field} must be a positive number of seconds.");
        }

        return (float) $number;
    }

    public static function timestampToSeconds(string $timestamp): float
    {
        if (is_numeric($timestamp)) {
            return (float) $timestamp;
        }

        $parts = array_reverse(explode(':', $timestamp));
        $seconds = 0.0;
        foreach ($parts as $index => $part) {
            $seconds += (float) $part * (60 ** $index);
        }

        return $seconds;
    }
}
