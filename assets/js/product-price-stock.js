(function () {
    'use strict';

    document.addEventListener('submit', async function (event) {

        const form = event.target;

        if (!form.matches('.hom-ps-stock-form')) return;
        if (!window.HOMUI || !window.HOMUI.request) return;

        event.preventDefault();

        if (form.dataset.processing === '1') return;

        const button = form.querySelector('[type="submit"]');
        const input = form.querySelector('[name="quantity"]');
        const row = form.closest('tr');

        const data = Object.fromEntries(new FormData(form));

        form.dataset.processing = '1';
        input.readOnly = true;

        try {

            const result = await window.HOMUI.request({
                url: form.dataset.stockAjaxUrl,
                action: 'hom_save_product_stock',
                key: 'stock-' + data.product_id,
                button: button,
                data: data,
                pendingMessage: 'در حال ذخیره موجودی محصول...'
            });

            if (!result) return;

            input.value = result.quantity;

            if (row && row.cells.length === 8) {
                row.cells[6].textContent = result.status_label;
            }

            button.textContent = result.button_label;

        } catch (error) {
            // Error is displayed by the shared UI.
        } finally {
            input.readOnly = false;
            delete form.dataset.processing;
        }

    });

})();


/* Shared product selection */

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {

        const mode = document.getElementById('hom-ps-selection-mode');
        const counter = document.getElementById('hom-ps-selected-count');
        const master = document.getElementById('hom-ps-select-page');
        const clear = document.getElementById('hom-ps-clear-selection');

        if (!mode || !counter || !master || !clear) return;

        const rows = Array.from(
            document.querySelectorAll('.hom-ps-product-select')
        );

        const total = Number(
            mode.closest('.hom-ps-selection').dataset.total
        );

        const selected = new Set();

        function refresh() {
            const scope = mode.value;

            rows.forEach(function (row) {
                row.checked = scope !== 'manual'
                    || selected.has(row.value);

                row.disabled = scope !== 'manual';

                const productRow = row.closest('tr');

                if (productRow) {
                    productRow.classList.toggle(
                        'hom-ps-row-selected',
                        row.checked
                    );

                    productRow.classList.toggle(
                        'hom-ps-row-selectable',
                        scope === 'manual'
                    );
                }

            });

            const count = scope === 'filtered'
                ? total
                : scope === 'page'
                    ? rows.length
                    : selected.size;

            clear.hidden = count === 0;

            const visible = rows.filter(row => row.checked).length;

            master.checked = rows.length > 0
                && visible === rows.length;

            master.indeterminate = visible > 0
                && visible < rows.length;

            master.disabled = scope !== 'manual'
                || rows.length === 0;

            counter.textContent =
                count.toLocaleString('fa-IR')
                + ' محصول انتخاب شده';
        }

        rows.forEach(function (row) {
            row.addEventListener('change', function () {
                if (row.checked) selected.add(row.value);
                else selected.delete(row.value);

                refresh();
            });
        });

        rows.forEach(function (checkbox) {

            const productRow = checkbox.closest('tr');

            if (!productRow) return;

            productRow.addEventListener('click', function (event) {

                if (mode.value !== 'manual' || checkbox.disabled) {
                    return;
                }

                if (event.target.closest(
                    'input, button, a, select, textarea, label, form, [contenteditable]'
                )) {
                    return;
                }

                checkbox.click();
            });
        });

        master.addEventListener('change', function () {
            rows.forEach(function (row) {
                if (master.checked) selected.add(row.value);
                else selected.delete(row.value);
            });

            refresh();
        });

        mode.addEventListener('change', refresh);

        clear.addEventListener('click', function () {
            selected.clear();
            mode.value = 'manual';
            refresh();
        });

        refresh();

    });

})();


/* Price operation controls */

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {

        const operation = document.getElementById('hom-ps-price-operation');
        const value = document.getElementById('hom-ps-price-value');
        const mode = document.getElementById('hom-ps-selection-mode');

        if (!operation || !value || !mode) return;

        function refreshOperation() {

            const fixed = operation.value === 'set_price';
            const percent = operation.value.startsWith('percent_');

            Array.from(mode.options).forEach(function (option) {
                option.disabled = fixed && option.value !== 'manual';
            });

            if (fixed && mode.value !== 'manual') {
                mode.value = 'manual';
                mode.dispatchEvent(new Event('change'));
            }

            const currency = value.dataset.currency === 'IRR'
                ? 'ریال'
                : value.dataset.currency === 'IRT'
                    ? 'تومان'
                    : value.dataset.currency;

            value.disabled = !operation.value;

            value.placeholder = !operation.value
                ? 'مقدار تغییر'
                : percent
                    ? 'درصد تغییر (%)'
                    : fixed
                        ? 'قیمت جدید (' + currency + ')'
                        : 'مبلغ تغییر (' + currency + ')';

            value.setAttribute('aria-label', value.placeholder);

            if (operation.value === 'percent_decrease') {
                value.max = '99.999999';
            } else {
                value.removeAttribute('max');
            }
        }

        operation.addEventListener('change', function () {
            value.value = '';
            refreshOperation();
        });

        refreshOperation();

    });

})();


