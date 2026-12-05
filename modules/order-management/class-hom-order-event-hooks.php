<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HOM_Order_Event_Hooks {

    public static function register() {

        add_action(
            'woocommerce_after_order_object_save',
            [self::class, 'audit_saved'],
            100,
            1
        );


        add_action(
            'woocommerce_new_order',
            [self::class, 'order_created'],
            100,
            2
        );

        add_action(
            'woocommerce_order_status_changed',
            [self::class, 'status_changed'],
            100,
            4
        );

        add_action(
            'woocommerce_payment_complete',
            [self::class, 'payment_completed'],
            100,
            1
        );
    }

    public static function audit_saved($order) {

        if (!self::eligible($order)) {
            return;
        }

        $log = $order->get_meta(
            '_hom_order_audit_log',
            true
        );

        if (!is_array($log)) {
            return;
        }

        $allowed = [
            'assignee_changed',
            'price_updated',
            'price_corrected',
            'payment_confirmed',
            'payment_corrected',
            'b2b_customer_updated',
            'b2b_customer_corrected',
            'shipping_updated',
            'shipping_corrected',
            'warehouse_verified',
        ];

        foreach ($log as $entry) {

            if (
                !is_array($entry) ||
                empty($entry['event_id']) ||
                !in_array(
                    $entry['event'] ?? '',
                    $allowed,
                    true
                )
            ) {
                continue;
            }

            HOM_Order_Events::record(
                $order->get_id(),
                $entry['event'],
                [
                    'actor_id' => absint(
                        $entry['user_id'] ?? 0
                    ),
                    'source' => $entry['source'] ?? 'system',
                    'new_status' => $order->get_status(),
                ],
                'audit:' . $entry['event_id']
            );
        }
    }

    private static function eligible($order) {

        return $order instanceof WC_Order
            && 'shop_order' === $order->get_type()
            && !in_array(
                $order->get_status(),
                ['checkout-draft', 'auto-draft', 'trash'],
                true
            );
    }

    public static function order_created($order_id, $order = null) {

        $order = $order instanceof WC_Order
            ? $order
            : wc_get_order($order_id);

        if (!self::eligible($order)) {
            return;
        }

        HOM_Order_Events::record(
            $order_id,
            'order_created',
            [
                'source' => 'woocommerce',
                'new_status' => $order->get_status(),
            ],
            'creation'
        );
    }

    public static function status_changed(
        $order_id,
        $old_status,
        $new_status,
        $order
    ) {

        if (!self::eligible($order)) {
            return;
        }

        if (in_array(
            $old_status,
            ['checkout-draft', 'auto-draft', ''],
            true
        )) {
            self::order_created($order_id, $order);
            return;
        }

        if ($old_status === $new_status) {
            return;
        }

        HOM_Order_Events::record(
            $order_id,
            'status_changed',
            [
                'source' => 'woocommerce',
                'old_status' => $old_status,
                'new_status' => $new_status,
            ]
        );
    }

    public static function payment_completed($order_id) {

        $order = wc_get_order($order_id);

        if (!self::eligible($order)) {
            return;
        }

        $paid = $order->get_date_paid();

        if (!$paid) {
            return;
        }

        HOM_Order_Events::record(
            $order_id,
            'payment_completed',
            [
                'source' => 'woocommerce',
                'new_status' => $order->get_status(),
            ],
            'payment:' . $paid->getTimestamp()
        );
    }
}
