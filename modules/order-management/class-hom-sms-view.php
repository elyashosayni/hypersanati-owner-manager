<?php

defined('ABSPATH') || exit;

final class HOM_SMS_View {

    public static function url() {

        return add_query_arg(
            'view',
            'sms-management',
            HOM_Router::panel_url()
        );
    }

    public static function handle_save() {

        if (!HOM_SMS_Settings::can_manage()) {
            wp_die('دسترسی غیرمجاز.', '', ['response' => 403]);
        }

        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            wp_die('درخواست نامعتبر.', '', ['response' => 405]);
        }

        check_admin_referer('hom_save_sms_settings');

        $input = wp_unslash($_POST);

        $result = HOM_SMS_Settings::save($input);

        $notice = is_wp_error($result)
            ? $result->get_error_code()
            : 'saved';

        wp_safe_redirect(
            add_query_arg(
                'notice',
                sanitize_key($notice),
                self::url()
            )
        );

        exit;
    }

    public static function history_statuses() {

        return [
            'all' => 'همه پیامک‌ها',
            'queued' => 'در صف ارسال',
            'processing' => 'در حال پردازش',
            'simulated' => 'آزمایشی موفق',
            'accepted' => 'پذیرفته‌شده توسط کاوه‌نگار',
            'failed' => 'ناموفق',
            'uncertain' => 'نتیجه نامشخص',
            'blocked' => 'مسدودشده',
            'cancelled' => 'لغوشده',
        ];
    }

    public static function history(
        $status = 'all',
        $page = 1
    ) {

        if (!HOM_SMS_Settings::can_manage()) {
            return new WP_Error('forbidden', 'دسترسی غیرمجاز.');
        }

        global $wpdb;

        $statuses = self::history_statuses();

        if (!isset($statuses[$status])) {
            $status = 'all';
        }

        $table = HOM_SMS_Schema::table();

        $where = 'all' === $status
            ? '1=1'
            : $wpdb->prepare(
                'delivery_status = %s',
                $status
            );

        $total = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE {$where}"
        );

        $limit = 20;
        $pages = max(1, (int) ceil($total / $limit));
        $page = min($pages, max(1, absint($page)));
        $offset = ($page - 1) * $limit;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, event_type, order_id, cart_id,
                        recipient_type, recipient, message,
                        delivery_status, delivery_mode,
                        provider_message_id, provider_code,
                        error_code, attempts, created_at,
                        updated_at, sent_at
                 FROM {$table}
                 WHERE {$where}
                 ORDER BY id DESC
                 LIMIT %d OFFSET %d",
                $limit,
                $offset
            ),
            ARRAY_A
        );

        return [
            'rows' => is_array($rows) ? $rows : [],
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'status' => $status,
        ];
    }

    private static function render_history() {

        if (!HOM_SMS_Settings::can_manage()) {
            return;
        }

        $status = isset($_GET['sms_status'])
            && is_string($_GET['sms_status'])
            ? sanitize_key(wp_unslash($_GET['sms_status']))
            : 'all';

        $page = isset($_GET['sms_page'])
            ? absint($_GET['sms_page'])
            : 1;

        $result = self::history($status, $page);

        if (is_wp_error($result)) {
            return;
        }

        $statuses = self::history_statuses();
        $events = HOM_SMS_Settings::events();

        $colors = [
            'queued' => 'orange',
            'processing' => 'orange',
            'simulated' => 'green',
            'accepted' => 'green',
            'failed' => 'red',
            'uncertain' => 'orange',
            'blocked' => 'red',
            'cancelled' => 'neutral',
        ];

        ?>

        <section class="hom-card hom-sms-history"
                 id="hom-sms-history">

            <div class="hom-sms-history-heading">

                <div>
                    <h2>تاریخچه پیامک‌ها</h2>
                    <p>سوابق ارسال واقعی، آزمایشی و پیامک‌های متوقف‌شده.</p>
                </div>

                <strong>
                    <?php echo esc_html(
                        number_format_i18n($result['total'])
                    ); ?> پیامک
                </strong>

            </div>

            <form method="get"
                  action="<?php echo esc_url(
                      HOM_Router::panel_url() . '#hom-sms-history'
                  ); ?>"
                  class="hom-sms-history-filter">

                <input type="hidden"
                       name="view"
                       value="sms-management">

                <select name="sms_status"
                        aria-label="وضعیت پیامک">

                    <?php foreach ($statuses as $key => $label) : ?>

                        <option value="<?php echo esc_attr($key); ?>"
                            <?php selected($result['status'], $key); ?>>
                            <?php echo esc_html($label); ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit"
                        class="hom-button hom-button-primary">
                    نمایش
                </button>

            </form>

            <?php if (!$result['rows']) : ?>

                <div class="hom-sms-history-empty">
                    هنوز پیامکی با این وضعیت ثبت نشده است.
                </div>

            <?php else : ?>

                <div class="hom-sms-history-list">

                    <?php foreach ($result['rows'] as $row) :

                        $state = $row['delivery_status'];
                        $color = $colors[$state] ?? 'neutral';

                    ?>

                        <article class="hom-sms-history-item">

                            <div class="hom-sms-history-item-head">

                                <strong><?php echo esc_html(
                                    $events[$row['event_type']]['label']
                                        ?? $row['event_type']
                                ); ?></strong>

                                <span class="hom-sms-status hom-sms-status-<?php
                                    echo esc_attr($color);
                                ?>">
                                    <?php echo esc_html(
                                        $statuses[$state] ?? $state
                                    ); ?>
                                </span>

                            </div>

                            <div class="hom-sms-history-meta">

                                <span>
                                    شناسه:
                                    <?php echo esc_html($row['id']); ?>
                                </span>

                                <span>
                                    <?php echo 'manager' === $row['recipient_type']
                                        ? 'کارکنان' : 'مشتری'; ?>:
                                    <bdi><?php echo esc_html(
                                        $row['recipient']
                                    ); ?></bdi>
                                </span>

                                <span>
                                    حالت:
                                    <?php echo 'live' === $row['delivery_mode']
                                        ? 'واقعی' : 'آزمایشی'; ?>
                                </span>

                                <?php if ($row['order_id']) : ?>

                                    <span>
                                        سفارش:
                                        <?php echo esc_html($row['order_id']); ?>
                                    </span>

                                <?php endif; ?>

                                <?php if ($row['cart_id']) : ?>

                                    <span>
                                        سبد خرید:
                                        <?php echo esc_html($row['cart_id']); ?>
                                    </span>

                                <?php endif; ?>

                                <span>
                                    تعداد تلاش:
                                    <?php echo esc_html($row['attempts']); ?>
                                </span>

                            </div>

                            <div class="hom-sms-history-message">
                                <?php echo esc_html($row['message']); ?>
                            </div>

                            <div class="hom-sms-history-meta">

                                <span>
                                    زمان ثبت:
                                    <?php echo esc_html(
                                        HOM_Order_Followup::display_date(
                                            $row['created_at']
                                        )
                                    ); ?>
                                </span>

                                <?php if ($row['sent_at']) : ?>

                                    <span>
                                        زمان پذیرش:
                                        <?php echo esc_html(
                                            HOM_Order_Followup::display_date(
                                                $row['sent_at']
                                            )
                                        ); ?>
                                    </span>

                                <?php endif; ?>

                                <?php if ($row['provider_message_id']) : ?>

                                    <span>
                                        شناسه کاوه‌نگار:
                                        <bdi><?php echo esc_html(
                                            $row['provider_message_id']
                                        ); ?></bdi>
                                    </span>

                                <?php endif; ?>

                                <?php if ($row['error_code']) : ?>

                                    <span class="hom-sms-history-error">
                                        کد خطا:
                                        <bdi><?php echo esc_html(
                                            $row['error_code']
                                        ); ?></bdi>
                                    </span>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <?php if ($result['pages'] > 1) : ?>

                    <div class="hom-sms-history-pagination">

                        <?php foreach ([-1, 1] as $direction) :

                            $target = $result['page'] + $direction;

                            if (
                                $target < 1
                                || $target > $result['pages']
                            ) {
                                continue;
                            }

                            $url = add_query_arg([
                                'sms_status' => $result['status'],
                                'sms_page' => $target,
                            ], self::url());

                        ?>

                            <a class="hom-button"
                               href="<?php echo esc_url(
                                   $url . '#hom-sms-history'
                               ); ?>">
                                <?php echo -1 === $direction
                                    ? 'صفحه قبل' : 'صفحه بعد'; ?>
                            </a>

                        <?php endforeach; ?>

                        <span>
                            صفحه <?php echo esc_html($result['page']); ?>
                            از <?php echo esc_html($result['pages']); ?>
                        </span>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

            <p class="hom-sms-note">
                پذیرش پیامک توسط کاوه‌نگار به معنی تحویل قطعی
                آن به گوشی دریافت‌کننده نیست.
            </p>

        </section>

        <?php
    }

    public static function render() {

        if (!HOM_SMS_Settings::can_manage()) {

            echo '<div class="hom-alert hom-alert-error">'
                . 'دسترسی به مدیریت پیامک‌ها مجاز نیست.'
                . '</div>';

            return;
        }

        $settings = HOM_SMS_Settings::get();

        $notice = isset($_GET['notice'])
            ? sanitize_key(wp_unslash($_GET['notice']))
            : '';

        $notices = [
            'saved' => 'تنظیمات پیامک با موفقیت ذخیره شد.',
            'invalid_mode' => 'حالت ارسال معتبر نیست.',
            'live_blocked' => 'ارسال واقعی هنوز مجاز نیست.',
            'invalid_template' => 'متن پیامک نامعتبر است.',
            'invalid_placeholder' => 'متغیر ناشناخته در متن پیامک وجود دارد.',
            'settings_save_failed' => 'ذخیره تنظیمات انجام نشد.',
        ];

        $staff_url = add_query_arg(
            'view',
            'warehouse-staff',
            HOM_Router::panel_url()
        );

        ?>

        <div class="hom-page-heading">
            <div>
                <span class="hom-eyebrow">SMS MANAGEMENT</span>
                <h1>مدیریت پیامک‌ها</h1>
                <p>تنظیم اطلاع‌رسانی سفارش‌ها، متن پیامک‌ها و وضعیت ارسال.</p>
            </div>
        </div>

        <?php if (isset($notices[$notice])) : ?>

            <div class="hom-alert <?php echo 'saved' === $notice
                ? 'hom-alert-success' : 'hom-alert-error'; ?>">
                <?php echo esc_html($notices[$notice]); ?>
            </div>

        <?php endif; ?>

        <div class="hom-sms-summary">

            <article class="hom-card">
                <small>سامانه پیامکی</small>
                <strong>کاوه‌نگار</strong>
                <span><?php echo HOM_SMS_Settings::provider_ready()
                    ? 'پیکربندی موجود است'
                    : 'نیازمند پیکربندی'; ?></span>
            </article>

            <article class="hom-card">
                <small>وضعیت اطلاع‌رسانی</small>
                <strong><?php echo !empty($settings['enabled'])
                    ? 'فعال' : 'غیرفعال'; ?></strong>
            </article>

            <article class="hom-card">
                <small>حالت ارسال</small>
                <strong><?php echo 'live' === $settings['mode']
                    ? 'واقعی' : 'آزمایشی'; ?></strong>
                <span><?php echo HOM_SMS_Settings::live_allowed()
                    ? 'ارسال واقعی مجاز است'
                    : 'ارسال واقعی مسدود است'; ?></span>
            </article>

        </div>

        <div class="hom-sms-history-shortcut">
            <a class="hom-button" href="#hom-sms-history">
                مشاهده تاریخچه پیامک‌ها
            </a>
        </div>

        <form method="post"
              action="<?php echo esc_url(HOM_Router::panel_url()); ?>">

            <input type="hidden"
                   name="hom_action"
                   value="hom_save_sms_settings">

            <?php wp_nonce_field('hom_save_sms_settings'); ?>

            <section class="hom-card hom-sms-general">

                <h2>تنظیمات عمومی</h2>

                <label class="hom-staff-check">
                    <input type="checkbox"
                           name="enabled"
                           value="1"
                           <?php checked(!empty($settings['enabled'])); ?>>
                    فعال‌سازی سامانه اطلاع‌رسانی پیامکی
                </label>

                <label class="hom-field">
                    <span>حالت ارسال</span>

                    <select name="mode">
                        <option value="test"
                            <?php selected($settings['mode'], 'test'); ?>>
                            آزمایشی — بدون ارسال واقعی
                        </option>

                        <?php if (HOM_SMS_Settings::live_allowed()) : ?>

                            <option value="live"
                                <?php selected($settings['mode'], 'live'); ?>>
                                ارسال واقعی
                            </option>

                        <?php endif; ?>
                    </select>
                </label>

                <p class="hom-sms-note">
                    شماره همراه کارکنان و رویدادهای دریافتی هر شخص
                    از بخش نقش‌ها و مسئولیت‌ها تنظیم می‌شود.
                </p>

                <a class="hom-section-help-link"
                   href="<?php echo esc_url($staff_url); ?>">
                    تنظیم دریافت‌کنندگان داخلی ←
                </a>

            </section>

            <section class="hom-card hom-sms-general">

                <h2>متغیرهای قابل استفاده در متن پیامک</h2>

                <div class="hom-sms-variables">

                    <?php
                    $variables = [
                        'customer_name' => 'نام مشتری',
                        'order_number' => 'شماره سفارش',
                        'tracking_code' => 'کد رهگیری',
                        'cart_id' => 'شماره سبد خرید',
                        'store_name' => 'نام فروشگاه',
                    ];

                    foreach ($variables as $key => $label) :
                    ?>

                        <div>
                            <code dir="ltr"><?php echo esc_html(
                                '{' . $key . '}'
                            ); ?></code>
                            <span><?php echo esc_html($label); ?></span>
                        </div>

                    <?php endforeach; ?>

                </div>

                <p class="hom-sms-note">
                    فقط از متغیرهای مرتبط با همان رویداد استفاده کنید.
                    متن پیامک هنگام ثبت رویداد تکمیل می‌شود.
                </p>

            </section>

            <div class="hom-sms-event-heading">
                <h2>رویدادها و متن پیامک‌ها</h2>
                <p>ارسال هر رویداد برای مشتری و کارکنان به‌صورت مستقل تنظیم می‌شود.</p>
            </div>

            <div class="hom-sms-event-grid">

                <?php foreach (HOM_SMS_Settings::events() as $key => $event) : ?>

                    <article class="hom-card hom-sms-event">

                        <h3><?php echo esc_html($event['label']); ?></h3>

                        <?php foreach (['manager', 'customer'] as $channel) :

                            if (empty($event[$channel])) {
                                continue;
                            }

                            $field = '[' . $key . '][' . $channel . ']';

                            $label = 'manager' === $channel
                                ? 'اطلاع‌رسانی به کارکنان'
                                : 'اطلاع‌رسانی به مشتری';

                        ?>

                            <div class="hom-sms-channel">

                                <label class="hom-staff-check">
                                    <input type="checkbox"
                                           name="<?php echo esc_attr('events' . $field); ?>"
                                           value="1"
                                           <?php checked(!empty(
                                               $settings['events'][$key][$channel]
                                           )); ?>>
                                    <?php echo esc_html($label); ?>
                                </label>

                                <label class="hom-field">
                                    <span>متن پیامک</span>

                                    <textarea
                                        name="<?php echo esc_attr('templates' . $field); ?>"
                                        rows="4"
                                        maxlength="1000"
                                        required><?php echo esc_textarea(
                                            $settings['templates'][$key][$channel] ?? ''
                                        ); ?></textarea>
                                </label>

                            </div>

                        <?php endforeach; ?>

                        <?php if ('abandoned_cart_detected' === $key) : ?>

                            <p class="hom-sms-note">
                                پس از شناسایی سبد رهاشده دارای شماره تماس معتبر، به مسئولان منتخب اطلاع‌رسانی می‌شود. رضایت مشتری برای اطلاع‌رسانی داخلی به مسئولان الزامی نیست.
                            </p>

                        <?php elseif ('failed_payment_followup' === $key) : ?>

                            <p class="hom-sms-note">
                                ارسال با درخواست مسئول مجاز و پس از ثبت نتیجه پیگیری انجام می‌شود.
                            </p>

                        <?php elseif ('abandoned_cart_followup' === $key) : ?>

                            <p class="hom-sms-note">
                                ارسال فقط با رضایت معتبر مشتری و تأیید مسئول مجاز انجام می‌شود.
                            </p>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="hom-card hom-sms-save">

                <button type="submit"
                        class="hom-button hom-button-primary">
                    ذخیره تنظیمات پیامک‌ها
                </button>

            </div>

        </form>

        <?php

        self::render_history();
    }
}
