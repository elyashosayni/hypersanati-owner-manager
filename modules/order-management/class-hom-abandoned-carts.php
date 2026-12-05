<?php

defined('ABSPATH') || exit;

final class HOM_Abandoned_Carts {

    public const IDLE_SECONDS = 3600;

    public static function can_manage() {

        return HOM_Order_Lifecycle::can_manage();
    }

    public static function normalize_items($items) {

        $normalized = [];

        if (!is_array($items)) {
            return $normalized;
        }

        foreach ($items as $item) {

            if (!is_array($item)) {
                continue;
            }

            $product_id = absint(
                $item['product_id'] ?? 0
            );

            $variation_id = absint(
                $item['variation_id'] ?? 0
            );

            $quantity = max(
                0,
                min(999999, (int) ($item['quantity'] ?? 0))
            );

            if (!$product_id || !$quantity) {
                continue;
            }

            $key = $product_id . ':' . $variation_id;

            if (!isset($normalized[$key])) {

                $normalized[$key] = [
                    'product_id' => $product_id,
                    'variation_id' => $variation_id,
                    'quantity' => 0,
                ];
            }

            $normalized[$key]['quantity'] += $quantity;
        }

        ksort($normalized, SORT_STRING);

        return array_values($normalized);
    }

    public static function cart_key(
        $session_id,
        $type
    ) {

        return hash_hmac(
            'sha256',
            $type . ':' . $session_id,
            wp_salt('auth')
        );
    }

