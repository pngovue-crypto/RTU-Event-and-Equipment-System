(() => {
    const openButton = document.querySelector('[data-admin-report-open]');
    const modal = document.querySelector('[data-admin-report-modal]');
    if (!openButton || !modal) {
        return;
    }

    const form = modal.querySelector('[data-admin-report-filters]');
    const records = modal.querySelector('[data-admin-report-records]');
    const error = modal.querySelector('[data-admin-report-error]');
    const reportUrl = openButton.dataset.reportUrl;
    const exportUrl = openButton.dataset.exportUrl;
    let activeController = null;
    let previouslyFocusedElement = null;

    function renderRows(items) {
        records.replaceChildren();
        if (items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 9;
            cell.textContent = 'No decisions match these filters.';
            row.append(cell);
            records.append(row);
            return;
        }

        for (const item of items) {
            const row = document.createElement('tr');
            const values = [
                item.reference,
                item.event,
                item.event_type,
                item.department,
                item.requester,
            ];
            for (const value of values) {
                const cell = document.createElement('td');
                cell.textContent = value || '—';
                row.append(cell);
            }

            const statusCell = document.createElement('td');
            const status = document.createElement('span');
            status.className = `badge ${item.status?.toLowerCase() === 'approved' ? 'approved' : 'rejected'}`;
            status.textContent = item.status || 'Unknown';
            statusCell.append(status);
            row.append(statusCell);

            for (const value of [
                item.venue,
                `${item.starts_at} – ${item.ends_at}`,
                item.processed_at,
            ]) {
                const cell = document.createElement('td');
                cell.textContent = value || '—';
                row.append(cell);
            }
            records.append(row);
        }
    }

    async function loadReport() {
        activeController?.abort();
        activeController = new AbortController();
        error.textContent = '';
        records.setAttribute('aria-busy', 'true');
        const query = new URLSearchParams(new FormData(form));

        try {
            const response = await fetch(`${reportUrl}?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: activeController.signal,
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message || 'The event report could not be loaded.');
            }

            modal.querySelector('[data-admin-report-approved]').textContent = payload.counts.approved;
            modal.querySelector('[data-admin-report-rejected]').textContent = payload.counts.rejected;
            window.EventReportCharts.update(modal, payload.analytics);
            renderRows(payload.records || []);
        } catch (reason) {
            if (reason.name !== 'AbortError') {
                error.textContent = reason.message || 'The event report could not be loaded.';
            }
        } finally {
            records.removeAttribute('aria-busy');
        }
    }

    function closeModal() {
        modal.hidden = true;
        activeController?.abort();
        previouslyFocusedElement?.focus();
    }

    openButton.addEventListener('click', () => {
        previouslyFocusedElement = document.activeElement;
        modal.hidden = false;
        loadReport();
        modal.querySelector('[data-admin-report-close]').focus();
    });
    modal.querySelectorAll('[data-admin-report-close]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        loadReport();
    });
    const chartToggle = modal.querySelector('[data-report-charts-toggle]');
    const charts = modal.querySelector('[data-report-charts]');
    chartToggle.addEventListener('click', () => {
        charts.hidden = !charts.hidden;
        chartToggle.setAttribute('aria-expanded', String(!charts.hidden));
        chartToggle.setAttribute('aria-label', charts.hidden ? 'Show report graphs' : 'Hide report graphs');
    });
    modal.querySelector('[data-admin-report-export]').addEventListener('click', () => {
        const query = new URLSearchParams(new FormData(form));
        window.location.assign(`${exportUrl}?${query}`);
    });
    modal.querySelector('[data-admin-report-print]').addEventListener('click', () => window.print());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });
})();
