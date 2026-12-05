(function($){

    'use strict';

    if (typeof $ !== 'function') return;

    $(document).on('click', '.hom-question-action.approve, .hom-question-action.reject, .hom-question-action.delete', function(e){

        e.preventDefault();

        const button = $(this);
        const form = button.closest('form');

        const data = {
            action: 'hom_question_action',
            nonce: form.find('[name="hom_question_nonce"]').val(),
            question_id: form.find('[name="question_id"]').val(),
            question_action: button.val()
        };

        $.post(
            HOMOwnerPanel.ajaxUrl,
            data,
            function(response){

                if(response.success){

                    if(data.question_action === 'delete'){
                        button.closest('.hom-customer-question-item').fadeOut(300, function(){
                            $(this).remove();
                        });
                    } else {
                        button.closest('.hom-customer-question-item')
                            .replaceWith(response.data.html);
                    }

                }

            }
        );

    });


})(window.jQuery);


/* Order stage guide popup */

(function () {

    'use strict';

    document.addEventListener('click', async function (event) {

        const button = event.composedPath().find(function (node) {
            return node instanceof HTMLElement &&
                node.classList.contains('hom-order-stage-eye');
        });

        if (!button) return;

        event.preventDefault();
        event.stopPropagation();

        if (!window.HOMUI?.showDetails) {
            console.error('Order stage guide: Shared UI unavailable.');
            return;
        }
        if (button.disabled ||
            button.getAttribute('aria-expanded') === 'true') return;

        const content = document.createElement('section');

        const wrapper = button.closest('.hom-order-stage-wrapper');

        const color = ['red', 'orange', 'green', 'neutral'].find(
            function (item) {
                return wrapper?.classList.contains('hom-guide-' + item);
            }
        ) || 'neutral';

        content.className = 'hom-order-stage-popup hom-guide-' + color;
        content.dir = 'rtl';

        const fields = [
            ['وضعیت پرونده', button.dataset.description],
            ['مسئول پیگیری', button.dataset.owner],
            ['چه کاری انجام دهیم؟', button.dataset.action],
            ['پس از این مرحله', button.dataset.next]
        ];

        fields.forEach(function (field) {

            const block = document.createElement('div');
            const title = document.createElement('strong');
            const text = document.createElement('p');

            title.textContent = field[0];
            text.textContent = field[1] || '';

            block.append(title, text);
            content.append(block);

        });

        const link = document.createElement('a');

        link.href = button.dataset.guideUrl;
        link.className = 'hom-order-stage-guide-link';
        link.textContent = 'مطالعه راهنمای کامل این مرحله ←';

        content.append(link);

        button.setAttribute('aria-expanded', 'true');

        try {

            await window.HOMUI.showDetails({
                title: button.dataset.title,
                content: content
            });

        } finally {

            button.setAttribute('aria-expanded', 'false');

        }

    }, true);

})();


/* Order lifecycle operations */

