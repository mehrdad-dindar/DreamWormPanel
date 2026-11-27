<?php

namespace App\Support;

use Carbon\Carbon;
use Morilog\Jalali\Jalalian;
use Throwable;

class JalaliHelper
{
    public const TIMEZONE = 'Asia/Tehran';

    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    public static function today(): Carbon
    {
        return Carbon::today(self::TIMEZONE);
    }

    public static function toJalaliDate(Carbon|string|null $date, string $format = 'Y/m/d'): string
    {
        if (blank($date)) {
            return '-';
        }

        $carbon = $date instanceof Carbon
            ? $date->copy()->timezone(self::TIMEZONE)
            : Carbon::parse($date, self::TIMEZONE)->timezone(self::TIMEZONE);

        return Jalalian::fromCarbon($carbon)->format($format);
    }

    public static function toJalaliDateTime(Carbon|string|null $date, string $format = 'Y/m/d H:i'): string
    {
        return self::toJalaliDate($date, $format);
    }

    public static function toJalaliFullDate(Carbon|string|null $date): string
    {
        return self::toJalaliDate($date, '%A %d %B %Y');
    }

    public static function parseDate(?string $input): ?Carbon
    {
        if (blank($input)) {
            return null;
        }

        $normalized = self::toEnglishDigits(trim($input));
        $normalized = str_replace('-', '/', $normalized);

        if (preg_match('/^(13|14)\d{2}\/\d{1,2}\/\d{1,2}$/', $normalized)) {
            try {
                [$year, $month, $day] = array_map('intval', explode('/', $normalized));

                return Jalalian::fromFormat('Y/n/j', "{$year}/{$month}/{$day}")
                    ->toCarbon()
                    ->timezone(self::TIMEZONE)
                    ->startOfDay();
            } catch (Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($normalized, self::TIMEZONE)
                ->timezone(self::TIMEZONE)
                ->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    public static function formatToman(int $amount): string
    {
        return self::toPersianDigits(number_format($amount)) . ' تومان';
    }

    public static function toPersianDigits(string|int|float $value): string
    {
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

        return str_replace($english, $persian, (string) $value);
    }

    public static function toEnglishDigits(string $value): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $value = str_replace($persian, $english, $value);

        return str_replace($arabic, $english, $value);
    }
}
