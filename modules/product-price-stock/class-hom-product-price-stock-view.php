<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock_View {

    public static function can_view(): bool {
        return current_user_can(HOM_Capabilities::CAP_VIEW_PRODUCTS);
    }

    public static function render(): void {

        if (!self::can_view()) {
            echo '<p>شما مجوز دسترسی به این بخش را ندارید.</p>';
            return;
        }

        $search = isset($_GET['q']) && is_string($_GET['q'])
            ? sanitize_text_field(wp_unslash($_GET['q']))
            : '';

        $page = isset($_GET['paged'])
            ? max(1, absint($_GET['paged']))
            : 1;

        $result = HOM_Product_Price_Stock_Query::get_page(
            $search, 0, $page
        );

        $url = add_query_arg(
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

        <section class="hom-ps"
        data-price-decimals="<?php echo esc_attr(wc_get_price_decimals()); ?>">


            <div class="hom-page-heading hom-products-heading">

                <div>

                    <span class="hom-eyebrow">
                        PRICE &amp; STOCK
                    </span>

                    <h1>
                        مدیریت قیمت و موجودی محصولات
                    </h1>

                    <p>
                        محصولات فروش آنلاین را با نام، شناسه محصول (ID)،
                        کد SKU، Part Number یا برند پیدا کنید و قیمت
                        و موجودی آن‌ها را به‌صورت تکی یا گروهی مدیریت نمایید.
                    </p>

                    <a
                        href="<?php echo esc_url(add_query_arg(
                            'view',
                            'help-product-price-stock',
                            HOM_Router::panel_url()
                        )); ?>"
                        class="hom-section-help-link"
                    >
                        <span aria-hidden="true">👁</span>
                        <span>
                            راهنمای مدیریت قیمت و موجودی
                        </span>
                    </a>

                    <?php if (HOM_Product_Price_Stock_Audit::can_view()) : ?>

                        <a class="hom-section-help-link"
                           href="<?php echo esc_url(add_query_arg(
                               'view',
                               'product-price-stock-history',
                               HOM_Router::panel_url()
                           )); ?>">
                            <span aria-hidden="true">↶</span>
                            <span>تاریخچه تغییرات قیمت</span>
                        </a>

                    <?php endif; ?>

                </div>

                <div class="hom-products-count">
                    <strong>
                        <?php echo esc_html(
                            number_format_i18n($result['total'])
                        ); ?>
                    </strong>
                    <span>محصول</span>
                </div>

            </div>

            <?php if (
                current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
                && current_user_can(
                    HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES
                )
            ) : ?>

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

            <?php endif; ?>

            <section class="hom-products-toolbar">

                <form
                    method="get"
                    action="<?php echo esc_url(HOM_Router::panel_url()); ?>"
                    class="hom-search-form"
                >

                    <input
                        type="hidden"
                        name="view"
                        value="product-price-stock"
                    >

                    <div class="hom-search-field">

                        <input
                            type="search"
                            name="q"
                            value="<?php echo esc_attr($search); ?>"
                            placeholder="مثلاً KSM-1203، 6205، SKF یا نام محصول"
                            autocomplete="off"
                        >

                        <button
                            type="submit"
                            class="hom-button hom-button-primary"
                        >
                            جستجو
                        </button>

                    </div>

                    <?php if ($search !== '') : ?>

                        <a
                            class="hom-clear-search"
                            href="<?php echo esc_url($url); ?>"
                        >
                            پاک کردن جستجو
                        </a>

                    <?php endif; ?>

                </form>

            </section>

            <?php
            $stock_result = isset($_GET['hom_stock_result'])
                && is_string($_GET['hom_stock_result'])
                ? sanitize_key(wp_unslash($_GET['hom_stock_result']))
                : '';

            $stock_messages = [
                'saved'   => 'تعداد موجودی با موفقیت ذخیره شد.',
                'invalid' => 'محصول یا تعداد واردشده معتبر نیست.',
                'failed'  => 'ذخیره موجودی انجام نشد.',
            ];

            if (isset($stock_messages[$stock_result])) :
            ?>
                <div class="hom-ps-notice <?php echo $stock_result === 'saved' ? 'hom-ps-success' : 'hom-ps-error'; ?>" role="status">
                    <?php echo esc_html($stock_messages[$stock_result]); ?>
                </div>
            <?php endif; ?>



            <?php if (
    current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
    && current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
) : ?>

<div class="hom-ps-control-grid">

    <div class="hom-ps-operations hom-ps-selection"
     data-total="<?php echo esc_attr($result['total']); ?>">

    <div class="hom-ps-card-title">انتخاب محصولات</div>
<select id="hom-ps-selection-mode"
            aria-label="روش انتخاب محصولات">
        <option value="manual">انتخاب دستی محصولات</option>
        <option value="page">تمام محصولات این صفحه</option>
        <option value="filtered">تمام نتایج جستجو</option>
    </select>


    <div class="hom-ps-selection-summary">

        <strong id="hom-ps-selected-count" aria-live="polite">
        ۰ محصول انتخاب شده
    </strong>

        <button type="button"
                id="hom-ps-clear-selection"
                class="hom-button hom-ps-usd-cancel"
                aria-label="لغو انتخاب همه محصولات"
                title="لغو انتخاب همه محصولات"
                hidden>×</button>

    </div>

