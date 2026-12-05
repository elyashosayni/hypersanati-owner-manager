<?php

defined('ABSPATH') || exit;

final class HOM_Abandoned_Cart_View {

    private static function url($filter = 'all', $page = 1) {

        return add_query_arg(
            [
                'view' => 'abandoned-carts',
                'cart_filter' => $filter,
                'cart_page' => $page,
            ],
            HOM_Router::panel_url()
        );
    }

    public static function render() {

        if (!HOM_Abandoned_Carts::can_manage()) {

            echo '<p>دسترسی به این بخش مجاز نیست.</p>';

            return;
        }

        $labels = [
            'all' => 'همه سبدهای رهاشده',
            'direct' => 'خرید مستقیم',
            'preinvoice' => 'پیش‌فاکتور',
            'guest' => 'مهمان',
            'registered' => 'کاربران ثبت‌نام‌شده',
            'contact_allowed' => 'دارای رضایت تماس',
            'recovered' => 'تبدیل‌شده به سفارش',
        ];

        $filter = isset($_GET['cart_filter'])
            && is_string($_GET['cart_filter'])
                ? sanitize_key(wp_unslash($_GET['cart_filter']))
                : 'all';

        if (!isset($labels[$filter])) {
            $filter = 'all';
        }

        $page = isset($_GET['cart_page'])
            && is_scalar($_GET['cart_page'])
                ? max(1, absint($_GET['cart_page']))
                : 1;

        $counts = HOM_Abandoned_Carts::summary_counts();

        $result = HOM_Abandoned_Carts::query_carts(
            $filter,
            $page,
            20
        );

        if (is_wp_error($result)) {

            echo esc_html($result->get_error_message());

            return;
        }

        ?>

        <section class="hom-cart-management">

            <header class="hom-cart-page-heading">

                <h1>مدیریت سبدهای رهاشده</h1>

                <p>
                    بررسی سبدهای خرید مستقیم و پیش‌فاکتور
                    که هنوز به سفارش تبدیل نشده‌اند.
                </p>

            </header>

            <div class="hom-cart-summary">

                <?php foreach ($labels as $key => $label) : ?>

                    <a
                        class="hom-cart-summary-card <?php
                            echo $filter === $key ? 'is-active' : '';
                        ?>"
                        href="<?php echo esc_url(self::url($key)); ?>"
                    >
                        <span><?php echo esc_html($label); ?></span>

                        <strong><?php echo esc_html(
                            number_format_i18n($counts[$key] ?? 0)
                        ); ?></strong>

                    </a>

                <?php endforeach; ?>

            </div>

            <div class="hom-cart-notice">

                سبدها پس از یک ساعت بدون تغییر،
                در بررسی دوره‌ای به‌عنوان رهاشده شناسایی می‌شوند.
                ثبت سبد به معنی ثبت سفارش یا رضایت مشتری برای تماس نیست.

            </div>

            <?php if (!$result['items']) : ?>

                <div class="hom-cart-empty">

                    <strong>سبدی برای نمایش وجود ندارد.</strong>

                    <p>سبدهای مطابق این فیلتر در این بخش نمایش داده می‌شوند.</p>

                </div>

            <?php else : ?>

                <div class="hom-cart-list">

                    <?php foreach ($result['items'] as $cart) : ?>

                        <article class="hom-cart-card">

                            <div class="hom-cart-card-heading">

                                <strong>
                                    سبد شماره
                                    <?php echo esc_html(
                                        number_format_i18n($cart['id'])
                                    ); ?>
                                </strong>

                                <span class="hom-cart-type">
                                    <?php echo esc_html($cart['type_label']); ?>
                                </span>

                            </div>

                            <div class="hom-cart-meta">

                                <span>
                                    نوع مشتری:
                                    <?php echo esc_html($cart['customer_type']); ?>
                                </span>

                                <span>
                                    تعداد اقلام:
                                    <?php echo esc_html(
                                        number_format_i18n($cart['item_count'])
                                    ); ?>
                                </span>

                                <span>
                                    آخرین تغییر:
                                    <?php echo esc_html(
                                        HOM_Order_Followup::display_date(
                                            $cart['last_activity_at']
                                        )
                                    ); ?>
                                </span>

                            </div>

                            <?php if ('recovered' === $cart['cart_status']) : ?>

                                <a class="hom-cart-order-link"
                                   href="<?php echo esc_url(
                                       HOM_Orders::detail_url(
                                           (int) $cart['recovered_order_id']
                                       )
                                   ); ?>">
                                    مشاهده سفارش مرتبط
                                </a>

