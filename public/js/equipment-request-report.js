(() => {
    const modal = document.querySelector('[data-equipment-request-report-modal]');
    const openButton = document.querySelector('[data-equipment-request-report-open]');

    if (!modal || !openButton) {
        return;
    }

    const filters = modal.querySelector('[data-equipment-request-report-filters]');
    const content = modal.querySelector('[data-equipment-request-report-content]');
    const exportLink = modal.querySelector('[data-equipment-request-report-export]');
    let activeQuery = new URLSearchParams();
    let previousFocus = null;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        })[character]);
    }

    function number(value) {
        return new Intl.NumberFormat().format(Number(value || 0));
    }

    function barChart(title, rows, colorClass) {
        if (!rows.length) {
            return `<section class="equipment-report-chart"><h3>${title}</h3><p class="equipment-report-empty">No requests in this period.</p></section>`;
        }

        const max = Math.max(...rows.map((row) => Number(row.total)), 1);
        return `<section class="equipment-report-chart"><h3>${title}</h3><div class="equipment-report-rank-list">${rows.map((row, index) => `
            <div class="equipment-report-rank-row">
                <span class="equipment-report-rank">${String(index + 1).padStart(2, '0')}</span>
                <span class="equipment-report-rank-name" title="${escapeHtml(row.name)}">${escapeHtml(row.name)}</span>
                <span class="equipment-report-rank-track"><i class="${colorClass}" style="width:${Math.max(4, Number(row.total) / max * 100)}%"></i></span>
                <strong>${number(row.total)}</strong>
            </div>`).join('')}</div></section>`;
    }

    function trendChart(rows) {
        if (!rows.length) {
            return '<section class="equipment-report-chart"><h3>Requests over time</h3><p class="equipment-report-empty">No requests in this period.</p></section>';
        }

        const max = Math.max(...rows.map((row) => Number(row.requests)), 1);
        const points = rows.map((row, index) => {
            const x = rows.length === 1 ? 50 : 4 + (index / (rows.length - 1)) * 92;
            const y = 88 - (Number(row.requests) / max) * 76;
            return `${x},${y}`;
        }).join(' ');
        const labels = rows.map((row, index) => {
            const step = Math.max(1, Math.ceil(rows.length / 8));
            return index % step === 0 || index === rows.length - 1 ? `<span>${escapeHtml(row.label)}</span>` : '<span aria-hidden="true"></span>';
        }).join('');

        return `<section class="equipment-report-chart equipment-report-trend">
            <div class="equipment-report-chart-heading"><h3>Requests over time</h3><span class="equipment-chart-key borrowed-key">Requests</span></div>
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Equipment request trend">
                <path d="M2 88H98M2 62H98M2 37H98M2 12H98" class="equipment-report-gridline"></path>
                <polyline points="${points}" class="equipment-report-line borrowed-line"></polyline>
            </svg>
            <div class="equipment-report-trend-labels">${labels}</div>
        </section>`;
    }

    function renderRecords(records) {
        if (!records.data.length) {
            return '<p class="equipment-report-empty">No request records match these filters.</p>';
        }

        const rows = records.data.map((record) => `<tr>
            <td>${escapeHtml(record.request_id)}</td>
            <td>${escapeHtml(record.requester_id)}</td>
            <td>${escapeHtml(record.requester)}<small>${escapeHtml(record.role)}</small></td>
            <td>${escapeHtml(record.department)}</td>
            <td>${escapeHtml(record.equipment)}<small>${escapeHtml(record.category)}</small></td>
            <td><span class="equipment-request-type-badge ${record.request_type.toLowerCase()}">${escapeHtml(record.request_type)}</span></td>
            <td>${number(record.quantity)}</td>
            <td><span class="badge ${record.status.toLowerCase().replaceAll(' ', '-')}">${escapeHtml(record.status)}</span></td>
            <td>${escapeHtml(record.purpose)}</td>
            <td>${escapeHtml(record.condition)}</td>
        </tr>`).join('');
        const previousDisabled = records.current_page <= 1 ? 'disabled' : '';
        const nextDisabled = records.current_page >= records.last_page ? 'disabled' : '';

        return `<div class="equipment-request-report-table-wrap"><table class="data-table equipment-request-report-table">
            <thead><tr><th>Request ID</th><th>User ID</th><th>Name / Role</th><th>Department</th><th>Equipment / Category</th><th>Type</th><th>Qty</th><th>Status</th><th>Purpose</th><th>Condition</th></tr></thead>
            <tbody>${rows}</tbody>
        </table></div>
        <div class="equipment-request-report-pagination">
            <span>Showing page ${number(records.current_page)} of ${number(records.last_page)} · ${number(records.total)} requests</span>
            <div><button type="button" data-report-page="${records.current_page - 1}" ${previousDisabled}>Previous</button><button type="button" data-report-page="${records.current_page + 1}" ${nextDisabled}>Next</button></div>
        </div>`;
    }

    function render(report) {
        const metrics = [
            ['Total requests', report.metrics.total_requests],
            ['Pending', report.metrics.pending],
            ['Approved', report.metrics.approved],
            ['Reserved', report.metrics.reserved],
            ['Borrowed', report.metrics.borrowed],
            ['Rejected', report.metrics.rejected],
            ['Dean requests', report.metrics.deans],
            ['Faculty requests', report.metrics.faculty_members],
        ];
        const change = Number(report.comparison.change_percent);
        const direction = change > 0 ? 'increase' : (change < 0 ? 'decrease' : 'unchanged');

        content.innerHTML = `
            <section class="equipment-report-comparison">
                <article><span>Requests · ${escapeHtml(report.from)} to ${escapeHtml(report.to)}</span><strong>${number(report.comparison.current_total)}</strong><small>Selected period</small></article>
                <article><span>Previous matching period</span><strong>${number(report.comparison.previous_total)}</strong><small>Same department and role filters</small></article>
                <article class="equipment-report-change ${direction}"><span>Change</span><strong>${change > 0 ? '+' : ''}${number(change)}%</strong><small>${escapeHtml(direction)} in requests</small></article>
            </section>
            <section class="equipment-report-metrics">${metrics.map(([label, value]) => `<article><span>${escapeHtml(label)}</span><strong>${number(value)}</strong></article>`).join('')}</section>
            <div class="equipment-report-chart-grid">
                ${trendChart(report.trend)}
                ${barChart('Requests by department', report.department_breakdown, 'equipment-rank-department')}
                ${barChart('Requests by role', report.role_breakdown, 'equipment-rank-equipment')}
                ${barChart('Current request status', report.status_breakdown, 'equipment-rank-category')}
            </div>
            <section class="equipment-request-report-records"><h3>Request details</h3>${renderRecords(report.records)}</section>`;
        exportLink.href = `${modal.dataset.exportUrl}?${activeQuery.toString()}`;
        content.querySelectorAll('[data-report-page]').forEach((button) => {
            button.addEventListener('click', () => {
                if (!button.disabled) {
                    const query = new URLSearchParams(activeQuery);
                    query.set('page', button.dataset.reportPage);
                    loadReport(query);
                }
            });
        });
    }

    async function loadReport(query) {
        activeQuery = query;
        const cleanQuery = new URLSearchParams(query);
        cleanQuery.delete('page');
        exportLink.href = `${modal.dataset.exportUrl}?${cleanQuery.toString()}`;
        content.innerHTML = '<p class="equipment-report-loading">Loading equipment request analytics…</p>';

        try {
            const response = await fetch(`${modal.dataset.reportUrl}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error('The request report could not be loaded. Check the selected dates and try again.');
            }
            render(await response.json());
        } catch (error) {
            content.innerHTML = `<p class="equipment-report-error" role="alert">${escapeHtml(error.message)}</p>`;
        }
    }

    function openReport() {
        previousFocus = document.activeElement;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        loadReport(new URLSearchParams(new FormData(filters)));
    }

    function closeReport() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    openButton.addEventListener('click', openReport);
    modal.querySelectorAll('[data-equipment-request-report-close]').forEach((button) => button.addEventListener('click', closeReport));
    filters.addEventListener('submit', (event) => {
        event.preventDefault();
        const query = new URLSearchParams(new FormData(filters));
        if ((query.get('from') && !query.get('to')) || (!query.get('from') && query.get('to'))) {
            content.innerHTML = '<p class="equipment-report-error" role="alert">Choose both a start and end date for a custom range.</p>';
            return;
        }
        query.delete('page');
        loadReport(query);
    });
    modal.querySelector('[data-equipment-request-report-print]').addEventListener('click', () => window.print());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeReport();
        }
    });
})();
