<?php

if (!defined('ABSPATH')) {
    exit;
}

final class HOM_Warehouse_Staff_View {

    private static function error_message(
        $code
    ) {

        $messages = [

            'display_name_required' =>
                'نام مسئول انبار را وارد کنید.',

            'username_invalid' =>
                'نام کاربری معتبر وارد کنید.',

            'username_exists' =>
                'این نام کاربری قبلاً ثبت شده است.',

            'owner_account_conflict' =>
                'این حساب متعلق به مدیر فروشگاه است و نمی‌تواند مسئول تأیید انبار باشد. برای انبار یک نام کاربری و رمز عبور مستقل ایجاد کنید.',

            'password_short' =>
                'رمز اولیه باید حداقل ۸ کاراکتر باشد.',

            'staff_missing' =>
                'کاربر موردنظر پیدا نشد.',

            'staff_not_managed' =>
                'این حساب جزو مسئولین تأیید انبار نیست.',

            'invalid_actor' =>
                'اجازه انجام این عملیات وجود ندارد.',
        ];


        return
            $messages[$code]
            ?? 'انجام عملیات با خطا مواجه شد.';
    }


    private static function render_directory() {

        $profiles = HOM_Staff_Directory::users();
        $roles = HOM_Staff_Directory::responsibilities();
        $events = HOM_Staff_Directory::notification_events();

        $notice = sanitize_key(
            wp_unslash($_GET['notice'] ?? '')
        );

        $errors = [
            'administrator_protected' => 'تنظیمات مدیر کل قابل تغییر نیست.',
            'invalid_mobile' => 'شماره همراه معتبر نیست.',
            'duplicate_mobile' => 'این شماره برای شخص دیگری ثبت شده است.',
            'responsibility_required' => 'حداقل یک مسئولیت انتخاب کنید.',
            'invalid_responsibility' => 'مسئولیت انتخاب‌شده مجاز نیست.',
            'invalid_events' => 'رویدادهای انتخاب‌شده معتبر نیستند.',
            'staff_busy' => 'لطفاً دوباره تلاش کنید.',
        ];

        ?>

        <section class="hom-staff-directory">

            <div class="hom-staff-directory-heading">
                <h2>مدیریت کارکنان و اطلاع‌رسانی</h2>
                <p>
                    مسئولیت‌ها، شماره همراه و پیامک‌های دریافتی
                    هر شخص را از این بخش تنظیم کنید.
                </p>
            </div>

            <?php if ('staff-profile-saved' === $notice) : ?>

                <div class="hom-alert hom-alert-success">
                    تنظیمات شخص با موفقیت ذخیره شد.
                </div>

            <?php elseif ('staff-profile-error' === $notice) : ?>

                <div class="hom-alert hom-alert-error">
                    <?php
                    echo esc_html(
                        $errors[
                            sanitize_key(
                                wp_unslash($_GET['staff_error'] ?? '')
                            )
                        ] ?? 'ذخیره اطلاعات ناموفق بود.'
                    );
                    ?>
                </div>

            <?php endif; ?>

            <div class="hom-staff-search-bar">

                <input type="search"
                       id="hom-staff-search"
                       placeholder="جستجوی نام، نام کاربری یا شماره همراه..."
                       aria-label="جستجوی کارکنان"
                       autocomplete="off">

                <select id="hom-staff-role-filter"
                        aria-label="فیلتر نقش کاربری">

                    <option value="all">همه کارکنان</option>
                    <option value="administrator">مدیران کل</option>
                    <option value="owner">مدیران پنل فروشگاه</option>
                    <option value="warehouse">مسئولین انبار</option>

                </select>

                <span id="hom-staff-result-count"
                      aria-live="polite">
                    <?php echo esc_html(count($profiles)); ?> نفر
                </span>

            </div>

            <div id="hom-staff-no-results" hidden>
                شخصی با مشخصات موردنظر یافت نشد.
            </div>

            <div class="hom-staff-directory-grid">

                <?php foreach ($profiles as $profile) : ?>

                    <article class="hom-card hom-staff-profile"
                             data-staff-role="<?php echo esc_attr(
                                 $profile['administrator']
                                     ? 'administrator'
                                     : ($profile['warehouse']
                                         ? 'warehouse'
                                         : 'owner')
                             ); ?>"
                             data-staff-search="<?php echo esc_attr(
                                 $profile['name'] . ' '
                                 . $profile['username'] . ' '
                                 . ($profile['editable']
                                     ? $profile['mobile']
                                     : '')
                                 . ' ' . $profile['account_role']
                             ); ?>">

                        <div class="hom-staff-profile-head">

                            <span class="hom-warehouse-staff-avatar">
                                <?php
                                echo esc_html(
                                    mb_substr($profile['name'], 0, 1)
                                );
                                ?>
                            </span>

                            <div>
                                <h3><?php echo esc_html($profile['name']); ?></h3>
                                <small dir="ltr">
                                    @<?php echo esc_html($profile['username']); ?>
                                </small>

                                <span class="hom-staff-main-role">
                                    <?php echo esc_html($profile['account_role']); ?>
                                </span>

                            </div>

                            <span class="hom-staff-account-state <?php
                                echo $profile['account_active']
                                    ? 'is-active'
                                    : 'is-inactive';
                            ?>">
                                <?php
                                echo $profile['account_active']
                                    ? 'حساب فعال'
                                    : 'حساب غیرفعال';
                                ?>
                            </span>

                        </div>

                        <?php if (!$profile['editable']) : ?>

                            <div class="hom-staff-protected">

                                <strong>حساب محافظت‌شده مدیر کل</strong>

                                <p>
                                    تغییر مسئولیت‌ها، شماره همراه و تنظیمات
                                    پیامکی این حساب فقط توسط مدیر کل امکان‌پذیر است.
                                </p>

                            </div>

                        <?php else : ?>

                        <form method="post"
                              action="<?php echo esc_url(HOM_Router::panel_url()); ?>">

                            <input type="hidden"
                                   name="hom_action"
                                   value="hom_save_staff_profile">

                            <input type="hidden"
                                   name="user_id"
                                   value="<?php echo esc_attr($profile['user_id']); ?>">

                            <?php
                            wp_nonce_field(
                                'hom_save_staff_profile_' . $profile['user_id']
                            );
                            ?>

                            <fieldset class="hom-staff-fieldset">

                                <legend>مسئولیت‌ها</legend>

                                <?php if ($profile['warehouse']) : ?>

                                    <span class="hom-staff-role-tag">
                                        مسئول تأیید انبار
                                    </span>

                                    <p class="hom-staff-note">
                                        دسترسی انبار مستقل از مدیریت فروشگاه است.
                                    </p>

                                <?php else : ?>

                                    <?php foreach ($roles as $key => $label) : ?>

                                        <?php if ('warehouse' === $key) continue; ?>

                                        <label class="hom-staff-check">
                                            <input type="checkbox"
                                                   name="responsibilities[]"
                                                   value="<?php echo esc_attr($key); ?>"
                                                <?php checked(
                                                    in_array(
                                                        $key,
                                                        $profile['responsibilities'],
                                                        true
                                                    )
                                                ); ?>>
                                            <span><?php echo esc_html($label); ?></span>
                                        </label>

                                    <?php endforeach; ?>

                                <?php endif; ?>

                            </fieldset>

                            <label class="hom-field">
                                <span>شماره همراه برای اطلاع‌رسانی</span>
                                <input type="tel"
                                       name="mobile"
                                       dir="ltr"
                                       inputmode="tel"
                                       maxlength="24"
                                       placeholder="09xxxxxxxxx"
                                       value="<?php echo esc_attr($profile['mobile']); ?>">
                            </label>

                            <label class="hom-staff-check hom-staff-sms-toggle">
                                <input type="checkbox"
                                       name="sms_enabled"
                                       value="1"
                                    <?php checked($profile['sms_enabled']); ?>>
                                <span>دریافت پیامک فعال باشد</span>
                            </label>

                            <fieldset class="hom-staff-fieldset">

                                <legend>رویدادهای پیامکی</legend>

                                <?php foreach ($events as $key => $label) : ?>

                                    <label class="hom-staff-check">
                                        <input type="checkbox"
                                               name="events[]"
                                               value="<?php echo esc_attr($key); ?>"
                                            <?php checked(
                                                in_array(
                                                    $key,
                                                    $profile['events'],
                                                    true
                                                )
                                            ); ?>>
                                        <span><?php echo esc_html($label); ?></span>
                                    </label>

                                <?php endforeach; ?>

                            </fieldset>

                            <button type="submit"
                                    class="hom-button hom-button-primary hom-button-full">
                                ذخیره تنظیمات شخص
                            </button>

                        </form>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        </section>

        <?php
    }

    public static function render() {

        if (
            !current_user_can(
                HOM_Capabilities::
                    CAP_MANAGE_WAREHOUSE_STAFF
            )
        ) {

            ?>
            <div class="hom-alert hom-alert-error">
                شما اجازه مدیریت مسئولین تأیید انبار را ندارید.
            </div>
            <?php

            return;
        }


        $help_url =
            add_query_arg(
                'view',
                'help-warehouse-staff',
                HOM_Router::panel_url()
            );


        $users =
            HOM_Warehouse_Staff::users();


        $active_count = 0;


        foreach ($users as $user) {

            if (
                HOM_Warehouse_Staff::
                    is_active($user)
            ) {

                $active_count++;
            }
        }


        $inactive_count =
            max(
                0,
                count($users) -
                $active_count
            );


        $notice =
            isset($_GET['notice'])
                ? sanitize_key(
                    wp_unslash(
                        $_GET['notice']
                    )
                )
                : '';


        $error_code =
            isset(
                $_GET[
                    'warehouse_staff_error'
                ]
            )
                ? sanitize_key(
                    wp_unslash(
                        $_GET[
                            'warehouse_staff_error'
                        ]
                    )
                )
                : '';

        ?>

        <div class="hom-page-heading">

            <div>

                <span class="hom-eyebrow">
                    ROLES & RESPONSIBILITIES
                </span>

                <h1>
                    نقش‌ها و مسئولیت‌ها
                </h1>

                <p>
                    مدیریت متمرکز مسئولیت کارکنان، اطلاع‌رسانی پیامکی
                    و حساب‌های مستقل تأیید انبار.
                </p>

                <a
                    href="<?php
                    echo esc_url(
                        $help_url
                    );
                    ?>"
                    class="hom-section-help-link"
                >
                    <span aria-hidden="true">?</span>
                    <span>
                        راهنمای تنظیم نقش‌ها و مسئولیت‌ها
                    </span>
                </a>

            </div>

        </div>


        <?php if (
            'warehouse-staff-created' ===
            $notice
        ) : ?>

            <div class="hom-alert hom-alert-success">
                مسئول جدید انبار با موفقیت ایجاد شد.
            </div>

        <?php elseif (
            'warehouse-staff-enabled' ===
            $notice
        ) : ?>

            <div class="hom-alert hom-alert-success">
                دسترسی مسئول انبار فعال شد.
            </div>

        <?php elseif (
            'warehouse-staff-disabled' ===
            $notice
        ) : ?>

            <div class="hom-alert hom-alert-success">
                دسترسی مسئول انبار غیرفعال شد؛
                حساب کاربری حذف نشده است.
            </div>

        <?php elseif (
            'warehouse-staff-error' ===
            $notice
        ) : ?>

            <div class="hom-alert hom-alert-error">
                <?php
                echo esc_html(
                    self::error_message(
                        $error_code
                    )
                );
                ?>
            </div>

        <?php endif; ?>


        <?php self::render_directory(); ?>

        <div class="hom-staff-directory-heading">
            <h2>مدیریت حساب‌های مستقل انبار</h2>
            <p>ایجاد، فعال‌سازی و غیرفعال‌سازی مسئولین تأیید انبار.</p>
        </div>

        <section class="hom-warehouse-staff-summary">

            <div>

                <span>
                    کل مسئولین
                </span>

                <strong>
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            count($users)
                        )
                    );
                    ?>
                </strong>

            </div>


            <div class="is-active">

                <span>
                    فعال
                </span>

                <strong>
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            $active_count
                        )
                    );
                    ?>
                </strong>

            </div>


            <div class="is-inactive">

                <span>
                    غیرفعال
                </span>

                <strong>
                    <?php
                    echo esc_html(
                        number_format_i18n(
                            $inactive_count
                        )
                    );
                    ?>
                </strong>

            </div>

        </section>


        <div class="hom-warehouse-staff-layout">


            <section class="hom-card hom-warehouse-staff-create">

                <div class="hom-warehouse-staff-section-head">

                    <div>

                        <span>
                            حساب جدید
                        </span>

                        <h2>
                            افزودن مسئول انبار
                        </h2>

                    </div>

                </div>


                <form
                    method="post"
                    action="<?php
                    echo esc_url(
                        HOM_Router::panel_url()
                    );
                    ?>"
                    autocomplete="off"
                >

                    <input
                        type="hidden"
                        name="hom_action"
                        value="hom_create_warehouse_staff"
                    >


                    <?php
                    wp_nonce_field(
                        'hom_create_warehouse_staff'
                    );
                    ?>


                    <label class="hom-field">

                        <span>
                            نام و نام خانوادگی
                        </span>

                        <input
                            type="text"
                            name="display_name"
                            required
                        >

                    </label>


                    <label class="hom-field">

                        <span>
                            نام کاربری
                        </span>

                        <input
                            type="text"
                            name="username"
                            dir="ltr"
                            autocomplete="off"
                            required
                        >

                        <small>
                            برای ورود مسئول انبار استفاده می‌شود.
                        </small>

                    </label>


                    <label class="hom-field">

                        <span>
                            رمز عبور اولیه
                        </span>

                        <input
                            type="password"
                            name="password"
                            dir="ltr"
                            autocomplete="new-password"
                            minlength="8"
                            required
                        >

                        <small>
                            حداقل ۸ کاراکتر.
                            رمز در وردپرس به‌صورت هش‌شده ذخیره می‌شود.
                        </small>

                    </label>


                    <button
                        type="submit"
                        class="hom-button hom-button-primary hom-button-full"
                    >
                        ایجاد مسئول انبار
                    </button>

                </form>


                <div class="hom-warehouse-staff-future">

                    <strong>
                        احراز هویت موبایلی
                    </strong>

                    <p>
                        اتصال شماره موبایل و OTP در مرحله بعد
                        روی همین حساب‌ها اضافه می‌شود و نیازی به
                        تغییر ساختار دسترسی انبار نخواهد بود.
                    </p>

                </div>

            </section>


            <section class="hom-card hom-warehouse-staff-list">

                <div class="hom-warehouse-staff-section-head">

                    <div>

                        <span>
                            دسترسی‌های فعلی
                        </span>

                        <h2>
                            فهرست مسئولین
                        </h2>

                    </div>

                </div>


                <?php if (!$users) : ?>

                    <div class="hom-warehouse-staff-empty">

                        <strong>
                            هنوز مسئول انباری تعریف نشده است.
                        </strong>

                        <p>
                            اولین حساب را از فرم کنار صفحه ایجاد کنید.
                        </p>

                    </div>

                <?php else : ?>


                    <div class="hom-warehouse-staff-users">

                        <?php
                        foreach ($users as $user) :

                            $active =
                                HOM_Warehouse_Staff::
                                    is_active(
                                        $user
                                    );

                            $created_at =
                                trim(
                                    (string)
                                    get_user_meta(
                                        $user->ID,
                                        '_hom_warehouse_staff_created_at',
                                        true
                                    )
                                );
                            ?>

                            <article
                                class="
                                    hom-warehouse-staff-user
                                    <?php
                                    echo $active
                                        ? 'is-active'
                                        : 'is-inactive';
                                    ?>
                                "
                            >

                                <div class="hom-warehouse-staff-user__identity">

                                    <span
                                        class="hom-warehouse-staff-avatar"
                                        aria-hidden="true"
                                    >
                                        <?php
                                        echo esc_html(
                                            mb_substr(
                                                $user->display_name
                                                    ?: $user->user_login,
                                                0,
                                                1
                                            )
                                        );
                                        ?>
                                    </span>


                                    <div>

                                        <strong>
                                            <?php
                                            echo esc_html(
                                                $user->display_name
                                                    ?: $user->user_login
                                            );
                                            ?>
                                        </strong>

                                        <span dir="ltr">
                                            @<?php
                                            echo esc_html(
                                                $user->user_login
                                            );
                                            ?>
                                        </span>

                                    </div>

                                </div>


                                <div class="hom-warehouse-staff-user__meta">

                                    <span
                                        class="
                                            hom-warehouse-staff-status
                                            <?php
                                            echo $active
                                                ? 'is-active'
                                                : 'is-inactive';
                                            ?>
                                        "
                                    >
                                        <?php
                                        echo $active
                                            ? 'فعال'
                                            : 'غیرفعال';
                                        ?>
                                    </span>


                                    <small>
                                        ID:
                                        <?php
                                        echo esc_html(
                                            $user->ID
                                        );
                                        ?>

                                        <?php if ($created_at) : ?>

                                            · ایجاد:
                                            <?php
                                            echo esc_html(
                                                $created_at
                                            );
                                            ?>

                                        <?php endif; ?>
                                    </small>

                                </div>


                                <form
                                    method="post"
                                    action="<?php
                                    echo esc_url(
                                        HOM_Router::panel_url()
                                    );
                                    ?>"
                                >

                                    <input
                                        type="hidden"
                                        name="hom_action"
                                        value="hom_toggle_warehouse_staff"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?php
                                        echo esc_attr(
                                            $user->ID
                                        );
                                        ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="staff_active"
                                        value="<?php
                                        echo $active
                                            ? '0'
                                            : '1';
                                        ?>"
                                    >


                                    <?php
                                    wp_nonce_field(
                                        'hom_toggle_warehouse_staff_' .
                                        $user->ID
                                    );
                                    ?>


                                    <button
                                        type="submit"
                                        class="
                                            hom-button
                                            <?php
                                            echo $active
                                                ? 'hom-button-secondary'
                                                : 'hom-button-primary';
                                            ?>
                                        "
                                    >
                                        <?php
                                        echo $active
                                            ? 'غیرفعال کردن دسترسی'
                                            : 'فعال کردن دسترسی';
                                        ?>
                                    </button>

                                </form>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

        </div>

        <?php
    }
}
