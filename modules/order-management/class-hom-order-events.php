<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HOM_Order_Events {

    public static function record(
        $order_id,
        $event_type,
        $data = [],
        $event_key = ''
    ) {
        global $wpdb;

        $order_id = absint($order_id);
        $event_type = substr(sanitize_key($event_type), 0, 64);

        if (!$order_id || !$event_type) {
            return 0;
        }

        $event_key = hash(
            'sha256',
            $event_key
                ? $order_id . ':' . $event_type . ':' . $event_key
                : wp_generate_uuid4()
        );

        $table = HOM_Order_Event_Schema::events_table();

        $payload = wp_json_encode(
            $data['payload'] ?? [],
            JSON_UNESCAPED_UNICODE
        );

        if (false === $payload) {
            return 0;
        }

        $result = $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO $table
                (order_id,event_key,event_type,actor_id,source,
                old_status,new_status,payload,created_at)
                VALUES (%d,%s,%s,%d,%s,%s,%s,%s,%s)
                ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
                $order_id,
                $event_key,
                $event_type,
                absint($data['actor_id'] ?? get_current_user_id()),
                substr(sanitize_key($data['source'] ?? 'system'), 0, 32),
                substr(sanitize_key($data['old_status'] ?? ''), 0, 32),
                substr(sanitize_key($data['new_status'] ?? ''), 0, 32),
                $payload,
                current_time('mysql', true)
            )
        );

        if (false === $result) {
            return 0;
        }

        return absint($wpdb->insert_id);
    }

    public static function latest_event_id($order_id) {
        global $wpdb;

        $table = HOM_Order_Event_Schema::events_table();

        return absint(
            $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT MAX(id) FROM $table WHERE order_id = %d",
                    absint($order_id)
                )
            )
        );
    }

    public static function unread_order_ids() {
        global $wpdb;

        if (!current_user_can(HOM_Capabilities::CAP_VIEW_ORDERS)) {
            return [];
        }

        $user_id = get_current_user_id();

        if (!$user_id) {
            return [];
        }

        $events = HOM_Order_Event_Schema::events_table();
        $reads = HOM_Order_Event_Schema::reads_table();

        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT e.order_id
                FROM $events e
                LEFT JOIN $reads r
                    ON r.order_id = e.order_id
                    AND r.user_id = %d
                GROUP BY e.order_id
                HAVING MAX(e.id) > COALESCE(MAX(r.last_event_id), 0)",
                $user_id
            )
        );

        return array_map('absint', (array) $ids);
    }

    public static function mark_read($order_id, $event_id) {
        global $wpdb;

        if (!current_user_can(HOM_Capabilities::CAP_VIEW_ORDERS)) {
            return false;
        }

        $user_id = get_current_user_id();
        $order_id = absint($order_id);
        $event_id = absint($event_id);

        if (!$user_id || !$order_id || !$event_id) {
            return false;
        }

        $events = HOM_Order_Event_Schema::events_table();
        $reads = HOM_Order_Event_Schema::reads_table();

        $valid = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM $events
                WHERE id = %d AND order_id = %d",
                $event_id,
                $order_id
            )
        );

        if (!$valid) {
            return false;
        }

        return false !== $wpdb->query(
            $wpdb->prepare(
                "INSERT INTO $reads
                (user_id,order_id,last_event_id,read_at)
                VALUES (%d,%d,%d,%s)
                ON DUPLICATE KEY UPDATE
                last_event_id = GREATEST(
                    last_event_id,
                    VALUES(last_event_id)
                ),
                read_at = VALUES(read_at)",
                $user_id,
                $order_id,
                $event_id,
                current_time('mysql', true)
            )
        );
    }
}