                            <?php else : ?>

                                <details class="hom-cart-items">

                                    <summary>مشاهده اقلام سبد</summary>

                                    <?php foreach ($cart['items'] as $item) :

                                        $product = wc_get_product(
                                            $item['variation_id']
                                                ?: $item['product_id']
                                        );

                                        ?>

                                        <div class="hom-cart-item">

                                            <span><?php echo esc_html(
                                                $product
                                                    ? $product->get_name()
                                                    : 'محصول حذف‌شده یا ناموجود'
                                            ); ?></span>

                                            <strong><?php echo esc_html(
                                                number_format_i18n(
                                                    $item['quantity']
                                                )
                                            ); ?></strong>

                                        </div>

                                    <?php endforeach; ?>

                                </details>

                                <div class="hom-cart-consent <?php
                                    echo $cart['can_contact']
                                        ? 'is-allowed'
                                        : '';
                                ?>">

                                    <?php echo esc_html(
                                        $cart['can_contact']
                                            ? 'رضایت تماس ثبت شده است'
                                            : 'مجوز تماس ثبت نشده است'
                                    ); ?>

                                </div>

                                <?php

                                $contact = HOM_Abandoned_Carts::contact_context(
                                    $cart['id']
                                );

                                $sms_settings = HOM_SMS_Settings::get();

                                $sms_enabled =
                                    !empty($sms_settings['enabled'])
                                    && !empty(
                                        $sms_settings['events']
                                            ['abandoned_cart_followup']['customer']
                                    );

                                ?>

                                <?php if ($contact) : ?>

                                    <div class="hom-cart-followup">

                                        <button
                                            type="button"
                                            class="hom-cart-followup-button"
                                            data-cart-id="<?php echo esc_attr($cart['id']); ?>"
                                            data-url="<?php echo esc_url(HOM_Router::panel_url()); ?>"
                                            data-nonce="<?php echo esc_attr(
                                                wp_create_nonce(
                                                    'hom_cart_followup_' . $cart['id']
                                                )
                                            ); ?>"
                                            data-available="<?php echo $sms_enabled ? '1' : '0'; ?>"
                                            disabled
                                        >
                                            ارسال پیامک پیگیری
                                        </button>

                                        <small>
                                            <?php echo esc_html(
                                                $sms_enabled
                                                    ? 'ارسال فقط با تأیید شما و رضایت معتبر مشتری انجام می‌شود.'
                                                    : 'ارسال پیامک پیگیری در تنظیمات غیرفعال است.'
                                            ); ?>
                                        </small>

                                        <span
                                            class="hom-cart-followup-result"
                                            role="status"
                                            aria-live="polite"
                                        ></span>

                                    </div>

                                <?php elseif ($cart['can_contact']) : ?>

                                    <small class="hom-cart-followup-warning">
                                        شرایط تماس یا شماره همراه مشتری معتبر نیست.
                                    </small>

                                <?php endif; ?>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <?php if ($result['pages'] > 1) : ?>

                <nav class="hom-cart-pagination">

                    <?php if ($page > 1) : ?>

                        <a href="<?php echo esc_url(
                            self::url($filter, $page - 1)
                        ); ?>">صفحه قبل</a>

                    <?php endif; ?>

                    <span><?php echo esc_html(
                        number_format_i18n($page)
                        . ' از '
                        . number_format_i18n($result['pages'])
                    ); ?></span>

                    <?php if ($page < $result['pages']) : ?>

                        <a href="<?php echo esc_url(
                            self::url($filter, $page + 1)
                        ); ?>">صفحه بعد</a>

                    <?php endif; ?>

                </nav>

            <?php endif; ?>

        </section>

        <?php
    }
}