(function () {

    'use strict';

    const operations = {
        delete_permanently: {
            title: 'حذف دائمی پرونده آزمایشی',
            message: 'این عملیات غیرقابل بازگشت است. اطلاعات پرونده برای همیشه حذف می‌شود، اما سابقه عملیات حذف محفوظ خواهد ماند.',
            label: 'ادامه حذف دائمی'
        },
        reactivate: {
            title: 'فعال‌سازی مجدد پرونده',
            message: 'پرونده به چرخه فعال فروش بازمی‌گردد.',
            label: 'تأیید فعال‌سازی'
        },

        cancel: {
            title: 'لغو پرونده',
            message: 'پرونده لغو می‌شود و از چرخه عادی فروش خارج خواهد شد.',
            label: 'تأیید لغو'
        },
        archive: {
            title: 'انتقال به بایگانی',
            message: 'پرونده از فهرست عادی خارج می‌شود و سوابق آن محفوظ خواهد ماند.',
            label: 'انتقال به بایگانی'
        },
        trash: {
            title: 'انتقال به سطل زباله',
            message: 'پرونده به سطل زباله منتقل می‌شود و امکان بازگردانی آن وجود دارد.',
            label: 'انتقال به سطل زباله'
        },
        restore: {
            title: 'بازگردانی پرونده',
            message: 'پرونده به محل قبلی خود بازمی‌گردد. وضعیت لغوشده آن تغییر نمی‌کند.',
            label: 'تأیید بازگردانی'
        }
    };

    function initialize() {

        if (!window.HOMUI?.confirm || !window.HOMUI?.request) {
            return;
        }

        document.querySelectorAll(
            '.hom-order-lifecycle-button'
        ).forEach(function (button) {
            button.disabled = false;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }

    let running = false;

    document.addEventListener('click', async function (event) {

        const button = event.target.closest(
            '.hom-order-lifecycle-button'
        );

        if (!button || button.disabled || running) return;

        const panel = button.closest(
            '.hom-order-lifecycle-panel'
        );

        const operation = button.dataset.operation;
        const config = operations[operation];

        if (!panel || !config) return;

        event.preventDefault();

        running = true;

        try {

            const content = document.createElement('div');
            content.className = 'hom-lifecycle-confirm-content';

            const description = document.createElement('p');
            description.textContent =
                operation === 'reactivate' && button.dataset.targetLabel
                    ? 'پرونده به مرحله «' +
                        button.dataset.targetLabel +
                        '» بازمی‌گردد. پیش از ادامه، وضعیت پرونده را بررسی کنید.'
                    : config.message;

            const label = document.createElement('label');
            label.textContent = 'دلیل انجام عملیات (الزامی)';

            const reason = document.createElement('textarea');

            reason.className = 'hom-lifecycle-reason';
            reason.placeholder = 'دلیل انجام این عملیات را بنویسید...';
            reason.rows = 4;
            reason.maxLength = 1000;
            reason.required = true;

            label.appendChild(reason);

            content.append(description, label);

            while (true) {

                const accepted = await window.HOMUI.confirm({
                    title: config.title,
                    content: content,
                    confirmLabel: config.label,
                    cancelLabel: 'انصراف'
                });

                if (!accepted) return;

                if (reason.value.trim()) break;

                window.HOMUI.notify(
                    'ثبت دلیل عملیات الزامی است.',
                    'warning'
                );
            }

            let confirmation = '';

            if (operation === 'delete_permanently') {

                const finalContent = document.createElement('div');
                finalContent.className = 'hom-lifecycle-delete-confirm';

                const warning = document.createElement('p');
                warning.textContent =
                    'هشدار: پرونده شماره ' +
                    panel.dataset.orderId +
                    ' برای همیشه حذف خواهد شد.';

                const expected = 'DELETE-' + panel.dataset.orderId;

                const instruction = document.createElement('label');
                instruction.textContent =
                    'برای تأیید نهایی، عبارت زیر را دقیقاً وارد کنید:';

                const code = document.createElement('strong');
                code.className = 'hom-lifecycle-delete-code';
                code.textContent = expected;

                const input = document.createElement('input');
                input.type = 'text';
                input.dir = 'ltr';
                input.autocomplete = 'off';
                input.spellcheck = false;
                input.placeholder = expected;

                instruction.append(code, input);
                finalContent.append(warning, instruction);

                while (true) {

                    const confirmed = await window.HOMUI.confirm({
                        title: 'تأیید نهایی حذف دائمی',
                        content: finalContent,
                        confirmLabel: 'حذف برای همیشه',
                        cancelLabel: 'انصراف'
                    });

                    if (!confirmed) return;

                    if (input.value.trim() === expected) {
                        confirmation = expected;
                        break;
                    }

                    window.HOMUI.notify(
                        'عبارت تأیید حذف صحیح نیست.',
                        'warning'
                    );
                }
            }

            const result = await window.HOMUI.request({
                key: 'order-lifecycle-' + panel.dataset.orderId,
                url: panel.dataset.url,
                action: 'hom_order_lifecycle',
                button: button,
                data: {
                    hom_action: 'hom_order_lifecycle',
                    order_id: panel.dataset.orderId,
                    nonce: panel.dataset.nonce,
                    operation: operation,
                    reason: reason.value.trim(),
                    confirmation: confirmation
                },
                pendingMessage: 'در حال ثبت عملیات...'
            });

            if (!result) return;

            panel.querySelectorAll(
                '.hom-order-lifecycle-button'
            ).forEach(function (item) {
                item.disabled = true;
            });

            const target = new URL(
                panel.dataset.url,
                window.location.origin
            );

            target.searchParams.set('view', 'orders');

            target.searchParams.set(
                'status',
                result.state === 'active'
                    ? result.status
                    : result.state
            );

            window.setTimeout(function () {
                window.location.assign(target.href);
            }, 1200);

        } catch (error) {

            // Shared UI already displays request errors.

        } finally {

            running = false;
        }

    });

})();

/* Failed payment follow-up */

(function () {

    'use strict';

    function initializeFollowup() {

        if (!window.HOMUI?.request) return;

        document.querySelectorAll(
            '.hom-followup-submit'
        ).forEach(function (button) {
            button.disabled = false;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initializeFollowup
        );
    } else {
        initializeFollowup();
    }

    document.addEventListener('submit', async function (event) {

        const form = event.target;

        if (!form.matches('.hom-followup-form')) return;

        event.preventDefault();

        if (!window.HOMUI?.request) return;

        const button = form.querySelector(
            '.hom-followup-submit'
        );

        if (!button || button.disabled) return;

        const data = Object.fromEntries(
            new FormData(form).entries()
        );

        data.note = data.note.trim();

        if (!data.outcome || !data.note) {

            window.HOMUI.notify(
                'نتیجه و توضیحات پیگیری الزامی است.',
                'warning'
            );

            return;
        }

        try {

            const result = await window.HOMUI.request({
                key: 'order-followup-' + data.order_id,
                url: form.action,
                action: 'hom_order_followup',
                button: button,
                data: data,
                pendingMessage: 'در حال ثبت نتیجه پیگیری...'
            });

            if (!result?.followup) return;

            const panel = form.closest('.hom-followup-panel');
            const followup = result.followup;

            const status = panel.querySelector(
                '.hom-followup-status'
            );

            status.textContent = followup.label;

            status.classList.remove(
                'hom-followup-color-red',
                'hom-followup-color-orange',
                'hom-followup-color-green'
            );

            if (['red', 'orange', 'green'].includes(followup.color)) {
                status.classList.add(
                    'hom-followup-color-' + followup.color
                );
            }

            panel.querySelector(
                '.hom-followup-last-actor'
            ).textContent = followup.actor_name
                ? 'ثبت‌کننده: ' + followup.actor_name
                : '';

            panel.querySelector(
                '.hom-followup-last-note'
            ).textContent = followup.note;

            panel.querySelector(
                '.hom-followup-last-date'
            ).textContent = followup.display_date || '';

            panel.querySelector(
                '.hom-followup-last-result'
            ).hidden = false;

            form.reset();

        } catch (error) {

            // Shared UI handles request errors.
        }

    });

})();


/* Staff directory search */

(function () {
    'use strict';

    function initializeStaffSearch() {

        const search = document.getElementById('hom-staff-search');
        const filter = document.getElementById('hom-staff-role-filter');
        const count = document.getElementById('hom-staff-result-count');
        const empty = document.getElementById('hom-staff-no-results');

        if (!search || !filter || !count || !empty) {
            return;
        }

        const cards = Array.from(
            document.querySelectorAll(
                '.hom-staff-directory .hom-staff-profile'
            )
        );

        function normalize(value) {

            return String(value || '')
                .toLowerCase()
                .replace(/[۰-۹]/g, function (digit) {
                    return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(digit));
                })
                .replace(/[٠-٩]/g, function (digit) {
                    return String('٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
                })
                .replace(/ي/g, 'ی')
                .replace(/ك/g, 'ک')
                .replace(/\u200c/g, ' ')
                .replace(/\s+/g, ' ')
                .trim();
        }

        function update() {

            const query = normalize(search.value);
            const role = filter.value;

            let visible = 0;

            cards.forEach(function (card) {

                const matchesRole =
                    role === 'all'
                    || card.dataset.staffRole === role;

                const matchesQuery =
                    normalize(card.dataset.staffSearch)
                        .includes(query);

                card.hidden = !(matchesRole && matchesQuery);

                if (!card.hidden) {
                    visible++;
                }
            });

            count.textContent =
                visible.toLocaleString('fa-IR') + ' نفر';

            empty.hidden = visible !== 0;
        }

        search.addEventListener('input', update);
        filter.addEventListener('change', update);

        update();
    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeStaffSearch
        );

    } else {

        initializeStaffSearch();
    }
})();


/* Manual payment followup SMS */

(function () {
    'use strict';

    function initialize() {

        if (!window.HOMUI?.request || !window.HOMUI?.confirm) {
            return;
        }

        document.querySelectorAll(
            '.hom-followup-sms-button'
        ).forEach(function (button) {
            button.disabled = false;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }

    document.addEventListener('click', async function (event) {

        const button = event.target.closest(
            '.hom-followup-sms-button'
        );

        if (!button || button.disabled) return;

        button.disabled = true;

        try {

            const confirmed = await window.HOMUI.confirm({
                title: 'ارسال پیامک پیگیری',
                message: 'آیا پیامک پیگیری پرداخت ناموفق برای این مشتری در صف ارسال ثبت شود؟',
                confirmLabel: 'تأیید ارسال'
            });

            if (!confirmed) return;

            await window.HOMUI.request({
                key: 'followup-sms-' + button.dataset.orderId,
                url: button.dataset.url,
                action: 'hom_order_followup_sms',
                button: button,
                data: {
                    hom_action: 'hom_order_followup_sms',
                    order_id: button.dataset.orderId,
                    nonce: button.dataset.nonce
                },
                pendingMessage: 'در حال ثبت پیامک پیگیری...'
            });

        } catch (error) {

            // Shared UI handles request errors.

        } finally {

            button.disabled = false;
        }
    });

})();


/* Abandoned cart followup SMS */

(function () {
    'use strict';

    function initialize() {

        if (!window.HOMUI?.request || !window.HOMUI?.confirm) {
            return;
        }

        document.querySelectorAll(
            '.hom-cart-followup-button[data-available="1"]'
        ).forEach(function (button) {
            button.disabled = false;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            initialize
        );
    } else {
        initialize();
    }

    document.addEventListener('click', async function (event) {

        if (!(event.target instanceof Element)) return;

        const button = event.target.closest(
            '.hom-cart-followup-button'
        );

        if (!button || button.disabled) return;

        button.disabled = true;

        let queued = false;

        try {

            const confirmed = await window.HOMUI.confirm({
                title: 'پیگیری سبد رهاشده',
                message: 'آیا پیامک پیگیری این سبد برای مشتری در صف ارسال ثبت شود؟',
                confirmLabel: 'تأیید ارسال'
            });

            if (!confirmed) return;

            await window.HOMUI.request({
                key: 'cart-followup-' + button.dataset.cartId,
                url: button.dataset.url,
                action: 'hom_cart_followup_sms',
                button: button,
                data: {
                    hom_action: 'hom_cart_followup_sms',
                    cart_id: button.dataset.cartId,
                    nonce: button.dataset.nonce
                },
                pendingMessage: 'در حال ثبت پیامک پیگیری...'
            });

            queued = true;

            button.textContent = 'پیامک در صف ثبت شد';

            const result = button.parentElement.querySelector(
                '.hom-cart-followup-result'
            );

            if (result) {
                result.textContent =
                    'نتیجه ارسال را در تاریخچه پیامک‌ها بررسی کنید.';
            }

        } catch (error) {

            // Shared UI handles request errors.

        } finally {

            button.disabled = queued;
        }
    });

})();
