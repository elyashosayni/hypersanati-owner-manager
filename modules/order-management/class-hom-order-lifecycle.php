<?php

defined('ABSPATH') || exit;

final class HOM_Order_Lifecycle {

    public const META_STATE = '_hom_order_lifecycle_state';

    public static function can_manage() {

        return is_user_logged_in()
            && current_user_can(
                HOM_Capabilities::CAP_ACCESS_PANEL
            )
            && current_user_can(
                HOM_Capabilities::CAP_VIEW_ORDERS
            )
            && current_user_can(
                HOM_Capabilities::CAP_MANAGE_PREINVOICES
            );
    }

    public static function state($order) {

        if (!($order instanceof WC_Order)) {
            return 'invalid';
        }

        $state = $order->get_meta(self::META_STATE, true);

        return in_array($state, ['archived', 'trashed'], true)
            ? $state
            : 'active';
    }

    public static function protection_reasons($order) {

        if (
            !($order instanceof WC_Order)
            || 'shop_order' !== $order->get_type()
        ) {
            return ['پرونده معتبر نیست.'];
        }

        $reasons = [];

        if (
            $order->is_paid()
            || $order->get_date_paid()
            || $order->get_transaction_id()
            || $order->get_date_completed()
            || in_array(
                $order->get_status(),
                [
                    'processing',
                    'hom-ready',
                    'hom-shipped',
                    'completed',
                    'refunded',
                ],
                true
            )
        ) {
            $reasons[] =
                'این پرونده وارد چرخه مالی یا اجرایی شده است. ادامه پردازش را از بخش پرداخت، ارسال یا تحویل پیگیری کنید. بازگشت به مراحل قبل از پرداخت مجاز نیست.';
        }

        if (
            $order->get_refunds()
            || (float) $order->get_total_refunded() > 0
        ) {
            $reasons[] = 'این پرونده دارای سابقه استرداد وجه است. سوابق مالی باید محفوظ بمانند و برای خرید مجدد باید پرونده جدید ایجاد شود.';
        }


        if (
            $order->get_meta('zibal_payment_ref_number', true)
            || $order->get_meta('zibal_payment_card_number', true)
        ) {
            $reasons[] =
                'این پرونده دارای سابقه تراکنش بانکی است. وضعیت پرداخت را در بخش مالی و پنل درگاه بررسی کنید. لغو یا حذف مستقیم مجاز نیست.';
        }

        if (
            'wc_zibal' === $order->get_payment_method()
            && in_array(
                $order->get_status(),
                [
                    'pending',
                    'preinv-approved',
                    'on-hold',
                    'failed',
                    'cancelled',
                ],
                true
            )
        ) {
            $reasons[] =
                'ابتدا وضعیت تراکنش را در پنل زیبال بررسی کنید. تا زمان فراهم شدن امکان تطبیق معتبر تراکنش بانکی، لغو، حذف و فعال‌سازی مجدد این پرونده مسدود است.';
        }

        $payment = HOM_Orders::manual_payment_data($order);

        if (
            !empty($payment['amount'])
            || !empty($payment['reference'])
            || !empty($payment['confirmed_at'])
            || !empty($payment['confirmed_by'])
        ) {
            $reasons[] = 'این پرونده دارای سابقه پرداخت دستی است. در صورت وجود اشتباه، از مسیر اصلاح اطلاعات پرداخت اقدام کنید.';
        }

        $fulfillment = HOM_Orders::fulfillment_data($order);

        if (
            !empty($fulfillment['tracking_code'])
            || $order->get_meta('_hom_ready_at', true)
            || $order->get_meta('_hom_shipped_at', true)
            || $order->get_meta('_hom_delivered_at', true)
            || $order->get_meta('_hom_warehouse_verified_at', true)
        ) {
            $reasons[] = 'این پرونده دارای سابقه انبار یا ارسال است. ادامه عملیات باید از مسیر انبارداری، ارسال و تحویل انجام شود.';
        }

        $protected_events = [
            'payment_confirmed',
            'payment_corrected',
            'warehouse_verified',
            'order_ready',
            'order_shipped',
            'order_delivered',
        ];

        foreach (HOM_Order_Audit::get($order) as $entry) {

            if (
                in_array(
                    $entry['event'] ?? '',
                    $protected_events,
                    true
                )
            ) {
                $reasons[] =
                    'سوابق مالی یا اجرایی این پرونده باید محفوظ بمانند. حذف یا بازگردانی به مراحل پیش از پرداخت مجاز نیست.';

                break;
            }
        }

        return array_values(array_unique($reasons));
    }