/* Live price preview */

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {

        const root = document.querySelector('.hom-ps');
        const operation = document.getElementById('hom-ps-price-operation');
        const value = document.getElementById('hom-ps-price-value');
        const mode = document.getElementById('hom-ps-selection-mode');

        if (!root || !operation || !value || !mode) return;

        const decimals = Number(root.dataset.priceDecimals || 0);

        const currency = value.dataset.currency === 'IRR'
            ? 'ریال'
            : value.dataset.currency === 'IRT'
                ? 'تومان'
                : value.dataset.currency;

        const cells = Array.from(
            root.querySelectorAll('.hom-ps-price-cell')
        );

        const formatter = new Intl.NumberFormat('fa-IR', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });

        function calculate(current, type, amount) {

            let result;

            switch (type) {
                case 'percent_increase':
                    result = current * (1 + amount / 100);
                    break;

                case 'percent_decrease':
                    result = current * (1 - amount / 100);
                    break;

                case 'amount_increase':
                    result = current + amount;
                    break;

                case 'amount_decrease':
                    result = current - amount;
                    break;

                case 'set_price':
                    result = amount;
                    break;

                default:
                    return null;
            }

            const factor = Math.pow(10, decimals);

            result = Math.round(result * factor) / factor;

            return Number.isFinite(result) && result > 0
                ? result
                : null;
        }

        function refreshPreview() {

            const amount = Number(value.value);
            const type = operation.value;

            const selectedCount = root.querySelectorAll(
                '.hom-ps-product-select:checked'
            ).length;

            const valid = type
                && value.value !== ''
                && Number.isFinite(amount)
                && amount > 0
                && !(type === 'percent_decrease' && amount >= 100)
                && !(type === 'set_price' &&
                    (mode.value !== 'manual' || selectedCount !== 1));

            cells.forEach(function (cell) {

                const checkbox = cell.closest('tr')
                    .querySelector('.hom-ps-product-select');

                const next = cell.querySelector('.hom-ps-new-price');
                const changeCell = cell.closest('tr')
                    .querySelector('.hom-ps-change-cell');

                const changeContent = changeCell
                    .querySelector('.hom-ps-change-content');

                const difference = changeCell
                    .querySelector('.hom-ps-price-difference');

                const direction = changeCell
                    .querySelector('.hom-ps-price-direction');

                changeContent.hidden = true;
                direction.className = 'hom-ps-price-direction';

                cell.classList.remove('is-previewing');

                next.hidden = true;
                difference.hidden = true;

                next.textContent = '';
                difference.textContent = '';

                if (!valid || !checkbox || !checkbox.checked) return;

                const current = Number(cell.dataset.currentPrice);

                if (!Number.isFinite(current) || current <= 0) return;

                const rawResult = calculate(current, type, amount);

                const roundingUnit = value.dataset.currency === 'IRR'
                    ? 10000
                    : value.dataset.currency === 'IRT'
                        ? 1000
                        : 0;

                const result = rawResult === null
                    ? null
                    : type === 'set_price' || !roundingUnit
                        ? rawResult
                        : Math.round(rawResult / roundingUnit) * roundingUnit;

                const roundingDifference = result === null
                    ? 0
                    : result - rawResult;

                const roundingLabel = changeCell
                    .querySelector('.hom-ps-rounding-label');

                roundingLabel.hidden = true;
                roundingLabel.textContent = '';
                roundingLabel.className = 'hom-ps-rounding-label';

                if (result === null || result <= 0) {
                    changeContent.hidden = false;
                    difference.textContent = 'قیمت نهایی نامعتبر است';
                    difference.style.color = '#b91c1c';
                    difference.hidden = false;
                    return;
                }

                const percent = ((result - current) / current) * 100;

                cell.classList.add('is-previewing');

                next.textContent = formatter.format(result)
                    + ' ' + currency;

                next.hidden = false;

                if (roundingDifference !== 0) {
                    roundingLabel.hidden = false;

                    roundingLabel.classList.add(
                        roundingDifference > 0
                            ? 'is-round-up'
                            : 'is-round-down'
                    );

                    roundingLabel.textContent =
                        formatter.format(Math.abs(roundingDifference))
                        + ' ' + currency + ' گرد شده';
                }

                changeContent.hidden = false;

                difference.style.color = percent > 0
                    ? '#15803d'
                    : percent < 0
                        ? '#b91c1c'
                        : '#64748b';

                if (percent > 0) {
                    direction.classList.add('is-up');
                } else if (percent < 0) {
                    direction.classList.add('is-down');
                }

                difference.textContent = percent === 0
                    ? 'بدون تغییر'
                    : new Intl.NumberFormat('fa-IR', {
                        maximumFractionDigits: 2
                    }).format(Math.abs(percent))
                    + '٪ '
                    + (percent > 0 ? 'افزایش' : 'کاهش');

                difference.hidden = false;

            });
        }

        root.addEventListener('change', refreshPreview);

        value.addEventListener('input', refreshPreview);

        const clear = document.getElementById('hom-ps-clear-selection');

        if (clear) {
            clear.addEventListener('click', refreshPreview);
        }

        refreshPreview();

    });

})();


