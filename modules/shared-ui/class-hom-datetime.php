<?php

defined('ABSPATH') || exit;

final class HOM_Datetime {

    public static function persian_digits(string $value): string {

        return strtr($value, [
            '0' => '۰',
            '1' => '۱',
            '2' => '۲',
            '3' => '۳',
            '4' => '۴',
            '5' => '۵',
            '6' => '۶',
            '7' => '۷',
            '8' => '۸',
            '9' => '۹',
        ]);
    }

    public static function format_utc(string $value): array {

        $utc = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            new DateTimeZone('UTC')
        );

        if (!$utc || $utc->format('Y-m-d H:i:s') !== $value) {
            throw new InvalidArgumentException(
                'تاریخ ثبت‌شده معتبر نیست.'
            );
        }

        $timezone = wp_timezone();

        $local = $utc->setTimezone($timezone);

        $weekdays = [
            0 => 'یکشنبه',
            1 => 'دوشنبه',
            2 => 'سه‌شنبه',
            3 => 'چهارشنبه',
            4 => 'پنجشنبه',
            5 => 'جمعه',
            6 => 'شنبه',
        ];

        $jalali = null;
        $jalali_long = null;

        if (class_exists('IntlDateFormatter')) {

            try {

                $formatter = new IntlDateFormatter(
                    'fa_IR@calendar=persian',
                    IntlDateFormatter::NONE,
                    IntlDateFormatter::NONE,
                    $timezone,
                    IntlDateFormatter::TRADITIONAL,
                    'yyyy/MM/dd'
                );

                $formatted = $formatter->format(
                    $local->getTimestamp()
                );

                if ($formatted !== false) {
                    $jalali = self::persian_digits($formatted);
                }

                $formatter->setPattern('d MMMM yyyy');

                $formatted_long = $formatter->format(
                    $local->getTimestamp()
                );

                if ($formatted_long !== false) {
                    $jalali_long = self::persian_digits(
                        $formatted_long
                    );
                }

            } catch (Throwable $e) {

                $jalali = null;
                $jalali_long = null;
            }
        }

        return [
            'weekday' => $weekdays[(int) $local->format('w')],
            'jalali' => $jalali,
            'jalali_long' => $jalali_long,
            'gregorian' => $local->format('Y/m/d'),
            'time' => self::persian_digits(
                $local->format('H:i:s')
            ),
            'timezone' => $timezone->getName(),
            'utc_offset' => $local->format('P'),
            'utc' => $utc->format('Y-m-d H:i:s'),
            'iso8601' => $local->format(DATE_ATOM),
            'timestamp' => $utc->getTimestamp(),
        ];
    }
}
