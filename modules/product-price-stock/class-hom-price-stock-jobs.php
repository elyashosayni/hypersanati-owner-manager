<?php

defined('ABSPATH') || exit;

final class HOM_Price_Stock_Jobs {

    const PREVIEW_TTL = 900;

    const RESTORE_CONFIRMATION_VERSION = 'restore-v1';

    public static function create_preview(
        array $preview,
        string $operation_value,
        $expected_old_rate
    ): array {

        global $wpdb;

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        if (
            get_option(HOM_Price_Stock_Schema::VERSION_OPTION)
            !== HOM_Price_Stock_Schema::VERSION
        ) {
            throw new RuntimeException(
                'ساختار تاریخچه قیمت آماده نیست.'
            );
        }

        if (
            empty($preview['can_execute'])
            || empty($preview['items'])
            || !empty($preview['errors'])
        ) {
            throw new InvalidArgumentException(
                'پیش‌نمایش قابل اجرا نیست.'
            );
        }

        $is_restore = $preview['operation'] === 'rollback';

        if ($is_restore) {

            HOM_Price_Stock_Restore::validate_mode(
                $preview['restore_mode']
            );

            if (
                empty($preview['parent_job_id'])
                || $preview['scope'] !== 'history'
            ) {
                throw new InvalidArgumentException(
                    'مرجع بازیابی معتبر نیست.'
                );
            }

            // Rebuild restore preview from trusted server-side history.
            $verified_preview = HOM_Price_Stock_Restore::build_preview(
                (int) $preview['parent_job_id'],
                $preview['restore_mode']
            );

            // The displayed and persisted price snapshots must match.
            $snapshot_fields = [
                'scope',
                'operation',
                'parent_job_id',
                'restore_mode',
                'currency',
                'price_decimals',
                'summary',
                'items',
                'errors',
                'can_execute',
            ];

            foreach ($snapshot_fields as $field) {

                if (
                    !array_key_exists($field, $preview)
                    || $preview[$field] !== $verified_preview[$field]
                ) {
                    throw new RuntimeException(
                        'اطلاعات پیش‌نمایش بازیابی تغییر کرده است. پیش‌نمایش جدید ایجاد کنید.'
                    );
                }
            }

            $preview = $verified_preview;

            if (
                empty($preview['can_execute'])
                || empty($preview['items'])
                || !empty($preview['errors'])
            ) {
                throw new RuntimeException(
                    'پیش‌نمایش بازیابی قابل اجرا نیست.'
                );
            }

            $operation_value = $preview['restore_mode'];
        }

        $old_rate = HOM_Exchange_Rate::get_current_rate();

        if (!$is_restore && $old_rate !== null) {

            if (
                HOM_Exchange_Rate::validate_rate($expected_old_rate)
                !== $old_rate
            ) {
                throw new RuntimeException(
                    'نرخ دلار تغییر کرده است. پیش‌نمایش را مجدداً انجام دهید.'
                );
            }

        } elseif (!$is_restore && $expected_old_rate !== '') {

            throw new RuntimeException(
                'وضعیت نرخ دلار تغییر کرده است.'
            );
        }

        $new_rate = $is_restore
            ? $old_rate
            : HOM_Exchange_Rate::validate_rate(
                $preview['usd_rate']
            );

        $jobs = HOM_Price_Stock_Schema::jobs_table();
        $items = HOM_Price_Stock_Schema::items_table();

        $user = wp_get_current_user();
        $uuid = wp_generate_uuid4();

        $now = gmdate('Y-m-d H:i:s');

        $expires = gmdate(
            'Y-m-d H:i:s',
            time() + self::PREVIEW_TTL
        );

        if ($wpdb->query('START TRANSACTION') === false) {
            throw new RuntimeException(
                'شروع ثبت تاریخچه امکان‌پذیر نیست.'
            );
        }

        try {

            $inserted = $wpdb->insert($jobs, [
                'job_uuid' => $uuid,
                'user_id' => $user->ID,
                'user_name' => $user->display_name,
                'operation' => $preview['operation'],
                'operation_value' => $operation_value,
                'selection_scope' => $preview['scope'],
                'parent_job_id' => $is_restore
                    ? (int) $preview['parent_job_id']
                    : null,
                'restore_mode' => $is_restore
                    ? $preview['restore_mode']
                    : null,
                'currency' => get_woocommerce_currency(),
                'price_decimals' => wc_get_price_decimals(),
                'old_usd_rate' => $old_rate,
                'new_usd_rate' => $new_rate,
                'status' => 'preview',
                'total_count' => count($preview['items']),
                'created_at' => $now,
                'updated_at' => $now,
                'expires_at' => $expires,
            ]);

            if ($inserted !== 1) {
                throw new RuntimeException(
                    'ثبت اطلاعات عملیات ناموفق بود.'
                );
            }

            $job_id = (int) $wpdb->insert_id;

            foreach ($preview['items'] as $item) {

                $inserted = $wpdb->insert($items, [
                    'job_id' => $job_id,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'sku' => $item['sku'],
                    'old_price' => $item['current_price'],
                    'old_regular_price' => $item['regular_price'],
                    'old_sale_price' => $item['sale_price'],
                    'new_price' => $item['final_price'],
                    'raw_price' => $item['raw_price'],
                    'rounding_difference' => $item['rounding_difference'],
                    'source_item_id' => $is_restore
                        ? (int) $item['source_item_id']
                        : null,
                    'restore_target_price' => $is_restore
                        ? $item['restore_target_price']
                        : null,
                    'status' => 'pending',
                ]);

                if ($inserted !== 1) {
                    throw new RuntimeException(
                        'ثبت سوابق محصولات ناموفق بود.'
                    );
                }
            }

            if ($wpdb->query('COMMIT') === false) {
                throw new RuntimeException(
                    'ذخیره نهایی پیش‌نمایش ناموفق بود.'
                );
            }

            return [
                'job_id' => $job_id,
                'job_uuid' => $uuid,
                'expires_at' => $expires,
                'total_count' => count($preview['items']),
                'status' => 'preview',
            ];

        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');

            throw $e;
        }
    }

