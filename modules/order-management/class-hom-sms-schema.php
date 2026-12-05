<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Schema {

    private const VERSION = '1';
    private const OPTION = 'hom_sms_schema_version';

    public static function table() {

        global $wpdb;

        return $wpdb->prefix . 'hom_sms_messages';
    }

    public static function maybe_install() {

        if (self::VERSION === get_option(self::OPTION)) {
            return;
        }

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $charset = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            message_key char(64) NOT NULL,
            event_type varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            cart_id bigint(20) unsigned NOT NULL DEFAULT 0,
            recipient_type varchar(20) NOT NULL,
            recipient varchar(24) NOT NULL,
            message text NOT NULL,
            delivery_status varchar(24) NOT NULL DEFAULT 'queued',
            delivery_mode varchar(16) NOT NULL DEFAULT 'test',
            provider varchar(32) NOT NULL DEFAULT 'kavenegar',
            provider_message_id varchar(64) NOT NULL DEFAULT '',
            provider_code varchar(32) NOT NULL DEFAULT '',
            error_code varchar(64) NOT NULL DEFAULT '',
            attempts smallint unsigned NOT NULL DEFAULT 0,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            sent_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY message_key (message_key),
            KEY delivery_status (delivery_status,created_at),
            KEY order_id (order_id),
            KEY cart_id (cart_id),
            KEY event_type (event_type)
        ) $charset;");

        $found = $wpdb->get_var(
            $wpdb->prepare(
                'SHOW TABLES LIKE %s',
                $wpdb->esc_like($table)
            )
        );

        if ($found !== $table) {

            throw new RuntimeException(
                'SMS table installation failed.'
            );
        }

        update_option(self::OPTION, self::VERSION, false);
    }
}
