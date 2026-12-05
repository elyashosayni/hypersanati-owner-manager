<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Executor {

    public static function apply_item(
        array $item,
        int $decimals,
        bool $is_restore = false
    ): array {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        $product_id = (int) $item['product_id'];

        $product = wc_get_product($product_id);

        if (!HOM_Product_Price_Stock_Query::is_eligible($product)) {
            if ($is_restore) {
                return [
                    'product_id' => $product_id,
                    'status' => 'failed',
                    'error_message' => 'محصول دیگر شرایط فروش آنلاین را ندارد.',
                ];
            }

            throw new RuntimeException(
                'محصول دیگر شرایط فروش آنلاین را ندارد.'
            );
        }

        if (
            $item['status'] !== 'pending'
            || $product->get_sale_price('edit') !== ''
            || $product->get_date_on_sale_from('edit')
            || $product->get_date_on_sale_to('edit')
        ) {
            if ($is_restore) {
                return [
                    'product_id' => $product_id,
                    'status' => 'failed',
                    'error_message' => 'وضعیت محصول برای تغییر قیمت معتبر نیست.',
                ];
            }

            throw new RuntimeException(
                'وضعیت محصول برای تغییر قیمت معتبر نیست.'
            );
        }

        if ($is_restore) {

            try {

                $current = HOM_Price_Stock_Restore::normalize_exact_price(
                    (string) $product->get_price('edit'),
                    $decimals
                );

                $expected = HOM_Price_Stock_Restore::normalize_exact_price(
                    (string) $item['old_price'],
                    $decimals
                );

                $target = HOM_Price_Stock_Restore::normalize_exact_price(
                    (string) $item['new_price'],
                    $decimals
                );

                $historical_target =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) ($item['restore_target_price'] ?? ''),
                        $decimals
                    );

                if ($target !== $historical_target) {
                    throw new InvalidArgumentException(
                        'قیمت هدف با قیمت تاریخی مطابقت ندارد.'
                    );
                }

            } catch (InvalidArgumentException $e) {

                return [
                    'product_id' => $product_id,
                    'status' => 'failed',
                    'error_message' => $e->getMessage(),
                ];
            }

        } else {

            $current = wc_format_decimal(
                $product->get_price('edit'),
                $decimals
            );

            $expected = wc_format_decimal(
                $item['old_price'],
                $decimals
            );

            $target = wc_format_decimal(
                $item['new_price'],
                $decimals
            );
        }

        if (
            $current !== $expected
            || (string) $product->get_regular_price('edit')
                !== (string) $item['old_regular_price']
        ) {
            if ($is_restore) {
                return [
                    'product_id' => $product_id,
                    'status' => 'failed',
                    'error_message' => 'قیمت محصول پس از پیش‌نمایش تغییر کرده است.',
                    'conflict_price' => $current,
                    'conflict_reason' => 'price_changed_after_preview',
                ];
            }

            throw new RuntimeException(
                'قیمت محصول پس از پیش‌نمایش تغییر کرده است.'
            );
        }

        if (
            !is_numeric($target)
            || !is_finite((float) $target)
            || (float) $target <= 0
        ) {
            if ($is_restore) {
                return [
                    'product_id' => $product_id,
                    'status' => 'failed',
                    'error_message' => 'قیمت جدید معتبر نیست.',
                ];
            }

            throw new RuntimeException(
                'قیمت جدید معتبر نیست.'
            );
        }

        if ($current === $target) {

            return [
                'product_id' => $product_id,
                'status' => 'skipped',
                'old_price' => $current,
                'new_price' => $target,
            ];
        }

        $product->set_regular_price($target);
        $product->set_price($target);

        $saved_id = $product->save();

        if ((int) $saved_id !== $product_id) {
            throw new RuntimeException(
                'ذخیره قیمت محصول ناموفق بود.'
            );
        }

        $verified = wc_get_product($product_id);

        if ($is_restore) {

            if (!$verified) {
                throw new RuntimeException(
                    'دریافت محصول پس از بازیابی ناموفق بود.'
                );
            }

            try {

                $verified_price =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) $verified->get_price('edit'),
                        $decimals
                    );

                $verified_regular =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) $verified->get_regular_price('edit'),
                        $decimals
                    );

            } catch (InvalidArgumentException $e) {

                throw new RuntimeException(
                    'دقت قیمت ذخیره‌شده پس از بازیابی معتبر نیست.',
                    0,
                    $e
                );
            }

            if (
                $verified_price !== $target
                || $verified_regular !== $target
            ) {
                throw new RuntimeException(
                    'قیمت ذخیره‌شده با قیمت دقیق تاریخی مطابقت ندارد.'
                );
            }

        } else {

            if (
                !$verified
                || wc_format_decimal(
                    $verified->get_price('edit'),
                    $decimals
                ) !== $target
                || wc_format_decimal(
                    $verified->get_regular_price('edit'),
                    $decimals
                ) !== $target
            ) {
                throw new RuntimeException(
                    'تأیید قیمت ذخیره‌شده ناموفق بود.'
                );
            }
        }

        return [
            'product_id' => $product_id,
            'status' => 'success',
            'old_price' => $current,
            'new_price' => $target,
        ];
    }
}
