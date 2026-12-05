/* Bulk price execution engine */

(function () {
    'use strict';

    let executing = false;

    window.HOMPriceExecution = {

        async discover(button) {

            if (executing) {

                throw new Error(
                    'عملیات دیگری در حال اجرا است.'
                );
            }

            if (
                !button?.dataset?.ajaxUrl ||
                !button.dataset.executionNonce
            ) {

                throw new Error(
                    'اطلاعات بررسی عملیات ناتمام کامل نیست.'
                );
            }

            const result = await HOMUI.request({
                url: button.dataset.ajaxUrl,
                action: 'hom_execute_prices',
                key: 'hom-discover-price-execution',
                pendingMessage: false,
                successMessage: false,
                data: {
                    nonce: button.dataset.executionNonce,
                    step: 'discover'
                }
            });

            if (
                !result ||
                !['idle', 'resumable', 'blocked']
                    .includes(result.state)
            ) {

                throw new Error(
                    'پاسخ بررسی عملیات ناتمام معتبر نیست.'
                );
            }

            if (result.state === 'resumable') {

                const job = result.job;

                if (
                    !job ||
                    typeof job.job_uuid !== 'string' ||
                    !/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i
                        .test(job.job_uuid) ||
                    job.status !== 'running' ||
                    typeof job.operation !== 'string' ||
                    !job.operation ||
                    !Number.isSafeInteger(job.job_id) ||
                    job.job_id < 1 ||
                    !Number.isSafeInteger(job.total_count) ||
                    job.total_count < 1 ||
                    !Number.isSafeInteger(job.remaining_count) ||
                    job.remaining_count < 0 ||
                    job.remaining_count > job.total_count
                ) {

                    throw new Error(
                        'اطلاعات عملیات قابل ادامه معتبر نیست.'
                    );
                }

            } else if (result.job !== null) {

                throw new Error(
                    'ساختار پاسخ وضعیت عملیات معتبر نیست.'
                );
            }

            return result;
        },

        isExecuting() {

            return executing;
        },


        async run(button, job, resume = false, options = {}) {

            if (executing) {
                throw new Error('عملیات دیگری در حال اجرا است.');
            }

            const uuid = job?.job_uuid;

            if (
                typeof uuid !== 'string' ||
                !/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i
                    .test(uuid) ||
                !button?.dataset?.ajaxUrl ||
                !button.dataset.executionNonce
            ) {
                throw new Error('شناسه عملیات معتبر نیست.');
            }

            const progress = HOMUI.progress({
                title: options.title ||
                    'در حال به‌روزرسانی قیمت محصولات',
                initial: {
                    total_count: job.total_count,
                    progress_percent: 0
                }
            });

            executing = true;

            let interrupted = false;

            function preventLeave(event) {
                event.preventDefault();
                event.returnValue = '';
            }

            window.addEventListener(
                'beforeunload',
                preventLeave
            );

            async function request(step) {

                const result = await HOMUI.request({
                    url: button.dataset.ajaxUrl,
                    action: 'hom_execute_prices',
                    key: 'hom-price-execution',
                    pendingMessage: false,
                    successMessage: false,
                    data: {
                        nonce: button.dataset.executionNonce,
                        job_uuid: uuid,
                        step: step,
                        ...(step === 'start' &&
                            options.confirmationVersion
                            ? {
                                confirmation_version:
                                    options.confirmationVersion
                            }
                            : {})
                    }
                });

                if (!result || result.job_uuid !== uuid) {
                    throw new Error('پاسخ عملیات معتبر نیست.');
                }

                progress.update(result);

                return result;
            }

            try {

                let state = await request(
                    resume ? 'progress' : 'start'
                );

                if (
                    resume &&
                    state.status === 'preview'
                ) {

                    progress.close();

                    return {
                        ...state,
                        recoveryDiscarded: true
                    };
                }

                if (
                    resume &&
                    state.status === 'running' &&
                    Number(state.processing_count) > 0
                ) {
                    state = await request('recover');
                }

                while (
                    state.status === 'running' &&
                    Number(state.remaining_count) > 0
                ) {

                    const previousRemaining =
                        Number(state.remaining_count);

                    state = await request('batch');

                    if (
                        state.status === 'running' &&
                        Number(state.remaining_count) >=
                            previousRemaining
                    ) {
                        throw new Error(
                            'پیشرفت عملیات متوقف شده است.'
                        );
                    }
                }

                if (state.status === 'running') {
                    state = await request('finalize');
                }

                if (
                    !['completed', 'partial', 'failed']
                        .includes(state.status)
                ) {
                    throw new Error(
                        'وضعیت نهایی عملیات مشخص نیست.'
                    );
                }

                if (!Array.isArray(state.items)) {

                    state = await request('results');
                }

                if (
                    !['completed', 'partial', 'failed']
                        .includes(state.status) ||
                    !Array.isArray(state.items) ||
                    state.items.length !== Number(state.total_count)
                ) {

                    throw new Error(
                        'گزارش نهایی عملیات کامل دریافت نشد.'
                    );
                }

                progress.finish(state);

                return state;

            } catch (error) {

                interrupted = true;

                progress.interrupt(
                    'ارتباط یا پردازش متوقف شد. ' +
                    'پیش از اجرای مجدد، وضعیت عملیات را بررسی کنید.'
                );

                throw error;

            } finally {

                executing = false;

                window.removeEventListener(
                    'beforeunload',
                    preventLeave
                );

                if (interrupted) {

                    window.dispatchEvent(
                        new Event(
                            'hom:price-execution-interrupted'
                        )
                    );
                }
            }
        }
    };

})();


