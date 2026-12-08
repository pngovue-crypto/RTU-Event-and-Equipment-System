(() => {
    const activityModal = document.querySelector('[data-account-audit-modal]');
    const reportModal = document.querySelector('[data-account-report-modal]');

    if (!activityModal || !reportModal) {
        return;
    }

    const activityError = activityModal.querySelector('[data-audit-error]');
    const activityList = activityModal.querySelector('[data-audit-list]');
    const activityPagination = activityModal.querySelector('[data-audit-pagination]');
    const activityPageLabel = activityModal.querySelector('[data-audit-page]');
    const activityPrevious = activityModal.querySelector('[data-audit-previous]');
    const activityNext = activityModal.querySelector('[data-audit-next]');
    const reportError = reportModal.querySelector('[data-report-error]');
    const reportList = reportModal.querySelector('[data-report-list]');
    const reportPagination = reportModal.querySelector('[data-report-pagination]');
    const reportPageLabel = reportModal.querySelector('[data-report-page]');
    const reportPrevious = reportModal.querySelector('[data-report-previous]');
    const reportNext = reportModal.querySelector('[data-report-next]');
    let activeModal = null;
    let previousFocus = null;
    let activityPage = 1;
    let activitySearchTimer = null;
    let reportSearchTimer = null;
    let reportPage = 1;

    function setError(panel, message) {
        panel.textContent = message;
        panel.hidden = !message;
    }

    function appendTextCell(row, value) {
        const cell = document.createElement('td');
        cell.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
        row.append(cell);
    }

    function makeRequestUrl(modal, page = null) {
        const url = new URL(modal.dataset.auditUrl || modal.dataset.reportUrl, window.location.origin);
        const prefix = modal === activityModal ? 'audit' : 'report';
        const search = modal.querySelector(`[data-${prefix}-search]`).value.trim();
        const from = modal.querySelector(`[data-${prefix}-from]`).value;
        const to = modal.querySelector(`[data-${prefix}-to]`).value;

        if (from && to && from > to) {
            throw new Error('The start date must be on or before the end date.');
        }
        if (search) {
            url.searchParams.set('search', search);
        }
        if (from) {
            url.searchParams.set('from', from);
        }
        if (to) {
            url.searchParams.set('to', to);
        }
        if (page !== null) {
            url.searchParams.set('page', String(page));
        }

        return url;
    }

    async function requestJson(url) {
        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || 'The records could not be loaded.');
        }

        return payload;
    }

    function renderActivity(payload) {
        const fields = activityModal.dataset.auditTarget === 'staff'
            ? ['created_at', 'account_id', 'name', 'role', 'action', 'session_duration', 'ip_address']
            : ['created_at', 'account_id', 'name', 'role', 'department', 'action', 'session_duration', 'ip_address'];
        activityList.replaceChildren();

        if (payload.logs.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = fields.length;
            cell.textContent = 'No activity records match these filters.';
            row.append(cell);
            activityList.append(row);
        }

        for (const log of payload.logs) {
            const row = document.createElement('tr');
            for (const field of fields) {
                appendTextCell(row, log[field]);
            }
            activityList.append(row);
        }

        activityPage = payload.current_page;
        activityPageLabel.textContent = `Page ${payload.current_page} of ${payload.last_page} · ${payload.total} records`;
        activityPrevious.disabled = payload.current_page <= 1;
        activityNext.disabled = payload.current_page >= payload.last_page;
        activityPagination.hidden = payload.last_page <= 1;
    }

    async function loadActivity(page = 1) {
        setError(activityError, '');
        const columnCount = activityModal.dataset.auditTarget === 'staff' ? 7 : 8;
        activityList.innerHTML = `<tr><td colspan="${columnCount}">Loading activity logs…</td></tr>`;
        activityPagination.hidden = true;
        try {
            const payload = await requestJson(makeRequestUrl(activityModal, page));
            renderActivity(payload);
        } catch (error) {
            activityList.replaceChildren();
            setError(activityError, error.message || 'The activity logs could not be loaded.');
        }
    }

    function reportColumns() {
        if (reportModal.dataset.reportTarget === 'staff') {
            return [
                ['account_id', 'Staff ID'],
                ['user_name', 'Full Name'],
                ['status', 'Status'],
                ['type', 'Type'],
                ['record_name', 'Event / Equipment'],
                ['department', 'Department'],
                ['date_time', 'Date & Time'],
            ];
        }

        return [
            ['account_id', 'Dep ID'],
            ['user_name', 'Full Name'],
            ['department', 'Department'],
            ['role', 'Role'],
            ['type', 'Request Type'],
            ['status', 'Status'],
            ['record_name', 'Request Name'],
            ['date_time', 'Date Requested'],
        ];
    }

    function renderReport(payload) {
        const columns = reportColumns();
        const header = reportModal.querySelector('[data-report-header]');
        header.replaceChildren();
        for (const [, label] of columns) {
            const heading = document.createElement('th');
            heading.scope = 'col';
            heading.textContent = label;
            header.append(heading);
        }

        reportList.replaceChildren();
        if (payload.records.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = columns.length;
            cell.textContent = 'No performance records match these filters.';
            row.append(cell);
            reportList.append(row);
        }

        for (const report of payload.records) {
            const row = document.createElement('tr');
            for (const [field] of columns) {
                appendTextCell(row, report[field]);
            }
            reportList.append(row);
        }

        reportPage = payload.current_page;
        reportPageLabel.textContent = `Page ${payload.current_page} of ${payload.last_page} · ${payload.total} records`;
        reportPrevious.disabled = payload.current_page <= 1;
        reportNext.disabled = payload.current_page >= payload.last_page;
        reportPagination.hidden = payload.last_page <= 1;
    }

    async function loadReport(page = 1) {
        setError(reportError, '');
        reportList.innerHTML = `<tr><td colspan="${reportColumns().length}">Loading performance report…</td></tr>`;
        reportPagination.hidden = true;
        try {
            const payload = await requestJson(makeRequestUrl(reportModal, page));
            renderReport(payload);
        } catch (error) {
            reportList.replaceChildren();
            setError(reportError, error.message || 'The performance report could not be loaded.');
        }
    }

    function openModal(modal, button) {
        previousFocus = button;
        activeModal = modal;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => {
            modal.classList.add('is-open');
            modal.querySelector('[data-audit-search], [data-report-search]')?.focus();
        });
        if (modal === activityModal) {
            loadActivity();
        } else {
            loadReport();
        }
    }

    function closeModal(modal) {
        if (!modal || modal.hidden) {
            return;
        }

        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        activeModal = null;
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    document.querySelectorAll('[data-open-account-audit]').forEach((button) => {
        button.addEventListener('click', () => {
            activityModal.dataset.auditUrl = button.dataset.auditUrl;
            activityModal.dataset.auditTarget = button.dataset.auditTarget;
            openModal(activityModal, button);
        });
    });
    document.querySelectorAll('[data-open-account-report]').forEach((button) => {
        button.addEventListener('click', () => {
            reportModal.dataset.reportUrl = button.dataset.reportUrl;
            reportModal.dataset.reportTarget = button.dataset.reportTarget;
            openModal(reportModal, button);
        });
    });
    activityModal.querySelectorAll('[data-audit-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(activityModal));
    });
    reportModal.querySelectorAll('[data-report-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(reportModal));
    });

    activityPrevious.addEventListener('click', () => loadActivity(activityPage - 1));
    activityNext.addEventListener('click', () => loadActivity(activityPage + 1));
    reportPrevious.addEventListener('click', () => loadReport(reportPage - 1));
    reportNext.addEventListener('click', () => loadReport(reportPage + 1));
    activityModal.querySelectorAll('[data-audit-search], [data-audit-from], [data-audit-to]').forEach((input) => {
        input.addEventListener('input', () => {
            window.clearTimeout(activitySearchTimer);
            activitySearchTimer = window.setTimeout(() => loadActivity(), 250);
        });
        input.addEventListener('change', () => loadActivity());
    });
    reportModal.querySelectorAll('[data-report-search], [data-report-from], [data-report-to]').forEach((input) => {
        input.addEventListener('input', () => {
            window.clearTimeout(reportSearchTimer);
            reportSearchTimer = window.setTimeout(loadReport, 250);
        });
        input.addEventListener('change', loadReport);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeModal) {
            closeModal(activeModal);
        }
    });
})();
