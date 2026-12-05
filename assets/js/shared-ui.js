(function () {
    'use strict';

    window.HOMUI = window.HOMUI || {};

    const types = ['success', 'error', 'warning', 'info'];

    function getContainer() {
        let container = document.getElementById('hom-toast-container');

        if (!container) {
            container = document.createElement('div');
            container.id = 'hom-toast-container';
            container.dir = 'rtl';
            document.body.appendChild(container);
        }

        return container;
    }

    window.HOMUI.notify = function (message, type = 'info', duration = 5000) {

        type = types.includes(type) ? type : 'info';

        const toast = document.createElement('div');
        toast.className = 'hom-toast hom-toast--' + type;
        toast.setAttribute(
            'role',
            type === 'error' ? 'alert' : 'status'
        );

        const icons = {
            success: '✓',
            error: '×',
            warning: '!',
            info: 'ℹ'
        };

        const icon = document.createElement('span');
        icon.className = 'hom-toast-icon';
        icon.textContent = icons[type];
        icon.setAttribute('aria-hidden', 'true');

        const content = document.createElement('div');
        content.className = 'hom-toast-message';
        content.textContent = String(message);

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'hom-toast-close';
        close.textContent = '×';
        close.setAttribute('aria-label', 'بستن اعلان');

        let timer = null;
        let dismissed = false;

        function dismiss() {
            if (dismissed) return;
            dismissed = true;
            clearTimeout(timer);
            toast.classList.add('hom-toast-leaving');

            setTimeout(function () {
                toast.remove();
            }, 250);
        }

        close.addEventListener('click', dismiss);

        toast.append(icon, content, close);
        getContainer().appendChild(toast);

        if (duration > 0) {
            timer = setTimeout(dismiss, duration);
        }

        return { dismiss: dismiss };
    };

})();

/* Shared AJAX request engine */