    public static function reactivation_status($order) {

        if (
            !($order instanceof WC_Order)
            || 'cancelled' !== $order->get_status()
            || 'active' !== self::state($order)
            || self::protection_reasons($order)
        ) {
            return '';
        }

        global $wpdb;

        $event = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT event_type, old_status, new_status
                 FROM {$wpdb->prefix}hom_order_events
                 WHERE order_id = %d
                   AND event_type IN (
                       'status_changed',
                       'lifecycle_cancel'
                   )
                 ORDER BY id DESC
                 LIMIT 1",
                $order->get_id()
            ),
            ARRAY_A
        );

        if (
            !$event
            || 'lifecycle_cancel' !== $event['event_type']
            || 'cancelled' !== $event['new_status']
        ) {
            return '';
        }

        $previous = $event['old_status'];

        $is_preinvoice =
            'yes' === $order->get_meta(
                '_hsb_is_preinvoice',
                true
            )
            || 'hsb-preinvoice' === $order->get_created_via();

        if (
            $is_preinvoice
            && 'preinvoice-review' === $previous
        ) {
            return 'preinvoice-review';
        }

        if ('on-hold' === $previous) {
            return 'on-hold';
        }

        if (
            in_array(
                $previous,
                ['pending', 'failed', 'preinv-approved'],
                true
            )
        ) {
            return 'on-hold';
        }

        return '';
    }


    public static function can_permanently_delete($order) {

        return self::can_manage()
            && $order instanceof WC_Order
            && 'shop_order' === $order->get_type()
            && 'cancelled' === $order->get_status()
            && 'trashed' === self::state($order)
            && 'yes' === $order->get_meta(
                '_hom_explicit_test_order',
                true
            )
            && !self::protection_reasons($order);
    }

    public static function allowed_actions($order) {

        if (!self::can_manage()) {
            return [];
        }

        if (!empty(self::protection_reasons($order))) {
            return [];
        }

        $state = self::state($order);
        $status = $order->get_status();

        if (
            !in_array(
                $status,
                [
                    'preinvoice-review',
                    'preinv-approved',
                    'pending',
                    'on-hold',
                    'failed',
                    'cancelled',
                ],
                true
            )
        ) {
            return [];
        }

        if ('trashed' === $state) {

            $actions = ['restore'];

            if (self::can_permanently_delete($order)) {
                $actions[] = 'delete_permanently';
            }

            return $actions;
        }

        if ('archived' === $state) {
            return ['restore', 'trash'];
        }

        if ('cancelled' === $status) {

            $actions = ['archive', 'trash'];

            if (self::reactivation_status($order)) {
                array_unshift($actions, 'reactivate');
            }

            return $actions;
        }

        return ['cancel'];
    }

    public static function execute(
        $order_id,
        $action,
        $reason = '',
        $confirmation = ''
    ) {

        if (!self::can_manage()) {
            return new WP_Error(
                'forbidden',
                'دسترسی غیرمجاز.'
            );
        }

        $order_id = absint($order_id);
        $action = sanitize_key($action);
        $reason = trim(sanitize_textarea_field($reason));

        if (!$order_id || !$reason) {
            return new WP_Error(
                'invalid_request',
                'شناسه پرونده و دلیل عملیات الزامی است.'
            );
        }

        if (mb_strlen($reason) > 1000) {
            return new WP_Error(
                'invalid_reason',
                'دلیل عملیات بیش از حد طولانی است.'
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
                'پرونده در حال پردازش است. دوباره تلاش کنید.'
            );
        }

        try {

            $order = wc_get_order($order_id);

            if (
                !($order instanceof WC_Order)
                || 'shop_order' !== $order->get_type()
            ) {
                return new WP_Error(
                    'not_found',
                    'پرونده پیدا نشد.'
                );
            }

            $order->read_meta_data(true);

            if (
                !in_array(
                    $action,
                    self::allowed_actions($order),
                    true
                )
            ) {
                return new WP_Error(
                    'action_not_allowed',
                    'این عملیات برای وضعیت فعلی پرونده مجاز نیست.'
                );
            }


            if ('delete_permanently' === $action) {

                if (
                    !self::can_permanently_delete($order)
                    || 'DELETE-' . $order_id !== $confirmation
                ) {
                    return new WP_Error(
                        'delete_confirmation_required',
                        'تأیید نهایی حذف دائمی معتبر نیست.'
                    );
                }

                $event_id = HOM_Order_Events::record(
                    $order_id,
                    'lifecycle_permanent_delete_requested',
                    [
                        'actor_id' => get_current_user_id(),
                        'source' => 'owner-panel',
                        'old_status' => 'cancelled',
                        'payload' => [
                            'old_state' => 'trashed',
                            'reason' => $reason,
                            'explicit_test_order' => true,
                        ],
                    ]
                );

                if (!$event_id) {
                    return new WP_Error(
                        'delete_audit_failed',
                        'ثبت سابقه حذف ممکن نشد. پرونده حذف نشد.'
                    );
                }

                $order->delete(true);

                if (wc_get_order($order_id)) {
                    return new WP_Error(
                        'delete_failed',
                        'حذف دائمی کامل نشد.'
                    );
                }

                $completed_event = HOM_Order_Events::record(
                    $order_id,
                    'lifecycle_permanent_deleted',
                    [
                        'actor_id' => get_current_user_id(),
                        'source' => 'owner-panel',
                        'old_status' => 'cancelled',
                        'payload' => [
                            'request_event_id' => $event_id,
                            'reason' => $reason,
                        ],
                    ]
                );

                return [
                    'order_id' => $order_id,
                    'action' => $action,
                    'state' => 'trashed',
                    'status' => 'cancelled',
                    'audit_complete' => (bool) $completed_event,
                    'message' => $completed_event
                        ? 'پرونده آزمایشی برای همیشه حذف شد.'
                        : 'پرونده حذف شد؛ ثبت نهایی سابقه نیازمند بررسی است.',
                ];
            }

            $old_state = self::state($order);
            $old_status = $order->get_status();

            $new_state = $old_state;
            $new_status = $old_status;

            $labels = [
                'cancel' => 'لغو پرونده',
                'reactivate' => 'فعال‌سازی مجدد پرونده',
                'archive' => 'بایگانی پرونده',
                'trash' => 'انتقال پرونده به سطل زباله',
                'restore' => 'بازگردانی پرونده',
            ];

            switch ($action) {

                case 'cancel':
                    $new_status = 'cancelled';
                    break;

                case 'reactivate':

                    $new_status =
                        self::reactivation_status($order);

                    if (!$new_status) {
                        return new WP_Error(
                            'reactivation_not_allowed',
                            'بازگردانی پرونده به مرحله معتبر امکان‌پذیر نیست.'
                        );
                    }

                    $new_state = 'active';

                    break;

                case 'archive':
                    $new_state = 'archived';
                    break;

                case 'trash':
                    $new_state = 'trashed';
                    break;

                case 'restore':

                    $previous = $order->get_meta(
                        '_hom_order_lifecycle_previous_state',
                        true
                    );

                    $new_state = (
                        'trashed' === $old_state
                        && 'archived' === $previous
                    ) ? 'archived' : 'active';

                    break;
            }

            $order->update_meta_data(
                self::META_STATE,
                $new_state
            );

            $order->update_meta_data(
                '_hom_order_lifecycle_previous_state',
                $old_state
            );

            $order->update_meta_data(
                '_hom_order_lifecycle_updated_at',
                current_time('mysql', true)
            );

            $order->update_meta_data(
                '_hom_order_lifecycle_updated_by',
                get_current_user_id()
            );

            HOM_Order_Audit::record(
                $order,
                'lifecycle_' . $action,
                get_current_user_id(),
                $labels[$action],
                [
                    'source' => 'owner-panel',
                    'reason' => $reason,
                    'changes' => [
                        [
                            'field' => 'مرحله پرونده',
                            'before' => HOM_Orders::status_label($old_status),
                            'after' => HOM_Orders::status_label($new_status),
                        ],
                        [
                            'field' => 'وضعیت نگهداری پرونده',
                            'before' => $old_state,
                            'after' => $new_state,
                        ],
                    ],
                ]
            );

            if ($new_status !== $old_status) {

                $order->set_status(
                    $new_status,
                    $labels[$action]
                );
            }

            $order->save();

            HOM_Order_Events::record(
                $order_id,
                'lifecycle_' . $action,
                [
                    'actor_id' => get_current_user_id(),
                    'source' => 'owner-panel',
                    'old_status' => $old_status,
                    'new_status' => $new_status,
                    'payload' => [
                        'old_state' => $old_state,
                        'new_state' => $new_state,
                        'reason' => $reason,
                    ],
                ]
            );

            return [
                'order_id' => $order_id,
                'action' => $action,
                'state' => $new_state,
                'status' => $new_status,
                'message' => $labels[$action]
                    . ' با موفقیت انجام شد.',
            ];

        } catch (Throwable $e) {

            return new WP_Error(
                'lifecycle_error',
                'عملیات کامل نشد. وضعیت پرونده را بررسی کنید.'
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


    public static function handle_request() {

        if (!self::can_manage()) {

            wp_send_json_error(
                ['message' => 'دسترسی غیرمجاز.'],
                403
            );
        }

        if (
            'POST' !== strtoupper(
                $_SERVER['REQUEST_METHOD'] ?? ''
            )
        ) {
            wp_send_json_error(
                ['message' => 'درخواست نامعتبر.'],
                405
            );
        }

        $order_id = absint($_POST['order_id'] ?? 0);

        $nonce = isset($_POST['nonce'])
            && is_string($_POST['nonce'])
            ? sanitize_text_field(
                wp_unslash($_POST['nonce'])
            )
            : '';

        if (
            !$order_id
            || !wp_verify_nonce(
                $nonce,
                'hom_order_lifecycle_' . $order_id
            )
        ) {
            wp_send_json_error(
                ['message' => 'اعتبار درخواست منقضی شده است.'],
                403
            );
        }

        $action = isset($_POST['operation'])
            && is_string($_POST['operation'])
            ? sanitize_key(
                wp_unslash($_POST['operation'])
            )
            : '';

        $reason = isset($_POST['reason'])
            && is_string($_POST['reason'])
            ? sanitize_textarea_field(
                wp_unslash($_POST['reason'])
            )
            : '';

        if (
            !in_array(
                $action,
                [
                    'cancel',
                    'archive',
                    'trash',
                    'restore',
                    'reactivate',
                    'delete_permanently',
                ],
                true
            )
        ) {
            wp_send_json_error(
                ['message' => 'عملیات نامعتبر است.'],
                400
            );
        }

        $confirmation = isset($_POST['confirmation'])
            && is_string($_POST['confirmation'])
            ? sanitize_text_field(
                wp_unslash($_POST['confirmation'])
            )
            : '';

        $result = self::execute(
            $order_id,
            $action,
            $reason,
            $confirmation
        );

        if (is_wp_error($result)) {

            wp_send_json_error(
                [
                    'code' => $result->get_error_code(),
                    'message' => $result->get_error_message(),
                ],
                409
            );
        }

        wp_send_json_success($result);
    }


    public static function register() {

        add_action(
            'woocommerce_payment_complete',
            [self::class, 'recover_paid_order'],
            20,
            1
        );

        add_action(
            'woocommerce_order_status_changed',
            [self::class, 'recover_paid_order'],
            20,
            1
        );
    }

    public static function recover_paid_order($order_id) {

        $order = wc_get_order($order_id);

        if (
            !($order instanceof WC_Order)
            || 'shop_order' !== $order->get_type()
        ) {
            return;
        }

        $old_state = self::state($order);

        if ('active' === $old_state) {
            return;
        }

        if (
            !$order->is_paid()
            && !$order->get_date_paid()
        ) {
            return;
        }

        $order->update_meta_data(
            self::META_STATE,
            'active'
        );

        $order->update_meta_data(
            '_hom_order_lifecycle_previous_state',
            $old_state
        );

        $order->update_meta_data(
            '_hom_order_lifecycle_updated_at',
            current_time('mysql', true)
        );

        $order->update_meta_data(
            '_hom_order_lifecycle_updated_by',
            0
        );

        HOM_Order_Audit::record(
            $order,
            'lifecycle_payment_recovery',
            0,
            'بازگردانی خودکار پرونده به چرخه فعال فروش',
            [
                'source' => 'system',
                'reason' => 'ثبت پرداخت یا ورود پرونده به وضعیت مالی محافظت‌شده',
            ]
        );

        $order->save();

        HOM_Order_Events::record(
            $order_id,
            'lifecycle_payment_recovery',
            [
                'actor_id' => 0,
                'source' => 'system',
                'new_status' => $order->get_status(),
                'payload' => [
                    'old_state' => $old_state,
                    'new_state' => 'active',
                ],
            ]
        );
    }

}