</div>

    <div class="hom-ps-operations hom-ps-usd-card">
        <div class="hom-ps-card-title">مدیریت نرخ دلار</div>


        <?php $usd_rate = HOM_Exchange_Rate::get_current_rate(); ?>

        <div class="hom-ps-usd-editor">

            <input type="number"
                   id="hom-ps-usd-rate"
                   value="<?php echo esc_attr($usd_rate ?? ''); ?>"
                   data-saved-rate="<?php echo esc_attr($usd_rate ?? ''); ?>"
                   aria-label="نرخ دلار به تومان"
                   placeholder="نرخ دلار"
                   min="1"
                   max="999999999"
                   step="1">

            <span class="hom-ps-usd-unit">تومان</span>

            <button type="button"
                id="hom-ps-save-usd"
                class="hom-button hom-ps-usd-confirm" aria-label="تأیید نرخ دلار" title="تأیید نرخ دلار" hidden
                data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                data-nonce="<?php echo esc_attr(wp_create_nonce('hom_save_usd_rate')); ?>"
                disabled>
            ✓
        </button>

            <button type="button"
                    id="hom-ps-cancel-usd"
                    class="hom-button hom-ps-usd-cancel"
                    aria-label="لغو تغییر نرخ دلار"
                    title="لغو تغییر"
                    hidden>×</button>

        </div>

        <select id="hom-ps-usd-mode"
                aria-label="نوع اعمال نرخ دلار">
            <option value="">نوع اعمال نرخ دلار</option>
            <option value="rate_only">فقط ثبت نرخ دلار</option>
            <option value="rate_and_prices">ثبت نرخ و تعدیل قیمت‌ها</option>
        </select>






    </div>

    <div class="hom-ps-operations hom-ps-price-controls">

        <div class="hom-ps-control-card">
            <div class="hom-ps-card-title">نوع عملیات قیمت</div>
            <select id="hom-ps-price-operation"
            aria-label="نوع عملیات تغییر قیمت">
        <option value="">نوع عملیات تغییر قیمت</option>
        <option value="percent_increase">افزایش درصدی قیمت</option>
        <option value="percent_decrease">کاهش درصدی قیمت</option>
        <option value="amount_increase">افزایش مبلغی قیمت</option>
        <option value="amount_decrease">کاهش مبلغی قیمت</option>
        <option value="set_price">تعیین قیمت ثابت</option>
    </select>
        </div>

        <div class="hom-ps-control-card">
            <div class="hom-ps-card-title">مقدار تغییر</div>
            <input type="number"
           id="hom-ps-price-value"
           data-currency="<?php echo esc_attr(get_woocommerce_currency()); ?>"
           aria-label="مقدار تغییر قیمت"
           placeholder="مقدار تغییر"
           min="0"
           step="any"
           disabled>
        </div>

        <div class="hom-ps-control-card">
            <div class="hom-ps-card-title">اجرای عملیات</div>
            <button type="button"
            id="hom-ps-preview-price"
                            data-execution-nonce="<?php echo esc_attr(wp_create_nonce('hom_execute_prices')); ?>"

        data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-nonce="<?php echo esc_attr(wp_create_nonce('hom_preview_prices')); ?>"

            class="hom-button hom-button-primary"
            disabled>
        تأیید نهایی تغییر قیمت
    </button>
        </div>

    </div>
</div>

<?php endif; ?>

            <div class="hom-ps-table-wrap">
                <table class="hom-products-table hom-ps-table">
                    <thead>
                        <tr>
                            <th>
        <input type="checkbox"
               id="hom-ps-select-page"
               aria-label="انتخاب تمام محصولات صفحه"
               <?php disabled(
                   !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
                   || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
               ); ?>>
    </th>
                            <th>تصویر</th>
                            <th>نام محصول</th>
                            <th>شناسه کالا</th>
                            <th>میزان تغییر قیمت</th>
                            <th>قیمت محصول</th>
                            <th>وضعیت موجودی</th>
                            <th>تعداد موجودی</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($result['ids'] as $id) :
                        $p = wc_get_product($id);
                        if (!$p) {
                            continue;
                        }
                    ?>
                        <tr>
                            <td>
        <input type="checkbox"
               class="hom-ps-product-select"
               value="<?php echo esc_attr($id); ?>"
               aria-label="انتخاب محصول"
               <?php disabled(
                   !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
                   || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
               ); ?>>
    </td>
                            <td><?php
                                echo wp_kses_post(
                                    $p->get_image([48, 48])
                                );
                            ?></td>
                            <td><?php echo esc_html($p->get_name()); ?></td>
                            <td><?php echo esc_html($p->get_sku()); ?></td>
                            <td class="hom-ps-change-cell">
        <div class="hom-ps-change-content" hidden>
            <div class="hom-ps-price-difference"></div>
            <div class="hom-ps-rounding-label" hidden></div>
            <span class="hom-ps-price-direction"
                  aria-hidden="true"></span>
        </div>
    </td>

    <td class="hom-ps-price-cell"
    data-product-id="<?php echo esc_attr($id); ?>"
    data-current-price="<?php echo esc_attr($p->get_price()); ?>"
    <?php
    $usd_base = HOM_Exchange_Rate::get_product_base($id);
    $usd_base_status = HOM_Exchange_Rate::get_product_base_status($p);
    ?>
    data-usd-base-rate="<?php echo esc_attr($usd_base['rate'] ?? ''); ?>"
    data-usd-base-price="<?php echo esc_attr($usd_base['price'] ?? ''); ?>"
    data-usd-base-status="<?php echo esc_attr($usd_base_status); ?>">

    <div class="hom-ps-current-price">
        <?php echo wp_kses_post(wc_price($p->get_price())); ?>
    </div>

    <div class="hom-ps-new-price" hidden></div>



