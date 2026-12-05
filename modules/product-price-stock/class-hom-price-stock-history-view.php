<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_History_View {

    public static function render(): void {

        if (!HOM_Product_Price_Stock_Audit::can_view()) {
            echo '<p>شما مجوز مشاهده تاریخچه را ندارید.</p>';
            return;
        }

        $page = isset($_GET['paged']) && is_scalar($_GET['paged'])
            ? max(1, absint($_GET['paged']))
            : 1;

        try {
            $result = HOM_Product_Price_Stock_Audit::get_history($page);
        } catch (Throwable $e) {
            echo '<p>دریافت تاریخچه تغییرات انجام نشد.</p>';
            return;
        }

        $url = add_query_arg(
            'view',
            'product-price-stock-history',
            HOM_Router::panel_url()
        );

        $back = add_query_arg(
            'view',
            'product-price-stock',
            HOM_Router::panel_url()
        );

        ?>

        <link rel="stylesheet" href="<?php
            echo esc_url(
                HOM_URL . 'assets/css/product-price-stock.css?ver=' .
                filemtime(HOM_PATH . 'assets/css/product-price-stock.css')
            );
        ?>">

        <link rel="stylesheet" href="<?php
            echo esc_url(
                HOM_URL . 'assets/css/product-price-recovery.css?ver=' .
                filemtime(HOM_PATH . 'assets/css/product-price-recovery.css')
            );
        ?>">

        <div class="hom-page-heading hom-products-heading">

            <div>
                <span class="hom-eyebrow">PRICE HISTORY</span>

                <h1>تاریخچه تغییر قیمت محصولات</h1>

                <p>
                    مشاهده سوابق تغییر قیمت، نرخ دلار،
                    مدیر اجراکننده و نتیجه هر عملیات.
                </p>

                <a class="hom-section-help-link"
                   href="<?php echo esc_url($back); ?>">
                    بازگشت به مدیریت قیمت و موجودی
                </a>
            </div>

            <div class="hom-products-count">
                <strong id="hom-price-history-count">
                    <?php echo esc_html(
                        number_format_i18n($result['total'])
                    ); ?>
                </strong>
                <span>عملیات ثبت‌شده</span>
            </div>

        </div>

        <section
            class="hom-price-recovery"
            data-hom-price-recovery
            data-ajax-url="<?php echo esc_url(
                admin_url('admin-ajax.php')
            ); ?>"
            data-execution-nonce="<?php echo esc_attr(
                wp_create_nonce('hom_execute_prices')
            ); ?>"
            aria-label="مدیریت عملیات ناتمام"
            hidden
        ></section>

        <section
            id="hom-price-history-list"
            data-page="<?php echo esc_attr($result['page']); ?>"
            data-ajax-url="<?php echo esc_url(
                admin_url('admin-ajax.php')
            ); ?>"
            data-nonce="<?php echo esc_attr(
                wp_create_nonce('hom_refresh_price_history')
            ); ?>"
        >
            <?php self::render_history_list($result, $url); ?>
        </section>

        <script defer src="<?php echo esc_url(
            plugins_url(
                'assets/js/product-price-execution.js',
                HOM_PATH . 'hypersanati-owner-manager.php'
            ) . '?ver=' . filemtime(
                HOM_PATH . 'assets/js/product-price-execution.js'
            )
        ); ?>"></script>

        <script defer src="<?php echo esc_url(
            plugins_url(
                'assets/js/product-price-result.js',
                HOM_PATH . 'hypersanati-owner-manager.php'
            ) . '?ver=' . filemtime(
                HOM_PATH . 'assets/js/product-price-result.js'
            )
        ); ?>"></script>

        <script defer src="<?php echo esc_url(
            plugins_url(
                'assets/js/product-price-history.js',
                HOM_PATH . 'hypersanati-owner-manager.php'
            ) . '?ver=' . filemtime(
                HOM_PATH . 'assets/js/product-price-history.js'
            )
        ); ?>"></script>

        <?php
    }


    public static function render_history_list(
        array $result,
        string $url
    ): void {

        ?>
        <?php if (empty($result['items'])) : ?>

            <p>هنوز سابقه‌ای برای نمایش وجود ندارد.</p>

        <?php else : ?>

            <table class="hom-products-table">

                <thead>
                    <tr>
                        <th>شناسه</th>
                        <th>عنوان عملیات</th>
                        <th>تاریخ و ساعت</th>
                        <th>مدیر اجراکننده</th>
                        <th>نرخ دلار (تومان)</th>
                        <th>نتیجه محصولات</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($result['items'] as $job) : ?>

                    <tr>

                        <td data-label="شناسه">
                            #<?php echo esc_html($job['id']); ?>
                        </td>

                        <td data-label="عنوان عملیات">
                            <strong>
                                <?php echo esc_html(
                                    HOM_Product_Price_Stock_Audit::get_operation_title($job)
                                ); ?>
                            </strong>
                        </td>

                        <td data-label="تاریخ و ساعت">

                            <?php

                            try {

                                $date = HOM_Datetime::format_utc(
                                    $job['finished_at'] ?: $job['created_at']
                                );

                            } catch (Throwable $e) {

                                $date = null;
                            }

                            ?>

                            <?php if ($date !== null) : ?>

                                <time datetime="<?php echo esc_attr(
                                    $date['iso8601']
                                ); ?>">

                                    <strong>
                                        <?php echo esc_html(
                                            $date['weekday']
                                        ); ?>
                                    </strong>

                                    <span dir="ltr">
                                        <?php echo esc_html(
                                            $date['time']
                                        ); ?>
                                    </span>

                                    <?php if ($date['jalali'] !== null) : ?>

                                        <small dir="rtl">
                                            <?php echo esc_html(
                                                $date['jalali_long']
                                                ?: $date['jalali']
                                            ); ?>
                                        </small>

                                    <?php endif; ?>

                                    <small dir="ltr">
                                        <?php echo esc_html(
                                            $date['gregorian']
                                        ); ?>
                                    </small>

                                </time>

                            <?php else : ?>

                                <small>تاریخ نامعتبر</small>

                            <?php endif; ?>

                        </td>

                        <td data-label="مدیر اجراکننده">
                            <?php echo esc_html($job['user_name']); ?>
                        </td>

                        <td data-label="نرخ دلار">
                            <?php echo esc_html(
                                $job['old_usd_rate'] !== null
                                    ? number_format_i18n((int) $job['old_usd_rate'])
                                    : 'ثبت نشده'
                            ); ?>

                            <span aria-hidden="true"> ← </span>

                            <?php echo esc_html(
                                $job['new_usd_rate'] !== null
                                    ? number_format_i18n((int) $job['new_usd_rate'])
                                    : 'ثبت نشده'
                            ); ?>
                        </td>

                        <td data-label="نتیجه محصولات">
                            <?php echo esc_html(
                                number_format_i18n((int) $job['total_count'])
                            ); ?> محصول

                            <small>
                                موفق:
                                <?php echo esc_html($job['success_count']); ?>
                            </small>

                            <small>
                                ناموفق:
                                <?php echo esc_html($job['failed_count']); ?>
                            </small>

                            <small>
                                بدون تغییر:
                                <?php echo esc_html($job['skipped_count']); ?>
                            </small>
                        </td>

                        <td data-label="وضعیت">
                            <?php echo esc_html(
                                HOM_Product_Price_Stock_Audit::get_status_label(
                                    $job['status']
                                )
                            ); ?>
                        </td>

                        <td data-label="عملیات">

                            <button
                                type="button"
                                class="hom-button hom-price-history-details"
                                data-job-id="<?php echo esc_attr($job['id']); ?>"
                                data-ajax-url="<?php echo esc_url(
                                    admin_url('admin-ajax.php')
                                ); ?>"
                                data-nonce="<?php echo esc_attr(
                                    wp_create_nonce('hom_get_price_job_details')
                                ); ?>"
                            >
                                مشاهده جزئیات
                            </button>

                            <?php if (
                                in_array(
                                    $job['status'],
                                    ['completed', 'partial'],
                                    true
                                )
                                && (int) $job['success_count'] > 0
                            ) : ?>

                                <button
                                    type="button"
                                    class="hom-button hom-price-history-restore"
                                    data-job-id="<?php echo esc_attr($job['id']); ?>"
                                    data-ajax-url="<?php echo esc_url(
                                        admin_url('admin-ajax.php')
                                    ); ?>"
                                    data-preview-nonce="<?php echo esc_attr(
                                        wp_create_nonce('hom_preview_restore_prices')
                                    ); ?>"
                                    data-execution-nonce="<?php echo esc_attr(
                                        wp_create_nonce('hom_execute_prices')
                                    ); ?>"
                                >
                                    بازیابی قیمت‌ها
                                </button>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

            <?php if ($result['total_pages'] > 1) : ?>

                <nav class="hom-pagination"
                     aria-label="صفحه‌بندی تاریخچه">

                    <div>

                        <?php if ($result['page'] > 1) : ?>

                            <a href="<?php echo esc_url(
                                add_query_arg(
                                    'paged',
                                    $result['page'] - 1,
                                    $url
                                )
                            ); ?>">صفحه قبل</a>

                        <?php endif; ?>

                        <span>
                            صفحه <?php echo esc_html($result['page']); ?>
                            از <?php echo esc_html($result['total_pages']); ?>
                        </span>

                        <?php if (
                            $result['page'] < $result['total_pages']
                        ) : ?>

                            <a href="<?php echo esc_url(
                                add_query_arg(
                                    'paged',
                                    $result['page'] + 1,
                                    $url
                                )
                            ); ?>">صفحه بعد</a>

                        <?php endif; ?>

                    </div>

                </nav>

            <?php endif; ?>

        <?php endif; ?>

        <?php
    }
}
