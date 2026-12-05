<?php
/**
 * Plugin Name: HyperSanati Owner Manager
 * Author: الیاس رمرودی حسینی
 * Author URI: https://elyashosayni.com/
 * Plugin URI: https://olfatbearing.com
 * Description: Scalable frontend business management panel for HyperSanati WooCommerce.
 * Version: 0.7.0
 * Text Domain: hypersanati-owner-manager
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce, hsb-auth
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HOM_VERSION', '0.7.0');
define('HOM_PATH', plugin_dir_path(__FILE__));
define('HOM_URL', plugin_dir_url(__FILE__));
define('HOM_BASENAME', plugin_basename(__FILE__));

require_once HOM_PATH . 'includes/class-hom-dependencies.php';
require_once HOM_PATH . 'includes/class-hom-capabilities.php';
require_once HOM_PATH . 'includes/class-hom-router.php';
require_once HOM_PATH . 'includes/class-hom-auth.php';
require_once HOM_PATH . 'includes/class-hom-products.php';
require_once HOM_PATH . 'includes/class-hom-orders.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-event-schema.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-events.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-event-hooks.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-stage-guide.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-lifecycle.php';
require_once HOM_PATH . 'modules/order-management/class-hom-order-followup.php';
require_once HOM_PATH . 'modules/order-management/class-hom-abandoned-cart-schema.php';
require_once HOM_PATH . 'modules/order-management/class-hom-abandoned-carts.php';
require_once HOM_PATH . 'modules/order-management/class-hom-abandoned-cart-hooks.php';
require_once HOM_PATH . 'modules/order-management/class-hom-abandoned-cart-view.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-schema.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-settings.php';
require_once HOM_PATH . 'modules/order-management/class-hom-staff-directory.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-kavenegar.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-queue.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-dispatcher.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-order-hooks.php';
require_once HOM_PATH . 'modules/order-management/class-hom-sms-view.php';
require_once HOM_PATH . 'includes/class-hom-product-questions.php';
require_once HOM_PATH . 'includes/class-hom-product-questions-actions.php';
require_once HOM_PATH . 'includes/class-hom-product-questions-ajax.php';
require_once HOM_PATH . 'includes/class-hom-product-reviews.php';
require_once HOM_PATH . 'includes/class-hom-product-reviews-actions.php';
require_once HOM_PATH . 'includes/class-hom-order-audit.php';
require_once HOM_PATH . 'includes/class-hom-order-detail-view.php';
require_once HOM_PATH . 'includes/class-hom-order-fulfillment-view.php';
require_once HOM_PATH . 'includes/class-hom-warehouse-verification.php';
require_once HOM_PATH . 'includes/class-hom-warehouse-staff.php';
require_once HOM_PATH . 'includes/class-hom-warehouse-staff-view.php';
require_once HOM_PATH . 'includes/class-hom-order-documents.php';
require_once HOM_PATH . 'includes/class-hom-seller-settings.php';
require_once HOM_PATH . 'includes/class-hom-seller-settings-view.php';
require_once HOM_PATH . 'includes/class-hom-product-images.php';
require_once HOM_PATH . 'includes/class-hom-my-account.php';
require_once HOM_PATH . 'includes/class-hom-customer-center.php';
require_once HOM_PATH . 'includes/class-hom-customer-center-view.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-schema.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-exchange-rate.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock-query.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-stock.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-lock.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-restore.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-jobs.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-executor.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-execution-ajax.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock-actions.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock-view.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock-help.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-product-price-stock-audit.php';
require_once HOM_PATH . 'modules/product-price-stock/class-hom-price-stock-history-view.php';
require_once HOM_PATH . 'modules/shared-ui/class-hom-shared-ui.php';
require_once HOM_PATH . 'modules/shared-ui/class-hom-datetime.php';
require_once HOM_PATH . 'includes/class-hom-view.php';
require_once HOM_PATH . 'includes/class-hom-activator.php';
require_once HOM_PATH . 'includes/class-hom-plugin.php';

register_activation_hook(
    __FILE__,
    ['HOM_Activator', 'activate']
);

function hom_bootstrap() {

    if (!HOM_Dependencies::is_ready()) {
        HOM_Dependencies::register_notices();
        return;
    }

    HOM_Plugin::instance()->boot();
}

add_action(
    'plugins_loaded',
    'hom_bootstrap',
    20
);
