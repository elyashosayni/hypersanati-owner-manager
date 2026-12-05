<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock_Query {

    public const PER_PAGE = 25;

    public static function resolve_selection(
        string $scope,
        array $selected_ids = [],
        string $search = '',
        int $brand_id = 0,
        int $page = 1
    ): array {

        $category = self::get_category_slug();

        if (
            $category === ''
            || !term_exists($category, 'product_cat')
        ) {
            throw new RuntimeException(
                'دسته فروش آنلاین معتبر نیست.'
            );
        }

        if (!in_array($scope, ['manual', 'page', 'filtered'], true)) {
            throw new InvalidArgumentException(
                'روش انتخاب محصولات معتبر نیست.'
            );
        }

        if ($scope === 'manual') {

            $ids = [];

            foreach ($selected_ids as $id) {

                if (
                    (!is_string($id) && !is_int($id))
                    || !preg_match('/^[1-9][0-9]*$/D', (string) $id)
                    || (string) ((int) $id) !== (string) $id
                ) {
                    throw new InvalidArgumentException(
                        'شناسه محصول معتبر نیست.'
                    );
                }

                $ids[] = (int) $id;
            }

            $ids = array_values(array_unique($ids));

        } elseif ($scope === 'page') {

            $result = self::get_page(
                $search,
                $brand_id,
                max(1, $page)
            );

            $ids = $result['ids'];

        } else {

            $ids = self::get_filtered_ids(
                $search,
                $brand_id
            );
        }

        if (empty($ids)) {
            throw new InvalidArgumentException(
                'هیچ محصولی انتخاب نشده است.'
            );
        }

        $eligible = array_map('intval', self::get_eligible_ids());
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (array_diff($ids, $eligible)) {
            throw new InvalidArgumentException(
                'برخی محصولات انتخاب‌شده مجاز به تغییر قیمت نیستند.'
            );
        }

        return $ids;
    }

    public static function get_category_slug(): string {
        return sanitize_title(
            apply_filters(
                'hom_price_stock_category_slug',
                'hsb-online-sale'
            )
        );
    }

    public static function is_eligible($product): bool {

        if (!$product instanceof WC_Product) {
            return false;
        }

        if (!$product->is_type('simple')
            || $product->get_status() !== 'publish'
            || !is_numeric($product->get_price())
            || (float) $product->get_price() <= 0
            || !$product->is_in_stock()
            || !$product->is_purchasable()) {
            return false;
        }

        if (!has_term(
            self::get_category_slug(),
            'product_cat',
            $product->get_id()
        )) {
            return false;
        }

        if (function_exists('hsb_dual_is_direct')
            && !hsb_dual_is_direct($product)) {
            return false;
        }

        return (bool) apply_filters(
            'hom_price_stock_product_eligible',
            true,
            $product
        );
    }

    public static function get_eligible_ids(): array {

        $ids = wc_get_products([
            'status'   => 'publish',
            'type'     => 'simple',
            'category' => [self::get_category_slug()],
            'limit'    => -1,
            'return'   => 'ids',
            'orderby'  => 'ID',
            'order'    => 'DESC',
        ]);

        $eligible = [];

        foreach ($ids as $id) {
            $product = wc_get_product($id);

            if (self::is_eligible($product)) {
                $eligible[] = (int) $id;
            }
        }

        return $eligible;
    }

    public static function normalize_search(string $value): string {
        $value = strtr($value, [
            '۰'=>'0', '۱'=>'1', '۲'=>'2', '۳'=>'3', '۴'=>'4',
            '۵'=>'5', '۶'=>'6', '۷'=>'7', '۸'=>'8', '۹'=>'9',
            '٠'=>'0', '١'=>'1', '٢'=>'2', '٣'=>'3', '٤'=>'4',
            '٥'=>'5', '٦'=>'6', '٧'=>'7', '٨'=>'8', '٩'=>'9',
            'ي'=>'ی', 'ك'=>'ک',
        ]);

        return trim(preg_replace('/\s+/u', ' ', sanitize_text_field($value)));
    }

    public static function get_filtered_ids(
        string $search = '',
        int $brand_id = 0
    ): array {

        $search = self::normalize_search($search);
        $ids = self::get_eligible_ids();

        if ($search === '' && $brand_id === 0) {
            return $ids;
        }

        $matched = [];

        foreach ($ids as $id) {
            $product = wc_get_product($id);

            if (!$product) {
                continue;
            }

            if ($brand_id > 0
                && !has_term($brand_id, 'product_brand', $id)) {
                continue;
            }

            if ($search !== '') {
                $brands = wp_get_post_terms(
                    $id,
                    'product_brand',
                    ['fields' => 'names']
                );

                if (is_wp_error($brands)) {
                    $brands = [];
                }

                $fields = [
                    (string) $id,
                    $product->get_name(),
                    $product->get_sku(),
                    (string) get_post_meta($id, '_mpn_part_number', true),
                    implode(' ', $brands),
                ];

                $haystack = self::normalize_search(
                    implode(' ', $fields)
                );

                if (mb_stripos($haystack, $search, 0, 'UTF-8') === false) {
                    continue;
                }
            }

            $matched[] = $id;
        }

        return $matched;
    }

    public static function get_page(
        string $search = '',
        int $brand_id = 0,
        int $page = 1
    ): array {

        $ids = self::get_filtered_ids($search, $brand_id);
        $total = count($ids);
        $total_pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $total_pages));

        return [
            'total'       => $total,
            'page'        => $page,
            'per_page'    => self::PER_PAGE,
            'total_pages' => $total_pages,
            'ids'         => array_slice(
                $ids,
                ($page - 1) * self::PER_PAGE,
                self::PER_PAGE
            ),
        ];
    }

}
