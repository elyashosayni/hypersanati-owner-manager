<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Settings {

    public const OPTION = 'hom_sms_settings';

    public static function can_manage() {

        return HOM_Order_Lifecycle::can_manage();
    }

    public static function events() {

        return [
            'new_preinvoice' => [
                'label' => 'ثبت درخواست پیش‌فاکتور',
                'manager' => true,
                'customer' => true,
            ],
            'new_direct_order' => [
                'label' => 'ثبت سفارش خرید مستقیم',
                'manager' => true,
                'customer' => true,
            ],
            'preinvoice_approved' => [
                'label' => 'تأیید پیش‌فاکتور',
                'manager' => false,
                'customer' => true,
            ],
            'payment_completed' => [
                'label' => 'پرداخت موفق',
                'manager' => true,
                'customer' => true,
            ],
            'order_on_hold' => [
                'label' => 'سفارش در انتظار بررسی',
                'manager' => true,
                'customer' => false,
            ],
            'order_shipped' => [
                'label' => 'ارسال سفارش',
                'manager' => false,
                'customer' => true,
            ],
            'order_delivered' => [
                'label' => 'تحویل سفارش',
                'manager' => false,
                'customer' => true,
            ],
            'payment_failed' => [
                'label' => 'پرداخت ناموفق',
                'manager' => true,
                'customer' => true,
            ],
            'order_cancelled' => [
                'label' => 'لغو سفارش',
                'manager' => false,
                'customer' => true,
            ],
            'order_refunded' => [
                'label' => 'بازپرداخت سفارش',
                'manager' => true,
                'customer' => true,
            ],
            'failed_payment_followup' => [
                'label' => 'پیگیری دستی پرداخت ناموفق',
                'manager' => false,
                'customer' => true,
            ],
            'abandoned_cart_detected' => [
                'label' => 'شناسایی سبد رهاشده',
                'manager' => true,
                'customer' => false,
            ],
            'abandoned_cart_followup' => [
                'label' => 'پیگیری دستی سبد رهاشده',
                'manager' => false,
                'customer' => true,
            ],
        ];
    }

    public static function default_templates() {

        return [
            'new_preinvoice' => [
                'manager' => 'درخواست پیش‌فاکتور شماره {order_number} ثبت شد. لطفاً قیمت‌گذاری و بررسی شود. {store_name}',
                'customer' => '{customer_name} عزیز، درخواست پیش‌فاکتور شماره {order_number} ثبت شد. پس از بررسی و قیمت‌گذاری اطلاع‌رسانی خواهد شد. {store_name}',
            ],
            'new_direct_order' => [
                'manager' => 'سفارش خرید مستقیم شماره {order_number} ثبت شد. {store_name}',
                'customer' => '{customer_name} عزیز، سفارش شماره {order_number} ثبت شد. وضعیت سفارش از حساب کاربری قابل پیگیری است. {store_name}',
            ],
            'preinvoice_approved' => [
                'customer' => '{customer_name} عزیز، پیش‌فاکتور شماره {order_number} آماده است. برای بررسی و پرداخت به حساب کاربری مراجعه کنید. {store_name}',
            ],
            'payment_completed' => [
                'manager' => 'پرداخت سفارش شماره {order_number} با موفقیت ثبت شد. {store_name}',
                'customer' => '{customer_name} عزیز، پرداخت سفارش شماره {order_number} با موفقیت ثبت شد. از خرید شما سپاسگزاریم. {store_name}',
            ],
            'order_on_hold' => [
                'manager' => 'سفارش شماره {order_number} در انتظار بررسی است. لطفاً پرونده سفارش را بررسی کنید. {store_name}',
            ],
            'order_shipped' => [
                'customer' => '{customer_name} عزیز، سفارش شماره {order_number} ارسال شد. کد رهگیری: {tracking_code}. {store_name}',
            ],
            'order_delivered' => [
                'customer' => '{customer_name} عزیز، تحویل سفارش شماره {order_number} ثبت شد. از اعتماد شما سپاسگزاریم. {store_name}',
            ],
            'payment_failed' => [
                'manager' => 'پرداخت سفارش شماره {order_number} ناموفق ثبت شده است. لطفاً وضعیت پرداخت بررسی شود. {store_name}',
                'customer' => '{customer_name} عزیز، پرداخت سفارش شماره {order_number} ناموفق ثبت شده است. برای بررسی وضعیت سفارش به حساب کاربری مراجعه کنید. {store_name}',
            ],
            'order_cancelled' => [
                'customer' => '{customer_name} عزیز، سفارش شماره {order_number} لغو شد. برای اطلاعات بیشتر با فروشگاه تماس بگیرید. {store_name}',
            ],
            'order_refunded' => [
                'manager' => 'وضعیت بازپرداخت سفارش شماره {order_number} ثبت شد. {store_name}',
                'customer' => '{customer_name} عزیز، وضعیت بازپرداخت سفارش شماره {order_number} ثبت شد. جزئیات را از حساب کاربری پیگیری کنید. {store_name}',
            ],
            'failed_payment_followup' => [
                'customer' => '{customer_name} عزیز، برای پیگیری وضعیت پرداخت سفارش شماره {order_number} به حساب کاربری مراجعه کنید یا با فروشگاه تماس بگیرید. {store_name}',
            ],
            'abandoned_cart_detected' => [
                'manager' => 'سبد رهاشده شماره {cart_id} شناسایی شد. جزئیات در پنل مدیریت قابل بررسی است. {store_name}',
            ],
            'abandoned_cart_followup' => [
                'customer' => '{customer_name} عزیز، در صورت تمایل می‌توانید خرید خود را از طریق فروشگاه تکمیل کنید. {store_name}',
            ],
        ];
    }

    public static function placeholders() {

        return [
            'customer_name',
            'order_number',
            'tracking_code',
            'cart_id',
            'store_name',
        ];
    }

    public static function render_message(
        $event,
        $channel,
        array $context
    ) {

        $settings = self::get();

        $template =
            $settings['templates'][$event][$channel] ?? '';

        if (!is_string($template) || !$template) {

            return new WP_Error(
                'missing_template',
                'متن پیامک تعریف نشده است.'
            );
        }

        $values = [];

        foreach (self::placeholders() as $key) {

            $value = $context[$key] ?? '';

            $values['{' . $key . '}'] = is_scalar($value)
                ? sanitize_text_field((string) $value)
                : '';
        }

        preg_match_all(
            '/\{([a-z_]+)\}/',
            $template,
            $matches
        );

        foreach ($matches[0] as $placeholder) {

            if (
                !isset($values[$placeholder])
                || '' === trim($values[$placeholder])
            ) {

                return new WP_Error(
                    'missing_template_value',
                    'اطلاعات لازم برای متن پیامک کامل نیست.'
                );
            }
        }

        $message = trim(
            strtr($template, $values)
        );

        if (!$message || mb_strlen($message) > 1000) {

            return new WP_Error(
                'invalid_message',
                'متن نهایی پیامک معتبر نیست.'
            );
        }

        return $message;
    }

    public static function save(array $input) {

        if (!self::can_manage()) {

            return new WP_Error(
                'forbidden',
                'دسترسی به تنظیمات پیامک مجاز نیست.'
            );
        }

        $clean = self::defaults();

        $clean['enabled'] = !empty($input['enabled']);

        $mode = $input['mode'] ?? 'test';

        if (!in_array($mode, ['test', 'live'], true)) {

            return new WP_Error(
                'invalid_mode',
                'حالت ارسال معتبر نیست.'
            );
        }

        if ('live' === $mode && !self::live_allowed()) {

            return new WP_Error(
                'live_blocked',
                'ارسال واقعی هنوز مجاز نیست.'
            );
        }

        $clean['mode'] = $mode;

        foreach (self::events() as $key => $event) {

            foreach (['manager', 'customer'] as $channel) {

                $supported = !empty($event[$channel]);

                $clean['events'][$key][$channel] =
                    $supported
                    && !empty(
                        $input['events'][$key][$channel]
                    );

                if (!$supported) {
                    continue;
                }

                $template =
                    $input['templates'][$key][$channel]
                    ?? $clean['templates'][$key][$channel]
                    ?? '';

                if (!is_string($template)) {

                    return new WP_Error(
                        'invalid_template',
                        'ساختار متن پیامک معتبر نیست.'
                    );
                }

                $template = trim(
                    sanitize_textarea_field($template)
                );

                if (
                    !$template
                    || mb_strlen($template) > 1000
                ) {

                    return new WP_Error(
                        'invalid_template',
                        'متن پیامک خالی یا بیش از حد طولانی است.'
                    );
                }

                preg_match_all(
                    '/\{([^{}]+)\}/u',
                    $template,
                    $matches
                );

                foreach ($matches[1] as $placeholder) {

                    if (!in_array(
                        $placeholder,
                        self::placeholders(),
                        true
                    )) {

                        return new WP_Error(
                            'invalid_placeholder',
                            'متغیر ناشناخته در متن پیامک وجود دارد.'
                        );
                    }
                }

                $clean['templates'][$key][$channel] =
                    $template;
            }
        }

        update_option(
            self::OPTION,
            $clean,
            false
        );

        if (get_option(self::OPTION) !== $clean) {

            return new WP_Error(
                'settings_save_failed',
                'ذخیره تنظیمات پیامک ناموفق بود.'
            );
        }

        return $clean;
    }

    public static function defaults() {

        $events = [];

        foreach (self::events() as $key => $event) {

            $events[$key] = [
                'manager' => $event['manager'],
                'customer' => $event['customer'],
            ];
        }

        $events['abandoned_cart_detected']['manager'] = false;

        return [
            'enabled' => false,
            'mode' => 'test',
            'events' => $events,
            'templates' => self::default_templates(),
        ];
    }

    public static function get() {

        $saved = get_option(self::OPTION, []);

        if (!is_array($saved)) {
            $saved = [];
        }

        unset($saved['recipients']);

        return array_replace_recursive(
            self::defaults(),
            $saved
        );
    }

    public static function normalize_mobile($mobile) {

        if (!is_scalar($mobile)) {
            return '';
        }

        $mobile = strtr((string) $mobile, [
            '۰' => '0', '۱' => '1', '۲' => '2',
            '۳' => '3', '۴' => '4', '۵' => '5',
            '۶' => '6', '۷' => '7', '۸' => '8',
            '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2',
            '٣' => '3', '٤' => '4', '٥' => '5',
            '٦' => '6', '٧' => '7', '٨' => '8',
            '٩' => '9',
        ]);

        $mobile = preg_replace(
            '/[\s\-\(\)]+/u',
            '',
            $mobile
        );

        if (preg_match('/^(?:\+98|0098|98)(9[0-9]{9})$/D', $mobile, $m)) {
            $mobile = '0' . $m[1];
        }

        return preg_match('/^09[0-9]{9}$/D', $mobile)
            ? $mobile
            : '';
    }

    public static function provider_ready() {

        return defined('KAVENEGAR_API_KEY')
            && is_string(KAVENEGAR_API_KEY)
            && '' !== trim(KAVENEGAR_API_KEY)
            && defined('HSB_KAVENEGAR_SENDER')
            && '' !== trim((string) HSB_KAVENEGAR_SENDER);
    }

    public static function live_allowed() {

        return defined('HOM_SMS_ALLOW_LIVE')
            && true === HOM_SMS_ALLOW_LIVE
            && 'production' === wp_get_environment_type()
            && self::provider_ready();
    }
}
