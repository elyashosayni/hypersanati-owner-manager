<?php

defined('ABSPATH') || exit;

final class HOM_Staff_Directory {

    private const META = '_hom_staff_notification_profile';

    public static function can_manage() {

        return is_user_logged_in()
            && current_user_can(
                HOM_Capabilities::CAP_ACCESS_PANEL
            )
            && current_user_can(
                HOM_Capabilities::CAP_MANAGE_WAREHOUSE_STAFF
            );
    }

    public static function responsibilities() {

        return [
            'manager' => 'مدیر فروشگاه',
            'invoice_processor' => 'مسئول پردازش فاکتورها',
            'sales_operator' => 'اپراتور فروش',
            'warehouse' => 'مسئول تأیید انبار',
        ];
    }

    public static function notification_events() {

        $result = [];

        foreach (HOM_SMS_Settings::events() as $key => $event) {

            if (!empty($event['manager'])) {
                $result[$key] = $event['label'];
            }
        }

        return $result;
    }

    private static function staff_users() {

        $users = [];

        foreach (
            get_users([
                'role__in' => [
                    'administrator',
                    HOM_Capabilities::ROLE,
                ],
            ]) as $user
        ) {

            $users[$user->ID] = $user;
        }

        foreach (HOM_Warehouse_Staff::users() as $user) {

            $users[$user->ID] = $user;
        }

        return $users;
    }

    private static function is_warehouse($user) {

        return in_array(
            HOM_Capabilities::WAREHOUSE_ROLE,
            (array) $user->roles,
            true
        ) || 'yes' === get_user_meta(
            $user->ID,
            '_hom_warehouse_staff_managed',
            true
        );
    }

    private static function is_administrator($user) {

        return user_can($user, 'manage_options')
            || in_array(
                'administrator',
                (array) $user->roles,
                true
            );
    }

    private static function account_active($user) {

        if (self::is_warehouse($user)) {

            return HOM_Warehouse_Staff::is_active($user)
                && !user_can(
                    $user,
                    HOM_Capabilities::CAP_ACCESS_PANEL
                )
                && !user_can($user, 'manage_options');
        }

        return (
            self::is_administrator($user)
            || in_array(
                HOM_Capabilities::ROLE,
                (array) $user->roles,
                true
            )
        ) && user_can(
            $user,
            HOM_Capabilities::CAP_ACCESS_PANEL
        );
    }

    private static function profile($user) {

        $saved = get_user_meta(
            $user->ID,
            self::META,
            true
        );

        if (!is_array($saved)) {
            $saved = [];
        }

        $warehouse = self::is_warehouse($user);

        $roles = $saved['responsibilities']
            ?? ['manager'];

        if (!is_array($roles)) {
            $roles = [];
        }

        if ($warehouse) {

            $roles = ['warehouse'];

        } else {

            $roles = array_values(
                array_intersect(
                    $roles,
                    [
                        'manager',
                        'invoice_processor',
                        'sales_operator',
                    ]
                )
            );
        }

        $events = $saved['events'] ?? [];

        if (!is_array($events)) {
            $events = [];
        }

        return [
            'user_id' => (int) $user->ID,
            'name' => $user->display_name ?: $user->user_login,
            'username' => $user->user_login,
            'responsibilities' => $roles,
            'warehouse' => $warehouse,
            'administrator' => self::is_administrator($user),
            'account_role' => self::is_administrator($user)
                ? 'مدیر کل'
                : ($warehouse
                    ? 'مسئول تأیید انبار'
                    : HOM_Capabilities::ROLE_LABEL),
            'editable' => self::can_manage()
                && (
                    !self::is_administrator($user)
                    || current_user_can('manage_options')
                ),
            'account_active' => self::account_active($user),
            'mobile' => HOM_SMS_Settings::normalize_mobile(
                $saved['mobile'] ?? ''
            ),
            'sms_enabled' => !empty($saved['sms_enabled']),
            'events' => array_values(
                array_intersect(
                    $events,
                    array_keys(self::notification_events())
                )
            ),
            'updated_at' => $saved['updated_at'] ?? '',
            'updated_by' => absint(
                $saved['updated_by'] ?? 0
            ),
        ];
    }

    public static function users() {

        if (!self::can_manage()) {
            return [];
        }

        $result = [];

        foreach (self::staff_users() as $user) {

            $result[] = self::profile($user);
        }

        usort(
            $result,
            static function ($a, $b) {

                return strcasecmp(
                    $a['name'],
                    $b['name']
                );
            }
        );

        return $result;
    }

