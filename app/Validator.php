<?php

declare(strict_types=1);

final class Validator
{
    public static function nik(string $value): bool
    {
        return preg_match('/^\d{16}$/', $value) === 1;
    }

    public static function email(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function strongPassword(string $value): bool
    {
        return mb_strlen($value) >= 8
            && strlen($value) <= 128
            && preg_match('/[A-Z]/', $value) === 1
            && preg_match('/[a-z]/', $value) === 1
            && preg_match('/[^A-Za-z0-9]/', $value) === 1;
    }

    public static function whatsapp(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);
        return $digits !== null && strlen($digits) >= 8 && strlen($digits) <= 15;
    }

    public static function requiredText(string $value, int $maxLength = 255): bool
    {
        $value = trim($value);
        return $value !== '' && mb_strlen($value) <= $maxLength;
    }

    public static function date(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function time(string $value): bool
    {
        return preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    public static function productLink(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || $value === '#') {
            return '#';
        }

        if (preg_match('/^#[A-Za-z][A-Za-z0-9_-]*$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^\/(?!\/)[A-Za-z0-9._~!$&\'()*+,;=:@%\/-]*(?:#[A-Za-z0-9_-]+)?$/', $value) === 1) {
            return $value;
        }

        $parts = parse_url($value);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        ) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : null;
    }

    public static function integer(mixed $value, int $minimum = 0): ?int
    {
        $result = filter_var($value, FILTER_VALIDATE_INT);
        return $result !== false && $result >= $minimum ? $result : null;
    }
}
