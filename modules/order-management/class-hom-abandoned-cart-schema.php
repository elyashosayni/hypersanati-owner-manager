<?php

defined('ABSPATH') || exit;

final class HOM_Abandoned_Cart_Schema {

    public const VERSION = '1';

    public const OPTION =
        'hom_abandoned_cart_schema_version';

    public static function table() {

        global $wpdb;

        return $wpdb->prefix . 'hom_abandoned_carts';
    }

    public static function history_table() {

        global $wpdb;

        return $wpdb->prefix . 'hom_abandoned_cart_history';
    }

    public static function maybe_install() {

        if (
            self::VERSION ===
            (string) get_option(self::OPTION, '')
        ) {
            return;
        }

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $history = self::history_table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            cart_key char(64) NOT NULL,
            cart_type varchar(20) NOT NULL,
            customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
            cart_status varchar(20) NOT NULL DEFAULT 'active',
            items longtext NOT NULL,
            items_hash char(64) NOT NULL,
            item_count int(10) unsigned NOT NULL DEFAULT 0,
            contact_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
            recovered_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            last_activity_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY cart_key (cart_key),
            KEY status_activity (cart_status,last_activity_at),
            KEY customer_type (customer_id,cart_type),
            KEY recovered_order (recovered_order_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$history} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            cart_id bigint(20) unsigned NOT NULL,
            event_type varchar(50) NOT NULL,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            payload longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY cart_event (cart_id,id),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) {$charset};");

        foreach ([$table, $history] as $expected) {

            $found = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($expected)
                )
            );

            if ($expected !== $found) {
                throw new RuntimeException(
                    'Abandoned cart table installation failed.'
                );
            }
        }

        update_option(
            self::OPTION,
            self::VERSION,
            false
        );
    }
}