/* Shared unfinished execution card */

(function () {

    'use strict';

    const format = new Intl.NumberFormat('fa-IR', {
        maximumFractionDigits: 1
    });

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

    function operationTitle(operation) {

        const titles = {
            percent_increase: 'افزایش درصدی قیمت',
            percent_decrease: 'کاهش درصدی قیمت',
            amount_increase: 'افزایش مبلغی قیمت',
            amount_decrease: 'کاهش مبلغی قیمت',
            set_price: 'تعیین قیمت ثابت',
            usd_adjustment: 'تعدیل قیمت براساس نرخ دلار',
            rollback: 'بازیابی تاریخی قیمت‌ها'
        };

        return Object.prototype.hasOwnProperty.call(
            titles, operation
        )
            ? titles[operation]
            : 'تغییر قیمت محصولات';
    }

    function createButton(label, primary = false) {

        const button = element(
            'button',
            label,
            primary
                ? 'hom-button hom-button-primary'
                : 'hom-button'
        );

        button.type = 'button';

        return button;
    }

    function renderCard(container, result, refresh, resumeJob) {

        container.replaceChildren();

        container.dataset.state = result.state;

        if (result.state === 'idle') {

            container.hidden = true;

            return;
        }

        const heading = element(
            'div',
            undefined,
            'hom-price-recovery-heading'
        );

        const message = element(
            'p',
            undefined,
            'hom-price-recovery-message'
        );

        const actions = element(
            'div',
            undefined,
            'hom-price-recovery-actions'
        );

        if (result.state === 'resumable') {

            const job = result.job;

            heading.append(
                element('h3', 'عملیات ناتمام تغییر قیمت'),
                element(
                    'span',
                    'عملیات شماره ' +
                        format.format(job.job_id) +
                        ' | ' +
                        operationTitle(job.operation),
                    'hom-price-recovery-meta'
                )
            );

            message.textContent =
                'یک عملیات تأییدشده هنوز به پایان نرسیده است. ' +
                'پردازش محصولات باقی‌مانده قابل ادامه است.';

            const stats = element(
                'div',
                undefined,
                'hom-price-recovery-stats'
            );

            const fields = [
                ['total_count', 'کل محصولات', job.total_count],
                [
                    'processed_count',
                    'پردازش‌شده',
                    job.total_count - job.remaining_count
                ],
                [
                    'remaining_count',
                    'باقی‌مانده',
                    job.remaining_count
                ]
            ];

            fields.forEach(function ([key, label, value]) {

                const stat = element(
                    'div',
                    undefined,
                    'hom-price-recovery-stat'
                );

                stat.dataset.field = key;

                stat.append(
                    element('span', label),
                    element('strong', format.format(value))
                );

                stats.append(stat);
            });

            const percent = Math.max(
                0,
                Math.min(
                    100,
                    (job.total_count - job.remaining_count)
                        / job.total_count * 100
                )
            );

            const progress = element(
                'div',
                undefined,
                'hom-price-recovery-progress'
            );

            const progressLabel = element(
                'div',
                undefined,
                'hom-price-recovery-progress-label'
            );

            progressLabel.append(
                element('span', 'پیشرفت عملیات'),
                element('strong', format.format(percent) + '٪')
            );

            const track = element(
                'div',
                undefined,
                'hom-progress__track'
            );

            track.setAttribute('role', 'progressbar');
            track.setAttribute('aria-label', 'پیشرفت عملیات');
            track.setAttribute('aria-valuemin', '0');
            track.setAttribute('aria-valuemax', '100');
            track.setAttribute(
                'aria-valuenow',
                String(Math.round(percent * 10) / 10)
            );

            const bar = element(
                'div',
                undefined,
                'hom-progress__bar'
            );

            bar.style.width = percent + '%';

            track.append(bar);
            progress.append(progressLabel, track);

            const resume = createButton(
                'ادامه عملیات',
                true
            );

            resume.classList.add(
                'hom-price-recovery-resume'
            );

            resume.dataset.jobUuid = job.job_uuid;

            resume.disabled =
                typeof resumeJob !== 'function';

            resume.addEventListener('click', function () {
                if (!resume.disabled) {
                    resumeJob(job);
                }
            });

            actions.append(resume);

            container.append(
                heading,
                message,
                stats,
                progress
            );

        } else {

            heading.append(
                element(
                    'h3',
                    result.state === 'blocked'
                        ? 'عملیات تغییر قیمت مسدود است'
                        : 'بررسی وضعیت عملیات انجام نشد'
                )
            );

            message.textContent =
                result.message ||
                'وضعیت عملیات را مجدداً بررسی کنید.';

            container.append(heading, message);
        }

        const retry = createButton('بررسی مجدد وضعیت');

        retry.addEventListener('click', refresh);

        actions.append(retry);

        container.append(actions);

        container.hidden = false;
    }

    function initialize(container) {

        let checking = false;
        let resuming = false;
        let refreshPending = false;

        async function resumeJob(job) {

            if (
                checking ||
                resuming ||
                window.HOMPriceExecution.isExecuting()
            ) {
                return;
            }

            resuming = true;

            container.querySelectorAll('button')
                .forEach(function (button) {
                    button.disabled = true;
                });

            container.setAttribute('aria-busy', 'true');

            let state = null;

            try {

                const discovery =
                    await window.HOMPriceExecution.discover(
                        container
                    );

                if (discovery.state === 'blocked') {

                    throw new Error(
                        discovery.message ||
                        'ادامه عملیات در حال حاضر مجاز نیست.'
                    );
                }

                if (
                    discovery.state === 'resumable' &&
                    discovery.job.job_uuid !== job.job_uuid
                ) {

                    throw new Error(
                        'عملیات فعال تغییر کرده است. وضعیت را مجدداً بررسی کنید.'
                    );
                }

                const historyPage = Boolean(
                    document.getElementById(
                        'hom-price-history-list'
                    )
                );

                const settle = historyPage
                    ? window.HOMPriceHistorySettlement
                    : window.HOMPriceStockSettlement;

                if (
                    typeof settle !== 'function' ||
                    typeof window.HOMPriceResult !== 'function'
                ) {

                    throw new Error(
                        'مسیر نمایش نتیجه عملیات در دسترس نیست.'
                    );
                }

                state = await window.HOMPriceExecution.run(
                    container,
                    discovery.state === 'resumable'
                        ? discovery.job
                        : job,
                    true,
                    {
                        title: 'در حال ادامه عملیات تغییر قیمت'
                    }
                );

                if (state.recoveryDiscarded === true) {

                    HOMUI.notify(
                        'این عملیات هنوز تأیید و آغاز نشده است.',
                        'warning'
                    );

                    return;
                }

                if (historyPage) {

                    await settle(state);

                } else {

                    await settle(state, {
                        showReport: true
                    });
                }

            } catch (error) {

                console.error(
                    'HOM execution resume:',
                    error
                );

                const terminal = state &&
                    ['completed', 'partial', 'failed']
                        .includes(state.status);

                if (terminal) {

                    HOMUI.notify(
                        'عملیات در سرور پایان یافته است، اما نمایش نتیجه کامل نشد. تاریخچه عملیات را بررسی کنید.',
                        'warning',
                        10000
                    );

                } else {

                    HOMUI.notify(
                        error?.message ||
                        'ادامه عملیات انجام نشد.',
                        'warning'
                    );
                }

            } finally {

                resuming = false;

                container.removeAttribute('aria-busy');

                await refresh();
            }
        }

        async function refresh() {

            if (
                checking ||
                resuming ||
                window.HOMPriceExecution.isExecuting()
            ) {
                return;
            }

            checking = true;
            refreshPending = false;

            const buttons = Array.from(
                container.querySelectorAll('button')
            );

            buttons.forEach(function (button) {
                button.disabled = true;
            });

            container.setAttribute('aria-busy', 'true');

            try {

                const result =
                    await window.HOMPriceExecution.discover(
                        container
                    );

                renderCard(container, result, refresh, resumeJob);

            } catch (error) {

                console.error(
                    'HOM execution discovery:',
                    error
                );

                renderCard(
                    container,
                    {
                        state: 'error',
                        message:
                            'دریافت وضعیت عملیات از سرور ممکن نشد. ' +
                            'لطفاً دوباره بررسی کنید.'
                    },
                    refresh
                );

            } finally {

                checking = false;

                container.removeAttribute('aria-busy');

                if (
                    refreshPending &&
                    !resuming &&
                    navigator.onLine &&
                    !window.HOMPriceExecution.isExecuting()
                ) {
                    refreshPending = false;
                    void refresh();
                }
            }
        }

        function requestRecoveryRefresh() {

            refreshPending = true;

            if (
                checking ||
                resuming ||
                !navigator.onLine ||
                window.HOMPriceExecution.isExecuting()
            ) {
                return;
            }

            void refresh();
        }

        window.addEventListener(
            'hom:price-execution-interrupted',
            requestRecoveryRefresh
        );

        window.addEventListener(
            'online',
            requestRecoveryRefresh
        );

        refresh();
    }

    function initializeCards() {

        if (
            !window.HOMUI ||
            !window.HOMPriceExecution
        ) {
            return;
        }

        document.querySelectorAll(
            '[data-hom-price-recovery]'
        ).forEach(initialize);
    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeCards,
            { once: true }
        );

    } else {

        initializeCards();
    }

})();
