<?php

defined('ABSPATH') || exit;

final class HOM_Product_Price_Stock_Help {

    public static function render(): void {

        if (!HOM_Product_Price_Stock_View::can_view()) {
            echo '<div class="hom-alert hom-alert-error">شما مجوز دسترسی به این بخش را ندارید.</div>';
            return;
        }

        $help_url = add_query_arg(
            'view', 'help', HOM_Router::panel_url()
        );

        $products_url = add_query_arg(
            'view', 'product-price-stock', HOM_Router::panel_url()
        );

        ?>

        <div class="hom-help-page">

            <section class="hom-help-hero hom-help-hero-standard">

                <div class="hom-help-hero__icon" aria-hidden="true">
                    💰
                </div>

                <div class="hom-help-hero__content">

                    <span class="hom-help-kicker">
                        راهنمای مدیریت قیمت و موجودی
                    </span>

                    <h1>راهنمای مدیریت قیمت و موجودی محصولات</h1>

                    <p>راهنمای جستجو، قیمت‌گذاری و مدیریت موجودی
                        محصولات فروش آنلاین فروشگاه.</p>

                    <div class="hom-help-hero__actions">

                        <a
                            href="<?php echo esc_url($products_url); ?>"
                            class="hom-help-action hom-help-action-primary"
                        >
                            رفتن به مدیریت قیمت و موجودی
                        </a>

                        <a
                            href="<?php echo esc_url($help_url); ?>"
                            class="hom-help-action hom-help-action-secondary"
                        >
                            ← بازگشت به راهنمای پنل
                        </a>

                    </div>

                </div>

            </section>



            <section class="hom-help-topic">

                <div class="hom-help-topic__head">

                    <div class="hom-help-topic__icon">
                        💰
                    </div>

                    <div>

                        <span class="hom-help-kicker">
                            مدیریت محصولات فروش آنلاین
                        </span>

                        <h2>
                            آشنایی با مدیریت قیمت و موجودی
                        </h2>

                        <p>
                            این بخش برای مدیریت قیمت و موجودی
                            محصولات واجد شرایط فروش آنلاین طراحی شده است.
                        </p>

                    </div>

                    <a
                        href="<?php echo esc_url($products_url); ?>"
                        class="hom-help-action hom-help-action-primary"
                    >
                        رفتن به مدیریت قیمت و موجودی
                    </a>

                </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>دامنه عملکرد این بخش</strong>
                <p>این بخش برای مدیریت قیمت فروش و موجودی مدیریتی محصولات واجد شرایط فروش آنلاین طراحی شده است.</p><p>محصولاتی که صرفاً از طریق درخواست پیش‌فاکتور عرضه می‌شوند، مشمول این عملیات قیمت‌گذاری نیستند.</p><p>امکان تغییر قیمت و موجودی براساس مجوزهای حساب کاربری تعیین می‌شود.</p>
            </div>
        </section>


            </section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">🔎</div>
                <div>
                    <span class="hom-help-kicker">
                        جستجو و انتخاب
                    </span>
                    <h2>پیدا کردن و انتخاب محصولات</h2>
                    <p>پیش از هر عملیات، دامنه محصولات موردنظر را مشخص کنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. جستجوی محصول</strong>
                <p>با نام، شناسه محصول، SKU، شماره فنی یا برند محصولات موردنظر را پیدا کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. انتخاب دستی</strong>
                <p>محصولات مشخصی را برای عملیات انتخاب کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. انتخاب محصولات صفحه</strong>
                <p>محصولات صفحه جاری را در دامنه عملیات قرار دهید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. انتخاب تمام محصولات مطابق فیلتر</strong>
                <p>تمام محصولات مطابق شرایط جستجو و فیلتر، حتی محصولات صفحات دیگر، انتخاب می‌شوند.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. کنترل دامنه انتخاب</strong>
                <p>قبل از تأیید عملیات، تعداد و مشخصات محصولات انتخاب‌شده را بررسی کنید.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">📊</div>
                <div>
                    <span class="hom-help-kicker">
                        ابزارهای قیمت‌گذاری
                    </span>
                    <h2>روش‌های تغییر قیمت محصولات</h2>
                    <p>روش مناسب را متناسب با سیاست قیمت‌گذاری فروشگاه انتخاب کنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. افزایش درصدی</strong>
                <p>قیمت فعلی هر محصول به نسبت درصد واردشده افزایش می‌یابد. برای مثال، افزایش ۱۰ درصدی قیمت ۱۰۰ هزار تومان، برابر ۱۱۰ هزار تومان است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. کاهش درصدی</strong>
                <p>قیمت فعلی هر محصول به نسبت درصد واردشده کاهش می‌یابد. کاهش ۱۰ درصدی قیمت ۱۰۰ هزار تومان، برابر ۹۰ هزار تومان است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. افزایش مبلغ ثابت</strong>
                <p>مبلغ واردشده به قیمت فعلی هر محصول اضافه می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. کاهش مبلغ ثابت</strong>
                <p>مبلغ واردشده از قیمت فعلی هر محصول کسر می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. تعیین قیمت ثابت</strong>
                <p>برای یک محصول که به‌صورت دستی انتخاب شده است، می‌توانید قیمت نهایی مشخصی تعیین کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. تعدیل براساس نرخ ارز</strong>
                <p>قیمت محصولات متناسب با نسبت نرخ جدید دلار به نرخ قبلی ثبت‌شده تغییر می‌کند.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">✅</div>
                <div>
                    <span class="hom-help-kicker">
                        اجرای عملیات
                    </span>
                    <h2>پیش‌نمایش و تأیید نهایی تغییر قیمت</h2>
                    <p>هیچ تغییر قیمتی را بدون بررسی پیش‌نمایش تأیید نکنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. انتخاب محصولات</strong>
                <p>محصولات و دامنه موردنظر را مشخص کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. تعیین نوع عملیات</strong>
                <p>روش تغییر قیمت و مبلغ یا درصد موردنظر را وارد کنید. به واحد پول نمایش‌داده‌شده توجه داشته باشید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. مشاهده پیش‌نمایش</strong>
                <p>قیمت فعلی، قیمت پیشنهادی، میزان تغییر و تعداد محصولات را بررسی کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. تأیید نهایی</strong>
                <p>پس از اطمینان از صحت اطلاعات، اجرای عملیات را تأیید کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. مشاهده پیشرفت</strong>
                <p>محصولات به‌صورت مرحله‌ای پردازش می‌شوند و میزان پیشرفت عملیات نمایش داده می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. بررسی نتیجه</strong>
                <p>نتیجه نهایی و موارد ناموفق را بررسی کنید. سوابق عملیات در تاریخچه قابل مشاهده است.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">💱</div>
                <div>
                    <span class="hom-help-kicker">
                        مدیریت نرخ ارز
                    </span>
                    <h2>تعدیل قیمت براساس نرخ دلار</h2>
                    <p>این ابزار برای تغییر متناسب قیمت‌ها با نوسانات نرخ ارز است.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. بررسی نرخ قبلی</strong>
                <p>نرخ عمومی ثبت‌شده فروشگاه مبنای محاسبه است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. ورود نرخ جدید</strong>
                <p>نرخ جدید دلار را به تومان وارد کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. فرمول محاسبه</strong>
                <p>قیمت پیشنهادی برابر است با قیمت فعلی محصول ضربدر نسبت نرخ جدید به نرخ قبلی.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. مثال محاسبه</strong>
                <p>اگر نرخ دلار از ۱۰۰ هزار تومان به ۱۱۰ هزار تومان برسد، قیمت محصولات پیش از گرد کردن ۱۰ درصد افزایش می‌یابد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. نرخ عمومی فروشگاه</strong>
                <p>در این عملیات یک نرخ عمومی مبنا قرار می‌گیرد و نرخ مبنای جداگانه برای هر محصول وجود ندارد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. ثبت نرخ جدید</strong>
                <p>ثبت نرخ جدید به تکمیل موفق عملیات تعدیل قیمت وابسته است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. عملیات ارزی ناقص</strong>
                <p>اگر عملیات تعدیل ناقص بماند، اجرای تعدیل جدید ممکن است تا بررسی وضعیت قبلی محدود شود.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">🧮</div>
                <div>
                    <span class="hom-help-kicker">
                        محاسبات قیمت
                    </span>
                    <h2>قواعد گرد کردن قیمت‌ها</h2>
                    <p>قیمت نهایی ممکن است با نتیجه خام محاسبات متفاوت باشد.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. واحد پول ریال</strong>
                <p>در عملیات مشمول گرد کردن، قیمت به نزدیک‌ترین مضرب ۱۰ هزار ریال گرد می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. واحد پول تومان</strong>
                <p>در عملیات مشمول گرد کردن، قیمت به نزدیک‌ترین مضرب هزار تومان گرد می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. قیمت ثابت</strong>
                <p>قیمت ثابت واردشده مشمول گرد کردن تجاری نیست.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. بازیابی تاریخی</strong>
                <p>قیمت تاریخی بدون محاسبه مجدد و بدون گرد کردن تجاری بازیابی می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. کنترل قیمت نهایی</strong>
                <p>درصد واقعی تغییر ممکن است به‌دلیل گرد کردن با درصد واردشده متفاوت باشد. قیمت نهایی پیش‌نمایش را ملاک تصمیم‌گیری قرار دهید.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">📋</div>
                <div>
                    <span class="hom-help-kicker">
                        سوابق و گزارش‌ها
                    </span>
                    <h2>تاریخچه تغییرات قیمت</h2>
                    <p>تاریخچه برای بررسی، مستندسازی و بازیابی تغییرات قیمت است.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. مسئول عملیات</strong>
                <p>حساب کاربری انجام‌دهنده عملیات قابل مشاهده است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. تاریخ و زمان</strong>
                <p>زمان ثبت، اجرا و مدت عملیات را بررسی کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. نوع عملیات</strong>
                <p>روش قیمت‌گذاری و مقدار تغییر ثبت‌شده در سابقه نمایش داده می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. اطلاعات نرخ ارز</strong>
                <p>در عملیات ارزی، نرخ قبلی و جدید قابل بررسی است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. جزئیات محصولات</strong>
                <p>قیمت قبلی، قیمت هدف، اطلاعات گرد کردن و نتیجه پردازش محصولات را مشاهده کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. نتیجه نهایی</strong>
                <p>تعداد محصولات موفق، ناموفق و بدون تغییر را بررسی کنید.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">↩️</div>
                <div>
                    <span class="hom-help-kicker">
                        اصلاح قیمت‌ها
                    </span>
                    <h2>بازیابی قیمت از تاریخچه</h2>
                    <p>قیمت‌های تاریخی را با بررسی و تأیید مسئولیت مدیر بازیابی کنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. انتخاب سابقه</strong>
                <p>در تاریخچه تغییرات قیمت، سابقه واجد شرایط موردنظر را پیدا کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. بازیابی قیمت‌های بعد از عملیات</strong>
                <p>قیمت نهایی ثبت‌شده در سابقه انتخابی به‌عنوان قیمت هدف در نظر گرفته می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. بازیابی قیمت‌های قبل از عملیات</strong>
                <p>قیمت ثبت‌شده پیش از عملیات انتخابی به‌عنوان قیمت هدف در نظر گرفته می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. مثال بازیابی</strong>
                <p>اگر قیمت محصول در یک سابقه از ۱۰۰ هزار به ۱۲۰ هزار تومان تغییر کرده باشد، حالت قبل قیمت ۱۰۰ هزار و حالت بعد قیمت ۱۲۰ هزار تومان را هدف می‌گیرد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. بررسی پیش‌نمایش بازیابی</strong>
                <p>قیمت فعلی محصولات را با قیمت‌های تاریخی هدف مقایسه کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. تأیید مسئولیت</strong>
                <p>متن تأیید بازیابی را مطالعه کرده و گزینه پذیرش مسئولیت را فعال کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. ثبت تأیید مدیر</strong>
                <p>مشخصات حساب تأییدکننده و زمان تأیید برای مستندسازی داخلی عملیات ثبت می‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۸. اجرای بازیابی</strong>
                <p>پس از تأیید نهایی، عملیات اجرا شده و نتیجه هر محصول قابل بررسی خواهد بود.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">⚠️</div>
                <div>
                    <span class="hom-help-kicker">
                        ملاحظات بازیابی
                    </span>
                    <h2>نکات مهم پیش از بازیابی تاریخی</h2>
                    <p>بازیابی تاریخی یک تصمیم مدیریتی درباره قیمت فروش فعلی است.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. تغییرات بعدی قیمت</strong>
                <p>بازیابی ممکن است تغییرات انجام‌شده پس از سابقه انتخابی را جایگزین کند.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. مسئولیت مدیر</strong>
                <p>انتخاب قیمت تاریخی مناسب برعهده مدیر تأییدکننده است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. تعارض قیمت</strong>
                <p>اگر تغییر قیمت پس از پیش‌نمایش هنگام کنترل محصول شناسایی شود، سیستم آن محصول را بازنویسی نکرده و نتیجه را گزارش می‌دهد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. حفظ نرخ ارز</strong>
                <p>بازیابی قیمت باعث بازگشت نرخ عمومی دلار به نرخ تاریخی نمی‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. حفظ سوابق</strong>
                <p>بازیابی به‌عنوان عملیات مستقل ثبت می‌شود و سابقه اصلی حذف یا بازنویسی نمی‌شود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. قیمت‌های یکسان</strong>
                <p>اگر تمام قیمت‌های فعلی و هدف یکسان باشند، نیازی به اجرای بازیابی نیست.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. حفظ موجودی</strong>
                <p>عملیات بازیابی قیمت، موجودی محصولات را تغییر نمی‌دهد.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">🔄</div>
                <div>
                    <span class="hom-help-kicker">
                        تداوم عملیات
                    </span>
                    <h2>ادامه عملیات ناتمام</h2>
                    <p>در صورت قطع ارتباط، ابتدا وضعیت عملیات قبلی را بررسی کنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. برقراری ارتباط</strong>
                <p>در صورت قطع اینترنت یا بسته شدن مرورگر، پس از برقراری ارتباط به پنل بازگردید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. بررسی وضعیت</strong>
                <p>در مدیریت قیمت یا تاریخچه، وضعیت عملیات ناتمام را بررسی کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. حساب کاربری اولیه</strong>
                <p>ادامه عملیات با حساب کاربری شروع‌کننده همان عملیات امکان‌پذیر است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. ادامه پردازش</strong>
                <p>در صورت نمایش گزینه ادامه عملیات، پردازش محصولات باقی‌مانده را از سر بگیرید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. جلوگیری از اجرای تکراری</strong>
                <p>عملیات قبلی را از ابتدا تکرار نکنید؛ ممکن است بخشی از قیمت‌ها تغییر کرده باشند.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. کنترل موارد نامطمئن</strong>
                <p>محصولاتی که نتیجه پردازش آن‌ها قابل اطمینان نیست، نیازمند بررسی خواهند بود.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. بررسی نتیجه نهایی</strong>
                <p>پس از پایان، نتیجه و موارد ناموفق را در تاریخچه کنترل کنید.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">📦</div>
                <div>
                    <span class="hom-help-kicker">
                        کنترل موجودی
                    </span>
                    <h2>مدیریت موجودی محصولات</h2>
                    <p>موجودی مدیریتی برای کنترل داخلی تعداد کالاها استفاده می‌شود.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. پیدا کردن محصول</strong>
                <p>محصول موردنظر را با نام یا کد فنی جستجو کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. کنترل موجودی واقعی</strong>
                <p>تعداد کالا را با اطلاعات واقعی انبار تطبیق دهید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. ثبت تعداد</strong>
                <p>تعداد موجودی مدیریتی را وارد و ذخیره کنید.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. موجودی نامشخص</strong>
                <p>هنوز تعداد موجودی مدیریتی محصول ثبت نشده است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. موجودی صفر</strong>
                <p>تعداد موجودی ثبت‌شده محصول صفر است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. موجودی کم</strong>
                <p>موجودی مثبت و حداکثر دو عدد است.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. موجودی مناسب</strong>
                <p>تعداد موجودی از آستانه کمبود بیشتر است.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">⚠️</div>
                <div>
                    <span class="hom-help-kicker">
                        ملاحظات موجودی
                    </span>
                    <h2>تفاوت موجودی مدیریتی و وضعیت فروش</h2>
                    <p>ثبت موجودی مدیریتی به‌تنهایی وضعیت فروش محصول را تغییر نمی‌دهد.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. موجودی صفر و فروش</strong>
                <p>ثبت موجودی صفر به‌تنهایی فروش آنلاین محصول را متوقف نمی‌کند.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. دسته‌بندی محصولات</strong>
                <p>تغییر موجودی مدیریتی، دسته‌بندی فروش آنلاین یا مسیر درخواست پیش‌فاکتور را تغییر نمی‌دهد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. ثبت دستی موجودی</strong>
                <p>در وضعیت فعلی، کاهش خودکار این موجودی براساس سفارش‌ها پیاده‌سازی نشده است.</p>
            </div>
        </section>

</section>


        <section class="hom-help-topic">
            <div class="hom-help-topic__head">
                <div class="hom-help-topic__icon">☑️</div>
                <div>
                    <span class="hom-help-kicker">
                        کنترل نهایی
                    </span>
                    <h2>چک‌لیست مدیر پیش از تغییر قیمت</h2>
                    <p>پیش از اجرای عملیات گروهی، موارد زیر را بررسی کنید.</p>
                </div>
            </div>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۱. مشخصات محصولات</strong>
                <p>نام، برند، شماره فنی و تعداد محصولات صحیح باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۲. دامنه عملیات</strong>
                <p>انتخاب دستی، صفحه جاری یا تمام محصولات مطابق فیلتر به‌درستی مشخص شده باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۳. مبلغ و واحد پول</strong>
                <p>مبلغ، درصد، جهت تغییر و واحد پول صحیح باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۴. نرخ ارز</strong>
                <p>در عملیات ارزی، نرخ قبلی و جدید کنترل شده باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۵. پیش‌نمایش</strong>
                <p>قیمت نهایی محصولات پیش از تأیید بررسی شده باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۶. عملیات ناتمام</strong>
                <p>وضعیت عملیات قبلی مشخص شده باشد.</p>
            </div>
        </section>


        <section class="hom-help-important">
            <div class="hom-help-important__icon">ℹ️</div>
            <div>
                <strong>۷. نتیجه عملیات</strong>
                <p>پس از اجرا، تاریخچه و موارد ناموفق بررسی شود.</p>
            </div>
        </section>

</section>

</div>

        <?php
    }
}
