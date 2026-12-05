<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Schema {

    const VERSION = '1.2.0';
    const VERSION_OPTION = 'hom_price_stock_db_version';

    public static function jobs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'hom_price_jobs';
    }

    public static function items_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'hom_price_job_items';
    }

    public static function install(): void {

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $jobs = self::jobs_table();
        $items = self::items_table();
        $charset = $wpdb->get_charset_collate();

        $jobs_sql = "CREATE TABLE $jobs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_uuid char(36) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            user_name varchar(191) NOT NULL,
            operation varchar(40) NOT NULL,
            operation_value varchar(64) NOT NULL DEFAULT '',
            selection_scope varchar(20) NOT NULL,
            currency varchar(10) NOT NULL,
            price_decimals smallint unsigned NOT NULL DEFAULT 0,
            old_usd_rate bigint(20) unsigned DEFAULT NULL,
            new_usd_rate bigint(20) unsigned DEFAULT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending',
            total_count int unsigned NOT NULL DEFAULT 0,
            success_count int unsigned NOT NULL DEFAULT 0,
            failed_count int unsigned NOT NULL DEFAULT 0,
            skipped_count int unsigned NOT NULL DEFAULT 0,
            parent_job_id bigint(20) unsigned DEFAULT NULL,
            restore_mode varchar(20) DEFAULT NULL,
            confirmed_by_user_id bigint(20) unsigned DEFAULT NULL,
            confirmed_by_user_name varchar(255) DEFAULT NULL,
            confirmed_at datetime DEFAULT NULL,
            confirmation_version varchar(30) DEFAULT NULL,
            created_at datetime NOT NULL,
            started_at datetime DEFAULT NULL,
            finished_at datetime DEFAULT NULL,
            updated_at datetime NOT NULL,
            expires_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY job_uuid (job_uuid),
            KEY user_id (user_id),
            KEY status (status),
            KEY created_at (created_at),
            KEY parent_job_id (parent_job_id)
        ) ENGINE=InnoDB $charset;";

        $items_sql = "CREATE TABLE $items (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_id bigint(20) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            product_name text NOT NULL,
            sku varchar(191) NOT NULL DEFAULT '',
            old_price decimal(24,8) NOT NULL,
            old_regular_price varchar(64) NOT NULL DEFAULT '',
            old_sale_price varchar(64) NOT NULL DEFAULT '',
            new_price decimal(24,8) NOT NULL,
            raw_price decimal(24,8) NOT NULL,
            rounding_difference decimal(24,8) NOT NULL DEFAULT 0,
            status varchar(30) NOT NULL DEFAULT 'pending',
            rollback_status varchar(30) NOT NULL DEFAULT 'none',
            source_item_id bigint(20) unsigned DEFAULT NULL,
            restore_target_price decimal(24,8) DEFAULT NULL,
            conflict_price decimal(24,8) DEFAULT NULL,
            conflict_reason text DEFAULT NULL,
            conflict_decision varchar(30) DEFAULT NULL,
            decision_user_id bigint(20) unsigned DEFAULT NULL,
            decision_at datetime DEFAULT NULL,
            error_message text DEFAULT NULL,
            processed_at datetime DEFAULT NULL,
            rolled_back_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY job_product (job_id,product_id),
            KEY product_id (product_id),
            KEY job_status (job_id,status),
            KEY source_item_id (source_item_id)
        ) ENGINE=InnoDB $charset;";

        dbDelta($jobs_sql);
        dbDelta($items_sql);

        foreach ([$jobs, $items] as $table) {

            $found = $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($table)
                )
            );

            if ($found !== $table) {
                throw new RuntimeException(
                    'Price history table creation failed: ' . $table
                );
            }
        }

        update_option(
            self::VERSION_OPTION,
            self::VERSION,
            false
        );
    }

    public static function maybe_install(): void {

        if (
            get_option(self::VERSION_OPTION) !== self::VERSION
        ) {
            self::install();
        }
    }
}