/* Independent USD rate management */

document.addEventListener('DOMContentLoaded', function () {

    const rate = document.getElementById('hom-ps-usd-rate');
    const mode = document.getElementById('hom-ps-usd-mode');
    const button = document.getElementById('hom-ps-save-usd');
    const cancel = document.getElementById('hom-ps-cancel-usd');

    if (!rate || !mode || !button || !cancel || !window.HOMUI) {
        return;
    }

    let processing = false;

    function refresh() {
        const value = Number(rate.value);

        const changed = rate.value !== rate.dataset.savedRate;

        button.hidden = !changed;
        cancel.hidden = !changed;
        cancel.disabled = processing;

        button.disabled = processing
            || !changed
            || mode.value !== 'rate_only'
            || !Number.isInteger(value)
            || value < 1
            || value > 999999999;
    }

    cancel.addEventListener('click', function () {
        if (processing) return;

        rate.value = rate.dataset.savedRate;
        refresh();

        rate.dispatchEvent(new Event('input', {
            bubbles: true
        }));
    });

    rate.addEventListener('input', refresh);
    mode.addEventListener('change', refresh);

    button.addEventListener('click', async function () {

        refresh();

        if (button.disabled || processing) {
            return;
        }

        processing = true;
        rate.readOnly = true;
        mode.disabled = true;

        try {

            const result = await window.HOMUI.request({
                url: button.dataset.ajaxUrl,
                action: 'hom_save_usd_rate',
                key: 'hom-save-usd-rate',
                button: button,
                data: {
                    nonce: button.dataset.nonce,
                    rate: rate.value,
                    mode: 'rate_only'
                },
                pendingMessage: 'در حال ثبت نرخ دلار...'
            });

            const data = result.data || result;

            rate.dataset.savedRate = String(data.current_rate);
            rate.value = rate.dataset.savedRate;

        } catch (error) {
            // Shared AJAX infrastructure displays errors.
        } finally {
            processing = false;
            rate.readOnly = false;
            mode.disabled = false;
            refresh();
        }
    });

    refresh();
});


/* Automatic USD price controls */

document.addEventListener('DOMContentLoaded', function () {

    const rate = document.getElementById('hom-ps-usd-rate');
    const usdMode = document.getElementById('hom-ps-usd-mode');
    const operation = document.getElementById('hom-ps-price-operation');
    const amount = document.getElementById('hom-ps-price-value');

    if (!rate || !usdMode || !operation || !amount) return;

    let wasAdjustment = false;

    function validRate(value) {
        return Number.isInteger(value)
            && value > 0
            && value <= 999999999;
    }

    function refreshUSD() {

        const adjustment = usdMode.value === 'rate_and_prices';

        if (!adjustment) {

            if (wasAdjustment) {
                operation.disabled = false;
                amount.readOnly = false;
                operation.value = '';

                operation.dispatchEvent(
                    new Event('change', { bubbles: true })
                );
            }

            wasAdjustment = false;
            return;
        }

        wasAdjustment = true;

        const previous = Number(rate.dataset.savedRate);
        const next = Number(rate.value);

        let type = '';
        let percent = '';

        if (validRate(previous) && validRate(next)) {

            if (next > previous) {
                type = 'percent_increase';
                percent = ((next - previous) / previous) * 100;

            } else if (next < previous) {
                type = 'percent_decrease';
                percent = ((previous - next) / previous) * 100;
            }
        }

        operation.value = type;

        operation.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        amount.value = percent === ''
            ? ''
            : String(percent);

        operation.disabled = true;
        amount.readOnly = true;

        amount.dispatchEvent(
            new Event('input', { bubbles: true })
        );
    }

    rate.addEventListener('input', refreshUSD);
    usdMode.addEventListener('change', refreshUSD);

    refreshUSD();
});


