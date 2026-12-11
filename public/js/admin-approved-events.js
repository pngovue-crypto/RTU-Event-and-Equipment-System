(() => {
    const openButton = document.querySelector('[data-event-history-open]');
    const modal = document.querySelector('[data-event-history-modal]');
    if (!openButton || !modal) {
        return;
    }

    const form = modal.querySelector('[data-event-history-filters]');
    const records = modal.querySelector('[data-event-history-records]');
    const pagination = modal.querySelector('[data-event-history-pagination]');
    const error = modal.querySelector('[data-event-history-error]');
    let activeRequest = null;

    function close() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            activeRequest?.abort();
        }, 180);
    }

    function renderRows(items) {
        records.replaceChildren();
        if (items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 6;
            cell.textContent = 'No completed events match these filters.';
            row.append(cell);
            records.append(row);
            return;
        }

        items.forEach((item) => {
            const row = document.createElement('tr');
            const values = [
                item.reference,
                item.title,
                item.category,
                item.department,
                `${item.starts_at} – ${item.ends_at}`,
                item.venue,
            ];
            values.forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = value || '—';
                row.append(cell);
            });
            records.append(row);
        });
    }

    function renderPagination(currentPage, lastPage, loadPage) {
        pagination.replaceChildren();
        if (lastPage <= 1) {
            return;
        }
        for (let page = 1; page <= lastPage; page += 1) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = String(page);
            button.disabled = page === currentPage;
            button.setAttribute('aria-label', `Page ${page}`);
            button.addEventListener('click', () => loadPage(page));
            pagination.append(button);
        }
    }

    async function loadHistory(page = 1) {
        activeRequest?.abort();
        activeRequest = new AbortController();
        error.classList.remove('has-error');
        error.textContent = 'Loading completed events…';
        records.replaceChildren();
        const params = new URLSearchParams(new FormData(form));
        params.set('page', String(page));

        try {
            const response = await fetch(`${modal.dataset.historyUrl}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: activeRequest.signal,
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message || 'Completed events could not be loaded.');
            }
            renderRows(payload.data);
            renderPagination(payload.current_page, payload.last_page, loadHistory);
            error.textContent = `${payload.total} completed event${payload.total === 1 ? '' : 's'}`;
        } catch (reason) {
            if (reason.name === 'AbortError') {
                return;
            }
            error.classList.add('has-error');
            error.textContent = reason.message || 'Completed events could not be loaded.';
        }
    }

    openButton.addEventListener('click', () => {
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        loadHistory();
    });
    modal.querySelectorAll('[data-event-history-close]').forEach((button) => {
        button.addEventListener('click', close);
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            close();
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        loadHistory();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            close();
        }
    });
})();