    public static function snapshot(
        $session_id,
        $type,
        $customer_id,
        $items
    ) {

        if (
            !is_string($session_id)
            || '' === $session_id
            || !in_array(
                $type,
                ['direct', 'preinvoice'],
                true
            )
        ) {
            return new WP_Error(
                'invalid_cart',
                'Invalid cart identity.'
            );
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $key = self::cart_key(
            $session_id,
            $type
        );

        $items = self::normalize_items($items);

        $json = wp_json_encode($items);

        if (false === $json) {
            return new WP_Error(
                'invalid_items',
                'Cart encoding failed.'
            );
        }

        $hash = hash('sha256', $json);

        $now = current_time('mysql', true);

        $customer_id = absint($customer_id);

        $lock = 'hom_cart_' . substr($key, 0, 48);

        if ('1' !== (string) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        )) {
            return new WP_Error(
                'cart_busy',
                'Cart is busy.'
            );
        }

        try {

            $existing = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table}
                     WHERE cart_key = %s",
                    $key
                ),
                ARRAY_A
            );

            if (!$items) {

                if (
                    $existing
                    && in_array(
                        $existing['cart_status'],
                        ['active', 'abandoned'],
                        true
                    )
                ) {

                    $updated = $wpdb->update(
                        $table,
                        [
                            'cart_status' => 'emptied',
                            'contact_consent' => 0,
                            'items' => '[]',
                            'items_hash' => $hash,
                            'item_count' => 0,
                            'updated_at' => $now,
                        ],
                        ['id' => (int) $existing['id']]
                    );

                    if (false === $updated) {
                        return new WP_Error(
                            'cart_write_failed',
                            'Cart update failed.'
                        );
                    }
                }

                if (
                    $existing
                    && 'recovered' === $existing['cart_status']
                    && (int) $existing['item_count'] > 0
                ) {

                    $updated = $wpdb->update(
                        $table,
                        [
                            'items' => '[]',
                            'items_hash' => $hash,
                            'item_count' => 0,
                            'updated_at' => $now,
                        ],
                        ['id' => (int) $existing['id']]
                    );

                    if (false === $updated) {
                        return new WP_Error(
                            'cart_write_failed',
                            'Recovered cart reset failed.'
                        );
                    }
                }

                return 0;
            }

            $count = array_sum(
                array_column($items, 'quantity')
            );

            if (!$existing) {

                $inserted = $wpdb->insert(
                    $table,
                    [
                        'cart_key' => $key,
                        'cart_type' => $type,
                        'customer_id' => $customer_id,
                        'cart_status' => 'active',
                        'items' => $json,
                        'items_hash' => $hash,
                        'item_count' => $count,
                        'contact_consent' => 0,
                        'created_at' => $now,
                        'last_activity_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                return false === $inserted
                    ? new WP_Error(
                        'cart_write_failed',
                        'Cart insertion failed.'
                    )
                    : (int) $wpdb->insert_id;
            }

            $changed =
                $existing['items_hash'] !== $hash
                || (int) $existing['customer_id'] !== $customer_id;

            $restart = in_array(
                $existing['cart_status'],
                ['emptied', 'recovered'],
                true
            );

            if (
                'recovered' === $existing['cart_status']
                && !$changed
            ) {
                return (int) $existing['id'];
            }

            if (!$changed && !$restart) {
                return (int) $existing['id'];
            }

            $data = [
                'customer_id' => $customer_id,
                'cart_status' => 'active',
                'items' => $json,
                'items_hash' => $hash,
                'item_count' => $count,
                'last_activity_at' => $now,
                'updated_at' => $now,
            ];

            if (
                $restart
                || $changed
            ) {
                $data['contact_consent'] = 0;
                $data['recovered_order_id'] = 0;
            }

            $updated = $wpdb->update(
                $table,
                $data,
                ['id' => (int) $existing['id']]
            );

            return false === $updated
                ? new WP_Error(
                    'cart_write_failed',
                    'Cart update failed.'
                )
                : (int) $existing['id'];

        } finally {

            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }
    }


    public static function set_consent(
        $session_id,
        $type,
        $granted,
        $expected_hash = ''
    ) {

        $customer_id = get_current_user_id();

        if (
            !$customer_id
            || HOM_Order_Lifecycle::can_manage()
            || !is_string($session_id)
            || (string) $customer_id !== $session_id
            || !in_array($type, ['direct', 'preinvoice'], true)
            || !is_bool($granted)
        ) {
            return new WP_Error(
                'invalid_consent_actor',
                'ثبت رضایت فقط توسط مشتری امکان‌پذیر است.'
            );
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();
        $history = HOM_Abandoned_Cart_Schema::history_table();

        $key = self::cart_key($session_id, $type);
        $lock = 'hom_cart_' . substr($key, 0, 48);

        if ('1' !== (string) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        )) {
            return new WP_Error(
                'cart_busy',
                'سبد در حال پردازش است.'
            );
        }

        try {

            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table}
                     WHERE cart_key = %s
                     AND customer_id = %d",
                    $key,
                    $customer_id
                ),
                ARRAY_A
            );

            if (
                !$row
                || !in_array(
                    $row['cart_status'],
                    ['active', 'abandoned'],
                    true
                )
                || !(int) $row['item_count']
            ) {
                return new WP_Error(
                    'invalid_cart',
                    'سبد معتبر برای ثبت رضایت وجود ندارد.'
                );
            }

            if (
                $granted
                && (
                    !is_string($expected_hash)
                    || !preg_match('/^[a-f0-9]{64}$/D', $expected_hash)
                    || !hash_equals($row['items_hash'], $expected_hash)
                )
            ) {
                return new WP_Error(
                    'cart_contents_changed',
                    'اقلام سبد تغییر کرده‌اند. صفحه را تازه‌سازی کنید.'
                );
            }

            $value = $granted ? 1 : 0;

            if ((int) $row['contact_consent'] === $value) {
                return [
                    'cart_id' => (int) $row['id'],
                    'consent' => $granted,
                ];
            }

            $now = current_time('mysql', true);

            if (false === $wpdb->query('START TRANSACTION')) {
                return new WP_Error(
                    'transaction_failed',
                    'ثبت رضایت امکان‌پذیر نیست.'
                );
            }

            try {

                $updated = $wpdb->update(
                    $table,
                    [
                        'contact_consent' => $value,
                        'updated_at' => $now,
                    ],
                    ['id' => (int) $row['id']]
                );

                $recorded = $wpdb->insert(
                    $history,
                    [
                        'cart_id' => (int) $row['id'],
                        'event_type' => $granted
                            ? 'consent_granted'
                            : 'consent_revoked',
                        'actor_id' => $customer_id,
                        'payload' => wp_json_encode([
                            'scope' => 'cart_sms_followup',
                            'cart_type' => $type,
                            'items_hash' => $row['items_hash'],
                            'consent_version' => '1',
                            'consent' => $granted,
                        ]),
                        'created_at' => $now,
                    ]
                );

                if (
                    1 !== $updated
                    || 1 !== $recorded
                    || false === $wpdb->query('COMMIT')
                ) {
                    throw new RuntimeException(
                        'Consent transaction failed.'
                    );
                }

            } catch (Throwable $e) {

                $wpdb->query('ROLLBACK');

                return new WP_Error(
                    'consent_write_failed',
                    'ثبت رضایت کامل نشد. دوباره تلاش کنید.'
                );
            }

            return [
                'cart_id' => (int) $row['id'],
                'consent' => $granted,
            ];

        } finally {

            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }
    }

    public static function recover($session_id, $type, $order) {

        if (
            !$order instanceof WC_Order
            || !$order->get_id()
            || !$order->get_items()
            || 'checkout-draft' === $order->get_status()
            || !in_array($type, ['direct', 'preinvoice'], true)
        ) {
            return false;
        }

        $is_preinvoice =
            'yes' === $order->get_meta('_hsb_is_preinvoice')
            || 'hsb-preinvoice' === $order->get_created_via();

        if ($is_preinvoice !== ('preinvoice' === $type)) {
            return false;
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();
        $key = self::cart_key($session_id, $type);
        $lock = 'hom_cart_' . substr($key, 0, 48);

        if ('1' !== (string) $wpdb->get_var(
            $wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)
        )) {
            return false;
        }

        try {

            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM {$table}
                     WHERE cart_key = %s",
                    $key
                ),
                ARRAY_A
            );

            if (!$row) {
                return false;
            }

            if (
                'recovered' === $row['cart_status']
                && (int) $row['recovered_order_id'] === $order->get_id()
            ) {
                return true;
            }

            if (!in_array(
                $row['cart_status'],
                ['active', 'abandoned'],
                true
            )) {
                return false;
            }

            if (
                (int) $row['customer_id'] !== $order->get_customer_id()
            ) {
                return false;
            }

            $items = [];

            foreach ($order->get_items() as $item) {
                $items[] = [
                    'product_id' => $item->get_product_id(),
                    'variation_id' => $item->get_variation_id(),
                    'quantity' => $item->get_quantity(),
                ];
            }

            $hash = hash(
                'sha256',
                wp_json_encode(self::normalize_items($items))
            );

            if (!hash_equals($row['items_hash'], $hash)) {
                return false;
            }

            $updated = $wpdb->update(
                $table,
                [
                    'cart_status' => 'recovered',
                    'recovered_order_id' => $order->get_id(),
                    'contact_consent' => 0,
                    'updated_at' => current_time('mysql', true),
                ],
                ['id' => (int) $row['id']]
            );

            return false !== $updated;

        } finally {

            $wpdb->get_var(
                $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)
            );
        }
    }

    public static function migrate_guest($guest_id, $user_id) {

        if (
            !$guest_id
            || !absint($user_id)
            || (string) get_current_user_id() !== (string) $user_id
            || (string) $guest_id === (string) $user_id
        ) {
            return;
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        foreach (['direct', 'preinvoice'] as $type) {

            $old_key = self::cart_key((string) $guest_id, $type);
            $new_key = self::cart_key((string) $user_id, $type);

            $locks = [
                'hom_cart_' . substr($old_key, 0, 48),
                'hom_cart_' . substr($new_key, 0, 48),
            ];

            sort($locks, SORT_STRING);

            $acquired = [];

            try {

                foreach ($locks as $lock) {

                    if ('1' !== (string) $wpdb->get_var(
                        $wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)
                    )) {
                        continue 2;
                    }

                    $acquired[] = $lock;
                }

                $old = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM {$table}
                         WHERE cart_key = %s
                         AND customer_id = 0",
                        $old_key
                    ),
                    ARRAY_A
                );

                if (
                    !$old
                    || !in_array(
                        $old['cart_status'],
                        ['active', 'abandoned'],
                        true
                    )
                ) {
                    continue;
                }

                $existing = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM {$table}
                         WHERE cart_key = %s",
                        $new_key
                    )
                );

                if ($existing) {

                    $wpdb->update(
                        $table,
                        [
                            'cart_status' => 'migrated',
                            'contact_consent' => 0,
                            'updated_at' => current_time('mysql', true),
                        ],
                        ['id' => (int) $old['id']]
                    );

                } else {

                    $wpdb->update(
                        $table,
                        [
                            'cart_key' => $new_key,
                            'customer_id' => absint($user_id),
                            'cart_status' => 'active',
                            'contact_consent' => 0,
                            'last_activity_at' => current_time('mysql', true),
                            'updated_at' => current_time('mysql', true),
                        ],
                        ['id' => (int) $old['id']]
                    );
                }

            } finally {

                foreach (array_reverse($acquired) as $lock) {
                    $wpdb->get_var(
                        $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)
                    );
                }
            }
        }
    }


    public static function contact_lock_name($cart_id) {

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $key = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT cart_key FROM {$table} WHERE id = %d",
                absint($cart_id)
            )
        );

        if (
            !is_string($key)
            || !preg_match('/^[a-f0-9]{64}$/D', $key)
        ) {
            return false;
        }

        return 'hom_cart_' . substr($key, 0, 48);
    }

    public static function contact_context($cart_id) {

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();
        $history = HOM_Abandoned_Cart_Schema::history_table();

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE id = %d
                 AND cart_status = 'abandoned'
                 AND customer_id > 0
                 AND item_count > 0
                 AND contact_consent = 1",
                absint($cart_id)
            ),
            ARRAY_A
        );

        if (!$row) {
            return false;
        }

        $consent = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, event_type, actor_id, payload
                 FROM {$history}
                 WHERE cart_id = %d
                 AND event_type IN (
                    'consent_granted',
                    'consent_revoked'
                 )
                 ORDER BY id DESC
                 LIMIT 1",
                (int) $row['id']
            ),
            ARRAY_A
        );

        if (
            !$consent
            || 'consent_granted' !== $consent['event_type']
            || (int) $consent['actor_id'] !==
                (int) $row['customer_id']
        ) {
            return false;
        }

        $payload = json_decode($consent['payload'], true);

        if (
            !is_array($payload)
            || 'cart_sms_followup' !== ($payload['scope'] ?? '')
            || $row['cart_type'] !== ($payload['cart_type'] ?? '')
            || $row['items_hash'] !== ($payload['items_hash'] ?? '')
            || true !== ($payload['consent'] ?? false)
        ) {
            return false;
        }

        $customer = get_userdata((int) $row['customer_id']);

        if (!$customer) {
            return false;
        }

        $mobile = HOM_SMS_Settings::normalize_mobile(
            get_user_meta(
                $customer->ID,
                'billing_phone',
                true
            )
        );

        if (!$mobile) {
            return false;
        }

        return [
            'cart_id' => (int) $row['id'],
            'customer_id' => (int) $customer->ID,
            'customer_name' => $customer->display_name ?: 'مشتری',
            'mobile' => $mobile,
            'consent_id' => (int) $consent['id'],
            'items_hash' => $row['items_hash'],
        ];
    }

    public static function summary_counts() {

        if (!self::can_manage()) {
            return [];
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $counts = [
            'all' => 0,
            'direct' => 0,
            'preinvoice' => 0,
            'guest' => 0,
            'registered' => 0,
            'recovered' => 0,
            'contact_allowed' => 0,
        ];

        $rows = $wpdb->get_results(
            "SELECT
                cart_type,
                cart_status,
                COUNT(*) AS total,
                SUM(CASE WHEN customer_id = 0
                    THEN 1 ELSE 0 END) AS guests,
                SUM(CASE WHEN customer_id > 0
                    THEN 1 ELSE 0 END) AS registered,
                SUM(CASE WHEN customer_id > 0
                    AND contact_consent = 1
                    THEN 1 ELSE 0 END) AS contact_allowed
             FROM {$table}
             WHERE cart_status = 'recovered'
                OR (
                    cart_status = 'abandoned'
                    AND item_count > 0
                )
             GROUP BY cart_type, cart_status",
            ARRAY_A
        );

        foreach ($rows as $row) {

            $total = (int) $row['total'];

            if ('recovered' === $row['cart_status']) {

                $counts['recovered'] += $total;

                continue;
            }

            $counts['all'] += $total;

            if (in_array(
                $row['cart_type'],
                ['direct', 'preinvoice'],
                true
            )) {
                $counts[$row['cart_type']] += $total;
            }

            $counts['guest'] += (int) $row['guests'];

            $counts['registered'] +=
                (int) $row['registered'];

            $counts['contact_allowed'] +=
                (int) $row['contact_allowed'];
        }

        return $counts;
    }

    public static function query_carts(
        $filter = 'all',
        $page = 1,
        $per_page = 20
    ) {

        if (!self::can_manage()) {
            return new WP_Error(
                'forbidden',
                'دسترسی به سبدهای رهاشده مجاز نیست.'
            );
        }

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $page = max(1, absint($page));

        $per_page = max(
            1,
            min(100, absint($per_page))
        );

        $where =
            "cart_status = 'abandoned' AND item_count > 0";

        switch ($filter) {

            case 'direct':
                $where .= " AND cart_type = 'direct'";
                break;

            case 'preinvoice':
                $where .= " AND cart_type = 'preinvoice'";
                break;

            case 'guest':
                $where .= " AND customer_id = 0";
                break;

            case 'registered':
                $where .= " AND customer_id > 0";
                break;

            case 'contact_allowed':
                $where .= " AND customer_id > 0
                            AND contact_consent = 1";
                break;

            case 'recovered':
                $where = "cart_status = 'recovered'";
                break;

            default:
                $filter = 'all';
                break;
        }

        $total = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table}
             WHERE {$where}"
        );

        $pages = (int) ceil($total / $per_page);

        $offset = ($page - 1) * $per_page;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, cart_type, customer_id,
                        cart_status, items, item_count,
                        contact_consent, recovered_order_id,
                        created_at, last_activity_at,
                        updated_at
                 FROM {$table}
                 WHERE {$where}
                 ORDER BY last_activity_at DESC, id DESC
                 LIMIT %d OFFSET %d",
                $per_page,
                $offset
            ),
            ARRAY_A
        );

        foreach ($rows as &$row) {

            $row['items'] = self::normalize_items(
                json_decode($row['items'], true)
            );

            $row['can_contact'] =
                'abandoned' === $row['cart_status']
                && (int) $row['customer_id'] > 0
                && 1 === (int) $row['contact_consent'];

            $row['customer_type'] =
                (int) $row['customer_id'] > 0
                    ? 'کاربر ثبت‌نام‌شده'
                    : 'مهمان';

            $row['type_label'] =
                'preinvoice' === $row['cart_type']
                    ? 'سبد پیش‌فاکتور'
                    : 'سبد خرید مستقیم';
        }

        unset($row);

        return [
            'items' => $rows,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'filter' => $filter,
        ];
    }

    public static function customer_contact_mobile($customer_id) {

        $customer_id = absint($customer_id);

        if (!$customer_id || !get_userdata($customer_id)) {
            return '';
        }

        return HOM_SMS_Settings::normalize_mobile(
            get_user_meta(
                $customer_id,
                'billing_phone',
                true
            )
        );
    }

    public static function detect_abandoned() {

        global $wpdb;

        $table = HOM_Abandoned_Cart_Schema::table();

        $cutoff = gmdate(
            'Y-m-d H:i:s',
            time() - self::IDLE_SECONDS
        );

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, cart_key
                 FROM {$table}
                 WHERE cart_status = 'active'
                 AND item_count > 0
                 AND last_activity_at <= %s
                 ORDER BY last_activity_at ASC, id ASC
                 LIMIT 200",
                $cutoff
            ),
            ARRAY_A
        );

        $count = 0;

        foreach ($rows as $candidate) {

            $id = (int) $candidate['id'];

            $lock = 'hom_cart_' . substr(
                $candidate['cart_key'],
                0,
                48
            );

            if ('1' !== (string) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT GET_LOCK(%s, 0)',
                    $lock
                )
            )) {
                continue;
            }

            try {

                $row = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM {$table}
                         WHERE id = %d
                         AND cart_key = %s
                         AND cart_status = 'active'
                         AND item_count > 0
                         AND last_activity_at <= %s",
                        $id,
                        $candidate['cart_key'],
                        $cutoff
                    ),
                    ARRAY_A
                );

                if (!$row) {
                    continue;
                }

                $updated = $wpdb->update(
                    $table,
                    [
                        'cart_status' => 'abandoned',
                        'updated_at' => current_time('mysql', true),
                    ],
                    [
                        'id' => $id,
                        'cart_status' => 'active',
                    ]
                );

                if (1 !== $updated) {
                    continue;
                }

                $count++;

                if (!self::customer_contact_mobile(
                    $row['customer_id']
                )) {
                    continue;
                }

                $settings = HOM_SMS_Settings::get();

                if (
                    empty($settings['enabled'])
                    || empty(
                        $settings['events']
                            ['abandoned_cart_detected']['manager']
                    )
                ) {
                    continue;
                }

                $identity = 'cart-detected:' . hash(
                    'sha256',
                    $row['last_activity_at']
                    . ':' . $row['items_hash']
                );

                HOM_SMS_Dispatcher::dispatch(
                    'abandoned_cart_detected',
                    $identity,
                    [
                        'cart_id' => $id,
                    ],
                    '',
                    0,
                    $id
                );

            } finally {

                $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT RELEASE_LOCK(%s)',
                        $lock
                    )
                );
            }
        }

        return $count;
    }
}
