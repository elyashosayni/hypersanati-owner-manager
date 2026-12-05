<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Order_Hooks {

    public static function register() {

        add_action(
            'woocommerce_checkout_order_processed',
            [self::class, 'checkout'],
            120,
            3
        );

        add_action(
            'woocommerce_store_api_checkout_order_processed',
            [self::class, 'direct_order'],
            120,
            1
        );

        add_action(
            'woocommerce_order_status_changed',
            [self::class, 'status_changed'],
            120,
            4
        );

        add_action(
            'woocommerce_payment_complete',
            [self::class, 'payment_completed'],
            120,
            1
        );

        add_action(
            'hsb_preinvoice_approved_sms',
            [self::class, 'preinvoice_approved'],
            120,
            2
        );
    }

    private static function eligible($order) {

        return !empty(HOM_SMS_Settings::get()['enabled'])
            && $order instanceof WC_Order
            && $order->get_id()
            && 'shop_order' === $order->get_type()
            && 'active' === HOM_Order_Lifecycle::state($order)
            && !in_array(
                $order->get_status(),
                ['checkout-draft', 'auto-draft', 'trash'],
                true
            )
            && !empty($order->get_items());
    }

    private static function is_preinvoice($order) {

        return 'yes' === $order->get_meta(
            '_hsb_is_preinvoice',
            true
        ) || 'hsb-preinvoice' === $order->get_created_via();
    }

    private static function notify(
        $event,
        $identity,
        $order
    ) {

        if (!self::eligible($order)) {
            return;
        }

        try {

            $result = HOM_SMS_Dispatcher::order(
                $event,
                $identity,
                $order
            );

            if (
                is_wp_error($result)
                || !empty($result['errors'])
            ) {
                error_log(
                    'HOM SMS dispatch incomplete: '
                    . $event
                    . ' order='
                    . absint($order->get_id())
                );
            }

        } catch (Throwable $e) {

            error_log(
                'HOM SMS dispatch failed: '
                . $event
            );
        }
    }

    public static function checkout(
        $order_id,
        $posted_data,
        $order
    ) {

        self::direct_order($order);
    }

    public static function direct_order($order) {

        if (
            !self::eligible($order)
            || self::is_preinvoice($order)
            || !in_array(
                $order->get_created_via(),
                ['checkout', 'store-api'],
                true
            )
        ) {
            return;
        }

        self::notify(
            'new_direct_order',
            'direct-created',
            $order
        );
    }

    public static function preinvoice_approved(
        $order_id,
        $order = null
    ) {

        $order = $order instanceof WC_Order
            ? $order
            : wc_get_order($order_id);

        if (
            !self::eligible($order)
            || !self::is_preinvoice($order)
            || 'preinv-approved' !== $order->get_status()
            || (float) $order->get_total() <= 0
        ) {
            return;
        }

        self::notify(
            'preinvoice_approved',
            'approved:' . $order->get_meta(
                '_hsb_preinvoice_approved_at',
                true
            ),
            $order
        );
    }

    public static function payment_completed($order_id) {

        $order = wc_get_order($order_id);

        if (
            !self::eligible($order)
            || !$order->get_date_paid()
            || !$order->get_transaction_id()
            || 'cod' === $order->get_payment_method()
            || (float) $order->get_total() <= 0
        ) {
            return;
        }

        self::notify(
            'payment_completed',
            'paid:' . $order->get_date_paid()->getTimestamp(),
            $order
        );
    }

    public static function status_changed(
        $order_id,
        $old_status,
        $new_status,
        $order
    ) {

        if (
            !self::eligible($order)
            || $old_status === $new_status
        ) {
            return;
        }

        if (
            'preinvoice-review' === $new_status
            && 'cancelled' !== $old_status
            && self::is_preinvoice($order)
        ) {

            self::notify(
                'new_preinvoice',
                'preinvoice-created',
                $order
            );

            return;
        }

        if ('hom-shipped' === $new_status) {

            if (
                'hom-ready' !== $old_status
                || !$order->get_meta('_hom_warehouse_verified_at', true)
                || !$order->get_meta('_hom_shipped_at', true)
                || !$order->get_meta('_hom_shipping_tracking_code', true)
            ) {
                return;
            }

            self::notify(
                'order_shipped',
                'shipped:' . $order->get_meta(
                    '_hom_shipped_at',
                    true
                ),
                $order
            );

            return;
        }

        if ('completed' === $new_status) {

            if (
                'hom-shipped' !== $old_status
                || !$order->get_meta('_hom_delivered_at', true)
            ) {
                return;
            }

            self::notify(
                'order_delivered',
                'delivered:' . $order->get_meta(
                    '_hom_delivered_at',
                    true
                ),
                $order
            );

            return;
        }

        $events = [
            'on-hold' => 'order_on_hold',
            'failed' => 'payment_failed',
            'cancelled' => 'order_cancelled',
            'refunded' => 'order_refunded',
        ];

        if (!isset($events[$new_status])) {
            return;
        }

        if (
            'failed' === $new_status
            && (
                $order->get_date_paid()
                || $order->get_transaction_id()
            )
        ) {
            return;
        }

        if (
            'refunded' === $new_status
            && (
                (float) $order->get_total_refunded() <= 0
                || (float) $order->get_total_refunded()
                    < (float) $order->get_total()
            )
        ) {
            return;
        }

        self::notify(
            $events[$new_status],
            'status:' . $new_status,
            $order
        );
    }
}
