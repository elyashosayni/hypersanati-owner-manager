<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Restore {

    public const MODE_BEFORE = 'before';
    public const MODE_AFTER = 'after';

    private static function assert_access(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(
                HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES
            )
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }
    }

    public static function validate_mode(string $mode): void {

        if (!in_array(
            $mode,
            [self::MODE_BEFORE, self::MODE_AFTER],
            true
        )) {
            throw new InvalidArgumentException(
                'نوع بازیابی قیمت معتبر نیست.'
            );
        }
    }

    /**
     * Normalize a positive decimal price without rounding
     * or floating-point conversion.
     */
    public static function normalize_exact_price(
        string $price,
        int $decimals
    ): string {

        if ($decimals < 0 || $decimals > 8) {
            throw new InvalidArgumentException(
                'دقت قیمت برای بازیابی معتبر نیست.'
            );
        }

        if (!preg_match(
            '/\A[0-9]+(?:\.[0-9]+)?\z/',
            $price
        )) {
            throw new InvalidArgumentException(
                'ساختار قیمت معتبر نیست.'
            );
        }

        $parts = explode('.', $price, 2);

        $integer = ltrim($parts[0], '0');

        if ($integer === '') {
            $integer = '0';
        }

        $fraction = rtrim($parts[1] ?? '', '0');

        if (strlen($integer) > 15) {
            throw new InvalidArgumentException(
                'قیمت خارج از محدوده مجاز است.'
            );
        }

        if (
            $integer === '999999999999999'
            && $fraction !== ''
        ) {
            throw new InvalidArgumentException(
                'قیمت خارج از محدوده مجاز است.'
            );
        }

        if ($integer === '0' && $fraction === '') {
            throw new InvalidArgumentException(
                'قیمت باید بیشتر از صفر باشد.'
            );
        }

        if (strlen($fraction) > $decimals) {
            throw new InvalidArgumentException(
                'قیمت بدون گرد کردن با دقت فعلی فروشگاه قابل ثبت نیست.'
            );
        }

        if ($decimals === 0) {
            return $integer;
        }

        return $integer . '.' . str_pad(
            $fraction,
            $decimals,
            '0',
            STR_PAD_RIGHT
        );
    }

    /**
     * Compare two normalized positive decimal prices exactly.
     */
    public static function compare_exact_prices(
        string $left,
        string $right,
        int $decimals
    ): int {

        $left = str_replace(
            '.',
            '',
            self::normalize_exact_price($left, $decimals)
        );

        $right = str_replace(
            '.',
            '',
            self::normalize_exact_price($right, $decimals)
        );

        $left = ltrim($left, '0');
        $right = ltrim($right, '0');

        if (strlen($left) !== strlen($right)) {
            return strlen($left) <=> strlen($right);
        }

        return strcmp($left, $right) <=> 0;
    }

    public static function get_source(
        int $job_id,
        string $mode = self::MODE_AFTER
    ): array {

        global $wpdb;

        self::assert_access();
        self::validate_mode($mode);

        if ($job_id < 1) {
            throw new InvalidArgumentException(
                'شناسه سابقه معتبر نیست.'
            );
        }

        $jobs = HOM_Price_Stock_Schema::jobs_table();
        $items = HOM_Price_Stock_Schema::items_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$jobs}` WHERE id = %d",
                $job_id
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت اطلاعات سابقه ناموفق بود.'
            );
        }

        if (!$job) {
            throw new RuntimeException(
                'سابقه موردنظر یافت نشد.'
            );
        }

        if (!in_array(
            $job['status'],
            ['completed', 'partial'],
            true
        )) {
            throw new RuntimeException(
                'این سابقه قابل بازیابی نیست.'
            );
        }

        if (
            $job['currency'] !== get_woocommerce_currency()
            || (int) $job['price_decimals']
                !== wc_get_price_decimals()
        ) {
            throw new RuntimeException(
                'واحد پول یا دقت قیمت با سابقه مطابقت ندارد.'
            );
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$items}`
                WHERE job_id = %d
                AND status = 'success'
                ORDER BY id ASC",
                $job_id
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت سوابق محصولات ناموفق بود.'
            );
        }

        if (empty($rows)) {
            throw new RuntimeException(
                'هیچ محصول موفقی برای بازیابی وجود ندارد.'
            );
        }

        $result = [];

        foreach ($rows as $row) {

            $target = $mode === self::MODE_BEFORE
                ? $row['old_price']
                : $row['new_price'];

            $result[] = [
                'source_item_id' => (int) $row['id'],
                'product_id' => (int) $row['product_id'],
                'product_name' => $row['product_name'],
                'sku' => $row['sku'],
                'historical_old_price' => $row['old_price'],
                'historical_new_price' => $row['new_price'],
                'restore_target_price' => (string) $target,
            ];
        }

        return [
            'parent_job_id' => (int) $job['id'],
            'restore_mode' => $mode,
            'source_operation' => $job['operation'],
            'source_finished_at' => $job['finished_at'],
            'currency' => $job['currency'],
            'price_decimals' => (int) $job['price_decimals'],
            'total_count' => count($result),
            'items' => $result,
        ];
    }

    public static function build_preview(
        int $job_id,
        string $mode = self::MODE_AFTER
    ): array {

        $source = self::get_source($job_id, $mode);
        $decimals = $source['price_decimals'];

        $items = [];
        $errors = [];

        $summary = [
            'total' => $source['total_count'],
            'increase' => 0,
            'decrease' => 0,
            'unchanged' => 0,
            'invalid' => 0,
        ];

        foreach ($source['items'] as $row) {

            try {

                $product = wc_get_product($row['product_id']);

                if (!HOM_Product_Price_Stock_Query::is_eligible($product)) {
                    throw new InvalidArgumentException(
                        'محصول مجاز به تغییر قیمت نیست.'
                    );
                }

                if (
                    $product->get_sale_price('edit') !== ''
                    || $product->get_date_on_sale_from('edit')
                    || $product->get_date_on_sale_to('edit')
                ) {
                    throw new InvalidArgumentException(
                        'محصول دارای قیمت حراج است.'
                    );
                }

                $current = $product->get_price('edit');
                $target = $row['restore_target_price'];

                $current = self::normalize_exact_price(
                    (string) $current,
                    $decimals
                );

                $target = self::normalize_exact_price(
                    (string) $target,
                    $decimals
                );

                $comparison = self::compare_exact_prices(
                    $target,
                    $current,
                    $decimals
                );

                // Floating-point arithmetic is used only
                // for informational difference and percentage.
                $difference = (float) $target - (float) $current;

                $direction = $comparison > 0
                    ? 'up'
                    : ($comparison < 0 ? 'down' : 'none');

                $key = $direction === 'up'
                    ? 'increase'
                    : ($direction === 'down' ? 'decrease' : 'unchanged');

                $summary[$key]++;

                $items[] = [
                    'source_item_id' => $row['source_item_id'],
                    'product_id' => $product->get_id(),
                    'product_name' => $product->get_name(),
                    'sku' => $product->get_sku(),
                    'current_price' => $current,
                    'regular_price' => $product->get_regular_price('edit'),
                    'sale_price' => $product->get_sale_price('edit'),
                    'historical_old_price' => $row['historical_old_price'],
                    'historical_new_price' => $row['historical_new_price'],
                    'restore_target_price' => $target,
                    'final_price' => $target,
                    'raw_price' => $target,
                    'rounding_unit' => 0,
                    'rounding_difference' => '0',
                    'rounding_direction' => 'none',
                    'actual_difference' => wc_format_decimal(
                        $difference, $decimals
                    ),
                    'actual_percent' => round(
                        ($difference / (float) $current) * 100, 2
                    ),
                    'change_direction' => $direction,
                    'currency' => $source['currency'],
                ];

            } catch (InvalidArgumentException $e) {

                $summary['invalid']++;

                $errors[] = [
                    'product_id' => $row['product_id'],
                    'product_name' => $row['product_name'],
                    'message' => $e->getMessage(),
                ];
            }
        }

        return [
            'scope' => 'history',
            'operation' => 'rollback',
            'parent_job_id' => $source['parent_job_id'],
            'restore_mode' => $mode,
            'source_operation' => $source['source_operation'],
            'source_finished_at' => $source['source_finished_at'],
            'currency' => $source['currency'],
            'price_decimals' => $decimals,
            'usd_rate' => HOM_Exchange_Rate::get_current_rate(),
            'summary' => $summary,
            'items' => $items,
            'errors' => $errors,
            'can_execute' => empty($errors)
                && ($summary['increase'] + $summary['decrease']) > 0,
        ];
    }
}