/* Final price button validation */

document.addEventListener('DOMContentLoaded', function () {

    const root = document.querySelector('.hom-ps');
    const button = document.getElementById('hom-ps-preview-price');
    const operation = document.getElementById('hom-ps-price-operation');
    const amount = document.getElementById('hom-ps-price-value');
    const mode = document.getElementById('hom-ps-selection-mode');
    const rate = document.getElementById('hom-ps-usd-rate');
    const usdMode = document.getElementById('hom-ps-usd-mode');

    if (!root || !button || !operation || !amount || !mode) return;

    function refreshButton() {

        const selection = root.querySelector('.hom-ps-selection');

        const checked = root.querySelectorAll(
            '.hom-ps-product-select:checked'
        ).length;

        const count = mode.value === 'filtered'
            ? Number(selection?.dataset.total || 0)
            : checked;

        const type = operation.value;
        const value = Number(amount.value);

        let valid = count > 0
            && [
                'percent_increase',
                'percent_decrease',
                'amount_increase',
                'amount_decrease',
                'set_price'
            ].includes(type)
            && amount.value !== ''
            && Number.isFinite(value)
            && value > 0;

        if (type === 'percent_decrease') {
            valid = valid && value < 100;
        }

        if (type === 'set_price') {
            valid = valid
                && mode.value === 'manual'
                && count === 1;
        }

        if (usdMode?.value === 'rate_and_prices') {

            const previous = Number(rate?.dataset.savedRate);
            const next = Number(rate?.value);

            valid = valid
                && Number.isInteger(previous)
                && Number.isInteger(next)
                && previous > 0
                && next > 0
                && previous <= 999999999
                && next <= 999999999
                && previous !== next;
        }

        if (root.dataset.requiresPriceRefresh === '1') {
            valid = false;
        }

        button.disabled = !valid;

        button.title =
            root.dataset.requiresPriceRefresh === '1'
                ? 'پیش از عملیات جدید، صفحه را به‌روزرسانی کنید.'
                : valid
                    ? 'بررسی و تأیید تغییر قیمت محصولات'
                    : 'ابتدا محصولات و مقدار معتبر تغییر قیمت را مشخص کنید';
    }

    root.addEventListener('change', refreshButton);
    root.addEventListener('input', refreshButton);

    root.addEventListener('click', function () {
        queueMicrotask(refreshButton);
    });

    refreshButton();
});


/* Server-side price preview request */