</td>
                            <?php
                            $quantity = HOM_Product_Stock::get_quantity($id);
                            $stock_status = HOM_Product_Stock::get_status($id);

                            $stock_labels = [
                                'unknown'   => 'نامشخص',
                                'zero'      => 'اتمام موجودی ثبت‌شده',
                                'low'       => 'موجودی کم',
                                'available' => 'دارای موجودی',
                            ];
                            ?>
                            <td>
                                <?php echo esc_html(
        $quantity === null
            ? 'نامشخص'
            : ($quantity === 0
                ? 'اتمام موجودی ثبت‌شده'
                : number_format_i18n($quantity) . ' عدد موجود'
                    . ($stock_status === 'low' ? ' (کم)' : ''))
    ); ?>
                            </td>
                            <td>

                                <?php if (
                                    current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
                                    && current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_STOCK)
                                ) : ?>
                                    <form method="post"
                                          class="hom-ps-stock-form"
    data-stock-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
                                          action="<?php echo esc_url(HOM_Router::panel_url()); ?>">

                                        <input type="hidden"
                                               name="hom_action"
                                               value="hom_save_product_stock">

                                        <input type="hidden"
                                               name="product_id"
                                               value="<?php echo esc_attr($id); ?>">

                                        <?php wp_nonce_field(
                                            'hom_save_product_stock_' . $id,
                                            'hom_stock_nonce'
                                        ); ?>

                                        <div class="hom-field hom-ps-stock-field">
<input type="number"
                                               name="quantity"
                                               min="0"
                                               max="999999999"
                                               step="1"
                                               required
                                               aria-label="تعداد موجودی محصول"
                                               placeholder="تعداد"
                                               value="<?php echo esc_attr($quantity === null ? '' : $quantity); ?>"
                                               style="text-align:center">
</div>

                                        <button type="submit"
                                                class="hom-button hom-button-primary">
                                            <?php echo $quantity === null
                                                ? 'ثبت موجودی'
                                                : 'ویرایش موجودی'; ?>
                                        </button>

                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$result['ids']) : ?>
                        <tr>
                            <td colspan="8">محصولی یافت نشد.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="hom-ps-pagination">
                <?php for ($i = 1; $i <= $result['total_pages']; $i++) : ?>
                    <a class="<?php
                        echo $i === $result['page'] ? 'is-active' : '';
                    ?>" href="<?php
                        echo esc_url(add_query_arg([
                            'q' => $search,
                            'paged' => $i,
                        ], $url));
                    ?>"><?php echo esc_html($i); ?></a>
                <?php endfor; ?>
            </div>


<script>
(function () {
    const notice = document.querySelector('.hom-ps-success');
    if (!notice) return;

    window.setTimeout(function () {
        notice.classList.add('hom-ps-notice-hidden');

        window.setTimeout(function () {
            notice.remove();

            const url = new URL(window.location.href);
            url.searchParams.delete('hom_stock_result');
            window.history.replaceState(null, '', url.toString());
        }, 400);
    }, 10000);
})();
</script>
</section>

<script defer src="<?php echo esc_url(
    add_query_arg(
        'ver',
        filemtime(HOM_PATH . 'assets/js/product-price-execution.js'),
        HOM_URL . 'assets/js/product-price-execution.js'
    )
); ?>"></script>

<script defer src="<?php echo esc_url(
    add_query_arg(
        'ver',
        filemtime(HOM_PATH . 'assets/js/product-price-result.js'),
        HOM_URL . 'assets/js/product-price-result.js'
    )
); ?>"></script>

<script defer src="<?php echo esc_url(
    add_query_arg(
        'ver',
        filemtime(HOM_PATH . 'assets/js/product-price-stock.js'),
        HOM_URL . 'assets/js/product-price-stock.js'
    )
); ?>"></script>

        <?php
    }
}
