<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock_Actions {

    public static function ajax_preview_prices(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            wp_send_json_error([
                'message' => 'شما مجوز تغییر قیمت محصولات را ندارید.'
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_preview_prices',
            'nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.'
            ], 403);
        }

        $read = static function (string $key): string {
            return isset($_POST[$key]) && is_string($_POST[$key])
                ? wp_unslash($_POST[$key])
                : '';
        };

        try {

            $scope = $read('scope');
            $operation = $read('operation');

            $selected_ids = json_decode(
                $read('selected_ids'),
                true
            );

            if (
                !is_array($selected_ids)
                || !array_is_list($selected_ids)
                || count($selected_ids) > 5000
            ) {
                throw new InvalidArgumentException(
                    'فهرست محصولات انتخاب‌شده معتبر نیست.'
                );
            }

            $preview = HOM_Product_Price_Stock::build_bulk_preview(
                $scope,
                $selected_ids,
                sanitize_text_field($read('search')),
                absint($read('brand_id')),
                max(1, absint($read('page'))),
                $operation,
                $read('value'),
                $read('usd_rate'),
                $read('expected_old_rate')
            );

            $preview['job'] = null;

            if ($preview['can_execute']) {

                $preview['job'] = HOM_Price_Stock_Jobs::create_preview(
                    $preview,
                    $read('value'),
                    $read('expected_old_rate')
                );
            }

            $preview['message'] = $preview['can_execute']
                ? 'پیش‌نمایش قیمت‌ها آماده تأیید است.'
                : 'عملیات نیازمند بررسی است یا تغییری در قیمت‌ها ایجاد نمی‌کند.';

            wp_send_json_success($preview);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage()
            ], 400);

        } catch (RuntimeException $e) {

            wp_send_json_error([
                'message' => $e->getMessage()
            ], 409);

        } catch (Throwable $e) {

            wp_send_json_error([
                'message' => 'خطایی در محاسبه پیش‌نمایش رخ داده است.'
            ], 500);
        }
    }



    /**
     * Build a trusted historical price restore preview.
     */
    public static function ajax_preview_restore_prices(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            wp_send_json_error([
                'message' => 'شما مجوز بازیابی قیمت محصولات را ندارید.',
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_preview_restore_prices',
            'nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.',
            ], 403);
        }

        $read = static function (string $key): string {
            return isset($_POST[$key]) && is_string($_POST[$key])
                ? wp_unslash($_POST[$key])
                : '';
        };

        try {

            $raw_job_id = $read('job_id');

            $job_id = filter_var(
                $raw_job_id,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (
                !preg_match('/\A[1-9][0-9]*\z/', $raw_job_id)
                || $job_id === false
            ) {
                throw new InvalidArgumentException(
                    'شناسه سابقه عملیات معتبر نیست.'
                );
            }

            $mode = $read('restore_mode');

            HOM_Price_Stock_Restore::validate_mode($mode);

            $preview = HOM_Price_Stock_Restore::build_preview(
                $job_id,
                $mode
            );

            $preview['job'] = null;

            $preview['confirmation_version'] =
                HOM_Price_Stock_Jobs::RESTORE_CONFIRMATION_VERSION;

            $preview['confirmation_text'] =
                'قیمت‌های فعلی و قیمت‌های هدف را بررسی کرده‌ام و با آگاهی از تأثیر این عملیات بر قیمت فروش محصولات، بازیابی قیمت‌ها را تأیید می‌کنم.';

            if ($preview['can_execute']) {

                $preview['job'] =
                    HOM_Price_Stock_Jobs::create_preview(
                        $preview,
                        $mode,
                        ''
                    );
            }

            $preview['message'] = $preview['can_execute']
                ? 'پیش‌نمایش بازیابی قیمت‌ها آماده تأیید است.'
                : 'بازیابی نیازمند بررسی است یا تغییری در قیمت‌ها ایجاد نمی‌کند.';

            wp_send_json_success($preview);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage(),
            ], 400);

        } catch (RuntimeException $e) {

            wp_send_json_error([
                'message' => $e->getMessage(),
            ], 409);

        } catch (Throwable $e) {

            error_log(
                'HOM restore preview: ' . $e->getMessage()
            );

            wp_send_json_error([
                'message' => 'خطایی در ساخت پیش‌نمایش بازیابی رخ داده است.',
            ], 500);
        }
    }



    public static function ajax_save_usd_rate(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            wp_send_json_error([
                'message' => 'شما مجوز تغییر نرخ دلار را ندارید.'
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_save_usd_rate',
            'nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.'
            ], 403);
        }

        $rate = isset($_POST['rate'])
            && is_string($_POST['rate'])
            ? wp_unslash($_POST['rate'])
            : null;

        $mode = isset($_POST['mode'])
            && is_string($_POST['mode'])
            ? wp_unslash($_POST['mode'])
            : '';

        if ($mode !== 'rate_only') {
            wp_send_json_error([
                'message' => 'نوع عملیات ثبت مستقل نرخ دلار معتبر نیست.'
            ], 400);
        }

        try {

            $result = HOM_Exchange_Rate::save_rate($rate);

            wp_send_json_success([
                'message' => $result['changed']
                    ? 'نرخ دلار بدون تغییر قیمت محصولات ثبت شد.'
                    : 'نرخ واردشده با نرخ ثبت‌شده یکسان است.',
                'changed' => $result['changed'],
                'current_rate' => $result['current_rate'],
                'formatted_rate' => number_format_i18n(
                    $result['current_rate']
                ) . ' تومان',
            ]);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage()
            ], 400);

        } catch (RuntimeException $e) {

            wp_send_json_error([
                'message' => 'ذخیره نرخ دلار انجام نشد.'
            ], 500);
        }
    }



    public static function ajax_save_stock(): void {

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL) ||
            !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_STOCK)
        ) {
            wp_send_json_error([
                'message' => 'شما مجوز تغییر موجودی را ندارید.'
            ], 403);
        }

        $raw_id = isset($_POST['product_id']) &&
            is_string($_POST['product_id'])
            ? wp_unslash($_POST['product_id'])
            : '';

        if (!preg_match('/^[1-9][0-9]*$/D', $raw_id)) {
            wp_send_json_error([
                'message' => 'شناسه محصول معتبر نیست.'
            ], 400);
        }

        $product_id = absint($raw_id);

        if (!check_ajax_referer(
            'hom_save_product_stock_' . $product_id,
            'hom_stock_nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است؛ صفحه را تازه‌سازی کنید.'
            ], 403);
        }

        $quantity = isset($_POST['quantity']) &&
            is_string($_POST['quantity'])
            ? wp_unslash($_POST['quantity'])
            : null;

        try {

            $quantity = HOM_Product_Stock::set_quantity(
                $product_id,
                $quantity
            );

            $status = HOM_Product_Stock::get_status($product_id);

            $label = $quantity === 0
                ? 'اتمام موجودی ثبت‌شده'
                : number_format_i18n($quantity) . ' عدد موجود'
                    . ($status === 'low' ? ' (کم)' : '');

            wp_send_json_success([
                'message' => 'موجودی محصول با موفقیت ذخیره شد.',
                'product_id' => $product_id,
                'quantity' => $quantity,
                'status' => $status,
                'status_label' => $label,
                'button_label' => 'ویرایش موجودی'
            ]);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage()
            ], 400);

        } catch (RuntimeException $e) {

            wp_send_json_error([
                'message' => 'ذخیره موجودی انجام نشد.'
            ], 500);
        }
    }


    public static function handle_save_stock(): void {

        if (!current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_STOCK)) {
            wp_die('دسترسی غیرمجاز.', '', ['response' => 403]);
        }

        $product_id = isset($_POST['product_id'])
            && is_string($_POST['product_id'])
            ? absint($_POST['product_id'])
            : 0;

        if (!$product_id) {
            wp_die('شناسه محصول معتبر نیست.', '', ['response' => 400]);
        }

        check_admin_referer(
            'hom_save_product_stock_' . $product_id,
            'hom_stock_nonce'
        );

        $quantity = isset($_POST['quantity'])
            && is_string($_POST['quantity'])
            ? wp_unslash($_POST['quantity'])
            : null;

        $redirect = add_query_arg(
            'view',
            'product-price-stock',
            HOM_Router::panel_url()
        );

        try {

            HOM_Product_Stock::set_quantity(
                $product_id,
                $quantity
            );

            $redirect = add_query_arg(
                'hom_stock_result',
                'saved',
                $redirect
            );

        } catch (InvalidArgumentException $e) {

            $redirect = add_query_arg(
                'hom_stock_result',
                'invalid',
                $redirect
            );

        } catch (RuntimeException $e) {

            $redirect = add_query_arg(
                'hom_stock_result',
                'failed',
                $redirect
            );
        }

        wp_safe_redirect($redirect, 303);
        exit;
    }
}

add_action(
    'wp_ajax_hom_save_product_stock',
    ['HOM_Product_Price_Stock_Actions', 'ajax_save_stock']
);


add_action(
    'wp_ajax_hom_save_usd_rate',
    ['HOM_Product_Price_Stock_Actions', 'ajax_save_usd_rate']
);


add_action(
    'wp_ajax_hom_preview_prices',
    ['HOM_Product_Price_Stock_Actions', 'ajax_preview_prices']
);

add_action(
    'wp_ajax_hom_preview_restore_prices',
    ['HOM_Product_Price_Stock_Actions', 'ajax_preview_restore_prices']
);
