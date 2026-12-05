<?php

defined('ABSPATH') || exit;

final class HOM_Exchange_Rate {

    public const RATE_OPTION = 'hom_current_usd_rate';
    public const PRODUCT_BASE_RATE = '_hom_usd_base_rate';
    public const PRODUCT_BASE_PRICE = '_hom_usd_base_price';

    public const PRODUCT_LAST_PRICE = '_hom_usd_last_applied_price';
    public const PRODUCT_BASE_CURRENCY = '_hom_usd_base_currency';


    public static function validate_rate($rate): int {

        if (!is_string($rate) && !is_int($rate)) {
            throw new InvalidArgumentException(
                'نرخ دلار معتبر نیست.'
            );
        }

        $rate = trim(strtr((string) $rate, [
            '۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4',
            '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9',
            '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4',
            '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9',
        ]));

        if (!preg_match('/^[1-9][0-9]{0,8}$/D', $rate)) {
            throw new InvalidArgumentException(
                'نرخ دلار باید عدد صحیح و مثبت به تومان باشد.'
            );
        }

        return (int) $rate;
    }

    public const STATE_OPTION = 'hom_usd_rate_state';

    public static function get_state(): array {

        $state = get_option(self::STATE_OPTION, []);

        return is_array($state) ? $state : [];
    }

    public static function get_history(): array {

        $state = self::get_state();

        return isset($state['history']) && is_array($state['history'])
            ? $state['history']
            : [];
    }

    public static function save_rate($rate): array {

        return HOM_Price_Stock_Lock::run(
            function () use ($rate) {

                global $wpdb;

                $table = HOM_Price_Stock_Schema::jobs_table();

                $active = $wpdb->get_var(
                    "SELECT id FROM `{$table}`
                    WHERE status IN ('queued', 'running')
                    LIMIT 1"
                );

                if ($wpdb->last_error) {
                    throw new RuntimeException(
                        'بررسی وضعیت عملیات امکان‌پذیر نیست.'
                    );
                }

                if ($active !== null) {
                    throw new RuntimeException(
                        'تا پایان عملیات تغییر قیمت، امکان تغییر نرخ دلار وجود ندارد.'
                    );
                }

                return self::persist_rate($rate);
            }
        );
    }

    private static function persist_rate(
        $rate,
        string $operation = 'rate_only',
        ?string $job_uuid = null
    ): array {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        $rate = self::validate_rate($rate);
        $old_rate = self::get_current_rate();

        if ($old_rate === $rate) {
            return [
                'changed' => false,
                'current_rate' => $rate,
            ];
        }

        $user = wp_get_current_user();
        $history = self::get_history();

        $entry = [
            'id' => wp_generate_uuid4(),
            'old_rate' => $old_rate,
            'new_rate' => $rate,
            'currency' => 'IRT',
            'operation' => $operation,
            'job_uuid' => $job_uuid,
            'created_at' => current_time('mysql', true),
            'user_id' => (int) $user->ID,
            'user_name' => $user->display_name,
        ];

        $history[] = $entry;

        $state = [
            'current_rate' => $rate,
            'updated_at' => $entry['created_at'],
            'updated_by' => $entry['user_id'],
            'history' => $history,
        ];

        if (!update_option(self::STATE_OPTION, $state, false)) {
            throw new RuntimeException('ذخیره نرخ دلار انجام نشد.');
        }

        return [
            'changed' => true,
            'current_rate' => $rate,
            'previous_rate' => $old_rate,
            'entry' => $entry,
        ];
    }


