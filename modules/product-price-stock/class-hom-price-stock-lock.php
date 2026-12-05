<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Lock {

    private static function get_name(): string {

        global $wpdb;

        return 'hom_price_' . md5(
            DB_NAME . ':' . $wpdb->prefix
        );
    }

    public static function acquire(): bool {

        global $wpdb;

        $result = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 0)',
                self::get_name()
            )
        );

        return (string) $result === '1';
    }

    public static function release(): void {

        global $wpdb;

        $wpdb->get_var(
            $wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)',
                self::get_name()
            )
        );
    }

    public static function run(callable $callback) {

        if (!self::acquire()) {

            throw new RuntimeException(
                'عملیات دیگری در حال اجرا است. لطفاً منتظر بمانید.'
            );
        }

        try {

            return $callback();

        } finally {

            self::release();
        }
    }
}