document.addEventListener('DOMContentLoaded', function () {

    const root = document.querySelector('.hom-ps');
    const button = document.getElementById('hom-ps-preview-price');
    const operation = document.getElementById('hom-ps-price-operation');
    const amount = document.getElementById('hom-ps-price-value');
    const mode = document.getElementById('hom-ps-selection-mode');
    const rate = document.getElementById('hom-ps-usd-rate');
    const usdMode = document.getElementById('hom-ps-usd-mode');

    if (!root || !button || !operation || !amount || !mode || !rate) {
        return;
    }

    let processing = false;
    let previewNotice = null;

    button.addEventListener('click', async function (event) {

        event.preventDefault();

        if (button.disabled || processing) return;

        if (root.dataset.requiresPriceRefresh === '1') {
            HOMUI.notify(
                'پیش از عملیات جدید، صفحه را به‌روزرسانی کنید.',
                'warning'
            );
            return;
        }

        if (!window.HOMUI) return;

        const usdRate = Number(rate.value);

        if (
            !Number.isInteger(usdRate)
            || usdRate <= 0
            || usdRate > 999999999
        ) {
            HOMUI.notify(
                'لطفاً نرخ فعلی دلار را بررسی و وارد کنید.',
                'warning'
            );
            return;
        }

        const adjustment = usdMode?.value === 'rate_and_prices';

        const ids = Array.from(
            root.querySelectorAll('.hom-ps-product-select:checked')
        ).map(function (checkbox) {
            return checkbox.value;
        });

        const params = new URLSearchParams(window.location.search);

        if (previewNotice) {
            previewNotice.dismiss();
            previewNotice = null;
        }

        processing = true;

        try {

            const result = await HOMUI.request({
                url: button.dataset.ajaxUrl,
                action: 'hom_preview_prices',
                successMessage: false,
                key: 'hom-preview-prices',
                button: button,
                data: {
                    nonce: button.dataset.nonce,
                    scope: mode.value,
                    selected_ids: JSON.stringify(ids),
                    search: params.get('q') || '',
                    brand_id: params.get('brand_id') || '0',
                    page: params.get('paged') || '1',
                    operation: adjustment
                        ? 'usd_adjustment'
                        : operation.value,
                    value: amount.value,
                    usd_rate: rate.value,
                    expected_old_rate: rate.dataset.savedRate || ''
                }
            });

            const summary = result.summary;

            if (!summary) {
                throw new Error('Invalid preview response');
            }

            const format = new Intl.NumberFormat('fa-IR');

            const message = [
                'تعداد محصولات: ' + format.format(summary.total),
                'افزایش قیمت: ' + format.format(summary.increase),
                'کاهش قیمت: ' + format.format(summary.decrease),
                'بدون تغییر: ' + format.format(summary.unchanged),
                'نامعتبر: ' + format.format(summary.invalid)
            ].join(' | ');

            const content = document.createElement('div');

            function addLine(label, value) {
                const line = document.createElement('p');
                const title = document.createElement('strong');

                title.textContent = label + ': ';
                line.append(title, document.createTextNode(String(value)));
                content.appendChild(line);
            }

            addLine('نوع عملیات', adjustment
                ? 'تعدیل قیمت بر اساس نرخ دلار'
                : operation.options[operation.selectedIndex].text);

            addLine('نرخ دلار', format.format(usdRate) + ' تومان');
            addLine('تعداد محصولات', format.format(summary.total));
            addLine('افزایش قیمت', format.format(summary.increase));
            addLine('کاهش قیمت', format.format(summary.decrease));
            addLine('بدون تغییر', format.format(summary.unchanged));
            addLine('نامعتبر', format.format(summary.invalid));

            const table = document.createElement('table');
            table.className = 'hom-products-table';

            const head = table.createTHead();
            const header = head.insertRow();

            ['محصول', 'قیمت فعلی', 'قیمت جدید'].forEach(function (label) {
                const cell = document.createElement('th');
                cell.textContent = label;
                header.appendChild(cell);
            });

            const tbody = table.createTBody();

            (result.items || []).forEach(function (item) {

                const row = tbody.insertRow();

                const currency = item.currency === 'IRR'
                    ? 'ریال'
                    : item.currency === 'IRT'
                        ? 'تومان'
                        : item.currency;

                [
                    item.product_name,
                    format.format(Number(item.current_price)) + ' ' + currency,
                    format.format(Number(item.final_price)) + ' ' + currency
                ].forEach(function (value) {
                    const cell = row.insertCell();
                    cell.textContent = value;
                });
            });

            content.appendChild(table);

            (result.errors || []).forEach(function (error) {
                addLine('خطای محصول ' + error.product_id, error.message);
            });

            addLine(
                'توجه',
                'نرخ دلار و قیمت‌های پیشنهادی را پیش از تأیید بررسی کنید.'
            );

            const accepted = await HOMUI.confirm({
                title: 'تأیید نهایی تغییر قیمت محصولات',
                content: content,
                confirmLabel: 'تأیید تغییر قیمت‌ها',
                cancelLabel: 'انصراف',
                canConfirm: result.can_execute
            });

            if (accepted) {

                if (!result.job?.job_uuid) {
                    HOMUI.notify(
                        'شناسه اجرای عملیات دریافت نشد.',
                        'error'
                    );
                    return;
                }

                HOMUI.busy(button, true);

                try {

                    const state = await HOMPriceExecution.run(
                        button,
                        result.job
                    );

                    await window.HOMPriceStockSettlement(
                        state
                    );

                } finally {
                    HOMUI.busy(button, false);
                }
            }

        } catch (error) {

            console.error('HOM price preview:', error);

        } finally {

            processing = false;

            root.dispatchEvent(
                new Event('change', { bubbles: true })
            );
        }
    });
});


/* Shared price management settlement */

