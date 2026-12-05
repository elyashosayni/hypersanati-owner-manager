<?php

defined('ABSPATH') || exit;

final class HOM_Abandoned_Cart_Hooks {

    public const DETECT_HOOK =
        'hom_detect_abandoned_carts';

    public const GROUP =
        'hom-order-management';


    public static function register() {

        add_action(
            'wp_ajax_hom_cart_contact_consent',
            [self::class, 'handle_consent']
        );

        add_action(
            'hom_render_cart_contact_consent',
            [self::class, 'render_consent'],
            10,
            1
        );


        add_action(
            'woocommerce_guest_session_to_user_id',
            [HOM_Abandoned_Carts::class, 'migrate_guest'],
            10,
            2
        );

        add_action(
            'woocommerce_checkout_order_processed',
            [self::class, 'direct_checkout'],
            100,
            3
        );

        add_action(
            'woocommerce_store_api_checkout_order_processed',
            [self::class, 'direct_order'],
            100,
            1
        );

        add_action(
            'woocommerce_order_status_changed',
            [self::class, 'preinvoice_status'],
            100,
            4
        );


        add_action(
            'shutdown',
            [self::class, 'capture'],
            20
        );

        add_action(
            'init',
            [self::class, 'schedule'],
            30
        );

        add_action(
            self::DETECT_HOOK,
            [self::class, 'detect']
        );
    }

    private static function consent_context($type) {

        $customer_id = get_current_user_id();

        if (
            !$customer_id
            || HOM_Order_Lifecycle::can_manage()
            || !in_array($type, ['direct', 'preinvoice'], true)
            || !function_exists('WC')
        ) {
            return false;
        }

        if (!WC()->session) {
            WC()->initialize_session();
        }

        $session = WC()->session;

        if (
            !$session
            || !$session->has_session()
            || (string) $customer_id !==
                (string) $session->get_customer_id()
        ) {
            return false;
        }

        $items = 'direct' === $type
            ? (WC()->cart
                ? WC()->cart->get_cart()
                : $session->get('cart', []))
            : $session->get('hsb_preinvoice_items', []);

        $items = HOM_Abandoned_Carts::normalize_items($items);

        if (!$items) {
            return false;
        }

        return [
            'customer_id' => $customer_id,
            'session_id' => (string) $session->get_customer_id(),
            'items' => $items,
            'hash' => hash('sha256', wp_json_encode($items)),
        ];
    }

    public static function handle_consent() {

        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            wp_send_json_error(
                ['message' => 'درخواست نامعتبر است.'],
                405
            );
        }

        $type = isset($_POST['cart_type'])
            && is_string($_POST['cart_type'])
            ? sanitize_key(wp_unslash($_POST['cart_type']))
            : '';

        if (!check_ajax_referer(
            'hom_cart_consent_' . $type,
            'nonce',
            false
        )) {
            wp_send_json_error(
                ['message' => 'صفحه را تازه‌سازی کنید.'],
                403
            );
        }

        $context = self::consent_context($type);

        $value = $_POST['consent'] ?? '';

        if (
            !$context
            || !in_array($value, ['0', '1'], true)
        ) {
            wp_send_json_error(
                ['message' => 'سبد یا حساب کاربری معتبر نیست.'],
                403
            );
        }

        $expected_hash = isset($_POST['items_hash'])
            && is_string($_POST['items_hash'])
            ? sanitize_text_field(wp_unslash($_POST['items_hash']))
            : '';

        if (
            '1' === $value
            && !hash_equals($context['hash'], $expected_hash)
        ) {
            wp_send_json_error(
                ['message' => 'اقلام سبد تغییر کرده‌اند. صفحه را تازه‌سازی کنید.'],
                409
            );
        }

        $snapshot = HOM_Abandoned_Carts::snapshot(
            $context['session_id'],
            $type,
            $context['customer_id'],
            $context['items']
        );

        if (is_wp_error($snapshot) || !$snapshot) {
            wp_send_json_error(
                ['message' => 'ثبت وضعیت سبد انجام نشد.'],
                409
            );
        }

        $result = HOM_Abandoned_Carts::set_consent(
            $context['session_id'],
            $type,
            '1' === $value,
            $expected_hash
        );

        if (is_wp_error($result)) {
            wp_send_json_error(
                ['message' => $result->get_error_message()],
                409
            );
        }

