<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HOM_Order_Event_Schema {

    private const VERSION = '1';
    private const OPTION = 'hom_order_event_schema_version';

    public static function events_table() {
        global $wpdb;
        return $wpdb->prefix . 'hom_order_events';
    }

    public static function reads_table() {
        global $wpdb;
        return $wpdb->prefix . 'hom_order_event_reads';
    }

    public static function maybe_install() {

        if (self::VERSION === get_option(self::OPTION)) {
            return;
        }

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $events = self::events_table();
        $reads = self::reads_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE $events (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            event_key varchar(64) NOT NULL,
            event_type varchar(64) NOT NULL,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            source varchar(32) NOT NULL DEFAULT 'system',
            old_status varchar(32) NOT NULL DEFAULT '',
            new_status varchar(32) NOT NULL DEFAULT '',
            payload longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY order_event (order_id,id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) $charset;");

        dbDelta("CREATE TABLE $reads (
            user_id bigint(20) unsigned NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            last_event_id bigint(20) unsigned NOT NULL DEFAULT 0,
            read_at datetime NOT NULL,
            PRIMARY KEY  (user_id,order_id),
            KEY order_id (order_id)
        ) $charset;");

        foreach ([$events, $reads] as $table) {
            $found = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($table)
                )
            );

            if ($found !== $table) {
                throw new RuntimeException(
                    'Order event table installation failed.'
                );
            }
        }

        update_option(self::OPTION, self::VERSION, false);
    }
}