    public static function finalize_adjustment(string $uuid): array {

        global $wpdb;

        $progress = HOM_Price_Stock_Jobs::get_progress($uuid);

        if (
            $progress['status'] !== 'running'
            || $progress['remaining_count'] !== 0
            || $progress['failed_count'] !== 0
            || $progress['processing_count'] !== 0
        ) {
            throw new RuntimeException(
                'عملیات دلاری هنوز قابل نهایی‌سازی نیست.'
            );
        }

        $table = HOM_Price_Stock_Schema::jobs_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE job_uuid = %s",
                $uuid
            ),
            ARRAY_A
        );

        if (!$job || $job['operation'] !== 'usd_adjustment') {
            throw new RuntimeException(
                'عملیات تعدیل دلاری معتبر نیست.'
            );
        }

        $old = self::validate_rate($job['old_usd_rate']);
        $new = self::validate_rate($job['new_usd_rate']);

        $current = self::get_current_rate();

        foreach (self::get_history() as $entry) {

            if (($entry['job_uuid'] ?? null) === $uuid) {

                if (
                    $current !== $new
                    || (int) $entry['new_rate'] !== $new
                    || (int) $entry['old_rate'] !== $old
                ) {
                    throw new RuntimeException(
                        'مغایرت در تاریخچه نرخ دلار.'
                    );
                }

                return [
                    'changed' => false,
                    'current_rate' => $current,
                ];
            }
        }

        if ($current !== $old || $old === $new) {
            throw new RuntimeException(
                'نرخ مرجع دلار با اطلاعات عملیات مطابقت ندارد.'
            );
        }

        return self::persist_rate(
            $new,
            'usd_adjustment',
            $uuid
        );
    }

    public static function get_current_rate(): ?int {

        $state = self::get_state();
        $rate = $state['current_rate'] ?? null;

        try {
            return self::validate_rate($rate);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }

    public static function get_product_base_rate(
        int $product_id
    ): ?int {

        $rate = get_post_meta(
            $product_id,
            self::PRODUCT_BASE_RATE,
            true
        );

        try {
            return self::validate_rate($rate);
        } catch (InvalidArgumentException $e) {
            return null;
        }
    }

    public static function get_product_base(int $product_id): ?array {

        $rate = self::get_product_base_rate($product_id);

        $price = get_post_meta(
            $product_id,
            self::PRODUCT_BASE_PRICE,
            true
        );

        $last_price = get_post_meta(
            $product_id,
            self::PRODUCT_LAST_PRICE,
            true
        );

        $currency = get_post_meta(
            $product_id,
            self::PRODUCT_BASE_CURRENCY,
            true
        );

        if (
            $rate === null
            || !is_numeric($price)
            || !is_finite((float) $price)
            || (float) $price <= 0
            || !is_numeric($last_price)
            || !is_finite((float) $last_price)
            || (float) $last_price <= 0
            || $currency !== get_woocommerce_currency()
        ) {
            return null;
        }

        return [
            'rate' => $rate,
            'price' => (string) $price,
            'last_price' => (string) $last_price,
            'currency' => $currency,
        ];
    }

    public static function get_product_base_status($product): string {

        if (!HOM_Product_Price_Stock_Query::is_eligible($product)) {
            return 'ineligible';
        }

        $base = self::get_product_base($product->get_id());

        if ($base === null) {
            return 'unregistered';
        }

        $decimals = wc_get_price_decimals();

        $current = wc_format_decimal(
            $product->get_price(),
            $decimals
        );

        $last = wc_format_decimal(
            $base['last_price'],
            $decimals
        );

        if ($current !== $last) {
            return 'conflict';
        }

        return 'ready';
    }

    public static function get_adjustment_details(
        $base_rate,
        $new_rate
    ): array {

        $base = self::validate_rate($base_rate);
        $new = self::validate_rate($new_rate);

        $ratio = self::calculate_ratio($base, $new);
        $percent = ($ratio - 1) * 100;

        $direction = $new > $base
            ? 'up'
            : ($new < $base ? 'down' : 'none');

        return [
            'base_rate' => $base,
            'new_rate' => $new,
            'ratio' => $ratio,
            'rate_difference' => $new - $base,
            'signed_percent' => $percent,
            'absolute_percent' => abs($percent),
            'direction' => $direction,
            'operation' => $direction === 'up'
                ? 'percent_increase'
                : ($direction === 'down'
                    ? 'percent_decrease'
                    : 'none'),
        ];
    }

    public static function calculate_ratio(
        $old_rate,
        $new_rate
    ): float {

        $old = self::validate_rate($old_rate);
        $new = self::validate_rate($new_rate);

        return $new / $old;
    }

    public static function calculate_change_percent(
        $old_rate,
        $new_rate
    ): float {

        return (
            self::calculate_ratio($old_rate, $new_rate) - 1
        ) * 100;
    }
}
