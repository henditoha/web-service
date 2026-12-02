<?php

declare(strict_types=1);

final class AppFormatters
{
    public static function indonesianDate(
        string $date,
        bool $includeWeekday = false,
        string $emptyValue = '-'
    ): string {
        if ($date === '' || $date === '0000-00-00') {
            return $emptyValue;
        }

        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return $date;
        }

        $months = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $formatted = date('d', $timestamp) . ' ' . $months[(int)date('n', $timestamp)]
            . ' ' . date('Y', $timestamp);

        if (!$includeWeekday) {
            return $formatted;
        }

        $weekdays = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat',
            'Saturday' => 'Sabtu',
        ];

        return $weekdays[date('l', $timestamp)] . ', ' . $formatted;
    }

    public static function whatsappNumber(string $number): string
    {
        $number = preg_replace('/\D/', '', $number) ?? '';
        if (strpos($number, '0') === 0) {
            return '62' . substr($number, 1);
        }

        return $number;
    }
}