    public static function validate_execution(string $uuid): array {

        global $wpdb;

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        if (
            get_option(HOM_Price_Stock_Schema::VERSION_OPTION)
            !== HOM_Price_Stock_Schema::VERSION
        ) {
            throw new RuntimeException('ساختار تاریخچه آماده نیست.');
        }

        if (!wp_is_uuid($uuid, 4)) {
            throw new InvalidArgumentException('شناسه عملیات نامعتبر است.');
        }

        $jobs = HOM_Price_Stock_Schema::jobs_table();
        $items = HOM_Price_Stock_Schema::items_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$jobs}` WHERE job_uuid = %s",
                $uuid
            ),
            ARRAY_A
        );

        if (
            !$job
            || (int) $job['user_id'] !== get_current_user_id()
        ) {
            throw new RuntimeException('عملیات معتبر یافت نشد.');
        }

        if ($job['status'] !== 'preview') {
            throw new RuntimeException(
                'این عملیات قبلاً پردازش شده یا قابل اجرا نیست.'
            );
        }

        if (
            empty($job['expires_at'])
            || strtotime($job['expires_at'] . ' UTC') <= time()
        ) {
            throw new RuntimeException(
                'اعتبار پیش‌نمایش پایان یافته است.'
            );
        }

        if (
            $job['currency'] !== get_woocommerce_currency()
            || (int) $job['price_decimals'] !== wc_get_price_decimals()
        ) {
            throw new RuntimeException(
                'تنظیمات واحد پول تغییر کرده است.'
            );
        }

        $saved_rate = $job['old_usd_rate'] === null
            ? null
            : (int) $job['old_usd_rate'];

        if (
            $job['operation'] !== 'rollback'
            && $saved_rate !== HOM_Exchange_Rate::get_current_rate()
        ) {
            throw new RuntimeException(
                'نرخ دلار تغییر کرده است. پیش‌نمایش جدید ایجاد کنید.'
            );
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM `{$items}` WHERE job_id = %d ORDER BY id ASC",
                $job['id']
            ),
            ARRAY_A
        );

        if (
            empty($rows)
            || count($rows) !== (int) $job['total_count']
        ) {
            throw new RuntimeException('اطلاعات عملیات ناقص است.');
        }

        if (
            $job['operation'] === 'set_price'
            && (
                $job['selection_scope'] !== 'manual'
                || count($rows) !== 1
            )
        ) {
            throw new RuntimeException('تعیین قیمت ثابت نامعتبر است.');
        }

        $decimals = (int) $job['price_decimals'];

        $is_restore = $job['operation'] === 'rollback';

        $restore_source_items = [];

        if ($is_restore) {

            HOM_Price_Stock_Restore::validate_mode(
                (string) $job['restore_mode']
            );

            if (
                (int) $job['parent_job_id'] < 1
                || $job['selection_scope'] !== 'history'
                || $job['operation_value'] !== $job['restore_mode']
            ) {
                throw new RuntimeException(
                    'ساختار عملیات بازیابی معتبر نیست.'
                );
            }

            $source = HOM_Price_Stock_Restore::get_source(
                (int) $job['parent_job_id'],
                (string) $job['restore_mode']
            );

            foreach ($source['items'] as $source_item) {

                $restore_source_items[
                    (int) $source_item['source_item_id']
                ] = $source_item;
            }

            if (count($restore_source_items) !== count($rows)) {
                throw new RuntimeException(
                    'تعداد اقلام بازیابی با سابقه اصلی مطابقت ندارد.'
                );
            }
        }

        foreach ($rows as $item) {

            if ($is_restore) {

                if (
                    $item['status'] !== 'pending'
                    || (int) $item['product_id'] < 1
                    || (int) $item['source_item_id'] < 1
                ) {
                    throw new RuntimeException(
                        'ساختار اقلام بازیابی معتبر نیست.'
                    );
                }

                $target =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) $item['new_price'],
                        $decimals
                    );

                $historical_target =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) $item['restore_target_price'],
                        $decimals
                    );

                HOM_Price_Stock_Restore::normalize_exact_price(
                    (string) $item['old_price'],
                    $decimals
                );

                if ($target !== $historical_target) {
                    throw new RuntimeException(
                        'قیمت هدف بازیابی با سابقه مطابقت ندارد.'
                    );
                }

                $source_item_id = (int) $item['source_item_id'];

                $source_item =
                    $restore_source_items[$source_item_id] ?? null;

                if (
                    !$source_item
                    || (int) $source_item['product_id']
                        !== (int) $item['product_id']
                ) {
                    throw new RuntimeException(
                        'محصول بازیابی با سابقه اصلی مطابقت ندارد.'
                    );
                }

                $original_target =
                    HOM_Price_Stock_Restore::normalize_exact_price(
                        (string) $source_item['restore_target_price'],
                        $decimals
                    );

                if ($target !== $original_target) {
                    throw new RuntimeException(
                        'قیمت هدف با قیمت ثبت‌شده در سابقه اصلی مطابقت ندارد.'
                    );
                }

                // Prevent duplicate source references.
                unset($restore_source_items[$source_item_id]);

                // Product-level eligibility and price conflicts
                // are handled by the restore executor.
                continue;
            }

            $product = wc_get_product((int) $item['product_id']);

            if (
                !HOM_Product_Price_Stock_Query::is_eligible($product)
                || $item['status'] !== 'pending'
            ) {
                throw new RuntimeException(
                    'وضعیت یکی از محصولات تغییر کرده است.'
                );
            }

            if (
                wc_format_decimal($product->get_price('edit'), $decimals)
                !== wc_format_decimal($item['old_price'], $decimals)
                || (string) $product->get_regular_price('edit')
                    !== (string) $item['old_regular_price']
                || (string) $product->get_sale_price('edit')
                    !== (string) $item['old_sale_price']
                || $product->get_date_on_sale_from('edit')
                || $product->get_date_on_sale_to('edit')
            ) {
                throw new RuntimeException(
                    'قیمت یا تخفیف محصول تغییر کرده است: '
                    . $item['product_name']
                );
            }

            if (
                !is_numeric($item['new_price'])
                || !is_finite((float) $item['new_price'])
                || (float) $item['new_price'] <= 0
            ) {
                throw new RuntimeException('قیمت پیشنهادی نامعتبر است.');
            }
        }

        if ($is_restore && !empty($restore_source_items)) {
            throw new RuntimeException(
                'برخی اقلام سابقه اصلی در عملیات بازیابی وجود ندارند.'
            );
        }

        return [
            'job' => $job,
            'items' => $rows,
        ];
    }



    public static function assert_usd_consistency(): void {

        global $wpdb;

        $table = HOM_Price_Stock_Schema::jobs_table();

        $unresolved = $wpdb->get_var(
            "SELECT id FROM `{$table}`
            WHERE operation = 'usd_adjustment'
            AND status IN ('partial', 'failed')
            LIMIT 1"
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'بررسی سوابق تعدیل دلاری ناموفق بود.'
            );
        }

        if ($unresolved !== null) {
            throw new RuntimeException(
                'یک عملیات تعدیل دلاری ناموفق یا ناقص وجود دارد. ابتدا مغایرت قیمت‌ها را برطرف کنید.'
            );
        }
    }

    public static function start_execution(
        string $uuid,
        string $confirmation_version = ''
    ): array {

        global $wpdb;

        return HOM_Price_Stock_Lock::run(
            function () use ($uuid, $wpdb, $confirmation_version) {

                $validated = self::validate_execution($uuid);

                $job = $validated['job'];

                $is_restore = $job['operation'] === 'rollback';

                if (
                    $is_restore
                    && $confirmation_version
                        !== self::RESTORE_CONFIRMATION_VERSION
                ) {
                    throw new RuntimeException(
                        'تأیید نهایی مدیر برای بازیابی قیمت الزامی است.'
                    );
                }

                if ($job['operation'] === 'usd_adjustment') {
                    self::assert_usd_consistency();
                }

                $table = HOM_Price_Stock_Schema::jobs_table();

                $active_job = $wpdb->get_var(
                    "SELECT id FROM `{$table}`
                    WHERE status IN ('queued', 'running')
                    LIMIT 1"
                );

                if ($wpdb->last_error) {
                    throw new RuntimeException(
                        'بررسی وضعیت عملیات امکان‌پذیر نیست.'
                    );
                }

                if ($active_job !== null) {
                    throw new RuntimeException(
                        'عملیات دیگری در حال پردازش است.'
                    );
                }

                $now = gmdate('Y-m-d H:i:s');

                $data = [
                    'status' => 'running',
                    'started_at' => $now,
                    'updated_at' => $now,
                ];

                $formats = ['%s', '%s', '%s'];

                if ($is_restore) {

                    $manager = wp_get_current_user();

                    $data['confirmed_by_user_id'] = $manager->ID;
                    $data['confirmed_by_user_name'] = $manager->display_name;
                    $data['confirmed_at'] = $now;
                    $data['confirmation_version'] =
                        self::RESTORE_CONFIRMATION_VERSION;

                    $formats = array_merge(
                        $formats,
                        ['%d', '%s', '%s', '%s']
                    );
                }

                $updated = $wpdb->update(
                    $table,
                    $data,
                    [
                        'id' => (int) $job['id'],
                        'user_id' => get_current_user_id(),
                        'status' => 'preview',
                    ],
                    $formats,
                    ['%d', '%d', '%s']
                );

                if ($updated !== 1) {
                    throw new RuntimeException(
                        'شروع عملیات امکان‌پذیر نیست.'
                    );
                }

                return [
                    'job_id' => (int) $job['id'],
                    'job_uuid' => $job['job_uuid'],
                    'status' => 'running',
                    'total_count' => (int) $job['total_count'],
                    'success_count' => 0,
                    'failed_count' => 0,
                    'skipped_count' => 0,
                    'remaining_count' => (int) $job['total_count'],
                    'started_at' => $now,
                ];
            }
        );
    }


    /**
     * Validate the original manager confirmation for a running restore.
     */
    private static function has_valid_restore_confirmation(
        array $job
    ): bool {

        return
            (int) ($job['user_id'] ?? 0)
                === get_current_user_id()
            && get_current_user_id() > 0
            && (int) ($job['confirmed_by_user_id'] ?? 0)
                === get_current_user_id()
            && !empty($job['started_at'])
            && !empty($job['confirmed_at'])
            && ($job['confirmation_version'] ?? '')
                === self::RESTORE_CONFIRMATION_VERSION;
    }


    public static function discover_active_execution(): array {

        global $wpdb;

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(
                HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES
            )
        ) {

            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        $table = HOM_Price_Stock_Schema::jobs_table();

        $rows = $wpdb->get_results(
            "SELECT id, job_uuid, user_id, operation,
                    status, started_at,
                    confirmed_by_user_id,
                    confirmed_at,
                    confirmation_version
            FROM `{$table}`
            WHERE status IN ('queued', 'running')
            ORDER BY id ASC
            LIMIT 2",
            ARRAY_A
        );

        if ($wpdb->last_error || !is_array($rows)) {

            throw new RuntimeException(
                'بررسی عملیات ناتمام امکان‌پذیر نیست.'
            );
        }

        if (empty($rows)) {

            return [
                'state' => 'idle',
                'job' => null,
            ];
        }

        if (count($rows) !== 1) {

            return [
                'state' => 'blocked',
                'job' => null,
                'message' =>
                    'چند عملیات فعال وجود دارد؛ بررسی فنی لازم است.',
            ];
        }

        $job = $rows[0];

        if (
            (int) $job['user_id'] !== get_current_user_id()
        ) {

            return [
                'state' => 'blocked',
                'job' => null,
                'message' =>
                    'عملیات دیگری توسط مدیر دیگری در حال پردازش است.',
            ];
        }

        if (
            $job['status'] !== 'running'
            || empty($job['started_at'])
        ) {

            return [
                'state' => 'blocked',
                'job' => null,
                'message' =>
                    'وضعیت عملیات فعال نیازمند بررسی است.',
            ];
        }

        if (
            $job['operation'] === 'rollback'
            && !self::has_valid_restore_confirmation($job)
        ) {

            return [
                'state' => 'blocked',
                'job' => null,
                'message' =>
                    'اطلاعات تأیید عملیات بازیابی معتبر نیست.',
            ];
        }

        $progress = self::get_progress(
            $job['job_uuid']
        );

        if ($progress['status'] !== 'running') {

            return [
                'state' => 'idle',
                'job' => null,
            ];
        }

        $progress['operation'] = $job['operation'];

        return [
            'state' => 'resumable',
            'job' => $progress,
        ];
    }


    public static function get_progress(string $uuid): array {

        global $wpdb;

        if (
            !current_user_can(HOM_Capabilities::CAP_ACCESS_PANEL)
            || !current_user_can(HOM_Capabilities::CAP_MANAGE_PRODUCT_PRICES)
        ) {
            throw new RuntimeException('دسترسی غیرمجاز.');
        }

        if (!wp_is_uuid($uuid, 4)) {
            throw new InvalidArgumentException(
                'شناسه عملیات نامعتبر است.'
            );
        }

        $jobs = HOM_Price_Stock_Schema::jobs_table();
        $items = HOM_Price_Stock_Schema::items_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM `{$jobs}`
                WHERE job_uuid = %s AND user_id = %d",
                $uuid,
                get_current_user_id()
            ),
            ARRAY_A
        );

        if (!$job) {
            throw new RuntimeException('عملیات یافت نشد.');
        }

        if ($job['status'] === 'running') {

            $active_ids = $wpdb->get_col(
                "SELECT id FROM `{$jobs}`
                WHERE status IN ('queued', 'running')
                ORDER BY id ASC
                LIMIT 2"
            );

            if ($wpdb->last_error || !is_array($active_ids)) {

                throw new RuntimeException(
                    'بررسی وضعیت عملیات فعال امکان‌پذیر نیست.'
                );
            }

            if (
                count($active_ids) !== 1
                || (int) $active_ids[0] !== (int) $job['id']
            ) {

                throw new RuntimeException(
                    'وضعیت عملیات فعال ناسازگار است؛ بررسی فنی لازم است.'
                );
            }

            if (empty($job['started_at'])) {

                throw new RuntimeException(
                    'اطلاعات شروع عملیات معتبر نیست.'
                );
            }

            if (
                $job['operation'] === 'rollback'
                && !self::has_valid_restore_confirmation($job)
            ) {

                throw new RuntimeException(
                    'اطلاعات تأیید عملیات بازیابی معتبر نیست.'
                );
            }
        }

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status, COUNT(*) AS quantity
                FROM `{$items}`
                WHERE job_id = %d
                GROUP BY status",
                $job['id']
            ),
            ARRAY_A
        );

        if ($wpdb->last_error) {
            throw new RuntimeException(
                'دریافت وضعیت عملیات ناموفق بود.'
            );
        }

        $counts = [];

        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['quantity'];
        }

        $total = (int) $job['total_count'];

        if (array_sum($counts) !== $total) {
            throw new RuntimeException(
                'تعداد سوابق عملیات مطابقت ندارد.'
            );
        }

        $success = $counts['success'] ?? 0;
        $failed = $counts['failed'] ?? 0;
        $skipped = $counts['skipped'] ?? 0;
        $processing = $counts['processing'] ?? 0;

        $processed = $success + $failed + $skipped;
        $remaining = max(0, $total - $processed);

        $percent = $total > 0
            ? round(($processed / $total) * 100, 1)
            : 0;

        $elapsed = 0;

        if (!empty($job['started_at'])) {

            $started = strtotime($job['started_at'] . ' UTC');

            $ended = !empty($job['finished_at'])
                ? strtotime($job['finished_at'] . ' UTC')
                : time();

            $elapsed = max(0, $ended - $started);
        }

        return [
            'job_id' => (int) $job['id'],
            'job_uuid' => $job['job_uuid'],
            'status' => $job['status'],
            'total_count' => $total,
            'success_count' => $success,
            'failed_count' => $failed,
            'skipped_count' => $skipped,
            'processing_count' => $processing,
            'processed_count' => $processed,
            'remaining_count' => $remaining,
            'progress_percent' => $percent,
            'elapsed_seconds' => $elapsed,
            'started_at' => $job['started_at'],
            'finished_at' => $job['finished_at'],
        ];
    }


    public static function process_batch(string $uuid): array {

        global $wpdb;

        return HOM_Price_Stock_Lock::run(
            function () use ($uuid, $wpdb) {

                $progress = self::get_progress($uuid);

                if ($progress['status'] !== 'running') {
                    return $progress;
                }

                $jobs = HOM_Price_Stock_Schema::jobs_table();
                $items = HOM_Price_Stock_Schema::items_table();

                $job = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM `{$jobs}` WHERE id = %d",
                        $progress['job_id']
                    ),
                    ARRAY_A
                );

                if (!$job) {
                    throw new RuntimeException(
                        'اطلاعات عملیات یافت نشد.'
                    );
                }

                $saved_rate = $job['old_usd_rate'] === null
                    ? null
                    : (int) $job['old_usd_rate'];

                if (
                    (
                        $job['operation'] !== 'rollback'
                        && $saved_rate !== HOM_Exchange_Rate::get_current_rate()
                    )
                    || $job['currency'] !== get_woocommerce_currency()
                    || (int) $job['price_decimals'] !== wc_get_price_decimals()
                ) {
                    throw new RuntimeException(
                        'تنظیمات قیمت یا نرخ دلار تغییر کرده است.'
                    );
                }

                if ($progress['processing_count'] > 0) {
                    throw new RuntimeException(
                        'عملیات نیمه‌تمام نیازمند بازیابی است.'
                    );
                }

                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM `{$items}`
                        WHERE job_id = %d AND status = 'pending'
                        ORDER BY id ASC LIMIT 25",
                        $job['id']
                    ),
                    ARRAY_A
                );

                if ($wpdb->last_error) {
                    throw new RuntimeException(
                        'دریافت محصولات عملیات ناموفق بود.'
                    );
                }

                foreach ($rows as $item) {

                    $claimed = $wpdb->update(
                        $items,
                        ['status' => 'processing'],
                        [
                            'id' => (int) $item['id'],
                            'status' => 'pending',
                        ]
                    );

                    if ($claimed !== 1) {
                        throw new RuntimeException(
                            'رزرو محصول برای پردازش ناموفق بود.'
                        );
                    }

                    try {

                        $result = HOM_Price_Stock_Executor::apply_item(
                            $item,
                            (int) $job['price_decimals'],
                            $job['operation'] === 'rollback'
                        );

                    } catch (Throwable $e) {

                        $wpdb->update(
                            $items,
                            [
                                'error_message' => $e->getMessage(),
                            ],
                            [
                                'id' => (int) $item['id'],
                                'status' => 'processing',
                            ]
                        );

                        throw new RuntimeException(
                            'پردازش متوقف شد؛ وضعیت محصول باید بررسی شود.'
                        );
                    }

                    $updated = $wpdb->update(
                        $items,
                        [
                            'status' => $result['status'],
                            'processed_at' => gmdate('Y-m-d H:i:s'),
                            'error_message' => $result['error_message'] ?? null,
                            'conflict_price' => $result['conflict_price'] ?? null,
                            'conflict_reason' => $result['conflict_reason'] ?? null,
                        ],
                        [
                            'id' => (int) $item['id'],
                            'status' => 'processing',
                        ]
                    );

                    if ($updated !== 1) {
                        throw new RuntimeException(
                            'ثبت نتیجه محصول ناموفق بود.'
                        );
                    }
                }

                $progress = self::get_progress($uuid);

                $updated = $wpdb->update(
                    $jobs,
                    [
                        'success_count' => $progress['success_count'],
                        'failed_count' => $progress['failed_count'],
                        'skipped_count' => $progress['skipped_count'],
                        'updated_at' => gmdate('Y-m-d H:i:s'),
                    ],
                    ['id' => (int) $job['id']]
                );

                if ($updated === false) {
                    throw new RuntimeException(
                        'ثبت پیشرفت عملیات ناموفق بود.'
                    );
                }

                return $progress;
            }
        );
    }


    public static function recover_execution(string $uuid): array {

        global $wpdb;

        return HOM_Price_Stock_Lock::run(
            function () use ($uuid, $wpdb) {

                $progress = self::get_progress($uuid);

                if ($progress['status'] !== 'running') {
                    return $progress;
                }

                $jobs = HOM_Price_Stock_Schema::jobs_table();
                $items = HOM_Price_Stock_Schema::items_table();

                $job = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM `{$jobs}` WHERE id = %d",
                        $progress['job_id']
                    ),
                    ARRAY_A
                );

                if (!$job) {
                    throw new RuntimeException(
                        'اطلاعات عملیات یافت نشد.'
                    );
                }

                $rows = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT * FROM `{$items}`
                        WHERE job_id = %d AND status = 'processing'",
                        $job['id']
                    ),
                    ARRAY_A
                );

                if ($wpdb->last_error) {
                    throw new RuntimeException(
                        'بررسی عملیات نیمه‌تمام ناموفق بود.'
                    );
                }

                $decimals = (int) $job['price_decimals'];

                foreach ($rows as $item) {

                    $product = wc_get_product(
                        (int) $item['product_id']
                    );

                    $status = 'failed';

                    $message = 'وضعیت ذخیره قیمت نیازمند بررسی است.';

                    if ($product) {

                        $current = wc_format_decimal(
                            $product->get_price('edit'),
                            $decimals
                        );

                        $regular = wc_format_decimal(
                            $product->get_regular_price('edit'),
                            $decimals
                        );

                        $old = wc_format_decimal(
                            $item['old_price'],
                            $decimals
                        );

                        $old_regular = wc_format_decimal(
                            $item['old_regular_price'],
                            $decimals
                        );

                        $target = wc_format_decimal(
                            $item['new_price'],
                            $decimals
                        );

                        $eligible =
                            HOM_Product_Price_Stock_Query::is_eligible($product)
                            && $product->get_sale_price('edit') === ''
                            && !$product->get_date_on_sale_from('edit')
                            && !$product->get_date_on_sale_to('edit')
                            && $job['currency'] === get_woocommerce_currency()
                            && $decimals === wc_get_price_decimals();

                        if (
                            $eligible
                            && $current === $old
                            && $regular === $old_regular
                        ) {

                            $status = 'failed';

                            $message =
                                'قیمت قبلی برقرار است؛ محصول نیازمند پیش‌نمایش جدید است.';

                        } elseif (
                            $eligible
                            && $current === $target
                            && $regular === $target
                        ) {

                            $status = 'failed';

                            $message =
                                'قیمت هدف برقرار است اما منشأ تغییر قطعی نیست؛ بررسی دستی لازم است.';

                        } else {

                            $message =
                                'مغایرت قیمت یا وضعیت محصول؛ بررسی دستی لازم است.';
                        }
                    }

                    $updated = $wpdb->update(
                        $items,
                        [
                            'status' => $status,
                            'error_message' => $message,
                            'processed_at' => gmdate('Y-m-d H:i:s'),
                        ],
                        [
                            'id' => (int) $item['id'],
                            'status' => 'processing',
                        ]
                    );

                    if ($updated !== 1) {
                        throw new RuntimeException(
                            'ثبت نتیجه بازیابی ناموفق بود.'
                        );
                    }
                }

                return self::get_progress($uuid);
            }
        );
    }


    public static function finalize_execution(string $uuid): array {

        global $wpdb;

        return HOM_Price_Stock_Lock::run(
            function () use ($uuid, $wpdb) {

                $progress = self::get_progress($uuid);

                if ($progress['status'] !== 'running') {
                    return $progress;
                }

                if (
                    $progress['remaining_count'] > 0
                    || $progress['processing_count'] > 0
                ) {
                    throw new RuntimeException(
                        'پردازش تمام محصولات هنوز به پایان نرسیده است.'
                    );
                }

                $jobs = HOM_Price_Stock_Schema::jobs_table();

                $job = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM `{$jobs}` WHERE id = %d",
                        $progress['job_id']
                    ),
                    ARRAY_A
                );

                if (!$job) {
                    throw new RuntimeException(
                        'اطلاعات عملیات یافت نشد.'
                    );
                }

                $success = $progress['success_count'];
                $failed = $progress['failed_count'];
                $skipped = $progress['skipped_count'];

                if ($failed === 0) {

                    $status = 'completed';

                } elseif ($success > 0) {

                    $status = 'partial';

                } else {

                    $status = 'failed';
                }

                if (
                    $job['operation'] === 'usd_adjustment'
                    && $status === 'completed'
                ) {
                    HOM_Exchange_Rate::finalize_adjustment(
                        $uuid
                    );
                }

                $now = gmdate('Y-m-d H:i:s');

                $updated = $wpdb->update(
                    $jobs,
                    [
                        'status' => $status,
                        'success_count' => $success,
                        'failed_count' => $failed,
                        'skipped_count' => $skipped,
                        'finished_at' => $now,
                        'updated_at' => $now,
                    ],
                    [
                        'id' => (int) $job['id'],
                        'status' => 'running',
                    ]
                );

                if ($updated !== 1) {
                    throw new RuntimeException(
                        'ثبت وضعیت نهایی عملیات ناموفق بود.'
                    );
                }

                return self::get_progress($uuid);
            }
        );
    }



    public static function get_execution_results(string $uuid): array {

        global $wpdb;

        $progress = self::get_progress($uuid);

        if (!in_array(
            $progress['status'],
            ['completed', 'partial', 'failed'],
            true
        )) {
            throw new RuntimeException(
                'عملیات هنوز به پایان نرسیده است.'
            );
        }

        $jobs_table = HOM_Price_Stock_Schema::jobs_table();

        $job = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT operation, currency, price_decimals
                 FROM `{$jobs_table}`
                 WHERE id = %d",
                $progress['job_id']
            ),
            ARRAY_A
        );

        if ($wpdb->last_error || !$job) {
            throw new RuntimeException(
                'دریافت اطلاعات گزارش عملیات انجام نشد.'
            );
        }

        $is_restore = $job['operation'] === 'rollback';

        $decimals = (int) $job['price_decimals'];

        $table = HOM_Price_Stock_Schema::items_table();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT product_id, product_name, sku,
                        old_price, new_price,
                        restore_target_price,
                        conflict_price, conflict_reason,
                        status, error_message
                 FROM `{$table}`
                 WHERE job_id = %d
                 ORDER BY id ASC",
                $progress['job_id']
            ),
            ARRAY_A
        );

        if (
            $wpdb->last_error
            || count($rows) !== (int) $progress['total_count']
        ) {
            throw new RuntimeException(
                'دریافت نتایج عملیات کامل نشد.'
            );
        }

        $results = [];

        foreach ($rows as $row) {

            $id = (int) $row['product_id'];

            $product = wc_get_product($id);

            $actual_price = $product
                ? $product->get_price('edit')
                : null;

            if ($is_restore) {

                $matches = false;

                if ($product) {

                    try {

                        $target =
                            HOM_Price_Stock_Restore::normalize_exact_price(
                                (string) $row['new_price'],
                                $decimals
                            );

                        $historical_target =
                            HOM_Price_Stock_Restore::normalize_exact_price(
                                (string) $row['restore_target_price'],
                                $decimals
                            );

                        $actual =
                            HOM_Price_Stock_Restore::normalize_exact_price(
                                (string) $actual_price,
                                $decimals
                            );

                        $regular =
                            HOM_Price_Stock_Restore::normalize_exact_price(
                                (string) $product->get_regular_price('edit'),
                                $decimals
                            );

                        $matches =
                            $target === $historical_target
                            && $actual === $target
                            && $regular === $target
                            && $product->get_sale_price('edit') === ''
                            && !$product->get_date_on_sale_from('edit')
                            && !$product->get_date_on_sale_to('edit')
                            && get_woocommerce_currency() === $job['currency']
                            && wc_get_price_decimals() === $decimals;

                    } catch (InvalidArgumentException $e) {

                        $matches = false;
                    }
                }

            } else {

                $matches = $product
                    && is_numeric($actual_price)
                    && wc_format_decimal(
                        $actual_price,
                        wc_get_price_decimals()
                    ) === wc_format_decimal(
                        $row['new_price'],
                        wc_get_price_decimals()
                    );
            }

            $results[] = [
                'product_id' => $id,
                'product_name' => $row['product_name'],
                'sku' => $row['sku'],
                'restore_target_price' => $row['restore_target_price'],
                'conflict_price' => $row['conflict_price'],
                'conflict_reason' => $row['conflict_reason'],
                'status' => $row['status'],
                'old_price' => $row['old_price'],
                'new_price' => $row['new_price'],
                'actual_price' => $actual_price,
                'price_html' => $product
                    ? wc_price($actual_price)
                    : '',
                'verified' => in_array(
                    $row['status'],
                    ['success', 'skipped'],
                    true
                ) && $matches,
                'error_message' => $row['error_message'],
            ];
        }

        $progress['items'] = $results;

        $progress['operation'] = $job['operation'];

        $progress['currency'] = $job['currency'];

        $progress['price_decimals'] = $decimals;

        $progress['current_usd_rate'] =
            HOM_Exchange_Rate::get_current_rate();

        return $progress;
    }

}
