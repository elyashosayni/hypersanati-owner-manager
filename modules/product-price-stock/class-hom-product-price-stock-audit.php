<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock_Audit {

    public const PER_PAGE = 25;

    public static function can_view(): bool {

        return current_user_can(
            HOM_Capabilities::CAP_ACCESS_PANEL
        ) && current_user_can(
            HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES
        );
    }

    public static function get_history(int $page = 1): array {

        global $wpdb;

        if (!self::can_view()) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        $table = HOM_Price_Stock_Schema::jobs_table();

        $where = "status IN (
            'completed',
            'partial',
            'failed'
        )";

        $total = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE {$where}"
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت تعداد سوابق انجام نشد.'
            );
        }

        $total_pages = max(
            1,
            (int) ceil($total / self::PER_PAGE)
        );

        $page = min(max(1, $page), $total_pages);

        $offset = ($page - 1) * self::PER_PAGE;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, job_uuid, user_id, user_name,
                        operation, operation_value,
                        selection_scope, currency, price_decimals,
                        old_usd_rate, new_usd_rate,
                        status, total_count, success_count,
                        failed_count, skipped_count,
                        parent_job_id, restore_mode, created_at,
                        started_at, finished_at
                 FROM `{$table}`
                 WHERE {$where}
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d",
                self::PER_PAGE,
                $offset
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت تاریخچه تغییرات انجام نشد.'
            );
        }

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'total_pages' => $total_pages,
        ];
    }


    public static function get_operation_title(array $job): string {

        $operation = (string) ($job['operation'] ?? '');

        $value = (float) ($job['operation_value'] ?? 0);

        $count = number_format_i18n(
            (int) ($job['total_count'] ?? 0)
        );

        $percent = number_format_i18n(
            $value,
            floor($value) === $value ? 0 : 2
        );

        $amount = number_format_i18n(
            $value,
            (int) ($job['price_decimals'] ?? 0)
        );

        $currency = match ($job['currency'] ?? '') {
            'IRR' => 'ریال',
            'IRT' => 'تومان',
            default => (string) ($job['currency'] ?? ''),
        };

        switch ($operation) {

            case 'percent_increase':
                return "افزایش {$percent} درصدی قیمت {$count} محصول";

            case 'percent_decrease':
                return "کاهش {$percent} درصدی قیمت {$count} محصول";

            case 'amount_increase':
                return "افزایش {$amount} {$currency} به قیمت {$count} محصول";

            case 'amount_decrease':
                return "کاهش {$amount} {$currency} از قیمت {$count} محصول";

            case 'set_price':
                return "تعیین قیمت جدید یک محصول";

            case 'usd_adjustment':

                $old = (int) ($job['old_usd_rate'] ?? 0);
                $new = (int) ($job['new_usd_rate'] ?? 0);

                $direction = $new > $old
                    ? 'افزایش'
                    : ($new < $old ? 'کاهش' : 'تغییر');

                return "تعدیل قیمت {$count} محصول بر اساس {$direction} نرخ دلار";

            case 'rollback':

                $parent = number_format_i18n(
                    (int) ($job['parent_job_id'] ?? 0)
                );

                $mode = match ($job['restore_mode'] ?? '') {
                    'before' => 'پیش از',
                    'after' => 'پس از',
                    default => null,
                };

                return $mode !== null
                    ? "بازیابی قیمت‌های {$mode} عملیات شماره {$parent}"
                    : "بازگردانی قیمت‌های عملیات شماره {$parent}";

            default:
                return "عملیات تغییر قیمت {$count} محصول";
        }
    }

    public static function get_status_label(string $status): string {

        return match ($status) {
            'completed' => 'موفق',
            'partial' => 'نیمه‌موفق',
            'failed' => 'ناموفق',
            'running' => 'در حال اجرا',
            'queued' => 'در انتظار اجرا',
            'preview' => 'پیش‌نمایش',
            default => 'نامشخص',
        };
    }



    public static function get_job_details(
        int $job_id,
        int $page = 1
    ): array {

        global $wpdb;

        if (!self::can_view()) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        if ($job_id < 1) {
            throw new InvalidArgumentException(
                'شناسه عملیات معتبر نیست.'
            );
        }

        $jobs = HOM_Price_Stock_Schema::jobs_table();
        $items = HOM_Price_Stock_Schema::items_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$jobs}`
                 WHERE id = %d
                 AND status IN (
                     'completed', 'partial', 'failed'
                 )",
                $job_id
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت اطلاعات عملیات انجام نشد.'
            );
        }

        if (!$job) {
            throw new InvalidArgumentException(
                'عملیات موردنظر یافت نشد.'
            );
        }

        $total = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$items}`
                 WHERE job_id = %d",
                $job_id
            )
        );

        if ($wpdb->last_error
            || $total !== (int) $job['total_count']) {

            throw new RuntimeException(
                'سوابق محصولات عملیات کامل نیست.'
            );
        }

        $total_pages = max(
            1,
            (int) ceil($total / self::PER_PAGE)
        );

        $page = min(max(1, $page), $total_pages);

        $offset = ($page - 1) * self::PER_PAGE;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, product_id, product_name, sku,
                        old_price, old_regular_price,
                        old_sale_price, new_price,
                        raw_price, rounding_difference,
                        status, rollback_status,
                        source_item_id, restore_target_price,
                        conflict_price, conflict_reason,
                        error_message, processed_at,
                        rolled_back_at
                 FROM `{$items}`
                 WHERE job_id = %d
                 ORDER BY id ASC
                 LIMIT %d OFFSET %d",
                $job_id,
                self::PER_PAGE,
                $offset
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت جزئیات محصولات انجام نشد.'
            );
        }

        $job['title'] = self::get_operation_title($job);

        $job['status_label'] = self::get_status_label(
            $job['status']
        );

        return [
            'job' => $job,
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'total_pages' => $total_pages,
        ];
    }


    public static function ajax_refresh_history(): void {

        if (!self::can_view()) {

            wp_send_json_error([
                'message' => 'دسترسی غیرمجاز.'
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_refresh_price_history',
            'nonce',
            false
        )) {

            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.'
            ], 403);
        }

        $raw_page = isset($_POST['page'])
            && is_scalar($_POST['page'])
            ? (string) wp_unslash($_POST['page'])
            : '';

        if (
            !preg_match('/^[1-9][0-9]*$/D', $raw_page)
            || (string) (int) $raw_page !== $raw_page
        ) {

            wp_send_json_error([
                'message' => 'شماره صفحه معتبر نیست.'
            ], 400);
        }

        $buffer_level = ob_get_level();

        try {

            $result = self::get_history(
                (int) $raw_page
            );

            $url = add_query_arg(
                'view',
                'product-price-stock-history',
                HOM_Router::panel_url()
            );

            ob_start();

            HOM_Price_Stock_History_View::render_history_list(
                $result,
                $url
            );

            $html = ob_get_clean();

            if (!is_string($html) || trim($html) === '') {

                throw new RuntimeException(
                    'محتوای تاریخچه دریافت نشد.'
                );
            }

            $response = [
                'html' => $html,
                'total' => (int) $result['total'],
                'total_formatted' => number_format_i18n(
                    (int) $result['total']
                ),
                'page' => (int) $result['page'],
                'per_page' => (int) $result['per_page'],
                'total_pages' => (int) $result['total_pages'],
            ];

        } catch (Throwable $e) {

            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }

            wp_send_json_error([
                'message' => 'به‌روزرسانی تاریخچه انجام نشد.'
            ], 500);
        }

        wp_send_json_success($response);
    }


    public static function ajax_get_job_details(): void {

        if (!self::can_view()) {
            wp_send_json_error([
                'message' => 'دسترسی غیرمجاز.'
            ], 403);
        }

        if (!check_ajax_referer(
            'hom_get_price_job_details',
            'nonce',
            false
        )) {
            wp_send_json_error([
                'message' => 'اعتبار درخواست منقضی شده است.'
            ], 403);
        }

        $raw_id = isset($_POST['job_id'])
            && is_scalar($_POST['job_id'])
            ? (string) wp_unslash($_POST['job_id'])
            : '';

        if (!preg_match('/^[1-9][0-9]*$/D', $raw_id)
            || (string) (int) $raw_id !== $raw_id) {

            wp_send_json_error([
                'message' => 'شناسه عملیات معتبر نیست.'
            ], 400);
        }

        $page = isset($_POST['page'])
            && is_scalar($_POST['page'])
            ? max(1, absint($_POST['page']))
            : 1;

        try {

            $result = self::get_job_details(
                (int) $raw_id,
                $page
            );

            $job = &$result['job'];

            $job['dates'] = [];

            foreach ([
                'created_at',
                'started_at',
                'finished_at',
                'confirmed_at'
            ] as $field) {

                $job['dates'][$field] = null;

                if (!empty($job[$field])) {

                    try {
                        $job['dates'][$field] =
                            HOM_Datetime::format_utc(
                                $job[$field]
                            );
                    } catch (Throwable $e) {
                        $job['dates'][$field] = null;
                    }
                }
            }

            $start = $job['dates']['started_at'];
            $finish = $job['dates']['finished_at'];

            $job['duration_seconds'] =
                $start && $finish
                && $finish['timestamp'] >= $start['timestamp']
                ? $finish['timestamp'] - $start['timestamp']
                : null;

            $old_rate = (int) ($job['old_usd_rate'] ?? 0);
            $new_rate = (int) ($job['new_usd_rate'] ?? 0);

            $job['usd_change_percent'] =
                $old_rate > 0 && $new_rate > 0
                ? round(
                    (($new_rate - $old_rate) / $old_rate) * 100,
                    2
                )
                : null;

            $job['timezone_source'] =
                'current_wordpress_settings';

            unset($job);

            foreach ($result['items'] as &$item) {

                $old = (float) $item['old_price'];
                $new = (float) $item['new_price'];

                $item['change_percent'] = $old > 0
                    ? round((($new - $old) / $old) * 100, 2)
                    : null;

                $item['status_label'] = match (
                    $item['status']
                ) {
                    'success' => 'موفق',
                    'failed' => 'ناموفق',
                    'skipped' => 'بدون تغییر',
                    'processing' => 'در حال پردازش',
                    'pending' => 'در انتظار',
                    default => 'نامشخص',
                };
            }

            unset($item);

            wp_send_json_success($result);

        } catch (InvalidArgumentException $e) {

            wp_send_json_error([
                'message' => $e->getMessage()
            ], 400);

        } catch (Throwable $e) {

            wp_send_json_error([
                'message' => 'دریافت جزئیات عملیات انجام نشد.'
            ], 500);
        }
    }

}

add_action(
    'wp_ajax_hom_get_price_job_details',
    [HOM_Product_Price_Stock_Audit::class, 'ajax_get_job_details']
);


add_action(
    'wp_ajax_hom_refresh_price_history',
    [HOM_Product_Price_Stock_Audit::class, 'ajax_refresh_history']
);
