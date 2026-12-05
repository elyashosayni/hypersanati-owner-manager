<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Dispatcher {

    public static function dispatch(
        $event,
        $identity,
        array $context,
        $customer_mobile = '',
        $order_id = 0,
        $cart_id = 0
    ) {

        $settings = HOM_SMS_Settings::get();
        $events = HOM_SMS_Settings::events();

        if (empty($settings['enabled'])) {
            return new WP_Error(
                'sms_disabled',
                'ارسال پیامک غیرفعال است.'
            );
        }

        if (
            !isset($events[$event])
            || !is_string($identity)
            || '' === trim($identity)
        ) {
            return new WP_Error(
                'invalid_event',
                'رویداد پیامکی معتبر نیست.'
            );
        }

        if ('abandoned_cart_followup' === $event) {
            return new WP_Error(
                'consent_required',
                'پیگیری سبد خرید نیازمند بررسی رضایت مشتری است.'
            );
        }

        $context['store_name'] = 'صنعت گستران الفت';

        $result = [
            'queued' => [],
            'errors' => [],
            'skipped' => [],
        ];

        $seen = [];

        foreach (['customer', 'manager'] as $channel) {

            if (
                empty($events[$event][$channel])
                || empty($settings['events'][$event][$channel])
            ) {
                continue;
            }

            if ('manager' === $channel) {

                $recipients = HOM_Staff_Directory::recipients(
                    $event
                );

            } else {

                $recipients = [
                    ['mobile' => $customer_mobile],
                ];
            }

            if (!$recipients) {
                $result['skipped'][] = $channel . ':no_recipient';
                continue;
            }

            $message = HOM_SMS_Settings::render_message(
                $event,
                $channel,
                $context
            );

            if (is_wp_error($message)) {

                $result['errors'][] = [
                    'channel' => $channel,
                    'code' => $message->get_error_code(),
                ];

                continue;
            }

            foreach ($recipients as $recipient) {

                $mobile = HOM_SMS_Settings::normalize_mobile(
                    $recipient['mobile'] ?? ''
                );

                if (!$mobile || isset($seen[$mobile])) {

                    $result['skipped'][] =
                        $channel . ':invalid_or_duplicate';

                    continue;
                }

                $id = HOM_SMS_Queue::enqueue(
                    $event,
                    $channel,
                    $mobile,
                    $message,
                    $identity . ':' . $channel,
                    $order_id,
                    $cart_id
                );

                if (is_wp_error($id)) {

                    $result['errors'][] = [
                        'channel' => $channel,
                        'code' => $id->get_error_code(),
                    ];

                    continue;
                }

                $seen[$mobile] = true;

                $result['queued'][] = (int) $id;
            }
        }

        return $result;
    }

    public static function handle_cart_followup() {

        if (!HOM_Abandoned_Carts::can_manage()) {
            wp_send_json_error(
                ['message' => 'دسترسی غیرمجاز است.'],
                403
            );
        }

        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            wp_send_json_error(
                ['message' => 'درخواست نامعتبر است.'],
                405
            );
        }

        $id = isset($_POST['cart_id'])
            && is_scalar($_POST['cart_id'])
            ? absint($_POST['cart_id'])
            : 0;

        $nonce = isset($_POST['nonce'])
            && is_string($_POST['nonce'])
            ? sanitize_text_field(wp_unslash($_POST['nonce']))
            : '';

        if (
            !$id
            || !wp_verify_nonce(
                $nonce,
                'hom_cart_followup_' . $id
            )
        ) {
            wp_send_json_error(
                ['message' => 'اعتبار درخواست منقضی شده است.'],
                403
            );
        }

        $result = self::cart_followup($id);

        if (is_wp_error($result)) {
            wp_send_json_error(
                ['message' => $result->get_error_message()],
                409
            );
        }

        wp_send_json_success($result);
    }

    public static function cart_followup($cart_id) {

        if (!HOM_Abandoned_Carts::can_manage()) {
            return new WP_Error(
                'forbidden',
                'دسترسی غیرمجاز است.'
            );
        }

        $cart_id = absint($cart_id);

        global $wpdb;

        $lock = HOM_Abandoned_Carts::contact_lock_name(
            $cart_id
        );

        if (!$lock) {
            return new WP_Error(
                'invalid_cart',
                'سبد معتبر نیست.'
            );
        }

        if ('1' !== (string) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        )) {
            return new WP_Error(
                'cart_busy',
                'پیگیری این سبد در حال پردازش است.'
            );
        }

        try {

            $context = HOM_Abandoned_Carts::contact_context(
                $cart_id
            );

            if (!$context) {
                return new WP_Error(
                    'consent_required',
                    'رضایت معتبر مشتری برای پیگیری این سبد وجود ندارد.'
                );
            }

            $settings = HOM_SMS_Settings::get();

            if (
                empty($settings['enabled'])
                || empty(
                    $settings['events']
                        ['abandoned_cart_followup']['customer']
                )
            ) {
                return new WP_Error(
                    'sms_disabled',
                    'پیامک پیگیری سبد در تنظیمات غیرفعال است.'
                );
            }

            $message = HOM_SMS_Settings::render_message(
                'abandoned_cart_followup',
                'customer',
                [
                    'customer_name' => $context['customer_name'],
                    'cart_id' => $cart_id,
                    'store_name' => 'صنعت گستران الفت',
                ]
            );

            if (is_wp_error($message)) {
                return $message;
            }

            $history = HOM_Abandoned_Cart_Schema::history_table();

            $existing = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT payload FROM {$history}
                     WHERE cart_id = %d
                     AND event_type = %s",
                    $cart_id,
                    'followup_sms_queued'
                ),
                ARRAY_A
            );

            foreach ($existing as $entry) {

                $payload = json_decode(
                    $entry['payload'],
                    true
                );

                if (
                    is_array($payload)
                    && (int) ($payload['consent_id'] ?? 0)
                        === $context['consent_id']
                    && ($payload['mode'] ?? '')
                        === $settings['mode']
                ) {
                    return new WP_Error(
                        'duplicate_followup',
                        'پیامک این دوره رضایت قبلاً ثبت شده است.'
                    );
                }
            }

            $identity = 'cart-consent:'
                . $context['consent_id'];

            $id = HOM_SMS_Queue::enqueue(
                'abandoned_cart_followup',
                'customer',
                $context['mobile'],
                $message,
                $identity,
                0,
                $cart_id
            );

            if (is_wp_error($id)) {
                return $id;
            }

            $recorded = $wpdb->insert(
                $history,
                [
                    'cart_id' => $cart_id,
                    'event_type' => 'followup_sms_queued',
                    'actor_id' => get_current_user_id(),
                    'payload' => wp_json_encode([
                        'message_id' => (int) $id,
                        'consent_id' => $context['consent_id'],
                        'customer_id' => $context['customer_id'],
                        'items_hash' => $context['items_hash'],
                        'mode' => $settings['mode'],
                    ]),
                    'created_at' => current_time('mysql', true),
                ]
            );

            if (1 !== $recorded) {
                return new WP_Error(
                    'audit_failed',
                    'ثبت سابقه پیامک کامل نشد. ارسال بدون سابقه معتبر مسدود خواهد شد.'
                );
            }

            return [
                'message_id' => (int) $id,
                'message' => 'پیامک پیگیری در صف ثبت شد.',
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

    public static function order(
        $event,
        $identity,
        $order
    ) {

        if (
            !($order instanceof WC_Order)
            || !$order->get_id()
            || 'shop_order' !== $order->get_type()
            || 'active' !== HOM_Order_Lifecycle::state($order)
            || in_array(
                $order->get_status(),
                ['checkout-draft', 'auto-draft', 'trash'],
                true
            )
            || !$order->get_items()
        ) {
            return new WP_Error(
                'invalid_order',
                'سفارش برای اطلاع‌رسانی معتبر نیست.'
            );
        }

        $settings = HOM_SMS_Settings::get();

        if (
            'live' === $settings['mode']
            && 'yes' === $order->get_meta(
                '_hom_explicit_test_order',
                true
            )
        ) {
            return new WP_Error(
                'test_order',
                'ارسال واقعی برای سفارش آزمایشی ممنوع است.'
            );
        }

        $name = trim(
            $order->get_billing_first_name()
            . ' '
            . $order->get_billing_last_name()
        );

        return self::dispatch(
            $event,
            $identity,
            [
                'customer_name' => $name ?: 'مشتری',
                'order_number' => $order->get_order_number(),
                'tracking_code' => $order->get_meta(
                    '_hom_shipping_tracking_code',
                    true
                ),
            ],
            $order->get_billing_phone(),
            $order->get_id()
        );
    }
}