    public static function save(
        $user_id,
        array $input
    ) {

        if (!self::can_manage()) {

            return new WP_Error(
                'forbidden',
                'دسترسی به مدیریت مسئولیت‌ها مجاز نیست.'
            );
        }

        $user_id = absint($user_id);

        $users = self::staff_users();

        if (!isset($users[$user_id])) {

            return new WP_Error(
                'invalid_staff',
                'حساب موردنظر جزو کارکنان فروشگاه نیست.'
            );
        }

        $user = $users[$user_id];

        if (
            self::is_administrator($user)
            && !current_user_can('manage_options')
        ) {
            return new WP_Error(
                'administrator_protected',
                'تنظیمات مدیر کل فقط توسط مدیر کل قابل تغییر است.'
            );
        }

        $raw_mobile = $input['mobile'] ?? '';

        if (!is_scalar($raw_mobile)) {

            return new WP_Error(
                'invalid_mobile',
                'شماره همراه معتبر نیست.'
            );
        }

        $mobile = HOM_SMS_Settings::normalize_mobile(
            $raw_mobile
        );

        $enabled = !empty($input['sms_enabled']);

        if (
            (!$mobile && '' !== trim((string) $raw_mobile))
            || ($enabled && !$mobile)
        ) {

            return new WP_Error(
                'invalid_mobile',
                'شماره همراه معتبر وارد کنید.'
            );
        }

        $roles = $input['responsibilities'] ?? [];

        if (!is_array($roles)) {

            return new WP_Error(
                'invalid_responsibility',
                'مسئولیت انتخاب‌شده معتبر نیست.'
            );
        }

        if (self::is_warehouse($user)) {

            $roles = ['warehouse'];

        } else {

            $allowed = [
                'manager',
                'invoice_processor',
                'sales_operator',
            ];

            foreach ($roles as $role) {

                if (!in_array($role, $allowed, true)) {

                    return new WP_Error(
                        'invalid_responsibility',
                        'مسئولیت انتخاب‌شده مجاز نیست.'
                    );
                }
            }

            $roles = array_values(
                array_unique($roles)
            );

            if (!$roles) {

                return new WP_Error(
                    'responsibility_required',
                    'حداقل یک مسئولیت انتخاب کنید.'
                );
            }
        }

        $events = $input['events'] ?? [];

        if (!is_array($events)) {

            return new WP_Error(
                'invalid_events',
                'رویدادهای پیامکی معتبر نیستند.'
            );
        }

        $events = array_values(
            array_unique(
                array_intersect(
                    $events,
                    array_keys(self::notification_events())
                )
            )
        );

        $lock = 'hom_staff_' . md5(
            get_current_blog_id() . ':directory'
        );

        global $wpdb;

        $locked = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT GET_LOCK(%s, 5)',
                $lock
            )
        );

        if ('1' !== (string) $locked) {

            return new WP_Error(
                'staff_busy',
                'در حال ذخیره اطلاعات کارکنان هستیم. دوباره تلاش کنید.'
            );
        }

        try {

            if ($mobile) {

                foreach (self::staff_users() as $other) {

                    if ((int) $other->ID === $user_id) {
                        continue;
                    }

                    $profile = self::profile($other);

                    if ($mobile === $profile['mobile']) {

                        return new WP_Error(
                            'duplicate_mobile',
                            'این شماره همراه برای شخص دیگری ثبت شده است.'
                        );
                    }
                }
            }

            $data = [
                'responsibilities' => $roles,
                'mobile' => $mobile,
                'sms_enabled' => $enabled,
                'events' => $events,
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'updated_by' => get_current_user_id(),
            ];

            update_user_meta(
                $user_id,
                self::META,
                $data
            );

            if (
                get_user_meta(
                    $user_id,
                    self::META,
                    true
                ) !== $data
            ) {

                return new WP_Error(
                    'save_failed',
                    'ذخیره اطلاعات ناموفق بود.'
                );
            }

            return self::profile($user);

        } finally {

            $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)',
                    $lock
                )
            );
        }
    }

    public static function handle_save_profile() {

        if (!self::can_manage()) {
            wp_die('دسترسی غیرمجاز.', '', ['response' => 403]);
        }

        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            wp_die('درخواست نامعتبر.', '', ['response' => 405]);
        }

        $user_id = absint($_POST['user_id'] ?? 0);

        check_admin_referer(
            'hom_save_staff_profile_' . $user_id
        );

        $result = self::save(
            $user_id,
            [
                'mobile' => wp_unslash($_POST['mobile'] ?? ''),
                'responsibilities' => wp_unslash(
                    $_POST['responsibilities'] ?? []
                ),
                'sms_enabled' => !empty($_POST['sms_enabled']),
                'events' => wp_unslash($_POST['events'] ?? []),
            ]
        );

        $args = [
            'notice' => is_wp_error($result)
                ? 'staff-profile-error'
                : 'staff-profile-saved',
        ];

        if (is_wp_error($result)) {
            $args['staff_error'] = $result->get_error_code();
        }

        wp_safe_redirect(
            add_query_arg(
                $args,
                HOM_Warehouse_Staff::url()
            )
        );

        exit;
    }

    public static function recipients($event) {

        if (!isset(
            self::notification_events()[$event]
        )) {
            return [];
        }

        $result = [];

        foreach (self::staff_users() as $user) {

            $profile = self::profile($user);

            if (
                !$profile['account_active']
                || !$profile['sms_enabled']
                || !$profile['mobile']
                || !in_array(
                    $event,
                    $profile['events'],
                    true
                )
            ) {
                continue;
            }

            $result[$profile['mobile']] = [
                'user_id' => $profile['user_id'],
                'name' => $profile['name'],
                'mobile' => $profile['mobile'],
                'enabled' => true,
            ];
        }

        return array_values($result);
    }
}
