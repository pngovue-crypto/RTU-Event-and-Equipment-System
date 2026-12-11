(() => {
    const modal = document.querySelector('[data-equipment-report-modal]');
    const openButton = document.querySelector('[data-equipment-report-open]');

    if (!modal || !openButton) {
        return;
    }

    const filters = modal.querySelector('[data-equipment-report-filters]');
    const content = modal.querySelector('[data-equipment-report-content]');
    const exportLink = modal.querySelector('[data-equipment-report-export]');
    const dataUrl = modal.dataset.reportUrl;
    const exportUrl = modal.dataset.exportUrl;
    let activeQuery = new URLSearchParams();

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        })[character]);
    }

    function formatNumber(value) {
        return new Intl.NumberFormat().format(Number(value || 0));
    }

    function barList(title, rows, colorClass) {
        if (!rows.length) {
            return `<section class="equipment-report-chart"><h3>${title}</h3><p class="equipment-report-empty">No activity in this period.</p></section>`;
        }

        const max = Math.max(...rows.map((row) => Number(row.total)), 1);
        return `<section class="equipment-report-chart"><h3>${title}</h3><div class="equipment-report-rank-list">${rows.map((row, index) => `
            <div class="equipment-report-rank-row">
                <span class="equipment-report-rank">${String(index + 1).padStart(2, '0')}</span>
                <span class="equipment-report-rank-name" title="${escapeHtml(row.name)}">${escapeHtml(row.name)}</span>
                <span class="equipment-report-rank-track"><i class="${colorClass}" style="width:${Math.max(4, Number(row.total) / max * 100)}%"></i></span>
                <strong>${formatNumber(row.total)}</strong>
            </div>`).join('')}</div></section>`;
    }

    function trendChart(rows) {
        if (!rows.length) {
            return '<section class="equipment-report-chart"><h3>Borrowed vs returned units</h3><p class="equipment-report-empty">No activity in this period.</p></section>';
        }

        const max = Math.max(...rows.flatMap((row) => [Number(row.borrowed), Number(row.returned)]), 1);
        const points = (key) => rows.map((row, index) => {
            const x = rows.length === 1 ? 50 : 4 + (index / (rows.length - 1)) * 92;
            const y = 88 - (Number(row[key]) / max) * 76;
            return `${x},${y}`;
        }).join(' ');
        const lineDots = (key, color) => rows.map((row, index) => {
            const x = rows.length === 1 ? 50 : 4 + (index / (rows.length - 1)) * 92;
            const y = 88 - (Number(row[key]) / max) * 76;
            return `<circle cx="${x}" cy="${y}" r="2.1" fill="${color}"><title>${escapeHtml(row.label)}: ${formatNumber(row[key])}</title></circle>`;
        }).join('');
        const labelStep = Math.max(1, Math.ceil(rows.length / 8));

        return `<section class="equipment-report-chart equipment-report-trend">
            <div class="equipment-report-chart-heading"><h3>Borrowed vs returned units</h3><div><span class="equipment-chart-key borrowed-key">Borrowed</span><span class="equipment-chart-key returned-key">Returned</span></div></div>
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Line chart comparing borrowed and returned units">
                <path d="M2 88H98M2 62H98M2 37H98M2 12H98" class="equipment-report-gridline"></path>
                <polyline points="${points('borrowed')}" class="equipment-report-line borrowed-line"></polyline>
                <polyline points="${points('returned')}" class="equipment-report-line returned-line"></polyline>
                ${lineDots('borrowed', '#2f71c7')}${lineDots('returned', '#19a47b')}
            </svg>
            <div class="equipment-report-trend-labels">${rows.map((row, index) => index % labelStep === 0 || index === rows.length - 1 ? `<span>${escapeHtml(row.label)}</span>` : '<span aria-hidden="true"></span>').join('')}</div>
            <div class="equipment-report-trend-summary">${rows.map((row) => `<span><strong>${escapeHtml(row.label)}</strong> Borrowed ${formatNumber(row.borrowed)} · Returned ${formatNumber(row.returned)}</span>`).join('')}</div>
        </section>`;
    }

    function render(report) {
        const metrics = [
            ['Equipment records', report.metrics.equipment_records],
            ['Total units', report.metrics.total_units],
            ['Available units', report.metrics.available_units],
            ['Good condition', report.metrics.good_condition_units],
            ['Under maintenance', report.metrics.maintenance_units],
            ['Overdue returns', report.metrics.overdue_returns],
            ['Requests in range', report.metrics.requests],
            ['Borrowed units', report.metrics.borrowed_units],
            ['Borrowers', report.metrics.borrowers],
            ['Departments borrowing', report.metrics.departments],
            ['Recorded violations', report.metrics.violations],
        ];
        const percent = Number(report.comparison.change_percent);
        const direction = percent > 0 ? 'increase' : (percent < 0 ? 'decrease' : 'unchanged');

        content.innerHTML = `
            <section class="equipment-report-comparison">
                <article><span>Borrowing · ${escapeHtml(report.comparison.current_label)}</span><strong>${formatNumber(report.comparison.current_borrowed)}</strong><small>${escapeHtml(report.period)} comparison</small></article>
                <article><span>Borrowing · ${escapeHtml(report.comparison.previous_label)}</span><strong>${formatNumber(report.comparison.previous_borrowed)}</strong><small>Previous matching period</small></article>
                <article class="equipment-report-change ${direction}"><span>Change</span><strong>${percent > 0 ? '+' : ''}${formatNumber(percent)}%</strong><small>${escapeHtml(direction)} in borrowed requests</small></article>
            </section>
            <section class="equipment-report-metrics">${metrics.map(([label, value]) => `<article><span>${escapeHtml(label)}</span><strong>${formatNumber(value)}</strong></article>`).join('')}</section>
            <div class="equipment-report-chart-grid">
                ${trendChart(report.trend)}
                ${barList('Top equipment · Top 10', report.top_equipment, 'equipment-rank-equipment')}
                ${barList('Most borrowed categories', report.top_categories, 'equipment-rank-category')}
                ${barList('Departments borrowing most', report.top_departments, 'equipment-rank-department')}
            </div>`;
        exportLink.href = `${exportUrl}?${activeQuery.toString()}`;
    }

    async function loadReport(query) {
        content.innerHTML = '<p class="equipment-report-loading">Loading equipment analytics...</p>';
        activeQuery = query;
        exportLink.href = `${exportUrl}?${query.toString()}`;

        try {
            const response = await fetch(`${dataUrl}?${query.toString()}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error('The equipment report could not be loaded. Please check the selected dates and try again.');
            }
            render(await response.json());
        } catch (error) {
            content.innerHTML = `<p class="equipment-report-error" role="alert">${escapeHtml(error.message)}</p>`;
        }
    }

    function openReport() {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        const query = new URLSearchParams(new FormData(filters));
        loadReport(query);
    }

    function closeReport() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
        }, 180);
    }

    openButton.addEventListener('click', openReport);
    modal.querySelectorAll('[data-equipment-report-close]').forEach((button) => button.addEventListener('click', closeReport));
    filters.addEventListener('submit', (event) => {
        event.preventDefault();
        const query = new URLSearchParams(new FormData(filters));
        if ((query.get('from') && !query.get('to')) || (!query.get('from') && query.get('to'))) {
            content.innerHTML = '<p class="equipment-report-error" role="alert">Choose both a start and end date for a custom range.</p>';
            return;
        }
        loadReport(query);
    });
    modal.querySelector('[data-equipment-report-print]').addEventListener('click', () => window.print());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeReport();
        }
    });
})();
