<?php

defined('ABSPATH') || exit;

final class HOM_Order_Followup {

    public const META = '_hom_failed_payment_followup';

    public static function outcomes() {

        return [
            'no_answer' => 'مشتری پاسخ نداد',
            'contacted' => 'با مشتری تماس گرفته شد',
            'waiting_customer' => 'در انتظار پاسخ مشتری',
            'retry_requested' => 'تلاش مجدد برای پرداخت پیشنهاد شد',
            'bank_review' => 'نیازمند بررسی تراکنش بانکی',
            'customer_declined' => 'مشتری از ادامه خرید منصرف شد',
            'resolved' => 'پیگیری پایان یافت',
        ];
    }

    public static function can_manage($order) {

        return HOM_Order_Lifecycle::can_manage()
            && $order instanceof WC_Order
            && 'shop_order' === $order->get_type()
            && 'active' === HOM_Order_Lifecycle::state($order)
            && 'failed' === $order->get_status()
            && !$order->is_paid()
            && !$order->get_date_paid()
            && !$order->get_transaction_id();
    }


    public static function outcome_color($outcome) {

        if ('resolved' === $outcome) {
            return 'green';
        }

        if (in_array(
            $outcome,
            ['contacted', 'waiting_customer', 'retry_requested'],
            true
        )) {
            return 'orange';
        }

        return 'red';
    }

    public static function display_date($value) {

        if (!$value) {
            return '';
        }

        try {

            $date = HOM_Datetime::format_utc($value);

            return $date['weekday']
                . '، '
                . ($date['jalali_long'] ?: HOM_Datetime::persian_digits(
                    $date['gregorian']
                ))
                . ' ـ ساعت '
                . $date['time'];

        } catch (Throwable $e) {

            return '';
        }
    }

    public static function presentation(array $data) {

        $data['color'] = self::outcome_color(
            $data['outcome'] ?? ''
        );

        $data['display_date'] = self::display_date(
            $data['updated_at'] ?? ''
        );

        $actor = get_userdata(
            absint($data['actor_id'] ?? 0)
        );

        $data['actor_name'] = $actor
            ? $actor->display_name
            : '';

        return $data;
    }


    public static function aggregate_color() {

        $page = 1;
        $color = 'neutral';

        do {

            $result = wc_get_orders([
                'type' => 'shop_order',
                'status' => ['failed'],
                'limit' => 100,
                'page' => $page,
                'paginate' => true,
                'meta_query' => HOM_Orders::lifecycle_meta_query('active'),
            ]);

            foreach ($result->orders as $order) {

                $data = self::data($order);

                $current = self::outcome_color(
                    $data['outcome'] ?? ''
                );

                if ('red' === $current) {
                    return 'red';
                }

                if ('orange' === $current) {
                    $color = 'orange';
                } elseif ('neutral' === $color) {
                    $color = 'green';
                }
            }

            $page++;

        } while ($page <= $result->max_num_pages);

        return $color;
    }

    public static function data($order) {

        $data = $order->get_meta(self::META, true);

        return is_array($data) ? $data : [];
    }

    public static function save(
        $order_id,
        $outcome,
        $note
    ) {

        if (!HOM_Order_Lifecycle::can_manage()) {
            return new WP_Error(
                'forbidden',
                'دسترسی غیرمجاز.'
            );
        }

        $order_id = absint($order_id);
        $outcome = sanitize_key($outcome);
        $note = trim(sanitize_textarea_field($note));

        $outcomes = self::outcomes();

        if (
            !$order_id
            || !isset($outcomes[$outcome])
            || '' === $note
            || mb_strlen($note) > 1000
        ) {
            return new WP_Error(
                'invalid_followup',
                'نتیجه و توضیحات معتبر پیگیری الزامی است.'
            );
        }

        global $wpdb;

        $lock = 'hom_lifecycle_' . md5(
            $wpdb->prefix . ':' . $order_id
        );

        $locked = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        );

        if ('1' !== (string) $locked) {
            return new WP_Error(
                'order_busy',
                'پرونده در حال پردازش است.'
            );
        }

