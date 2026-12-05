(function () {

    'use strict';

    let active = false;

    function formatRestorePrice(value) {

        const raw = String(value ?? '');

        if (!/^[0-9]+(?:\.[0-9]+)?$/.test(raw)) {
            return '—';
        }

        const parts = raw.split('.');

        const integer = parts[0].replace(
            /\B(?=(\d{3})+(?!\d))/g,
            '٬'
        );

        const fraction = (parts[1] || '').replace(/0+$/, '');

        const formatted = integer +
            (fraction ? '٫' + fraction : '');

        return formatted.replace(
            /[0-9]/g,
            digit => '۰۱۲۳۴۵۶۷۸۹'[digit]
        );
    }

    function buildRestorePreviewContent(result) {

        const content = element(
            'section',
            undefined,
            'hom-restore-preview'
        );

        const modeTitle = result.restore_mode === 'before'
            ? 'قیمت‌های پیش از عملیات'
            : 'قیمت‌های پس از عملیات';

        content.appendChild(
            element(
                'p',
                'عملیات شماره ' +
                    number(result.parent_job_id) +
                    ' | ' + modeTitle,
                'hom-restore-preview-source'
            )
        );

        const grid = element(
            'div',
            undefined,
            'hom-restore-preview-grid'
        );

        const fields = [
            ['total', 'کل محصولات'],
            ['increase', 'افزایش قیمت'],
            ['decrease', 'کاهش قیمت'],
            ['unchanged', 'بدون تغییر'],
            ['invalid', 'نامعتبر']
        ];

        fields.forEach(function ([key, label]) {

            const cell = element(
                'div',
                undefined,
                'hom-restore-preview-stat'
            );

            cell.dataset.field = key;

            cell.append(
                element('span', label),
                element(
                    'strong',
                    number(result.summary[key] ?? 0)
                )
            );

            grid.appendChild(cell);
        });

        content.appendChild(grid);

        const currency = {
            IRR: 'ریال',
            IRT: 'تومان'
        }[result.currency] || result.currency || '';

        content.appendChild(
            element(
                'h3',
                'مقایسه قیمت‌ها (' + currency + ')'
            )
        );

        const table = element(
            'table',
            undefined,
            'hom-products-table hom-restore-preview-table'
        );

        const head = element('thead');
        const headings = element('tr');

        ['محصول', 'قیمت فعلی', 'قیمت هدف'].forEach(
            function (label) {
                const th = element('th', label);
                th.scope = 'col';
                headings.appendChild(th);
            }
        );

        head.appendChild(headings);
        table.appendChild(head);

        const body = element('tbody');
        const fragment = document.createDocumentFragment();

        result.items.forEach(function (item) {

            const row = element('tr');

            row.dataset.direction = [
                'up', 'down', 'none'
            ].includes(item.change_direction)
                ? item.change_direction
                : 'none';

            const product = element('td');

            product.appendChild(
                element(
                    'strong',
                    item.product_name || 'محصول'
                )
            );

            product.appendChild(
                element(
                    'small',
                    'شناسه: ' + number(item.product_id) +
                    (item.sku ? ' | ' + item.sku : '')
                )
            );

            const current = element(
                'td',
                formatRestorePrice(item.current_price)
            );

            const target = element(
                'td',
                formatRestorePrice(item.restore_target_price),
                'hom-restore-target-price'
            );

            current.dir = 'ltr';
            target.dir = 'ltr';

            row.append(product, current, target);

            fragment.appendChild(row);
        });

        body.appendChild(fragment);
        table.appendChild(body);

        content.appendChild(table);

        if (result.errors.length) {

            const errors = element(
                'section',
                undefined,
                'hom-restore-preview-errors'
            );

            errors.appendChild(
                element('h3', 'موارد نیازمند بررسی')
            );

            const list = element('ul');

            result.errors.forEach(function (error) {

                const message = typeof error === 'string'
                    ? error
                    : error.message ||
                      error.error_message ||
                      'اطلاعات محصول معتبر نیست.';

                const name = typeof error === 'object'
                    && error !== null
                    ? error.product_name || ''
                    : '';

                list.appendChild(
                    element(
                        'li',
                        (name ? name + ': ' : '') + message
                    )
                );
            });

            errors.appendChild(list);
            content.appendChild(errors);
        }

        if (!result.can_execute) {

            content.appendChild(
                element(
                    'p',
                    result.errors.length
                        ? 'به دلیل وجود موارد نامعتبر، اجرای بازیابی امکان‌پذیر نیست.'
                        : 'قیمت‌های فعلی با قیمت‌های هدف یکسان هستند؛ نیازی به بازیابی نیست.',
                    'hom-restore-preview-notice'
                )
            );
        }

        content.appendChild(
            element(
                'p',
                'قیمت‌های تاریخی بدون گرد کردن و بدون محاسبه مجدد بازیابی می‌شوند. نرخ دلار و موجودی محصولات تغییر نمی‌کنند.',
                'hom-restore-preview-notice'
            )
        );

        return content;
    }

    async function refreshHistoryList() {

        const list = document.getElementById(
            'hom-price-history-list'
        );

        const count = document.getElementById(
            'hom-price-history-count'
        );

        if (!list || !count) {

            throw new Error(
                'ساختار تاریخچه برای به‌روزرسانی در دسترس نیست.'
            );
        }

        const page = Number(list.dataset.page);

        if (
            !Number.isSafeInteger(page) ||
            page < 1 ||
            !list.dataset.ajaxUrl ||
            !list.dataset.nonce
        ) {

            throw new Error(
                'اطلاعات درخواست تاریخچه معتبر نیست.'
            );
        }

        const result = await window.HOMUI.request({
            url: list.dataset.ajaxUrl,
            action: 'hom_refresh_price_history',
            key: 'hom-history-refresh',
            pendingMessage: false,
            successMessage: false,
            data: {
                nonce: list.dataset.nonce,
                page: page
            }
        });

        if (
            !result ||
            typeof result.html !== 'string' ||
            !result.html.trim() ||
            !Number.isSafeInteger(result.total) ||
            result.total < 0 ||
            !Number.isSafeInteger(result.page) ||
            result.page < 1 ||
            !Number.isSafeInteger(result.total_pages) ||
            result.total_pages < result.page ||
            typeof result.total_formatted !== 'string'
        ) {

            throw new Error(
                'پاسخ به‌روزرسانی تاریخچه معتبر نیست.'
            );
        }

        const template = document.createElement('template');

        template.innerHTML = result.html;

        if (
            template.content.querySelector(
                'script, iframe, object, embed'
            )
        ) {

            throw new Error(
                'ساختار پاسخ تاریخچه معتبر نیست.'
            );
        }

        if (
            result.total > 0 &&
            !template.content.querySelector(
                '.hom-products-table'
            )
        ) {

            throw new Error(
                'جدول تاریخچه در پاسخ سرور وجود ندارد.'
            );
        }

        if (!list.isConnected || !count.isConnected) {
            return;
        }

        const scrollX = window.scrollX;
        const scrollY = window.scrollY;

        list.replaceChildren(template.content);

        list.dataset.page = String(result.page);

        count.textContent = result.total_formatted;

        if (result.page !== page) {

            const url = new URL(window.location.href);

            if (result.page === 1) {
                url.searchParams.delete('paged');
            } else {
                url.searchParams.set(
                    'paged',
                    String(result.page)
                );
            }

            window.history.replaceState(
                window.history.state,
                '',
                url
            );
        }

        window.scrollTo({
            left: scrollX,
            top: scrollY,
            behavior: 'instant'
        });

        return result;
    }


    window.HOMPriceHistorySettlement = async function (state) {

        if (
            !state ||
            !['completed', 'partial', 'failed']
                .includes(state.status) ||
            !Array.isArray(state.items) ||
            state.items.length !== Number(state.total_count)
        ) {

            throw new Error(
                'گزارش نهایی عملیات معتبر نیست.'
            );
        }

        const report = { ...state };

        try {

            await refreshHistoryList();

        } catch (refreshError) {

            console.error(
                'HOM history refresh:',
                refreshError
            );

            report.historyRefreshFailed = true;
        }

        await window.HOMPriceResult(report);
    };


    async function executeHistoricalRestore(button) {

        if (active) return;

        active = true;

        try {

            const mode = await selectRestoreMode(button);

            if (!mode) return;

            const result = await requestRestorePreview(
                button,
                mode
            );

            if (
                result.can_execute === false &&
                result.errors.length === 0 &&
                result.items.length > 0 &&
                Number(result.summary.invalid) === 0 &&
                Number(result.summary.increase) === 0 &&
                Number(result.summary.decrease) === 0 &&
                Number(result.summary.total) === result.items.length &&
                Number(result.summary.unchanged) === result.items.length
            ) {
                HOMUI.notify(
                    'قیمت فعلی تمامی محصولات با قیمت‌های انتخاب‌شده یکسان است. نیازی به بازیابی نیست و هیچ تغییری اعمال نشد.',
                    'info',
                    5000
                );

                return;
            }

            const accepted = await confirmRestorePreview(
                result
            );

            if (!accepted) return;

            if (!result.job?.job_uuid ||
                !result.confirmation_version) {

                throw new Error(
                    'اطلاعات اجرای بازیابی کامل نیست.'
                );
            }

            HOMUI.busy(button, true);

            const state = await window.HOMPriceExecution.run(
                button,
                result.job,
                false,
                {
                    title: 'در حال بازیابی قیمت محصولات',
                    confirmationVersion:
                        result.confirmation_version
                }
            );

            button.dataset.lastExecutionStatus =
                state.status;

            document.dispatchEvent(
                new CustomEvent(
                    'hom:price-restore-completed',
                    {
                        detail: state
                    }
                )
            );

            await window.HOMPriceHistorySettlement(state);

        } catch (error) {

            console.error('HOM price restore:', error);

            HOMUI.notify(
                error?.message ||
                    'بازیابی قیمت‌ها انجام نشد.',
                'error'
            );

        } finally {

            HOMUI.busy(button, false);

            active = false;
        }
    }

    document.addEventListener('click', function (event) {

        const button = event.target.closest(
            '.hom-price-history-restore'
        );

        if (!button || button.disabled) return;

        event.preventDefault();

        if (!window.HOMUI ||
            !window.HOMPriceExecution) {

            return;
        }

        executeHistoricalRestore(button);
    });

    async function confirmRestorePreview(result) {

        const content = buildRestorePreviewContent(result);

        let signature = null;

        if (result.can_execute === true) {

            const section = element(
                'section',
                undefined,
                'hom-restore-signature'
            );

            section.appendChild(
                element(
                    'h3',
                    'تأیید مسئولیت اجرای عملیات'
                )
            );

            const label = element(
                'label',
                undefined,
                'hom-restore-signature-label'
            );

            signature = document.createElement('input');
            signature.type = 'checkbox';
            signature.checked = false;

            label.append(
                signature,
                element('span', result.confirmation_text)
            );

            section.appendChild(label);

            section.appendChild(
                element(
                    'small',
                    'نام، شناسه کاربری و زمان تأیید مدیر در تاریخچه عملیات ثبت خواهد شد.'
                )
            );

            content.appendChild(section);
        }

        const confirmation = HOMUI.confirm({
            title:
                'تأیید نهایی بازیابی قیمت‌های عملیات شماره ' +
                number(result.parent_job_id),
            content: content,
            confirmLabel: 'تأیید و اجرای بازیابی',
            cancelLabel: result.can_execute
                ? 'انصراف'
                : 'بازگشت',
            canConfirm: false
        });

        if (signature) {

            const dialog = content.closest(
                '.hom-confirm-dialog'
            );

            const footer = dialog?.querySelector(
                '.hom-confirm-footer'
            );

            const signatureSection = content.querySelector(
                '.hom-restore-signature'
            );

            if (dialog && footer && signatureSection) {
                dialog.classList.add(
                    'hom-restore-confirm-dialog'
                );

                footer.prepend(signatureSection);
            }

            const confirmButton = dialog?.querySelector(
                '.hom-confirm-footer .hom-button-primary'
            );

            if (confirmButton) {

                signature.addEventListener(
                    'change',
                    function () {
                        confirmButton.disabled =
                            !signature.checked ||
                            result.can_execute !== true;
                    }
                );
            }
        }

        const accepted = await confirmation;

        return accepted === true &&
            result.can_execute === true &&
            signature?.checked === true;
    }

    async function requestRestorePreview(button, mode) {

        if (!['before', 'after'].includes(mode)) {
            throw new Error('حالت بازیابی معتبر نیست.');
        }

        const result = await HOMUI.request({
            url: button.dataset.ajaxUrl,
            action: 'hom_preview_restore_prices',
            key: 'hom-history-restore-preview',
            button: button,
            pendingMessage: false,
            successMessage: false,
            data: {
                nonce: button.dataset.previewNonce,
                job_id: button.dataset.jobId,
                restore_mode: mode
            }
        });

        if (
            !result ||
            result.operation !== 'rollback' ||
            result.scope !== 'history' ||
            String(result.parent_job_id) !==
                String(button.dataset.jobId) ||
            result.restore_mode !== mode ||
            !Array.isArray(result.items) ||
            !Array.isArray(result.errors) ||
            !result.summary ||
            typeof result.can_execute !== 'boolean'
        ) {
            throw new Error(
                'اطلاعات پیش‌نمایش بازیابی معتبر نیست.'
            );
        }

        if (result.can_execute && (
            !result.job ||
            !result.job.job_uuid ||
            typeof result.confirmation_text !== 'string' ||
            !result.confirmation_text.trim() ||
            typeof result.confirmation_version !== 'string' ||
            !result.confirmation_version.trim()
        )) {
            throw new Error(
                'اطلاعات لازم برای تأیید بازیابی کامل نیست.'
            );
        }

        return result;
    }

    async function selectRestoreMode(button) {

        const content = document.createElement('section');
        content.className = 'hom-restore-mode';

        const intro = document.createElement('p');

        intro.textContent =
            'مشخص کنید قیمت‌های کدام مرحله از عملیات بازیابی شوند.';

        content.appendChild(intro);

        const choices = [
            {
                value: 'after',
                title: 'قیمت‌های پس از عملیات',
                description:
                    'بازیابی قیمت‌های نهایی ثبت‌شده در این سابقه.'
            },
            {
                value: 'before',
                title: 'قیمت‌های پیش از عملیات',
                description:
                    'بازگرداندن قیمت‌ها به وضعیت قبل از اجرای این عملیات.'
            }
        ];

        choices.forEach(function (choice) {

            const label = document.createElement('label');
            label.className = 'hom-restore-mode-option';

            const radio = document.createElement('input');

            radio.type = 'radio';
            radio.name = 'hom_restore_mode';
            radio.value = choice.value;
            radio.checked = choice.value === 'after';

            const description = document.createElement('span');

            const title = document.createElement('strong');
            title.textContent = choice.title;

            const detail = document.createElement('small');
            detail.textContent = choice.description;

            description.append(title, detail);

            label.append(radio, description);

            content.appendChild(label);
        });

        const notice = document.createElement('p');

        notice.className = 'hom-restore-mode-notice';

        notice.textContent =
            'در این مرحله هیچ قیمتی تغییر نمی‌کند. ' +
            'بازیابی قیمت‌ها نیز نرخ دلار و موجودی محصولات را تغییر نمی‌دهد.';

        content.appendChild(notice);

        const accepted = await HOMUI.confirm({
            title:
                'بازیابی قیمت‌های عملیات شماره ' +
                number(button.dataset.jobId),
            content: content,
            confirmLabel: 'مشاهده پیش‌نمایش',
            cancelLabel: 'انصراف'
        });

        if (!accepted) return null;

        const selected = content.querySelector(
            'input[name="hom_restore_mode"]:checked'
        );

        if (!selected ||
            !['before', 'after'].includes(selected.value)) {

            return null;
        }

        return selected.value;
    }


    function element(tag, value, className) {
        const node = document.createElement(tag);

        if (value !== undefined) {
            node.textContent = String(value);
        }

        if (className) {
            node.className = className;
        }

        return node;
    }

    function number(value, decimals = 0) {

        if (value === null || value === undefined || value === '') {
            return 'ثبت نشده';
        }

        const n = Number(value);

        return Number.isFinite(n)
            ? new Intl.NumberFormat('fa-IR', {
                maximumFractionDigits: decimals
            }).format(n)
            : 'نامشخص';
    }

    function dateText(date) {

        if (!date) return 'ثبت نشده';

        return [
            date.weekday,
            date.jalali_long || date.jalali,
            date.gregorian,
            date.time
        ].filter(Boolean).join(' | ');
    }

    async function request(button, page) {

        return window.HOMUI.request({
            url: button.dataset.ajaxUrl,
            action: 'hom_get_price_job_details',
            key: 'hom-history-details',
            button: button,
            pendingMessage: false,
            successMessage: false,
            data: {
                nonce: button.dataset.nonce,
                job_id: button.dataset.jobId,
                page: page
            }
        });
    }

    function render(container, result, button) {

        container.replaceChildren();

        const job = result.job;

        const isRestore = job.operation === 'rollback';

        const summary = element('div', undefined, 'hom-report-grid');

        function field(label, value) {
            const item = element('div', undefined, 'hom-report-stat');
            item.append(
                element('strong', label),
                element('p', value)
            );
            summary.append(item);
        }

        const currency = job.currency === 'IRR'
            ? 'ریال'
            : job.currency === 'IRT'
                ? 'تومان'
                : job.currency;

        const decimals = Number(job.price_decimals) || 0;

        field('عنوان عملیات', job.title);

        if (isRestore) {

            const modeLabels = {
                before: 'قیمت‌های پیش از عملیات',
                after: 'قیمت‌های پس از عملیات'
            };

            field(
                'عملیات مرجع',
                job.parent_job_id
                    ? 'شماره ' + number(job.parent_job_id)
                    : 'ثبت نشده'
            );

            field(
                'حالت بازیابی',
                modeLabels[job.restore_mode] || 'ثبت نشده'
            );
        }

        field(
            'مدیر اجراکننده',
            job.user_name + ' | شناسه: ' + job.user_id
        );

        field('زمان ثبت', dateText(job.dates.created_at));
        field('زمان شروع', dateText(job.dates.started_at));
        field('زمان پایان', dateText(job.dates.finished_at));

        if (isRestore) {

            field(
                'مدیر تأییدکننده',
                job.confirmed_by_user_name || 'ثبت نشده'
            );

            field(
                'شناسه تأییدکننده',
                number(job.confirmed_by_user_id)
            );

            field(
                'زمان تأیید مدیر',
                dateText(job.dates.confirmed_at)
            );

            field(
                'نسخه تأیید الکترونیکی',
                job.confirmation_version || 'ثبت نشده'
            );
        }

        field(
            'مدت اجرا',
            job.duration_seconds === null
                ? 'ثبت نشده'
                : number(job.duration_seconds) + ' ثانیه'
        );

        if (isRestore) {

            field(
                'نرخ دلار ثبت‌شده در پیش‌نمایش',
                job.old_usd_rate == null
                    ? 'ثبت نشده'
                    : number(job.old_usd_rate) + ' تومان'
            );

            field(
                'تأثیر بازیابی بر نرخ دلار',
                'بدون تغییر توسط عملیات بازیابی'
            );

        } else {

            field(
                'نرخ قبلی دلار',
                number(job.old_usd_rate) + ' تومان'
            );

            field(
                'نرخ واردشده برای عملیات',
                number(job.new_usd_rate) + ' تومان'
            );

            field(
                'اختلاف نرخ‌های ثبت‌شده',
                job.usd_change_percent === null
                    ? 'نامشخص'
                    : number(job.usd_change_percent, 2) + '٪'
            );
        }

        field('وضعیت عملیات', job.status_label);

        const timezone = job.dates.finished_at
            || job.dates.started_at
            || job.dates.created_at;

        field(
            'منطقه زمانی',
            timezone
                ? timezone.timezone + ' | UTC' + timezone.utc_offset
                : 'نامشخص'
        );

        field(
            'نتیجه',
            number(job.success_count) + ' موفق | ' +
            number(job.failed_count) + ' ناموفق | ' +
            number(job.skipped_count) + ' بدون تغییر'
        );

        container.append(summary);

        container.append(element(
            'small',
            'منطقه زمانی بر اساس تنظیمات فعلی وردپرس نمایش داده می‌شود.'
        ));

        container.append(element(
            'h3',
            'جزئیات محصولات (' + currency + ')'
        ));

        const table = element('table', undefined, 'hom-products-table');
        const head = element('thead');
        const header = element('tr');

        const labels = [
            'محصول',
            'قیمت قبلی',
            'قیمت هدف',
            'درصد تغییر هدف',
            'گردشدگی',
            'نتیجه'
        ];

        labels.forEach(label => {
            header.append(element('th', label));
        });

        head.append(header);
        table.append(head);

        const tbody = element('tbody');

        result.items.forEach(item => {

            const row = element('tr');

            const values = [
                item.product_name,
                isRestore
                    ? formatRestorePrice(item.old_price)
                    : number(item.old_price, decimals),
                isRestore
                    ? formatRestorePrice(item.new_price)
                    : number(item.new_price, decimals),
                item.change_percent === null
                    ? 'نامشخص'
                    : number(item.change_percent, 2) + '٪',
                number(item.rounding_difference, decimals),
                item.status_label
            ];

            values.forEach((value, index) => {
                const cell = element('td', value);
                cell.dataset.label = labels[index];

                if (index === 0 && item.sku) {
                    const sku = element('small', item.sku);
                    sku.dir = 'ltr';
                    cell.append(sku);
                }

                if (index === 5 && item.error_message) {
                    cell.append(element('small', item.error_message));
                }

                if (
                    index === 5 &&
                    isRestore &&
                    item.conflict_price != null
                ) {

                    cell.append(
                        element(
                            'small',
                            'قیمت هنگام مغایرت: ' +
                                formatRestorePrice(item.conflict_price) +
                                ' ' + currency
                        )
                    );
                }

                row.append(cell);
            });

            tbody.append(row);
        });

        table.append(tbody);
        container.append(table);

        if (result.total_pages > 1) {

            const nav = element('nav', undefined, 'hom-pagination');
            const controls = element('div');

            const previous = element(
                'button', 'صفحه قبل', 'hom-button'
            );

            const next = element(
                'button', 'صفحه بعد', 'hom-button'
            );

            previous.type = next.type = 'button';

            previous.disabled = result.page <= 1;
            next.disabled = result.page >= result.total_pages;

            async function changePage(page) {

                previous.disabled = next.disabled = true;

                try {
                    const data = await request(button, page);

                    if (container.isConnected) {
                        render(container, data, button);
                    }

                } catch (error) {

                    previous.disabled = result.page <= 1;
                    next.disabled = result.page >= result.total_pages;
                }
            }

            previous.addEventListener('click', () => {
                changePage(result.page - 1);
            });

            next.addEventListener('click', () => {
                changePage(result.page + 1);
            });

            controls.append(
                previous,
                element(
                    'span',
                    'صفحه ' + number(result.page) +
                    ' از ' + number(result.total_pages)
                ),
                next
            );

            nav.append(controls);
            container.append(nav);
        }
    }

    document.addEventListener('click', async function (event) {

        const button = event.target.closest(
            '.hom-price-history-details'
        );

        if (!button || active) return;

        if (!window.HOMUI?.showDetails) return;

        active = true;

        try {

            const result = await request(button, 1);

            const content = element('section', undefined, 'hom-report-content');

            render(content, result, button);

            await window.HOMUI.showDetails({
                title: 'جزئیات عملیات شماره ' +
                    number(result.job.id),
                content: content,
                closeLabel: 'بستن پنجره'
            });

        } catch (error) {

            // Request errors are handled by the shared UI.

        } finally {

            active = false;
        }
    });

})();