window.HOMPriceStockSettlement = async function (
    state,
    options = {}
) {

    const root = document.querySelector('.hom-ps');

    const button = document.getElementById(
        'hom-ps-preview-price'
    );

    const operation = document.getElementById(
        'hom-ps-price-operation'
    );

    const amount = document.getElementById(
        'hom-ps-price-value'
    );

    const rate = document.getElementById(
        'hom-ps-usd-rate'
    );

    const usdMode = document.getElementById(
        'hom-ps-usd-mode'
    );

    if (!root || !button || !operation || !amount || !rate) {

        throw new Error(
            'کنترل‌های مدیریت قیمت در دسترس نیستند.'
        );
    }

    if (
        !state ||
        !['completed', 'partial', 'failed']
            .includes(state.status) ||
        !Array.isArray(state.items) ||
        state.items.length === 0 ||
        state.items.length !== Number(state.total_count)
    ) {

        root.dataset.requiresPriceRefresh = '1';
        button.disabled = true;

        throw new Error(
            'گزارش نهایی عملیات معتبر نیست.'
        );
    }

    try {

        root.dataset.lastExecutionStatus =
            state.status;

        await HOMPriceSettlement(root, state);

        const clear = document.getElementById(
            'hom-ps-clear-selection'
        );

        if (clear) clear.click();

        if (usdMode) {
            usdMode.value = '';
            usdMode.dispatchEvent(
                new Event('change', { bubbles: true })
            );
        }

        operation.value = '';
        operation.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        amount.value = '';

        if (state.current_usd_rate != null) {
            rate.dataset.savedRate =
                String(state.current_usd_rate);

            rate.value =
                String(state.current_usd_rate);

            rate.dispatchEvent(
                new Event('input', { bubbles: true })
            );
        }

        root.dispatchEvent(
            new Event('change', { bubbles: true })
        );

        const unresolved = state.items.filter(
            item =>
                item.status === 'failed' ||
                item.verified !== true
        );

        if (unresolved.length > 0) {
            HOMUI.notify(
                'قیمت برخی محصولات نیازمند بررسی مجدد است.',
                'warning',
                10000
            );

            button.disabled = true;

            root.dataset.requiresPriceRefresh = '1';
        }

    } catch (error) {

        root.dataset.requiresPriceRefresh = '1';
        button.disabled = true;

        throw error;
    }

    if (options.showReport === true) {

        await window.HOMPriceResult(state);
    }
};


/* Animated price settlement */

(function () {
    'use strict';

    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

    window.HOMPriceSettlement = async function (root, state) {

        if (!Array.isArray(state.items)) {
            throw new Error('نتایج محصولات دریافت نشد.');
        }

        const reducedMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)'
        ).matches;

        const results = new Map(
            state.items.map(item => [
                String(item.product_id),
                item
            ])
        );

        const cells = root.querySelectorAll(
            '.hom-ps-price-cell[data-product-id]'
        );

        const format = new Intl.NumberFormat('fa-IR', {
            maximumFractionDigits: Number(
                root.dataset.priceDecimals || 0
            )
        });

        const currencyCode = document.getElementById(
            'hom-ps-price-value'
        )?.dataset.currency;

        const currency = currencyCode === 'IRR'
            ? 'ریال'
            : currencyCode === 'IRT'
                ? 'تومان'
                : currencyCode || '';

        const animations = [];

        for (const cell of cells) {

            const item = results.get(cell.dataset.productId);

            if (!item || item.verified !== true) continue;

            const row = cell.closest('tr');

            const current = cell.querySelector(
                '.hom-ps-current-price'
            );

            const next = cell.querySelector(
                '.hom-ps-new-price'
            );

            const change = row?.querySelector(
                '.hom-ps-change-content'
            );

            if (!row || !current || !next) continue;

            const animate = async function () {

                row.classList.add('hom-ps-settling');

                if (!reducedMotion) await wait(180);

                cell.dataset.currentPrice =
                    String(item.actual_price);

                current.textContent =
                    format.format(Number(item.actual_price)) +
                    ' ' + currency;

                cell.classList.remove('is-previewing');

                next.hidden = true;
                next.textContent = '';

                if (change) change.hidden = true;

                row.classList.remove('hom-ps-settling');
                row.classList.add('hom-ps-settled');

                if (!reducedMotion) await wait(650);

                row.classList.remove('hom-ps-settled');
            };

            animations.push(animate());

            if (!reducedMotion) await wait(80);
        }

        await Promise.all(animations);
    };

})();
