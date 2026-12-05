<?php

defined('ABSPATH') || exit;

final class HOM_Product_Stock {

    public const META_KEY = '_hom_inventory_quantity';

    public static function get_quantity(int $product_id): ?int {

        if (!metadata_exists('post', $product_id, self::META_KEY)) {
            return null;
        }

        $value = get_post_meta(
            $product_id,
            self::META_KEY,
            true
        );

        if (!is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return (int) $value;
    }

    public static function set_quantity(int $product_id, $quantity): int {

        if (!current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_STOCK)) {
            throw new RuntimeException('شما مجوز تغییر موجودی را ندارید.');
        }

        $product = wc_get_product($product_id);

        if (!HOM_Product_Price_Stock_Query::is_eligible($product)) {
            throw new InvalidArgumentException('محصول برای مدیریت موجودی مجاز نیست.');
        }

        if (!is_string($quantity) && !is_int($quantity)) {
            throw new InvalidArgumentException('تعداد موجودی معتبر نیست.');
        }

        $quantity = HOM_Product_Price_Stock_Query::normalize_search(
            (string) $quantity
        );

        if (!preg_match('/^[0-9]{1,9}$/D', $quantity)) {
            throw new InvalidArgumentException('موجودی باید عدد صحیح و غیرمنفی باشد.');
        }

        $quantity = (int) $quantity;

        update_post_meta(
            $product_id,
            self::META_KEY,
            $quantity
        );

        if (self::get_quantity($product_id) !== $quantity) {
            throw new RuntimeException('ذخیره موجودی انجام نشد.');
        }

        return $quantity;
    }

    public static function get_status(int $product_id): string {

        $quantity = self::get_quantity($product_id);

        if ($quantity === null) {
            return 'unknown';
        }

        if ($quantity === 0) {
            return 'zero';
        }

        if ($quantity <= 2) {
            return 'low';
        }

        return 'available';
    }
}
