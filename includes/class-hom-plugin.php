<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HOM_Plugin {

    private static $instance = null;

    private $booted = false;


    private function __construct() {
    }


    public static function instance() {

        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }


    public function boot() {

        if ($this->booted) {
            return;
        }

        $this->booted = true;

        try {
            HOM_Price_Stock_Schema::maybe_install();
        } catch (Throwable $e) {
            error_log(
                'HOM price history schema: ' . $e->getMessage()
            );
        }

        try {
            HOM_Order_Event_Schema::maybe_install();
        } catch (Throwable $e) {
            error_log('HOM order event schema installation failed.');
        }

        try {
            HOM_Abandoned_Cart_Schema::maybe_install();
        } catch (Throwable $e) {
            error_log('HOM abandoned cart schema installation failed.');
        }

        try {
            HOM_SMS_Schema::maybe_install();
        } catch (Throwable $e) {
            error_log('HOM SMS schema installation failed.');
        }

        HOM_Capabilities::maybe_sync();

        HOM_Router::register();
        HOM_Auth::register();
        HOM_Product_Images::register();
        HOM_Orders::register();
        HOM_Order_Event_Hooks::register();
        HOM_Order_Lifecycle::register();
        HOM_Abandoned_Cart_Hooks::register();
        HOM_SMS_Queue::register();
        HOM_SMS_Order_Hooks::register();
        HOM_Warehouse_Staff::register();
        HOM_Order_Documents::register();
        HOM_Seller_Settings::register();
        HOM_My_Account::register();
        HOM_Customer_Center::register();
        HOM_Product_Questions_Actions::register();
        HOM_Product_Reviews_Actions::register();

        /**
         * Fires after Owner Manager dependencies
         * and core services are ready.
         */
        do_action(
            'hom_loaded',
            $this
        );
    }
}
