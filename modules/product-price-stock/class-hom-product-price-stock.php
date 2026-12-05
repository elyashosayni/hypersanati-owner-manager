<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock {

    public const PRICE_OPERATIONS = [
        'percent_increase',
        'percent_decrease',
        'amount_increase',
        'amount_decrease',
        'set_price',
        'usd_adjustment',
    ];

    public static function validate_price_operation(
        string $operation,
        $value,
        int $product_count
    ): void {

        if (!in_array($operation, self::PRICE_OPERATIONS, true)) {
            throw new InvalidArgumentException('نوع عملیات معتبر نیست.');
        }

        if ($product_count < 1) {
            throw new InvalidArgumentException('هیچ محصولی انتخاب نشده است.');
        }

        if ($operation === 'set_price' && $product_count !== 1) {
            throw new InvalidArgumentException(
                'تعیین قیمت ثابت فقط برای یک محصول مجاز است.'
            );
        }

        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            throw new InvalidArgumentException('مقدار واردشده باید مثبت و معتبر باشد.');
        }

        if ($operation === 'percent_decrease' && (float) $value >= 100) {
            throw new InvalidArgumentException(
                'درصد کاهش قیمت باید کمتر از ۱۰۰ باشد.'
            );
        }
    }

    public static function calculate_price(
        $current_price,
        string $operation,
        $value
    ): string {

        $details = self::calculate_price_details(
            $current_price,
            $operation,
            $value
        );

        return $details['final_price'];
    }

    public static function calculate_usd_adjustment(
        $base_price,
        $base_rate,
        $new_rate
    ): array {

        $base_rate = HOM_Exchange_Rate::validate_rate($base_rate);
        $new_rate = HOM_Exchange_Rate::validate_rate($new_rate);

        $ratio = HOM_Exchange_Rate::calculate_ratio(
            $base_rate,
            $new_rate
        );

        $details = self::calculate_price_details(
            $base_price,
            'usd_adjustment',
            $ratio
        );

        $details['base_usd_rate'] = $base_rate;
        $details['new_usd_rate'] = $new_rate;
        $details['usd_ratio'] = $ratio;
        $details['usd_change_percent'] = ($ratio - 1) * 100;

        return $details;
    }

    public static function preview_usd_adjustment(
        $product,
        $new_rate,
        $expected_old_rate
    ): array {

        if (!HOM_Product_Price_Stock_Query::is_eligible($product)) {
            throw new InvalidArgumentException(
                'این محصول مجاز به تغییر قیمت نیست.'
            );
        }

        $old_rate = HOM_Exchange_Rate::get_current_rate();

        if ($old_rate === null) {
            throw new InvalidArgumentException(
                'ابتدا نرخ فعلی دلار را ثبت کنید.'
            );
        }

        $expected_old_rate = HOM_Exchange_Rate::validate_rate(
            $expected_old_rate
        );

        if ($old_rate !== $expected_old_rate) {
            throw new RuntimeException(
                'نرخ دلار تغییر کرده است. اطلاعات را تازه‌سازی کنید.'
            );
        }

        $new_rate = HOM_Exchange_Rate::validate_rate($new_rate);

        if ($old_rate === $new_rate) {
            throw new InvalidArgumentException(
                'نرخ جدید دلار با نرخ قبلی یکسان است.'
            );
        }

        if (
            $product->get_sale_price() !== ''
            || $product->get_date_on_sale_from()
            || $product->get_date_on_sale_to()
        ) {
            throw new InvalidArgumentException(
                'محصول دارای قیمت حراج است و نیازمند بررسی جداگانه است.'
            );
        }

        $current_price = $product->get_price('edit');

        $details = self::calculate_usd_adjustment(
            $current_price,
            $old_rate,
            $new_rate
        );

        $exchange = HOM_Exchange_Rate::get_adjustment_details(
            $old_rate,
            $new_rate
        );

        $details['product_id'] = $product->get_id();
        $details['old_usd_rate'] = $old_rate;
        $details['new_usd_rate'] = $new_rate;
        $details['usd_direction'] = $exchange['direction'];
        $details['usd_operation'] = $exchange['operation'];
        $details['usd_percent'] = $exchange['signed_percent'];

        return $details;
    }

    public static function build_bulk_preview(
        string $scope,
        array $selected_ids,
        string $search,
        int $brand_id,
        int $page,
        string $operation,
        $value,
        $usd_rate,
        $expected_old_rate
    ): array {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        $usd_rate = HOM_Exchange_Rate::validate_rate($usd_rate);

        $ids = HOM_Product_Price_Stock_Query::resolve_selection(
            $scope,
            $selected_ids,
            $search,
            $brand_id,
            $page
        );

        $count = count($ids);

        if (
            $operation === 'set_price'
            && ($scope !== 'manual' || $count !== 1)
        ) {
            throw new InvalidArgumentException(
                'قیمت ثابت فقط برای یک محصول با انتخاب دستی مجاز است.'
            );
        }

        if ($operation !== 'usd_adjustment') {
            self::validate_price_operation(
                $operation,
                $value,
                $count
            );
        }

        $items = [];
        $errors = [];

        $summary = [
            'total' => $count,
            'increase' => 0,
            'decrease' => 0,
            'unchanged' => 0,
            'invalid' => 0,
        ];

        foreach ($ids as $id) {

            $product = wc_get_product($id);

            try {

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

                if ($operation === 'usd_adjustment') {

                    $details = self::preview_usd_adjustment(
                        $product,
                        $usd_rate,
                        $expected_old_rate
                    );

                } else {

                    $details = self::calculate_price_details(
                        $product->get_price('edit'),
                        $operation,
                        $value
                    );
                }

                $details['product_id'] = $id;
                $details['product_name'] = $product->get_name();
                $details['sku'] = $product->get_sku();
                $details['regular_price'] = $product->get_regular_price('edit');
                $details['sale_price'] = $product->get_sale_price('edit');
                $details['usd_rate'] = $usd_rate;

                $items[] = $details;

                switch ($details['change_direction']) {
                    case 'up':
                        $summary['increase']++;
                        break;

                    case 'down':
                        $summary['decrease']++;
                        break;

                    default:
                        $summary['unchanged']++;
                }

            } catch (InvalidArgumentException $e) {

                $summary['invalid']++;

                $errors[] = [
                    'product_id' => $id,
                    'message' => $e->getMessage(),
                ];
            }
        }

        return [
            'scope' => $scope,
            'operation' => $operation,
            'usd_rate' => $usd_rate,
            'summary' => $summary,
            'items' => $items,
            'errors' => $errors,
            'can_execute' => empty($errors)
                && ($summary['increase'] + $summary['decrease']) > 0,
        ];
    }

    public static function get_rounding_unit(): int {

        $currency = get_woocommerce_currency();

        if ($currency === 'IRR') {
            return 10000;
        }

        if ($currency === 'IRT') {
            return 1000;
        }

        return 0;
    }

    public static function calculate_price_details(
        $current_price,
        string $operation,
        $value
    ): array {

        self::validate_price_operation($operation, $value, 1);

        if (!is_numeric($current_price)
            || !is_finite((float) $current_price)
            || (float) $current_price <= 0) {
            throw new InvalidArgumentException('قیمت فعلی محصول معتبر نیست.');
        }

        $current = (float) $current_price;
        $amount = (float) $value;

        switch ($operation) {
            case 'percent_increase':
                $new_price = $current * (1 + $amount / 100);
                break;

            case 'percent_decrease':
                $new_price = $current * (1 - $amount / 100);
                break;

            case 'amount_increase':
                $new_price = $current + $amount;
                break;

            case 'amount_decrease':
                $new_price = $current - $amount;
                break;

            case 'usd_adjustment':
                $new_price = $current * $amount;
                break;

            case 'set_price':
                $new_price = $amount;
                break;
        }

        if (!is_finite($new_price)) {
            throw new InvalidArgumentException('قیمت محاسبه‌شده معتبر نیست.');
        }

        $decimals = wc_get_price_decimals();
        $new_price = round($new_price, $decimals);

        if ($new_price <= 0) {
            throw new InvalidArgumentException(
                'قیمت نهایی محصول باید بیشتر از صفر باشد.'
            );
        }

        $raw_price = $new_price;

        $rounding_unit = $operation === 'set_price'
            ? 0
            : self::get_rounding_unit();

        if ($rounding_unit > 0) {
            $new_price = round(
                $raw_price / $rounding_unit,
                0,
                PHP_ROUND_HALF_UP
            ) * $rounding_unit;
        }

        if (!is_finite($new_price)
            || $new_price <= 0
            || $new_price > 999999999999999) {
            throw new InvalidArgumentException(
                'قیمت نهایی محصول خارج از محدوده معتبر است.'
            );
        }

        $rounding_difference = round(
            $new_price - $raw_price,
            $decimals
        );

        $actual_difference = $new_price - $current;

        $actual_percent = round(
            ($actual_difference / $current) * 100,
            2
        );

        return [
            'current_price' => wc_format_decimal($current, $decimals),
            'raw_price' => wc_format_decimal($raw_price, $decimals),
            'final_price' => wc_format_decimal($new_price, $decimals),

            'rounding_unit' => $rounding_unit,

            'rounding_difference' => wc_format_decimal(
                $rounding_difference,
                $decimals
            ),

            'rounding_direction' => $rounding_difference > 0
                ? 'up'
                : ($rounding_difference < 0 ? 'down' : 'none'),

            'actual_difference' => wc_format_decimal(
                $actual_difference,
                $decimals
            ),

            'actual_percent' => $actual_percent,

            'change_direction' => $actual_difference > 0
                ? 'up'
                : ($actual_difference < 0 ? 'down' : 'none'),

            'currency' => get_woocommerce_currency(),
        ];
    }
}
