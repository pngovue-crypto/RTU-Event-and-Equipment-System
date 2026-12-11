(() => {
    function renderBars(container, items) {
        container.replaceChildren();

        if (!items.length) {
            const empty = document.createElement('p');
            empty.className = 'event-report-chart-empty';
            empty.textContent = 'No request data for this period.';
            container.append(empty);
            return;
        }

        const maximum = Math.max(...items.map((item) => Number(item.count) || 0), 1);
        for (const item of items) {
            const count = Number(item.count) || 0;
            const row = document.createElement('div');
            row.className = 'event-report-bar-row';

            const label = document.createElement('span');
            label.className = 'event-report-bar-label';
            label.textContent = item.label || 'Other';

            const track = document.createElement('span');
            track.className = 'event-report-bar-track';
            track.setAttribute('role', 'img');
            track.setAttribute('aria-label', `${label.textContent}: ${count}`);

            const fill = document.createElement('span');
            fill.className = 'event-report-bar-fill';
            fill.style.width = `${(count / maximum) * 100}%`;
            track.append(fill);

            const value = document.createElement('strong');
            value.className = 'event-report-bar-value';
            value.textContent = String(count);

            row.append(label, track, value);
            container.append(row);
        }
    }

    function update(modal, analytics) {
        const period = analytics?.period || {};
        const decisions = analytics?.decisions || {};
        const currentCount = Number(period.current_count) || 0;
        const previousCount = Number(period.previous_count) || 0;
        const change = period.change_percent;

        modal.querySelector('[data-report-current-label]').textContent = period.label || 'Current period';
        modal.querySelector('[data-report-current-count]').textContent = String(currentCount);
        modal.querySelector('[data-report-previous-label]').textContent = period.previous_label || 'Previous period';
        modal.querySelector('[data-report-previous-count]').textContent = String(previousCount);

        const changeLabel = change === null || change === undefined
            ? (currentCount > 0 ? 'New requests in this period' : 'No change from the previous period')
            : `${Number(change) > 0 ? '+' : ''}${Number(change).toLocaleString(undefined, { maximumFractionDigits: 1 })}% vs previous period`;
        const changeElement = modal.querySelector('[data-report-change]');
        changeElement.textContent = changeLabel;
        changeElement.classList.toggle('is-positive', Number(change) > 0);
        changeElement.classList.toggle('is-negative', Number(change) < 0);

        renderBars(modal.querySelector('[data-report-decisions]'), [
            { label: 'Approved', count: decisions.approved || 0 },
            { label: 'Rejected', count: decisions.rejected || 0 },
        ]);
        renderBars(modal.querySelector('[data-report-roles]'), analytics?.roles || []);
        renderBars(modal.querySelector('[data-report-event-types]'), analytics?.event_types || []);
    }

    window.EventReportCharts = { update };
})();
