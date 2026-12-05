/* Shared price execution result report */

(function () {

    'use strict';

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

    function number(value) {

        if (value === null || value === undefined) {
            return '—';
        }

        const parsed = Number(value);

        if (!Number.isFinite(parsed)) {
            return '—';
        }

        return new Intl.NumberFormat('fa-IR', {
            maximumFractionDigits: 8
        }).format(parsed);
    }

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

    window.HOMPriceResult = async function (state) {

        const isRestore = state.operation === 'rollback';

        const operationTitles = {
            percent_increase: 'افزایش درصدی قیمت',
            percent_decrease: 'کاهش درصدی قیمت',
            amount_increase: 'افزایش مبلغی قیمت',
            amount_decrease: 'کاهش مبلغی قیمت',
            set_price: 'تعیین قیمت ثابت',
            usd_adjustment: 'تعدیل قیمت براساس نرخ دلار',
            rollback: 'بازیابی تاریخی قیمت‌ها'
        };

        const operationTitle =
            operationTitles[state.operation] ||
            'تغییر قیمت محصولات';


        const content = element(
            'section',
            undefined,
            'hom-report-content hom-restore-result'
        );

        const grid = element(
            'section',
            undefined,
            'hom-report-grid'
        );

        const currency = {
            IRR: 'ریال',
            IRT: 'تومان'
        }[state.currency] || state.currency || '';

        function reportPrice(value) {

            const formatted = formatRestorePrice(value);

            return formatted === '—'
                ? formatted
                : formatted + (currency ? ' ' + currency : '');
        }

        const statusLabels = {
            completed: 'موفق',
            partial: 'نیمه‌موفق',
            failed: 'ناموفق'
        };

        const fields = [
            ['شناسه عملیات', number(state.job_id)],
            ['نوع عملیات', operationTitle],
            [
                'وضعیت نهایی',
                statusLabels[state.status] || 'نامشخص'
            ],
            ['کل محصولات', number(state.total_count)],
            ['محصولات موفق', number(state.success_count)],
            ['محصولات ناموفق', number(state.failed_count)],
            ['بدون تغییر', number(state.skipped_count)],
            [
                'مدت‌زمان اجرا',
                state.elapsed_seconds == null
                    ? '—'
                    : number(state.elapsed_seconds) + ' ثانیه'
            ]
        ];

        fields.forEach(function ([label, value]) {

            const cell = element(
                'div',
                undefined,
                'hom-report-stat'
            );

            cell.append(
                element('strong', label),
                element('p', value)
            );

            grid.appendChild(cell);
        });

        content.appendChild(grid);

        const hasResults =
            Array.isArray(state.items) &&
            state.items.length > 0 &&
            state.items.length === Number(state.total_count);

        const unresolved = hasResults
            ? state.items.filter(
                item =>
                    item.status === 'failed' ||
                    item.verified !== true
            )
            : [];

        if (!hasResults) {

            content.appendChild(
                element(
                    'p',
                    'جزئیات محصولات دریافت نشد. سابقه عملیات را بررسی کنید.',
                    'hom-restore-preview-notice'
                )
            );

        } else if (unresolved.length) {

            content.appendChild(
                element(
                    'h3',
                    'محصولات نیازمند بررسی'
                )
            );

            const list = element(
                'section',
                undefined,
                'hom-restore-result-list'
            );

            unresolved.forEach(function (item) {

                const card = element(
                    'article',
                    undefined,
                    'hom-restore-result-item'
                );

                card.appendChild(
                    element(
                        'strong',
                        item.product_name ||
                            'محصول شماره ' +
                            number(item.product_id)
                    )
                );

                card.appendChild(
                    element(
                        'small',
                        'شناسه محصول: ' +
                            number(item.product_id) +
                            (item.sku ? ' | ' + item.sku : ''),
                        'hom-restore-result-identity'
                    )
                );

                const prices = element(
                    'section',
                    undefined,
                    'hom-restore-result-prices'
                );

                prices.append(
                    element(
                        'p',
                        (isRestore
                            ? 'قیمت تاریخی هدف: '
                            : 'قیمت هدف عملیات: ') +
                            reportPrice(
                                isRestore
                                    ? (
                                        item.restore_target_price ??
                                        item.new_price
                                    )
                                    : item.new_price
                            )
                    ),
                    element(
                        'p',
                        'قیمت فعلی هنگام گزارش: ' +
                            reportPrice(item.actual_price)
                    )
                );

                if (
                    item.conflict_price !== null &&
                    item.conflict_price !== undefined
                ) {

                    prices.appendChild(
                        element(
                            'p',
                            'قیمت ثبت‌شده هنگام مغایرت: ' +
                                reportPrice(item.conflict_price),
                            'hom-restore-result-conflict'
                        )
                    );

                } else if (
                    isRestore &&
                    item.status === 'failed'
                ) {

                    prices.appendChild(
                        element(
                            'p',
                            'قیمت زمان مغایرت ثبت نشده است.',
                            'hom-restore-result-unavailable'
                        )
                    );
                }

                card.appendChild(prices);

                card.appendChild(
                    element(
                        'small',
                        item.error_message ||
                            (
                                ['success', 'skipped'].includes(item.status)
                                    ? 'نتیجه تاریخی محفوظ است؛ وضعیت فعلی قیمت یا شرایط فروش با هدف ثبت‌شده مطابقت ندارد.'
                                    : 'قیمت نهایی محصول نیازمند بررسی است.'
                            )
                    )
                );

                list.appendChild(card);
            });

            content.appendChild(list);

        } else if (
            state.status === 'completed' &&
            state.items.length === Number(state.total_count) &&
            state.items.length > 0
        ) {

            content.appendChild(
                element(
                    'p',
                    'قیمت نهایی تمام محصولات بررسی و تأیید شده است.',
                    'hom-restore-result-success'
                )
            );
        }

        content.appendChild(
            element(
                'p',
                isRestore
                    ? 'نتیجه عملیات در تاریخچه ثبت شده است. بازیابی قیمت‌ها نرخ دلار و موجودی محصولات را تغییر نمی‌دهد.'
                    : 'نتیجه عملیات در تاریخچه ثبت شده است.',
                'hom-restore-preview-notice'
            )
        );

        if (state.historyRefreshFailed === true) {

            content.appendChild(
                element(
                    'p',
                    'نتیجه عملیات در سرور ثبت شده است، اما جدول تاریخچه به‌روز نشد. برای مشاهده سابقه جدید، صفحه را مجدداً بارگذاری کنید.',
                    'hom-restore-result-unavailable'
                )
            );
        }

        await HOMUI.showDetails({
            title:
                (isRestore
                    ? 'نتیجه بازیابی قیمت‌ها'
                    : 'نتیجه تغییر قیمت‌ها') +
                ' - عملیات شماره ' +
                number(state.job_id),
            content: content
        });
    };

})();