        wp_send_json_success([
            'consent' => $result['consent'],
            'message' => $result['consent']
                ? 'رضایت دریافت پیامک ثبت شد.'
                : 'رضایت دریافت پیامک لغو شد.',
        ]);
    }

    public static function render_consent($type) {

        $context = self::consent_context($type);

        if (!$context) {
            return;
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $key = HOM_Abandoned_Carts::cart_key(
            $context['session_id'],
            $type
        );

        $granted = '1' === (string) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT contact_consent FROM {$table}
                 WHERE cart_key = %s
                 AND customer_id = %d
                 AND items_hash = %s
                 AND cart_status IN ('active', 'abandoned')",
                $key,
                $context['customer_id'],
                $context['hash']
            )
        );

        $privacy = get_privacy_policy_url();

        ?>
        <div class="hom-cart-consent"
             style="margin-top:16px;padding:14px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;line-height:1.9">

            <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:13px">

                <input type="checkbox"
                       class="hom-cart-consent-checkbox"
                       style="flex-shrink:0;margin-top:5px"
                       <?php checked($granted); ?>
                       disabled
                       data-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                       data-type="<?php echo esc_attr($type); ?>"
                       data-hash="<?php echo esc_attr($context['hash']); ?>"
                       data-nonce="<?php echo esc_attr(wp_create_nonce('hom_cart_consent_' . $type)); ?>">

                <span>
                    در صورت ناتمام ماندن این سبد، مایلم
                    برای تکمیل آن پیامک پیگیری دریافت کنم.
                </span>

            </label>

            <small style="display:block;color:#64748b;margin-top:8px;font-size:12px">
                اختیاری است و تأثیری بر خرید شما ندارد.
                با برداشتن تیک می‌توانید رضایت خود را لغو کنید.
            </small>

            <?php if ($privacy) : ?>
                <a href="<?php echo esc_url($privacy); ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   style="font-size:12px">
                    سیاست حفظ حریم خصوصی
                </a>
            <?php endif; ?>

            <div class="hom-cart-consent-result"
                 role="status"
                 aria-live="polite"
                 style="font-size:12px;margin-top:6px"></div>

        </div>

        <script>
        (function () {
            'use strict';

            const script = document.currentScript;
            const box = script.previousElementSibling;
            const input = box.querySelector('.hom-cart-consent-checkbox');
            const status = box.querySelector('.hom-cart-consent-result');

            input.disabled = false;

            input.addEventListener('change', async function () {

                const requested = input.checked;

                input.disabled = true;
                status.textContent = 'در حال ثبت...';
                status.style.color = '#64748b';

                try {

                    const data = new FormData();

                    data.set('action', 'hom_cart_contact_consent');
                    data.set('cart_type', input.dataset.type);
                    data.set('nonce', input.dataset.nonce);
                    data.set('items_hash', input.dataset.hash);
                    data.set('consent', requested ? '1' : '0');

                    const response = await fetch(input.dataset.url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: data
                    });

                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(
                            result.data?.message || 'ثبت رضایت انجام نشد.'
                        );
                    }

                    input.checked = result.data.consent === true;
                    status.textContent = result.data.message;
                    status.style.color = '#15803d';

                } catch (error) {

                    input.checked = !requested;
                    status.textContent = error.message;
                    status.style.color = '#b91c1c';

                } finally {

                    input.disabled = false;
                }
            });
        })();
        </script>
        <?php
    }

    public static function schedule() {

        if (
            !function_exists('as_has_scheduled_action')
            || !function_exists('as_schedule_recurring_action')
        ) {
            return;
        }

        if (!as_has_scheduled_action(
            self::DETECT_HOOK,
            [],
            self::GROUP
        )) {

            as_schedule_recurring_action(
                time() + 300,
                900,
                self::DETECT_HOOK,
                [],
                self::GROUP,
                true
            );
        }
    }

    public static function detect() {

        try {

            HOM_Abandoned_Carts::detect_abandoned();

        } catch (Throwable $e) {

            error_log(
                'HOM abandoned cart detection failed.'
            );
        }
    }


    public static function direct_checkout($id, $posted, $order) {

        self::direct_order($order);
    }

    public static function direct_order($order) {

        self::recover_current_cart('direct', $order);
    }

    public static function preinvoice_status(
        $id,
        $old_status,
        $new_status,
        $order
    ) {

        if (
            'preinvoice-review' === $new_status
            && $order instanceof WC_Order
            && 'hsb-preinvoice' === $order->get_created_via()
            && 'yes' === $order->get_meta('_hsb_is_preinvoice')
        ) {
            self::recover_current_cart('preinvoice', $order);
        }
    }

    private static function recover_current_cart($type, $order) {

        if (
            'cli' === PHP_SAPI
            || wp_doing_cron()
            || !function_exists('WC')
            || !WC()->session
            || !WC()->session->has_session()
        ) {
            return;
        }

        try {

            HOM_Abandoned_Carts::recover(
                (string) WC()->session->get_customer_id(),
                $type,
                $order
            );

        } catch (Throwable $e) {

            error_log('HOM cart recovery failed.');
        }
    }

    public static function capture() {

        if (
            (defined('WP_CLI') && WP_CLI)
            || 'cli' === PHP_SAPI
            || wp_doing_cron()
            || (is_admin() && !wp_doing_ajax())
            || !function_exists('WC')
            || !WC()->session
            || !WC()->session->has_session()
        ) {
            return;
        }

        if (
            class_exists('HOM_Router')
            && HOM_Router::is_owner_panel()
        ) {
            return;
        }

        $session = WC()->session;

        $session_id = (string) $session->get_customer_id();

        if ('' === $session_id) {
            return;
        }

        $customer_id = get_current_user_id();

        try {

            $carts = [
                'direct' => $session->get('cart', []),
                'preinvoice' => $session->get(
                    'hsb_preinvoice_items',
                    []
                ),
            ];

            foreach ($carts as $type => $items) {

                if (!is_array($items)) {
                    continue;
                }

                $result = HOM_Abandoned_Carts::snapshot(
                    $session_id,
                    $type,
                    $customer_id,
                    $items
                );

                if (is_wp_error($result)) {

                    error_log(
                        'HOM cart snapshot failed: '
                        . $result->get_error_code()
                    );
                }
            }

        } catch (Throwable $e) {

            error_log(
                'HOM abandoned cart capture failed.'
            );
        }
    }
}