        try {

            $order = wc_get_order($order_id);

            if ($order instanceof WC_Order) {
                $order->read_meta_data(true);
            }

            if (!self::can_manage($order)) {
                return new WP_Error(
                    'invalid_order',
                    'این پرونده در وضعیت قابل پیگیری نیست.'
                );
            }

            $previous = self::data($order);

            $data = [
                'outcome' => $outcome,
                'label' => $outcomes[$outcome],
                'note' => $note,
                'actor_id' => get_current_user_id(),
                'updated_at' => current_time('mysql', true),
            ];

            $event_id = HOM_Order_Events::record(
                $order_id,
                'failed_payment_followup',
                [
                    'actor_id' => get_current_user_id(),
                    'source' => 'owner-panel',
                    'old_status' => 'failed',
                    'new_status' => 'failed',
                    'payload' => $data,
                ]
            );

            if (!$event_id) {
                return new WP_Error(
                    'audit_failed',
                    'ثبت سابقه پیگیری امکان‌پذیر نشد.'
                );
            }

            $data['event_id'] = $event_id;

            $order->update_meta_data(
                self::META,
                $data
            );

            HOM_Order_Audit::record(
                $order,
                'failed_payment_followup',
                get_current_user_id(),
                'ثبت نتیجه پیگیری پرداخت ناموفق',
                [
                    'source' => 'owner-panel',
                    'reason' => $note,
                    'changes' => [
                        [
                            'field' => 'نتیجه پیگیری',
                            'before' => $previous['label'] ?? '',
                            'after' => $outcomes[$outcome],
                        ],
                    ],
                ]
            );

            $order->save();

            return [
                'order_id' => $order_id,
                'followup' => self::presentation($data),
                'message' => 'نتیجه پیگیری با موفقیت ثبت شد.',
            ];

        } catch (Throwable $e) {

            return new WP_Error(
                'followup_error',
                'ثبت پیگیری کامل نشد. وضعیت پرونده را بررسی کنید.'
            );

        } finally {

            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }
    }

    public static function send_sms($order_id) {

        $order_id = absint($order_id);

        if (!HOM_Order_Lifecycle::can_manage()) {
            return new WP_Error(
                'forbidden',
                'دسترسی غیرمجاز.'
            );
        }

        global $wpdb;

        $lock = 'hom_lifecycle_' . md5(
            $wpdb->prefix . ':' . $order_id
        );

        if ('1' !== (string) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        )) {
            return new WP_Error(
                'order_busy',
                'پرونده در حال پردازش است.'
            );
        }

        try {

            $order = wc_get_order($order_id);

            if ($order instanceof WC_Order) {
                $order->read_meta_data(true);
            }

            if (!self::can_manage($order)) {
                return new WP_Error(
                    'invalid_order',
                    'این سفارش دیگر قابل پیگیری نیست.'
                );
            }

            $followup = self::data($order);

            if (
                empty($followup['event_id'])
                || !in_array(
                    $followup['outcome'] ?? '',
                    ['no_answer', 'waiting_customer', 'retry_requested'],
                    true
                )
            ) {
                return new WP_Error(
                    'followup_required',
                    'ابتدا نتیجه معتبر پیگیری را ثبت کنید.'
                );
            }

            if (!HOM_SMS_Settings::normalize_mobile(
                $order->get_billing_phone()
            )) {
                return new WP_Error(
                    'invalid_mobile',
                    'شماره همراه معتبر مشتری ثبت نشده است.'
                );
            }

            $settings = HOM_SMS_Settings::get();

            if (
                empty($settings['enabled'])
                || empty(
                    $settings['events']
                        ['failed_payment_followup']['customer']
                )
            ) {
                return new WP_Error(
                    'sms_disabled',
                    'ارسال پیامک پیگیری در تنظیمات غیرفعال است.'
                );
            }

            $table = HOM_SMS_Schema::table();

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT id, delivery_status
                     FROM {$table}
                     WHERE order_id = %d
                     AND event_type = %s
                     AND delivery_mode = %s
                     ORDER BY id DESC LIMIT 1",
                    $order_id,
                    'failed_payment_followup',
                    $settings['mode']
                ),
                ARRAY_A
            );

            if ($existing) {
                return new WP_Error(
                    'followup_sms_exists',
                    'پیامک پیگیری این پرونده قبلاً ثبت شده است. تاریخچه پیامک‌ها را بررسی کنید.'
                );
            }

            $result = HOM_SMS_Dispatcher::order(
                'failed_payment_followup',
                'manual-followup:' . $order_id,
                $order
            );

            if (is_wp_error($result)) {
                return $result;
            }

            if (empty($result['queued'])) {
                return new WP_Error(
                    'sms_not_queued',
                    'پیامک در صف ثبت نشد. تنظیمات و تاریخچه را بررسی کنید.'
                );
            }

            $message_id = (int) $result['queued'][0];

            HOM_Order_Events::record(
                $order_id,
                'failed_payment_followup_sms',
                [
                    'actor_id' => get_current_user_id(),
                    'source' => 'owner-panel',
                    'old_status' => 'failed',
                    'new_status' => 'failed',
                    'payload' => [
                        'message_id' => $message_id,
                        'followup_event_id' => $followup['event_id'],
                        'mode' => $settings['mode'],
                    ],
                ]
            );

            return [
                'message_id' => $message_id,
                'message' => 'پیامک پیگیری در صف ثبت شد. نتیجه ارسال در تاریخچه پیامک‌ها قابل مشاهده است.',
            ];

        } finally {

            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }
    }

    public static function handle_sms_request() {

        if (!HOM_Order_Lifecycle::can_manage()) {
            wp_send_json_error(
                ['message' => 'دسترسی غیرمجاز.'],
                403
            );
        }

        if ('POST' !== strtoupper(
            $_SERVER['REQUEST_METHOD'] ?? ''
        )) {
            wp_send_json_error(
                ['message' => 'درخواست نامعتبر.'],
                405
            );
        }

        $id = absint($_POST['order_id'] ?? 0);

        $nonce = isset($_POST['nonce'])
            && is_string($_POST['nonce'])
            ? sanitize_text_field(wp_unslash($_POST['nonce']))
            : '';

        if (
            !$id
            || !wp_verify_nonce(
                $nonce,
                'hom_order_followup_sms_' . $id
            )
        ) {
            wp_send_json_error(
                ['message' => 'اعتبار درخواست منقضی شده است.'],
                403
            );
        }

        $result = self::send_sms($id);

        if (is_wp_error($result)) {
            wp_send_json_error(
                ['message' => $result->get_error_message()],
                409
            );
        }

        wp_send_json_success($result);
    }

    public static function handle_request() {

        if (!HOM_Order_Lifecycle::can_manage()) {
            wp_send_json_error(
                ['message' => 'دسترسی غیرمجاز.'],
                403
            );
        }

        if ('POST' !== strtoupper(
            $_SERVER['REQUEST_METHOD'] ?? ''
        )) {
            wp_send_json_error(
                ['message' => 'درخواست نامعتبر.'],
                405
            );
        }

        $id = absint($_POST['order_id'] ?? 0);

        $nonce = isset($_POST['nonce'])
            && is_string($_POST['nonce'])
            ? sanitize_text_field(wp_unslash($_POST['nonce']))
            : '';

        if (
            !$id
            || !wp_verify_nonce(
                $nonce,
                'hom_order_followup_' . $id
            )
        ) {
            wp_send_json_error(
                ['message' => 'اعتبار درخواست منقضی شده است.'],
                403
            );
        }

        $outcome = isset($_POST['outcome'])
            && is_string($_POST['outcome'])
            ? sanitize_key(wp_unslash($_POST['outcome']))
            : '';

        $note = isset($_POST['note'])
            && is_string($_POST['note'])
            ? sanitize_textarea_field(wp_unslash($_POST['note']))
            : '';

        $result = self::save(
            $id,
            $outcome,
            $note
        );

        if (is_wp_error($result)) {
            wp_send_json_error(
                ['message' => $result->get_error_message()],
                409
            );
        }

        wp_send_json_success($result);
    }
}