(function () {
    'use strict';

    const activeRequests = new Set();

    window.HOMUI.busy = function (button, active) {
        if (!button) return;

        if (active) {
            button.dataset.homPreviousDisabled =
                button.disabled ? '1' : '0';

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.classList.add('hom-is-busy');
        } else {
            button.disabled =
                button.dataset.homPreviousDisabled === '1';

            delete button.dataset.homPreviousDisabled;
            button.removeAttribute('aria-busy');
            button.classList.remove('hom-is-busy');
        }
    };

    window.HOMUI.request = async function (options) {

        const key = String(options.key || options.action || '');

        if (!key || !options.url || !options.action) {
            throw new Error('تنظیمات درخواست معتبر نیست.');
        }

        if (activeRequests.has(key)) {
            return null;
        }

        activeRequests.add(key);

        const button = options.button || null;

        let pending = null;

        try {
            window.HOMUI.busy(button, true);

            if (options.pendingMessage !== false) {
                pending = window.HOMUI.notify(
                    options.pendingMessage || 'در حال پردازش درخواست...',
                    'info',
                    0
                );
            }

            const data = new FormData();

            Object.entries(options.data || {}).forEach(
                function ([name, value]) {
                    data.append(name, value);
                }
            );

            data.set('action', options.action);

            const response = await fetch(options.url, {
                method: 'POST',
                credentials: 'same-origin',
                body: data,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            let result;

            try {
                result = await response.json();
            } catch (_) {
                throw new Error(
                    'پاسخ سرور معتبر نیست؛ وضعیت عملیات را بررسی کنید.'
                );
            }

            if (!response.ok || result.success !== true) {
                throw new Error(
                    result.data &&
                    typeof result.data.message === 'string'
                        ? result.data.message
                        : 'انجام عملیات تأیید نشد.'
                );
            }

            if (options.successMessage !== false) {
                window.HOMUI.notify(
                    result.data &&
                    typeof result.data.message === 'string'
                        ? result.data.message
                        : options.successMessage ||
                          'عملیات با موفقیت انجام شد.',
                    'success'
                );
            }

            return result.data || {};

        } catch (error) {

            window.HOMUI.notify(
                error instanceof TypeError
                    ? 'ارتباط با سرور قطع شد؛ وضعیت عملیات را پیش از تلاش مجدد بررسی کنید.'
                    : error.message,
                'error'
            );

            throw error;

        } finally {

            if (pending) pending.dismiss();

            window.HOMUI.busy(button, false);

            activeRequests.delete(key);
        }
    };

})();


/* Shared confirmation dialog */

(function () {

    'use strict';

    window.HOMUI = window.HOMUI || {};

    let activeDialog = null;

    window.HOMUI.confirm = function (options = {}) {

        if (activeDialog) {
            return Promise.resolve(false);
        }

        return new Promise(function (resolve) {

            const previousFocus = document.activeElement;
            const dialog = document.createElement('dialog');

            dialog.className = 'hom-confirm-dialog';

            if (options.readOnly === true) {
                dialog.classList.add('hom-details-dialog');
            }

            if (
                options.readOnly === true &&
                options.content instanceof HTMLElement &&
                options.content.classList.contains('hom-order-stage-popup')
            ) {
                dialog.classList.add('hom-stage-guide-dialog');

                ['red', 'orange', 'green', 'neutral'].forEach(function (color) {
                    if (options.content.classList.contains('hom-guide-' + color)) {
                        dialog.classList.add('hom-guide-' + color);
                    }
                });
            }

            dialog.dir = 'rtl';

            const heading = document.createElement('h2');
            heading.id = 'hom-confirm-dialog-title';
            heading.textContent = options.title || 'تأیید عملیات';

            dialog.setAttribute(
                'aria-labelledby',
                heading.id
            );

            const body = document.createElement('div');
            body.className = 'hom-confirm-body';

            if (options.content instanceof Node) {
                body.appendChild(options.content);
            } else {
                body.textContent = options.message || '';
            }

            const footer = document.createElement('div');
            footer.className = 'hom-confirm-footer';

            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'hom-button hom-confirm-cancel';
            cancel.textContent = options.cancelLabel || 'انصراف';

            const confirm = document.createElement('button');
            confirm.type = 'button';
            confirm.className = 'hom-button hom-button-primary';
            confirm.textContent = options.confirmLabel || 'تأیید عملیات';

            confirm.disabled = options.canConfirm === false;

            if (options.readOnly === true) {
                cancel.textContent = options.closeLabel || 'بستن پنجره';
                footer.append(cancel);
            } else {
                footer.append(cancel, confirm);
            }
            if (options.readOnly === true) {
                heading.tabIndex = -1;
                dialog.append(heading, body);
            } else {
                dialog.append(heading, body, footer);
            }

            let settled = false;

            function finish(accepted) {

                if (settled) return;

                settled = true;

                dialog.close();
                dialog.remove();

                activeDialog = null;

                if (previousFocus?.isConnected) {
                    previousFocus.focus({ preventScroll: true });
                }

                resolve(accepted);
            }

            cancel.addEventListener('click', function () {
                finish(false);
            });

            confirm.addEventListener('click', function () {
                if (!confirm.disabled) finish(true);
            });

            if (options.readOnly === true) {

                let outsideStart = false;

                function isOutside(event) {
                    const rect = dialog.getBoundingClientRect();

                    return event.target === dialog && (
                        event.clientX < rect.left ||
                        event.clientX > rect.right ||
                        event.clientY < rect.top ||
                        event.clientY > rect.bottom
                    );
                }

                dialog.addEventListener('pointerdown', function (event) {
                    outsideStart = isOutside(event);
                });

                dialog.addEventListener('click', function (event) {
                    if (outsideStart && isOutside(event)) {
                        finish(false);
                    }

                    outsideStart = false;
                });
            }

            dialog.addEventListener('cancel', function (event) {
                event.preventDefault();
                finish(false);
            });

            dialog.addEventListener('close', function () {
                finish(false);
            });

            document.body.appendChild(dialog);

            activeDialog = dialog;

            try {
                dialog.showModal();
                if (options.readOnly === true) {
                    heading.focus({ preventScroll: true });
                    body.scrollTop = 0;
                } else {
                    cancel.focus({ preventScroll: true });
                }
            } catch (error) {
                dialog.remove();
                activeDialog = null;
                resolve(false);
            }
        });
    };

})();


/* Shared operation progress */

(function () {
    'use strict';

    window.HOMUI = window.HOMUI || {};

    let activeProgress = null;

    window.HOMUI.progress = function (options = {}) {

        if (activeProgress) {

            if (activeProgress.getState() === 'running') {

                throw new Error(
                    'یک عملیات در حال نمایش است.'
                );
            }

            activeProgress.close();
        }

        const format = new Intl.NumberFormat('fa-IR', {
            maximumFractionDigits: 1
        });

        const panel = document.createElement('section');
        panel.className = 'hom-progress-panel';
        panel.dir = 'rtl';
        panel.setAttribute('role', 'region');

        const heading = document.createElement('h3');
        heading.textContent = options.title || 'در حال پردازش عملیات';

        panel.setAttribute('aria-label', heading.textContent);

        const message = document.createElement('p');
        message.className = 'hom-progress-message';
        message.textContent =
            'لطفاً صفحه را نبندید و بارگذاری مجدد نکنید.';

        const percentage = document.createElement('strong');
        percentage.className = 'hom-progress-percentage';

        const track = document.createElement('div');
        track.className = 'hom-progress__track hom-progress-panel-track';
        track.setAttribute('role', 'progressbar');
        track.setAttribute('aria-label', 'پیشرفت عملیات');
        track.setAttribute('aria-valuemin', '0');
        track.setAttribute('aria-valuemax', '100');
        track.setAttribute('aria-valuenow', '0');

        const bar = document.createElement('div');
        bar.className = 'hom-progress__bar';

        track.appendChild(bar);

        const grid = document.createElement('div');
        grid.className = 'hom-progress-grid';

        const fields = {
            total_count: 'کل محصولات',
            success_count: 'موفق',
            failed_count: 'ناموفق',
            skipped_count: 'بدون تغییر',
            remaining_count: 'باقی‌مانده',
            elapsed_seconds: 'زمان سپری‌شده'
        };

        const values = {};

        Object.entries(fields).forEach(function ([key, label]) {

            const cell = document.createElement('div');
            const caption = document.createElement('span');
            const value = document.createElement('strong');

            cell.className = 'hom-progress-stat';
            cell.dataset.field = key;

            caption.textContent = label;
            value.textContent = '—';

            cell.append(caption, value);
            grid.appendChild(cell);

            values[key] = value;
        });

        panel.append(heading, message, percentage, track, grid);
        document.body.appendChild(panel);

        let closed = false;
        let timer = null;
        let lifecycle = 'running';

        function update(data = {}) {

            if (closed) return;

            if (Number.isFinite(Number(data.progress_percent))) {

                const percent = Math.max(
                    0,
                    Math.min(100, Number(data.progress_percent))
                );

                bar.style.width = percent + '%';
                track.setAttribute('aria-valuenow', String(percent));
                percentage.textContent = format.format(percent) + '٪';
            }

            Object.keys(values).forEach(function (key) {

                if (data[key] === undefined) return;

                const number = Number(data[key]);

                if (!Number.isFinite(number) || number < 0) return;

                values[key].textContent =
                    format.format(number) +
                    (key === 'elapsed_seconds' ? ' ثانیه' : '');
            });
        }

        function close() {

            if (closed) return;

            closed = true;
            lifecycle = 'closed';

            clearTimeout(timer);
            panel.remove();

            if (activeProgress === controller) {
                activeProgress = null;
            }
        }

        function finish(data = {}) {

            if (closed || lifecycle !== 'running') return;

            update(data);

            lifecycle = 'finished';

            const completed = data.status === 'completed';

            panel.dataset.status = completed
                ? 'success'
                : 'warning';

            heading.textContent = completed
                ? 'عملیات با موفقیت پایان یافت'
                : 'عملیات پایان یافت؛ گزارش را بررسی کنید';

            message.textContent = completed
                ? 'پردازش محصولات تکمیل شد.'
                : 'برخی محصولات نیازمند بررسی هستند.';

            clearTimeout(timer);
            timer = setTimeout(close, 10000);
        }

        function interrupt(text) {

            if (closed || lifecycle !== 'running') return;

            lifecycle = 'interrupted';

            panel.dataset.status = 'warning';

            heading.textContent = 'پردازش متوقف شده است';

            message.textContent = text ||
                'وضعیت عملیات را پیش از اجرای مجدد بررسی کنید.';

            clearTimeout(timer);
            timer = setTimeout(close, 10000);
        }

        const controller = {
            update: update,
            finish: finish,
            interrupt: interrupt,
            close: close,
            getState: function () {
                return lifecycle;
            }
        };

        activeProgress = controller;

        update(options.initial || {});

        return controller;
    };

})();


/* Shared read-only details dialog */

(function () {

    'use strict';

    window.HOMUI.showDetails = function (options = {}) {

        return window.HOMUI.confirm({
            ...options,
            readOnly: true,
            title: options.title || 'مشاهده جزئیات',
            closeLabel: options.closeLabel || 'بستن پنجره'
        });
    };

})();
