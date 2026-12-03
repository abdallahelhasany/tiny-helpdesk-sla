<?php

namespace App\Support;

final class Duration
{
    /** Compact human form: "2d 3h", "4h 05m", "12m", "45s". */
    public static function short(int|float|null $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        $seconds = (int) round($seconds);
        $sign = $seconds < 0 ? '-' : '';
        $seconds = abs($seconds);

        if ($seconds < 60) {
            return $sign.$seconds.'s';
        }
        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return $sign.$minutes.'m';
        }
        $hours = intdiv($minutes, 60);
        if ($hours < 24) {
            return $sign.$hours.'h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).'m';
        }

        return $sign.intdiv($hours, 24).'d '.($hours % 24).'h';
    }
}
