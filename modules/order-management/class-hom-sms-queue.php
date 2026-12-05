<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Queue {

    public const HOOK = 'hom_process_sms_message';
    public const GROUP = 'hom-order-management';

    public static function register() {

        add_action(
            self::HOOK,
            [self::class, 'process'],
            10,
            1
        );

        add_action(
            'init',
            [self::class, 'schedule_maintenance'],
            40
        );

        add_action(
            'hom_sms_queue_maintenance',
            [self::class, 'maintenance']
        );
    }

    public static function enqueue(
        $event,
        $recipient_type,
        $recipient,
        $message,
        $identity,
        $order_id = 0,
        $cart_id = 0
    ) {

        $settings = HOM_SMS_Settings::get();

        if (empty($settings['enabled'])) {

            return new WP_Error(
                'sms_disabled',
                'ارسال پیامک غیرفعال است.'
            );
        }

        $events = HOM_SMS_Settings::events();

        if (
            !isset($events[$event])
            || !in_array(
                $recipient_type,
                ['manager', 'customer'],
                true
            )
            || empty(
                $settings['events'][$event][$recipient_type]
            )
        ) {

            return new WP_Error(
                'sms_event_disabled',
                'این رویداد پیامکی غیرفعال است.'
            );
        }

        $recipient = HOM_SMS_Settings::normalize_mobile(
            $recipient
        );

        $message = trim(
            sanitize_textarea_field($message)
        );

        if (
            !$recipient
            || !$message
            || mb_strlen($message) > 1000
            || !is_string($identity)
            || '' === trim($identity)
        ) {

            return new WP_Error(
                'invalid_sms',
                'اطلاعات پیامک معتبر نیست.'
            );
        }

        $mode = $settings['mode'];

        if (!in_array($mode, ['test', 'live'], true)) {

            return new WP_Error(
                'invalid_sms_mode',
                'حالت ارسال معتبر نیست.'
            );
        }

        if (
            'live' === $mode
            && !HOM_SMS_Settings::live_allowed()
        ) {

            return new WP_Error(
                'live_blocked',
                'ارسال واقعی مجاز نیست.'
            );
        }

        if (
            !function_exists('as_schedule_single_action')
        ) {

            return new WP_Error(
                'scheduler_unavailable',
                'صف ارسال در دسترس نیست.'
            );
        }

        global $wpdb;

        $table = HOM_SMS_Schema::table();

        $key = hash(
            'sha256',
            wp_json_encode([
                $event,
                $recipient,
                $identity,
                absint($order_id),
                absint($cart_id),
                $mode,
            ])
        );

        $now = gmdate('Y-m-d H:i:s');

        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO {$table}
                    (
                        message_key,
                        event_type,
                        order_id,
                        cart_id,
                        recipient_type,
                        recipient,
                        message,
                        delivery_status,
                        delivery_mode,
                        actor_id,
                        created_at,
                        updated_at
                    )
                 VALUES (
                    %s, %s, %d, %d, %s, %s,
                    %s, 'queued', %s, %d, %s, %s
                 )
                 ON DUPLICATE KEY UPDATE
                    id = LAST_INSERT_ID(id)",
                $key,
                $event,
                absint($order_id),
                absint($cart_id),
                $recipient_type,
                $recipient,
                $message,
                $mode,
                get_current_user_id(),
                $now,
                $now
            )
        );

        if (false === $inserted) {

            return new WP_Error(
                'sms_storage_failed',
                'ثبت پیامک ناموفق بود.'
            );
        }

        $id = (int) $wpdb->insert_id;

        if (!$id) {

            return new WP_Error(
                'sms_id_missing',
                'شناسه پیامک ایجاد نشد.'
            );
        }

        $status = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT delivery_status FROM {$table}
                 WHERE id = %d",
                $id
            )
        );

        if ('queued' === $status) {

            $scheduled = as_has_scheduled_action(
                self::HOOK,
                [$id],
                self::GROUP
            );

            if (!$scheduled) {

                try {

                    $scheduled = as_schedule_single_action(
                        time() + 30,
                        self::HOOK,
                        [$id],
                        self::GROUP,
                        true
                    );

                } catch (Throwable $e) {

                    $scheduled = 0;
                }

                if (
                    !$scheduled
                    && !as_has_scheduled_action(
                        self::HOOK,
                        [$id],
                        self::GROUP
                    )
                ) {

                    return new WP_Error(
                        'sms_schedule_failed',
                        'پیامک ثبت شد اما زمان‌بندی آن ناموفق بود.',
                        ['message_id' => $id]
                    );
                }
            }
        }

        return $id;
    }

    public static function order_notification_is_current(
        array $row,
        $order
    ) {

        if (
            !($order instanceof WC_Order)
            || 'shop_order' !== $order->get_type()
            || (int) $row['order_id'] !== $order->get_id()
            || 'active' !== HOM_Order_Lifecycle::state($order)
            || in_array(
                $order->get_status(),
                ['checkout-draft', 'auto-draft', 'trash'],
                true
            )
        ) {
            return false;
        }

        if (
            'live' === $row['delivery_mode']
            && 'yes' === $order->get_meta(
                '_hom_explicit_test_order',
                true
            )
        ) {
            return false;
        }

        if (
            'customer' === $row['recipient_type']
            && HOM_SMS_Settings::normalize_mobile(
                $order->get_billing_phone()
            ) !== $row['recipient']
        ) {
            return false;
        }

        $status = $order->get_status();

        $preinvoice = 'yes' === $order->get_meta(
            '_hsb_is_preinvoice',
            true
        ) || 'hsb-preinvoice' === $order->get_created_via();

        switch ($row['event_type']) {

            case 'new_preinvoice':
                return $preinvoice
                    && !in_array(
                        $status,
                        ['cancelled', 'refunded'],
                        true
                    );

            case 'new_direct_order':
                return !$preinvoice
                    && !in_array(
                        $status,
                        ['cancelled', 'refunded'],
                        true
                    );

            case 'preinvoice_approved':
                return $preinvoice
                    && 'preinv-approved' === $status
                    && !$order->get_date_paid()
                    && (float) $order->get_total() > 0;

            case 'payment_completed':
                return (bool) $order->get_date_paid()
                    && (bool) $order->get_transaction_id()
                    && 'cod' !== $order->get_payment_method()
                    && (float) $order->get_total() > 0
                    && !in_array(
                        $status,
                        ['cancelled', 'refunded'],
                        true
                    );

            case 'order_on_hold':
                return 'on-hold' === $status;

            case 'payment_failed':
            case 'failed_payment_followup':
                return 'failed' === $status
                    && !$order->get_date_paid()
                    && !$order->get_transaction_id();

            case 'order_shipped':
                return 'hom-shipped' === $status
                    && (bool) $order->get_meta(
                        '_hom_warehouse_verified_at',
                        true
                    )
                    && (bool) $order->get_meta(
                        '_hom_shipped_at',
                        true
                    )
                    && (bool) $order->get_meta(
                        '_hom_shipping_tracking_code',
                        true
                    );

            case 'order_delivered':
                return 'completed' === $status
                    && (bool) $order->get_meta(
                        '_hom_delivered_at',
                        true
                    );

            case 'order_cancelled':
                return 'cancelled' === $status;

            case 'order_refunded':
                return 'refunded' === $status
                    && (float) $order->get_total_refunded() > 0
                    && (float) $order->get_total_refunded()
                        >= (float) $order->get_total();

            default:
                return false;
        }
    }

    public static function process($id) {

        global $wpdb;

        $id = absint($id);
        $table = HOM_SMS_Schema::table();

        $claimed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET delivery_status = 'processing',
                     attempts = attempts + 1,
                     updated_at = %s
                 WHERE id = %d
                   AND delivery_status = 'queued'",
                gmdate('Y-m-d H:i:s'),
                $id
            )
        );

        if (1 !== $claimed) {
            return false;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );

        if (!$row) {
            return false;
        }

        $cart_lock = false;

        if (in_array(
            $row['event_type'],
            ['abandoned_cart_followup', 'abandoned_cart_detected'],
            true
        )) {

            $cart_lock = HOM_Abandoned_Carts::contact_lock_name(
                (int) $row['cart_id']
            );

            if (
                !$cart_lock
                || '1' !== (string) $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT GET_LOCK(%s, 5)',
                        $cart_lock
                    )
                )
            ) {
                return self::finish(
                    $id,
                    'blocked',
                    'cart_lock_unavailable'
                );
            }
        }

        try {

            $settings = HOM_SMS_Settings::get();

            if (
                empty($settings['enabled'])
                || empty(
                    $settings['events']
                        [$row['event_type']]
                        [$row['recipient_type']]
                )
            ) {

                return self::finish(
                    $id,
                    'cancelled',
                    'disabled_before_processing'
                );
            }

            if ('manager' === $row['recipient_type']) {

                $allowed = array_column(
                    HOM_Staff_Directory::recipients(
                        $row['event_type']
                    ),
                    'mobile'
                );

                if (!in_array(
                    $row['recipient'],
                    $allowed,
                    true
                )) {
                    return self::finish(
                        $id,
                        'cancelled',
                        'staff_recipient_no_longer_allowed'
                    );
                }
            }

            if ('abandoned_cart_detected' === $row['event_type']) {

                $cart_table = HOM_Abandoned_Cart_Schema::table();

                $cart = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT cart_status, item_count, customer_id
                         FROM {$cart_table}
                         WHERE id = %d",
                        (int) $row['cart_id']
                    ),
                    ARRAY_A
                );

                if (
                    !$cart
                    || 'manager' !== $row['recipient_type']
                    || !empty($row['order_id'])
                    || 'abandoned' !== $cart['cart_status']
                    || !(int) $cart['item_count']
                    || !HOM_Abandoned_Carts::customer_contact_mobile(
                        $cart['customer_id']
                    )
                ) {
                    return self::finish(
                        $id,
                        'cancelled',
                        'cart_notification_no_longer_valid'
                    );
                }
            }

            if ('abandoned_cart_followup' === $row['event_type']) {

                $context = HOM_Abandoned_Carts::contact_context(
                    (int) $row['cart_id']
                );

                $valid = false;

                if (
                    $context
                    && 'customer' === $row['recipient_type']
                    && empty($row['order_id'])
                    && $context['mobile'] === $row['recipient']
                ) {

                    $history = HOM_Abandoned_Cart_Schema::history_table();

                    $records = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT payload FROM {$history}
                             WHERE cart_id = %d
                             AND event_type = %s",
                            (int) $row['cart_id'],
                            'followup_sms_queued'
                        ),
                        ARRAY_A
                    );

                    foreach ($records as $record) {

                        $payload = json_decode(
                            $record['payload'],
                            true
                        );

                        if (
                            is_array($payload)
                            && (int) ($payload['message_id'] ?? 0)
                                === $id
                            && (int) ($payload['consent_id'] ?? 0)
                                === $context['consent_id']
                            && (int) ($payload['customer_id'] ?? 0)
                                === $context['customer_id']
                            && ($payload['items_hash'] ?? '')
                                === $context['items_hash']
                            && ($payload['mode'] ?? '')
                                === $row['delivery_mode']
                        ) {
                            $valid = true;
                            break;
                        }
                    }
                }

                if (!$valid) {
                    return self::finish(
                        $id,
                        'blocked',
                        'cart_consent_not_verified'
                    );
                }
            }

            if (!empty($row['order_id'])) {

                $order = wc_get_order(
                    absint($row['order_id'])
                );

                if (!self::order_notification_is_current(
                    $row,
                    $order
                )) {

                    return self::finish(
                        $id,
                        'cancelled',
                        'order_notification_no_longer_valid'
                    );
                }
            }

            if ('test' === $row['delivery_mode']) {

                return self::finish(
                    $id,
                    'simulated',
                    ''
                );
            }

            if (
                'live' !== $row['delivery_mode']
                || 'live' !== $settings['mode']
                || !HOM_SMS_Settings::live_allowed()
            ) {

                return self::finish(
                    $id,
                    'blocked',
                    'live_delivery_not_allowed'
                );
            }

            try {

                $result = HOM_SMS_Kavenegar::send(
                    $row['recipient'],
                    $row['message']
                );

            } catch (Throwable $e) {

                return self::finish(
                    $id,
                    'uncertain',
                    'provider_exception'
                );
            }

            $status = $result['status'] ?? 'uncertain';

            if (!in_array(
                $status,
                ['accepted', 'failed', 'uncertain', 'blocked'],
                true
            )) {
                $status = 'uncertain';
            }

            return self::finish(
                $id,
                $status,
                $result['error_code'] ?? '',
                $result
            );

        } finally {

            if ($cart_lock) {

                $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT RELEASE_LOCK(%s)',
                        $cart_lock
                    )
                );
            }
        }

    }

    public static function reconcile_stale() {

        global $wpdb;

        $table = HOM_SMS_Schema::table();

        return $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET delivery_status = 'uncertain',
                     error_code = 'processing_interrupted',
                     updated_at = %s
                 WHERE delivery_status = 'processing'
                   AND updated_at < %s",
                gmdate('Y-m-d H:i:s'),
                gmdate(
                    'Y-m-d H:i:s',
                    time() - 900
                )
            )
        );
    }

    public static function maintenance() {

        self::reconcile_stale();

        if (
            !function_exists('as_has_scheduled_action')
            || !function_exists('as_schedule_single_action')
        ) {
            return;
        }

        global $wpdb;

        $table = HOM_SMS_Schema::table();

        $ids = $wpdb->get_col(
            "SELECT id FROM {$table}
             WHERE delivery_status = 'queued'
             ORDER BY id ASC
             LIMIT 100"
        );

        foreach ($ids as $id) {

            $id = (int) $id;

            if (!as_has_scheduled_action(
                self::HOOK,
                [$id],
                self::GROUP
            )) {

                as_schedule_single_action(
                    time() + 30,
                    self::HOOK,
                    [$id],
                    self::GROUP,
                    true
                );
            }
        }
    }

    public static function schedule_maintenance() {

        if (
            !function_exists('as_has_scheduled_action')
            || !function_exists('as_schedule_recurring_action')
        ) {
            return;
        }

        if (!as_has_scheduled_action(
            'hom_sms_queue_maintenance',
            [],
            self::GROUP
        )) {

            as_schedule_recurring_action(
                time() + 300,
                300,
                'hom_sms_queue_maintenance',
                [],
                self::GROUP,
                true
            );
        }
    }

    private static function finish(
        $id,
        $status,
        $error,
        array $provider = []
    ) {

        global $wpdb;

        $data = [
            'delivery_status' => $status,
            'error_code' => substr(
                sanitize_key($error),
                0,
                64
            ),
            'provider_message_id' => substr(
                sanitize_text_field(
                    $provider['provider_message_id'] ?? ''
                ),
                0,
                64
            ),
            'provider_code' => substr(
                sanitize_text_field(
                    $provider['provider_code'] ?? ''
                ),
                0,
                32
            ),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];

        if ('accepted' === $status) {
            $data['sent_at'] = gmdate('Y-m-d H:i:s');
        }

        return 1 === $wpdb->update(
            HOM_SMS_Schema::table(),
            $data,
            [
                'id' => $id,
                'delivery_status' => 'processing',
            ]
        );
    }
}
